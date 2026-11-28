# Brand

Carrier's logo files. `php tools/brand/build.php` draws them all: the SVGs from the pixel font in
[tools/art/build.php](../tools/art/build.php), the PNGs with `rsvg-convert`, and the social
card from [tools/brand/social.html](../tools/brand/social.html) in headless Chrome.

| File | Use |
|---|---|
| `carrier-lockup-dark.svg`, `carrier-lockup-light.svg` | The default logo. Pick the file by the ground it sits on. |
| `carrier-mark.svg`, `carrier-mark-512.png`, `carrier-mark-180.png` | The mark on its blue tile, 48px and up. |
| `carrier-mark-flat.svg`, `carrier-mark-flat-32.png`, `carrier-mark-flat-16.png` | Favicons and anything 32px or smaller. |
| `carrier-avatar.svg`, `carrier-avatar-512.png` | Full-bleed square for avatars (the getcarrier GitHub org). |
| `carrier-wordmark-dark.svg`, `carrier-wordmark-light.svg` | CARRIER alone, beside an existing mark. |
| `carrier-social.png` | GitHub's social preview, 1280×640. |

The mark is the carrier wave typed in CP437 half blocks, `▄▀▄▀`. Scale the files only by whole
multiples of their pixel grid: the lockup is 54×6 units (108, 162, 216… px wide), the mark
16×16. Don't recolour, smooth, outline or redraw them.
