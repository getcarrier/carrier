# My board

A bulletin board system on [Carrier](https://carrierbbs.com). Documentation: [carrierbbs.com/docs](https://carrierbbs.com/docs).

```bash
php carrier serve
```

Call in with `telnet localhost 2323`, `ssh -p 2222 new@localhost` or <http://localhost:8080>. The
first account you apply for becomes the sysop.

| Where | What |
|---|---|
| `app/Menus.php` | The board's menus and options |
| `app/Modules/` | Features, one class each |
| `app/Config/` | Board, server and database settings; `.env` overrides them |
| `resources/themes/` | Theme strings and ANSI art |

`php carrier install` lists the kits you can add, such as `games` and `amber`.
