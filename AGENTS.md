# Agent guidance — jovian/topside-gstreamer

1. Read [the index](.okf/index.md) and [player notes](.okf/architecture/player.md) before changing playback. Topside owns the public MediaPlayer, its event loop and mail. The provider registers a PlaysMedia implementation under `gstreamer`.
2. Use ext-gstreamer directly. Check its stubs and preserve compatibility with the 1.24.2 native library floor. Keep sibling Jovian packages out of runtime, tests and CI. POSI is a development dependency for pixel reads.
3. Preserve the system-memory BGRA appsink, bounded queue and end-of-stream handling. Keep mapped samples alive until the last VideoFrame reference is released. Pair each map with one unmap and each owned sample with one unref.
4. Follow [the runbook](.okf/runbooks/testing.md) in a disposable checkout. Keep playback muted and windowless. Exercise real media through Topside. Avoid machine-specific devices, decoder wording, frame-rate requirements and performance tests.
5. Keep the three jobs, Sequoia, Noble Arm64 and Noble x86, each with PHP 8.4, 8.5 and 8.6, NTS and ZTS. Take the extensions from brew and apt. Verify both extensions and the fixture's plugins. Preserve branch-only pushes, exact-commit reuse on main, cancellation of superseded runs and fresh manual runs.
6. Update the README, security model and relevant knowledge notes when behaviour or resource ownership changes. Keep generated dependencies, lock files and scratch media out of the repository.
