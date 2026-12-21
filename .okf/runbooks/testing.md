---
type: Runbook
title: Testing
description: Run the muted MP4 suite with GStreamer and POSI in a disposable checkout.
resource: tests/Unit/GStreamerPlayerTest.php
tags: [gstreamer, pest]
status: draft
generated: { by: codex, at: 2026-12-21T18:40:35+00:00 }
---

# Prepare the CLI

Use matching 0.12.x builds of ext-gstreamer and ext-posi. POSI provides the scratch memory and copy used to read the middle pixel of each mapped frame. The standard PHP posix module does not provide these functions.

Ubuntu needs the base and good plugin sets, libav and the inspection tools. Building the extension also requires pkg-config, libgstreamer1.0-dev and libgstreamer-plugins-base1.0-dev. On macOS use the Homebrew GStreamer installation linked with the PHP module.

# Run from a disposable copy

Start at the repository root with the desired PHP first on PATH.

```bash
php --ri gstreamer
php --ri posi
workbench="$(mktemp -d)"
cp -R composer.json phpunit.xml src tests "$workbench/"
cd "$workbench"
composer update --prefer-stable --no-interaction --no-progress
php -d memory_limit=128M vendor/bin/pest --ci --fail-on-skipped
```

Discard the copy after testing. The [five tests](../../tests/Unit/GStreamerPlayerTest.php) run with a real Topside event loop and no display. The one-second [H.264 and AAC clip](../../tests/fixtures/red-then-blue.mp4) is red then blue. Tests check event order, retained frame contents, pause and seek, restart on loop, a missing file and a decoder failure. Deadlines bound waits. The sink may drop intermediate pictures.

# CI

[tests.yml](../../.github/workflows/tests.yml) has three Ubuntu 24.04 jobs for PHP 8.4, 8.5 and 8.6. It verifies playback elements and both extension versions before Composer. For a missing element use `gst-inspect-1.0` with the element name from the failing step.

On main pushes each job can reuse a completed successful default-branch push of the same workflow at the same commit. An uncertain result triggers testing. Pull requests and manual runs always test. Superseded runs cancel per event and ref. Tags skip the test workflow.
