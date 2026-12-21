<?php

namespace Jovian\Media\GStreamer\Media;

use GstBus;
use GstError;
use GstSample;
use GstAppSink;
use GstElement;
use GstMapInfo;
use GstMessage;
use Surface\Contracts\Media\PlaysMedia;
use Surface\Contracts\Media\VideoFrame;
use Surface\Contracts\Media\MediaStatus;
use Surface\Contracts\Drawing\PixelMemory;

/**
 * Plays a source with a playbin, which plays the sound itself. Its pictures go to an appsink as BGRA,
 * which is ARGB8888 in memory, and only the newest is kept there.
 *
 * GStreamer works on threads of its own. Each turn reads what they said from the pipeline's bus.
 */
class GStreamerPlayer implements PlaysMedia
{
    private ?GstElement $pipeline = null;

    private ?GstBus $bus = null;

    /** Found once the pipeline has begun. */
    private ?GstAppSink $sink = null;

    private MediaStatus $status = MediaStatus::EMPTY;

    private ?string $error = null;

    private float $volume = 1.0;

    private bool $muted = false;

    private bool $loop = false;

    /** Whether the source comes as it happens, so nothing is kept ahead of it. */
    private bool $live = false;

    private float $position = 0.0;

    /** @var array{int, int}|null */
    private ?array $size = null;

    /** The first picture, taken to learn its size and not asked for yet. */
    private ?VideoFrame $first = null;

    /** How far the pictures' own times are ahead of the source's, learned from the first one. */
    private ?float $ahead = null;

    /** The own time of the picture answered last, until the source is moved to another place. */
    private ?int $answered = null;

    public function __construct()
    {
        $arguments = null;
        gst_init_check($arguments);
    }

    public function open(string $source): bool
    {
        $this->error = null;
        $address = $this->address($source);

        if (!is_null($address)) {
            try {
                // Without wait-on-eos=false the end is never told to an application that takes no pictures.
                $this->pipeline = gst_parse_launch(
                    'playbin video-sink="appsink name=pictures caps=video/x-raw,format=BGRA'
                    .' max-buffers=1 drop=true wait-on-eos=false"',
                );
            } catch (GstError $refused) {
                $this->error = $refused->getMessage();
            }
        }

        if ($this->pipeline) {
            gst_util_set_object_arg($this->pipeline, 'uri', $address);
            $this->setVolume($this->volume);
            $this->setMuted($this->muted);
            $this->bus = gst_element_get_bus($this->pipeline);
            $this->status = MediaStatus::OPENING;
            $this->live = gst_element_set_state($this->pipeline, GST_STATE_PAUSED) === GST_STATE_CHANGE_NO_PREROLL;
        }

        return !is_null($this->pipeline);
    }

    public function close(): void
    {
        $this->first = null;

        if ($this->pipeline) {
            gst_element_set_state($this->pipeline, GST_STATE_NULL);

            if ($this->sink) {
                gst_object_unref($this->sink);
            }

            gst_object_unref($this->bus);
            gst_object_unref($this->pipeline);
        }

        $this->sink = null;
        $this->bus = null;
        $this->pipeline = null;
        $this->live = false;
        $this->position = 0.0;
        $this->size = null;
        $this->ahead = null;
        $this->answered = null;
        $this->error = null;
        $this->status = MediaStatus::EMPTY;
    }

    public function play(): void
    {
        gst_element_set_state($this->pipeline, GST_STATE_PLAYING);
        $this->status = MediaStatus::PLAYING;
    }

    public function pause(): void
    {
        gst_element_set_state($this->pipeline, GST_STATE_PAUSED);
        $this->status = MediaStatus::PAUSED;
    }

    public function seek(float $seconds): void
    {
        if ($this->status === MediaStatus::ENDED) {
            $this->pause();
        }

        $this->first = null;
        $this->answered = null;
        $this->position = $seconds;
        gst_element_seek_simple(
            $this->pipeline,
            GST_FORMAT_TIME,
            GST_SEEK_FLAG_FLUSH | GST_SEEK_FLAG_ACCURATE,
            (int) round($seconds * GST_SECOND),
        );

        // An end that is still on the bus was the end of the place it has just left.
        $this->listen(false);
    }

    public function setVolume(float $volume): void
    {
        $this->volume = $volume;

        if ($this->pipeline) {
            gst_util_set_object_arg($this->pipeline, 'volume', sprintf('%F', $volume));
        }
    }

    public function setMuted(bool $muted): void
    {
        $this->muted = $muted;

        if ($this->pipeline) {
            gst_util_set_object_arg($this->pipeline, 'mute', $muted ? 'true' : 'false');
        }
    }

    public function setLoop(bool $loop): void
    {
        $this->loop = $loop;
    }

    public function turn(): void
    {
        $this->listen();

        if ($this->live && ($this->status === MediaStatus::OPENING)) {
            $this->status = MediaStatus::READY;
        }

        if (is_null($this->size) && is_null($this->first)) {
            $this->first = match ($this->status) {
                MediaStatus::READY, MediaStatus::PLAYING, MediaStatus::PAUSED => $this->take(),
                default => null,
            };
        }
    }

    public function status(): MediaStatus
    {
        return $this->status;
    }

    public function error(): ?string
    {
        return $this->error;
    }

    public function position(): float
    {
        // While it moves to another place the pipeline has no answer, and the place asked for stands.
        if ($this->pipeline && gst_element_query_position($this->pipeline, GST_FORMAT_TIME, $now)) {
            $this->position = $now / GST_SECOND;
        }

        return $this->position;
    }

    public function duration(): ?float
    {
        $known = $this->pipeline && gst_element_query_duration($this->pipeline, GST_FORMAT_TIME, $length);

        return ($known && ($length >= 0)) ? $length / GST_SECOND : null;
    }

    public function size(): ?array
    {
        return $this->size;
    }

    public function frame(): ?VideoFrame
    {
        $results = $this->first ?? $this->take();
        $this->first = null;

        return $results;
    }

    /**
     * Reads every message the pipeline has sent since the last look.
     */
    private function listen(bool $ends = true): void
    {
        $wanted = GST_MESSAGE_ERROR | GST_MESSAGE_EOS | GST_MESSAGE_ASYNC_DONE
            | GST_MESSAGE_BUFFERING | GST_MESSAGE_CLOCK_LOST;

        while ($this->bus && ($message = gst_bus_timed_pop_filtered($this->bus, 0, $wanted))) {
            match ($message->type()) {
                GST_MESSAGE_ERROR => $this->fail($message),
                GST_MESSAGE_EOS => $ends ? $this->end() : null,
                GST_MESSAGE_ASYNC_DONE => $this->opened(),
                GST_MESSAGE_BUFFERING => $this->buffer($message),
                GST_MESSAGE_CLOCK_LOST => $this->restart(),
            };

            gst_message_unref($message);
        }
    }

    private function fail(GstMessage $message): void
    {
        try {
            gst_message_parse_error($message, $details);
        } catch (GstError $error) {
            // One failure can be told by several elements; the first is the cause.
            if ($this->status !== MediaStatus::FAILED) {
                $this->error = $error->getMessage();
            }
        }

        $this->status = MediaStatus::FAILED;
    }

    private function end(): void
    {
        if ($this->status === MediaStatus::PLAYING) {
            if ($this->loop) {
                $this->seek(0.0);
            } else {
                $this->status = MediaStatus::ENDED;
            }
        }
    }

    private function opened(): void
    {
        if ($this->status === MediaStatus::OPENING) {
            $this->status = MediaStatus::READY;
        }
    }

    /**
     * A source that comes slower than it plays waits until enough of it is here, as GStreamer asks of
     * an application. It is still playing to whoever asks.
     */
    private function buffer(GstMessage $message): void
    {
        gst_message_parse_buffering($message, $percent);

        if (!$this->live && ($this->status === MediaStatus::PLAYING)) {
            gst_element_set_state($this->pipeline, $percent < 100 ? GST_STATE_PAUSED : GST_STATE_PLAYING);
        }
    }

    /**
     * The sound output that kept the time is gone, and playing again finds another clock.
     */
    private function restart(): void
    {
        if ($this->status === MediaStatus::PLAYING) {
            gst_element_set_state($this->pipeline, GST_STATE_PAUSED);
            gst_element_set_state($this->pipeline, GST_STATE_PLAYING);
        }
    }

    /**
     * Takes the newest picture from the sink, unless it is the one answered last.
     */
    private function take(): ?VideoFrame
    {
        $results = null;
        $this->sink ??= $this->pipeline ? gst_bin_get_by_name($this->pipeline, 'pictures') : null;

        if ($this->sink) {
            // A sink that is not playing keeps its one picture apart from those it has played.
            $sample = match ($this->status) {
                MediaStatus::PLAYING, MediaStatus::ENDED => gst_app_sink_try_pull_sample($this->sink, 0),
                default => gst_app_sink_try_pull_preroll($this->sink, 0),
            };

            if ($sample) {
                $own = gst_sample_get_buffer($sample)->pts();

                if ($own === $this->answered) {
                    gst_sample_unref($sample);
                } else {
                    $this->answered = $own;
                    $results = $this->picture($sample, $own / GST_SECOND);
                }
            }
        }

        return $results;
    }

    /**
     * The sample as a picture. It stays mapped, so its address holds, until the frame is let go.
     */
    private function picture(GstSample $sample, float $own): ?VideoFrame
    {
        $results = null;
        $buffer = gst_sample_get_buffer($sample);
        $map = new GstMapInfo();

        if (gst_buffer_map($buffer, $map, GST_MAP_READ)) {
            $info = gst_video_info_new();
            gst_video_info_from_caps($info, gst_sample_get_caps($sample));
            $this->size = [$info->width(), $info->height()];
            $pitch = $info->stride()[0];
            gst_video_info_free($info);

            if (is_null($this->ahead)) {
                $shown = gst_element_query_position($this->sink, GST_FORMAT_TIME, $now);
                $this->ahead = $shown ? $own - $now / GST_SECOND : 0.0;
            }

            $results = new VideoFrame(
                $this->size[0],
                $this->size[1],
                new PixelMemory($map->data, $pitch),
                max(0.0, $own - $this->ahead),
                static function () use ($sample, $buffer, $map): void {
                    gst_buffer_unmap($buffer, $map);
                    gst_sample_unref($sample);
                },
            );
        } else {
            gst_sample_unref($sample);
        }

        return $results;
    }

    /**
     * The address GStreamer opens: the source itself when it has a scheme, or its file's.
     */
    private function address(string $source): ?string
    {
        $results = null;

        if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $source) === 1) {
            $results = $source;
        } elseif (is_file($source)) {
            $results = 'file://'.implode('/', array_map(rawurlencode(...), explode('/', realpath($source))));
        } else {
            $this->error = "There is no file [{$source}].";
        }

        return $results;
    }
}
