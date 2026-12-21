# jovian/topside-gstreamer

Play a file or stream in [Venusian Topside](https://github.com/VenusianPHP/topside). GStreamer plays the audio through the system output and supplies video frames that any Topside painter can draw.

## Requirements

- Linux or macOS with PHP `~8.4.27 || ^8.5.12`, including PHP 8.6.
- [ext-gstreamer](https://github.com/php-io-extensions/gstreamer) `^0.12.0`, GStreamer 1.24.2 or newer and plugins for the source, container and codecs you use.
- Topside 0.12 with an application event loop. No other Jovian package is required.

## Install

Choose the native package for your PHP version and thread mode. These examples use PHP 8.4 NTS and include playback support for the H.264 and AAC test clip.

| Platform | Command |
|---|---|
| macOS with [Homebrew](https://github.com/php-io-extensions/homebrew-tap) | `brew install php-io-extensions/tap/php8.4-gstreamer` |
| Debian or Ubuntu with the [APT repository](https://github.com/php-io-extensions/apt) configured | `sudo apt install php8.4-gstreamer gstreamer1.0-libav` |

Check the extension in the PHP that runs your application and install the package in your Topside project.

```bash
php --ri gstreamer
composer require jovian/topside-gstreamer:^0.12.0
```

Venusian discovers [GStreamerServiceProvider](src/Providers/GStreamerServiceProvider.php) through Composer. Select the player in `config/media.php` under `player` or set the following in your application's environment.

```dotenv
MEDIA_PLAYER=gstreamer
```

## Use

Start playback once and keep the player in your application state. Topside advances it on the event loop. Calling `play()` while the file opens queues playback until the source is ready.

```php
use Surface\Media\Media;
use Surface\Contracts\Media\MediaPlayer;

function startVideo(string $source): MediaPlayer
{
    $player = Media::player();
    if ($player === null) {
        throw new RuntimeException('Check the media driver and event loop.');
    }
    if (!$player->open($source)) {
        throw new RuntimeException($player->error() ?? 'Could not open the source.');
    }

    return $player->play();
}
```

During painting, keep the last picture when there is no new frame. Here `$player` is the result of `startVideo()`, `$picture` starts as `null`, and `$buffer` is the current Topside command buffer.

```php
use Surface\Contracts\Drawing\Commands\Rect;

$picture = $player->frame() ?? $picture;
if ($picture !== null) {
    $from = new Rect(0, 0, $picture->width(), $picture->height());
    $buffer->drawImage($picture, $from, new Rect(0, 0, 640, 360));
}
```

Call `$player->close()` when playback is finished and release any pictures you no longer need.

## Behaviour

- **Sources and errors.** Pass a local file path or a URI with a scheme. A missing file fails immediately. A decoder or network failure can arrive later as `MediaFailed`. Read `$player->error()` for the reason.
- **Frames.** The sink keeps the newest available picture and drops older unread ones. Each returned `VideoFrame` keeps its mapped pixels alive while your application or a recorded drawing holds it.
- **Controls.** Use `pause()`, `play()`, `seek($seconds)`, `setLoop(true)`, `setVolume($volume)` and `setMuted(true)`. A seek requests the exact position. A looping player seeks back to the start at the end.
- **Buffering.** When a non-live stream needs more data, GStreamer temporarily pauses the pipeline. The application still sees `PLAYING` while it waits.

## Testing

Load [ext-posi](https://github.com/php-io-extensions/posi) 0.12.x alongside ext-gstreamer for the pixel checks. The [suite](tests/Unit/GStreamerPlayerTest.php) plays a muted local MP4 without opening a window. In a disposable checkout run

```bash
composer install
php -d memory_limit=128M vendor/bin/pest --ci --fail-on-skipped
```

See [SECURITY.md](SECURITY.md) for private reporting and [LICENSE](LICENSE) for the MIT license.
