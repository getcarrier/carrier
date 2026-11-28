<h1>
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="brand/carrier-lockup-dark.svg">
    <img alt="Carrier" src="brand/carrier-lockup-light.svg" width="324" height="36">
  </picture>
</h1>

[![Packagist](https://img.shields.io/packagist/v/carrier/framework?label=carrier%2Fframework&color=0000AA)](https://packagist.org/packages/carrier/framework)
[![Tests](https://github.com/getcarrier/carrier/actions/workflows/tests.yml/badge.svg)](https://github.com/getcarrier/carrier/actions/workflows/tests.yml)
[![PHP 8.5+](https://img.shields.io/badge/PHP-8.5%2B-777BB4?logo=php&logoColor=white)](https://www.php.net/)
[![Tempest 3](https://img.shields.io/badge/Tempest-3.21-6d28d9)](https://tempestphp.com)
[![Amp v3](https://img.shields.io/badge/Amp-v3-0f766e)](https://amphp.org)
[![Tested with Pest](https://img.shields.io/badge/tested%20with-Pest-f472b6)](https://pestphp.com)
[![License: MIT](https://img.shields.io/badge/license-MIT-22c55e)](LICENSE)
![Serves telnet, SSH, rlogin and web](https://img.shields.io/badge/serves-telnet%20%C2%B7%20ssh%20%C2%B7%20rlogin%20%C2%B7%20web-1f2937)

A framework for bulletin board systems, and a working BBS built on it. One PHP 8.5 process
serves telnet, SSH, rlogin and a browser terminal at the same time, so a caller on SyncTERM can
chat with one in Chrome. Built on [Tempest](https://tempestphp.com) for the container,
discovery, config, ORM and console, and on [Amp](https://amphp.org) v3 for fiber-based network I/O.
The SSH server is written in PHP too.

[carrierbbs.com](https://carrierbbs.com) · [Documentation](https://carrierbbs.com/docs) · [Call the demo board](https://carrierbbs.com/demo)

![A tour of the board: matrix, main menu, messages, editor, doors, teleconference, amber theme](docs/images/tour.gif)

## Installation

You need PHP 8.5 (CLI) with the `gmp`, `intl`, `mbstring`, `openssl`, `pdo_sqlite`, `sodium` and
`pcntl` extensions, and Composer 2.

```bash
composer create-project carrier/app my-board
```

This creates `my-board/` from the starter project. It copies the `board` and `web` kits into
`app/` and `resources/`, writes `.env`, and creates the SQLite database with starter content:
message areas, a welcome thread, a poll, a few oneliners and file areas.

```bash
cd my-board
php carrier serve
```

One process now serves telnet, SSH, rlogin (port 2513) and the web. Call in with any of these:

| Client | Command |
|---|---|
| Telnet | `telnet localhost 2323` |
| SSH, as a guest | `ssh -p 2222 new@localhost` |
| Browser | <http://localhost:8080> |

The first account you apply for becomes the sysop.

Every listener is on by default, and telnet and rlogin are plaintext, as on the BBSes they come
from. Set `TELNET_ADDRESS`, `SSH_ADDRESS`, `RLOGIN_ADDRESS` or `WEB_ADDRESS` to `off` in `.env`
to turn one off; see [Transports](docs/transports.md#what-each-transport-protects).

The board's code is yours: menus in `app/Menus.php`, features in `app/Modules/`, settings in
`app/Config/` and `.env`. Add the door games or the amber theme with:

```bash
php carrier install games
```

```bash
php carrier install amber
```

[Getting started](docs/getting-started.md) goes from here to your first module, and
[Kits](docs/kits.md) covers what each kit contains and how to bring in updates.

## Screenshots

| | |
|---|---|
| ![Login matrix](docs/images/matrix.png) | ![Main menu](docs/images/main-menu.png) |
| The login matrix. The art marks where the lightbar goes with `%VM1`. | The main menu. Display codes fill the side panel. |
| ![Reading a message](docs/images/message-read.png) | ![Full-screen editor](docs/images/editor.png) |
| Message areas with last-read pointers and quoting. | The full-screen editor, here with a quoted reply. |
| ![Teleconference](docs/images/teleconference.png) | ![Glowcrawl](docs/images/glowcrawl.png) |
| Teleconference: two telnet callers and one in the browser. | Glowcrawl, one of three native door games. |
| ![Who's online](docs/images/whos-online.png) | ![Amber theme](docs/images/main-menu-amber.png) |
| Who's online, across every transport. | The same board in the amber theme. |

Every screen is in the [screenshot gallery](docs/README.md#screenshots).

## What's in the box

| Area | What you get |
|---|---|
| Transports | Telnet with option negotiation (NAWS, TTYPE, binary, raw-TCP fallback). An SSH-2 server written in PHP. RLogin with auto-login. A websocket + xterm.js browser terminal. |
| SSH | curve25519-sha256 and diffie-hellman-group14-sha256 key exchange. ssh-ed25519 and rsa-sha2-256/512 host keys. AES-GCM, and AES-CTR with HMAC-SHA2/SHA1. Strict KEX (Terrapin). Password and keyboard-interactive auth against the user table. Guest logins (`new`, `guest`, `bbs`) go to the matrix. |
| Terminal | Probes for ANSI, screen size, UTF-8 vs CP437 and CTerm/SyncTERM. CP437 ⇄ UTF-8 conversion on the way out. Colours go out as exact VGA (24-bit or 256-colour) on modern terminals, so the caller's colour theme can't turn dark gray into black. A key decoder for arrows, function keys and the telnet CR/LF rules. Line editing, hotkeys, prompts, baud-rate emulation. |
| Art | `.ans`/`.asc` (CP437) and `.pipe`/`.utf8ans` (UTF-8) files, with SAUCE read and write and iCE colours. A canvas renderer that is correct on xterm-style and CTerm-style terminals. Random art variants and terminal-width variants. HTML export. |
| Codes | Mystic/Renegade pipe colours (`\|00`–`\|31`), screen codes (`\|CL \|PA \|[X10 \|$R20`), and ENiGMA-style display codes (`%UN`, `\|BN`, …). |
| Views | Art can hold ENiGMA-style view markers: `%ET1` for an input field, `%VM1` for a lightbar menu, `%TL1` for a text label. The BBS draws its widgets wherever the artist placed them. |
| Menus | Hotkey or lightbar style, history, fallback menus, on-enter steps, forwarding, global commands, and ACS on menus and options. |
| ACS | ENiGMA syntax: `SL20`, `GM[sysops]`, `FL[A]`, `!`, `&`, `\|`, parentheses, and adjacent terms ANDed. |
| Doors | Native PHP doors are modules marked `#[Door]`. External doors run over stdio with DOOR.SYS, DOOR32.SYS, DORINFO*n*.DEF or CHAIN.TXT drop files. Node limits and minimum time left are enforced. |
| BBS | Login matrix, apply, logon sequence, message conferences and areas with last-read pointers and quoting, a full-screen editor, private e-mail, oneliners, last callers, who's online, user list, teleconference, node paging, bulletins, voting booth, settings (theme, menu style, charset, colours, baud), system stats, and sysop tools (user editor, broadcast, kick, new areas, log viewer). |
| Files | File areas with downloads, uploads, FILE_ID.DIZ descriptions, new-files scan, sysop approval, daily limits and ratios. Files live in a local folder or an S3-compatible bucket. The web terminal saves and picks files itself; telnet and SSH callers get a link. |
| Games | Glowcrawl (roguelike), Viper (snake), Hi-Lo (cards, with credits saved between calls), and The Oracle (an external door that reads DOOR32.SYS). |

## A taste

Nothing is registered by hand: Tempest discovers config files, menus, doors, display codes,
access checks, web routes, event handlers and console commands in `app/`.

The board's structure is one class:

```php
final class Menus implements \Carrier\Menu\Menus
{
    public function define(MenuRegistry $menus): void
    {
        $menus->define('main', function (MenuDefinition $menu) {
            $menu->title('Main menu')->art('main');
            $menu->option('M', 'Message areas')->goto('messages');
            $menu->option('E', 'E-mail  (|NM new)')->module(Modules\Mail::class);
            $menu->option('!', 'Sysop menu')->goto('sysop')->acs('SY');
            $menu->option('G', 'Goodbye')->logoff();
        });
    }
}
```

A feature is a module. Each caller runs in its own fiber, so the code reads top to bottom, and
`ask()` waits for this caller while every other node keeps going:

```php
final class Rumors extends Module
{
    public function handle(Session $session, Terminal $terminal): ?Next
    {
        $this->header($terminal, $session, 'Rumors');
        $rumor = trim((string) $terminal->ask('|03Your rumor |08» |15', 72));

        if ($rumor !== '') {
            $terminal->writeln("\r\n|07Thanks, |15|UN|07. Your secret is safe with us.");
        }

        $terminal->pause();

        return null; // back to the menu
    }
}
```

A display code works in art (`%NM`), in strings (`|NM`) and, with a matching `#[AccessCheck]`,
in ACS strings (`NM1`):

```php
#[DisplayCode('NM')]
public function newMail(Session $session): int
{
    return Mail::unreadFor($session->user()->key());
}
```

A door game is a module with an attribute:

```php
#[Door('glowcrawl', title: 'Glowcrawl', acs: 'SL20', order: 1)]
final class Glowcrawl extends DoorGame { … }
```

## Documentation

| | |
|---|---|
| [Getting started](docs/getting-started.md) | Install, call in, become the sysop, write a first module |
| [Architecture](docs/architecture.md) | How one process serves every caller, and how a call flows through it |
| [Configuration](docs/configuration.md) · [Menus](docs/menus.md) · [Modules](docs/modules.md) | Building your board |
| [Art and display codes](docs/art.md) · [Themes](docs/themes.md) · [ACS](docs/acs.md) | Screens, codes and access rules |
| [Doors](docs/doors.md) · [Data](docs/data.md) | Games, drop files, models and events |
| [Kits and the starter project](docs/kits.md) | `carrier/app`, `php carrier install`, writing an installer, the repository layout |
| [Transports](docs/transports.md) · [Console](docs/console.md) · [Deployment](docs/deployment.md) · [Testing](docs/testing.md) | Running it |

The full index is [docs/README.md](docs/README.md).

## Working on Carrier

This repository is the development monorepo. The framework and the starter project are split
from it into [getcarrier/framework](https://github.com/getcarrier/framework) and
[getcarrier/app](https://github.com/getcarrier/app), which are read-only. Issues and pull
requests belong here.

To run the demo board from a checkout:

```bash
git clone https://github.com/getcarrier/carrier
cd carrier
composer install
cp .env.example .env
php carrier migrate --seed
php carrier serve
```

The root runs every kit straight from `packages/framework/kits`, so edits there take effect on
the next start.

```bash
composer test
```

```bash
composer test:skeleton
```

`composer test` runs the Pest suite. Unit tests cover CP437, the key decoder, pipe codes, colour
modes, telnet parsing, SAUCE, the ANSI interpreter and its wrap rules, views and display codes,
ACS, the SSH packet ciphers and host keys, drop files and the kit installer. Feature tests start
a real server on free ports and call in over telnet (apply, post, log off, two-node
teleconference), SSH (phpseclib), rlogin and websocket.

`composer test:skeleton` builds a new board from `skeleton/`, installs every kit and calls in.
See [Testing](docs/testing.md).

Changes are listed in [CHANGELOG.md](CHANGELOG.md). Report vulnerabilities privately, as
[SECURITY.md](SECURITY.md) describes.

### Repository layout

```
packages/framework/            carrier/framework (namespace Carrier\)
  src/                         transports, terminal, art, menus, ACS, doors, accounts, console
  kits/board/                  the BBS, copied into app/ and resources/ by `install board`
    app/Menus.php              the board's structure
    app/Modules/               BBS features (each one a Module)
    app/Models/, Migrations/   Tempest ORM models and MigratesUp classes
    app/Config/                bbs, servers, database and board config objects
    resources/themes/default/  theme.php strings + art/
  kits/web/                    the browser terminal
  kits/games/                  native door games (#[Door]) and an external door
  kits/amber/                  the amber theme
skeleton/                      carrier/app, the starter project
carrier                        the console entry point: Carrier::console(__DIR__)->run()
resources/, doors/             symlinks into the kits, so the root runs every kit live
tests/                         the Pest suite
tools/                         the art and logo generators, the screenshot pipeline, the skeleton test
docs/                          the documentation
brand/                         the logo files, drawn by tools/brand/build.php
```

## Credits

- xterm.js (MIT) for the browser terminal.
- *The Ultimate Oldschool PC Font Pack* by VileR (CC BY-SA 4.0) for the VGA font. Licences are
  in `resources/web/assets/vendor/`.
- Conventions come from ENiGMA½, Mystic and Synchronet, the SAUCE spec, the CTerm documentation
  and RFCs 854/1073/1091/1123/1282/4253/4252/4254. See [Research notes](docs/research.md).

## License

MIT. See [LICENSE](LICENSE).
