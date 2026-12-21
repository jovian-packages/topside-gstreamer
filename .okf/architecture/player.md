---
type: Module
title: Player
description: How Topside drives GStreamer playback and holds mapped video frames.
resource: src/Media/GStreamerPlayer.php
tags: [gstreamer, media, player]
status: draft
generated: { by: codex, at: 2026-12-21T18:40:35+00:00 }
---

# Playback

[The provider](../../src/Providers/GStreamerServiceProvider.php) registers `gstreamer` with Topside's MediaPlayerManager. The application selects it through `media.player`. Topside creates a player for each request and polls it on the application's event loop. The application must keep the player alive.

[GStreamerPlayer](../../src/Media/GStreamerPlayer.php) converts a local file path to an encoded file URI or passes through an address with a scheme. A missing local file fails immediately. The driver passes the URI as a playbin property. It starts the pipeline paused for preroll. Each turn drains selected bus messages and takes the first picture to learn the dimensions. Topside posts media events as the status changes.

- A non-live source pauses internally below 100% buffering and resumes at 100% while playback is requested. The public status stays PLAYING.
- A seek clears pending pictures and requests an accurate flushing seek. The driver discards stale end messages while draining the bus after the seek.
- At end of stream a looping player seeks to zero. Otherwise the driver reports ENDED. A pipeline error retains the first native reason and reports FAILED.

# Frames and release

The video sink is a system-memory BGRA appsink. Keep the raw video caps explicit so headless playback does not depend on a GL window. The sink queues one picture, drops stale frames and allows end-of-stream delivery when nobody pulls the final picture. GStreamer chooses the audio output.

The driver pulls a preroll sample when paused and a regular sample during playback. It suppresses duplicate timestamps. A VideoFrame holds a read-only mapping and its sample, with the row stride from the negotiated video format. Dropping the last frame reference unmaps the buffer and releases the sample. Closing the player sets the pipeline to NULL and releases the sink, bus and pipeline.
