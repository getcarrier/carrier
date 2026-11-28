# Security

## Reporting a vulnerability

Report it privately through GitHub:
[getcarrier/carrier → Security → Report a vulnerability](https://github.com/getcarrier/carrier/security/advisories/new).
Please don't open a public issue for it.

Include the version (`php carrier about`), the transport involved, and steps or a script that
reproduce it. Reports for the framework, the starter project, the docs and the kits all go to
this repository; getcarrier/framework, getcarrier/app and getcarrier/docs are read-only splits
of it.

## Supported versions

Carrier is before 1.0. Fixes go into the latest release only.

| Version | Supported |
|---|---|
| 0.2.x | yes |
| < 0.2 | no |

## By design

These behave as documented and are not vulnerabilities:

| Behavior | Why | Turn it off |
|---|---|---|
| Telnet and rlogin are plaintext, so handles and passwords cross the network in the clear | BBS clients call in this way | `TELNET_ADDRESS=off`, `RLOGIN_ADDRESS=off` |
| The web terminal is plaintext `ws://` unless a TLS reverse proxy is in front of it | TLS belongs to the proxy | put it behind one ([deployment](docs/deployment.md#7-put-the-web-terminal-behind-a-reverse-proxy)) or `WEB_ADDRESS=off` |
| SSH lets `new`, `guest` and `bbs` in without a password | they land at the login matrix to apply or log in | `sshGuestUsers: []` in `app/Config/servers.config.php` |
| The first account to apply becomes the sysop | a fresh board has no other way to get one | create the sysop with `php carrier user:create <handle> --sysop` before opening the board |
| External doors run the commands the sysop configures | that is what a door is | don't configure doors you don't trust |

[What each transport protects](docs/transports.md#what-each-transport-protects) has the details.
