# Security Policy

## Supported versions

Venusian is pre-1.0. No 0.x release receives security fixes or advisories. Fixes land in the
next release line. Security support starts with 1.0.

| Version | Security fixes |
|---------|----------------|
| < 1.0   | No             |

## Reporting a vulnerability

Please don't open a public issue for a security problem.

Use **Report a vulnerability** on this repository's **Security** tab to report it privately. If that isn't available, email **info@projectsaturnstudios.com**.

Include what you found, the affected version, and steps to reproduce. Reports are read and
weighed for the release line in development. Before 1.0 there is no response-time commitment.

## Security model

- **Local files and network access.** The player resolves local paths and forwards URIs with a scheme to GStreamer. The application controls which files, schemes and destinations a caller may select. Restrict access to approved locations, especially when a server plays user-supplied sources.
- **Native decoding.** Plugins parse media in the application process. Keep GStreamer, its plugins and ext-gstreamer current. Protect plugin search paths from untrusted writes and isolate untrusted media where appropriate.
- **Frame memory.** A video frame holds a read-only buffer mapping. Keep the frame alive while using its pixels. Never write to that address, free it or reuse it after the last reference to the frame is gone.
- **Reports.** Include the PHP version and thread mode, OS, extension and GStreamer versions, source type and relevant codecs. Remove credentials, signed URLs and private paths from logs. Use a minimal shareable sample where possible.
