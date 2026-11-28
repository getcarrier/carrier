# Changelog

Notable changes to Carrier: carrier/framework, carrier/app and the kits, which are released together.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and versions follow
[Semantic Versioning](https://semver.org/). Before 1.0, a minor version can break things.

## [Unreleased]

### Added

- `SECURITY.md`, and a section in the transports docs on what each transport protects.

### Changed

- A listener's env variable (`TELNET_ADDRESS`, `SSH_ADDRESS`, `RLOGIN_ADDRESS`, `WEB_ADDRESS`)
  now turns it off with `off`, `no`, `false` or `0`, the same values the `serve` flags take.
  Before, only `off` worked; `false` bound an empty address.

## [0.2.2] - 2026-11-28

### Added

- Mouse and tap input. Terminals that report clicks get SGR mouse tracking. `Terminal::readInput()`
  returns `Mouse` events alongside keys; `readKey()` still drops them.
- A click or tap picks a lightbar item, a picker row or a line of a generated hotkey menu. It also
  answers "press any key", and is Enter in `hotkey()`. The wheel moves lightbars and pickers.
  Mouse reporting is off while an external door has the connection.
- The browser terminal works on phones:
  - the 80x25 screen scales to fit the visible area, and refits on rotation and when the keyboard opens;
  - a key bar supplies Esc, Tab, the arrows, Backspace, Enter, a one-shot Ctrl, a keyboard toggle and full screen;
  - taps reach the board as clicks without opening the keyboard.

### Fixed

- Escape at the handle prompt, declining "Create this account?", and applying to a board closed
  to new users hung up on the caller. They now return to the start menu.

## [0.2.1] - 2026-11-28

### Added

- PROXY protocol v1 and v2 on telnet, SSH and rlogin. Listeners named in
  `ServersConfig::$proxyProtocol` (`PROXY_PROTOCOL=telnet,ssh`) require the header and take the
  caller's address from it. This keeps the per-address limits and the login throttle working
  behind HAProxy, nginx stream or Fly.io.

### Changed

- Package metadata, READMEs and `AGENTS.md` point at carrierbbs.com.
- The docs install from Packagist with `composer create-project carrier/app`.

## [0.2.0] - 2026-11-28

First release on Packagist.

### Added

- carrier/framework, which holds the framework and four kits: `board`, `web`, `games` and `amber`.
- carrier/app, a starter project that installs the board and web kits and migrates on
  `composer create-project`.
- `php carrier install <kit>`, which copies a kit into a project and keeps files the board has changed.
- One process serves telnet, SSH (written in PHP), rlogin and a websocket browser terminal, all
  on one node manager.
- The board kit:
  - a login matrix, applying and auto-login;
  - message areas with new-scan, quoting and a full-screen editor;
  - private mail, a teleconference, oneliners, voting, bulletins and last callers;
  - who's online, a user list, settings, feedback, and a sysop console.
- The web kit, a browser terminal and status API. The games kit, with three native door games
  and an external door. The amber kit, a theme.
- External doors with drop files.
- `AGENTS.md` for coding agents.

### Security

- Each caller's unread input is capped at 64 KiB:
  - telnet, rlogin and websocket readers stop reading while the session is behind;
  - SSH grants window credit only as the session reads;
  - SSH refuses channel messages before authentication.
- Input is decoded 4 KiB at a time, and typeahead is capped at 1024 keys.
- Open connections are limited per address (8), and so are unauthenticated SSH connections (32).
  SSH clients must authenticate within 60 seconds.
- Logins are throttled by host, with a growing per-account delay and a fixed delay on every
  failure. Passwords need at least 8 characters.
- `X-Forwarded-For` and `X-Forwarded-Proto` are trusted only from `trustedProxies`.
  Websocket messages are capped at 64 KiB.
- Address blocks match IPv6 CIDR ranges.

[Unreleased]: https://github.com/getcarrier/carrier/compare/v0.2.2...HEAD
[0.2.2]: https://github.com/getcarrier/carrier/compare/v0.2.1...v0.2.2
[0.2.1]: https://github.com/getcarrier/carrier/compare/v0.2.0...v0.2.1
[0.2.0]: https://github.com/getcarrier/carrier/releases/tag/v0.2.0
