<?php

declare(strict_types=1);

/**
 * Draws Carrier's logo files into brand/ as pixel-exact SVGs.
 *
 *   php tools/brand/build.php
 *
 * The mark is the carrier wave typed in CP437 half blocks (▄▀▄▀). The wordmark is CARRIER in the
 * pixel font of tools/art/build.php, the one the stock connect screen uses. Both are banded like
 * the connect screen's logo: the top third, the middle third and the bottom third each take one
 * colour.
 */

$root = dirname(__DIR__, 2);
$out = $root . '/brand';
is_dir($out) || mkdir($out, 0o775, true);

// The pixel font, read from the art script so the two can never drift apart.
preg_match('/const FONT = (\[.*?\n\]);/s', (string) file_get_contents($root . '/tools/art/build.php'), $m);
$font = eval('return ' . $m[1] . ';');

const VGA_BLUE = '#0000AA';
const BANDS = [
    'dark' => ['#FFFFFF', '#55FFFF', '#00AAAA'],   // white, bright cyan, cyan: for dark grounds
    'light' => ['#5555FF', '#0000AA', '#000066'],  // light blue, blue, deep blue: for light grounds
];

/** @return list<array{int, int}> lit pixels of the wordmark, 6 rows tall */
function wordmark(array $font, string $word): array
{
    $pixels = [];
    $x = 0;

    foreach (str_split($word) as $char) {
        $glyph = $font[$char];

        foreach ($glyph as $y => $row) {
            foreach (str_split($row) as $i => $bit) {
                $bit === '#' && $pixels[] = [$x + $i, $y];
            }
        }

        $x += strlen($glyph[0]) + 1;
    }

    return $pixels;
}

/** @return list<array{int, int}> lit pixels of the wave ▄▀▄▀: four 3×3 squares, 12 wide and 6 tall */
function wave(): array
{
    $pixels = [];

    foreach ([[0, 3], [3, 0], [6, 3], [9, 0]] as [$sx, $sy]) {
        for ($y = 0; $y < 3; $y++) {
            for ($x = 0; $x < 3; $x++) {
                $pixels[] = [$sx + $x, $sy + $y];
            }
        }
    }

    return $pixels;
}

/** One <rect> per horizontal run of lit pixels in the same band. */
function rects(array $pixels, array $bands, int $dx = 0, int $dy = 0): string
{
    $rows = [];

    foreach ($pixels as [$x, $y]) {
        $rows[$y][$x] = true;
    }

    ksort($rows);
    $svg = '';

    foreach ($rows as $y => $xs) {
        ksort($xs);
        $color = $bands[intdiv($y, 2)];
        $start = null;
        $prev = null;

        foreach (array_keys($xs) + [PHP_INT_MAX => PHP_INT_MAX] as $x) {
            if ($start !== null && $x !== $prev + 1) {
                $svg .= sprintf('<rect x="%d" y="%d" width="%d" height="1" fill="%s"/>', $start + $dx, $y + $dy, $prev - $start + 1, $color);
                $start = null;
            }

            $start ??= $x;
            $prev = $x;
        }
    }

    return $svg;
}

function svg(int $w, int $h, string $body, string $title): string
{
    return <<<SVG
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {$w} {$h}" width="{$w}" height="{$h}" shape-rendering="crispEdges" role="img" aria-label="{$title}"><title>{$title}</title>{$body}</svg>

        SVG;
}

$files = [];
$tile = static fn (string $body) => '<rect width="16" height="16" rx="2.5" fill="' . VGA_BLUE . '"/>' . $body;

// The mark on its tile: the wave sits on rows 5–10 of a 16-unit square, two units in from the left.
$files['carrier-mark.svg'] = svg(16, 16, $tile(rects(wave(), BANDS['dark'], 2, 5)), 'Carrier');
$files['carrier-mark-flat.svg'] = svg(16, 16, $tile(rects(wave(), ['#55FFFF', '#55FFFF', '#55FFFF'], 2, 5)), 'Carrier');

// Full bleed for avatars, which GitHub and others round themselves.
$files['carrier-avatar.svg'] = svg(16, 16, '<rect width="16" height="16" fill="' . VGA_BLUE . '"/>' . rects(wave(), BANDS['dark'], 2, 5), 'Carrier');

$word = wordmark($font, 'CARRIER');
$wordWidth = max(array_column($word, 0)) + 1;

foreach (BANDS as $ground => $bands) {
    $files["carrier-wordmark-{$ground}.svg"] = svg($wordWidth, 6, rects($word, $bands), 'Carrier');
    // The lockup: the bare wave, a three-pixel gap, the wordmark, all on one pixel grid.
    $files["carrier-lockup-{$ground}.svg"] = svg(12 + 3 + $wordWidth, 6, rects(wave(), $bands) . rects($word, $bands, 15), 'Carrier');
}

foreach ($files as $name => $contents) {
    file_put_contents("{$out}/{$name}", $contents);
    echo "  wrote brand/{$name}\n";
}

// PNG copies for places that take no SVG (avatars, favicons). rsvg-convert draws one-unit rects
// exactly; ImageMagick's own SVG renderer drops them.
$pngs = ['carrier-avatar.svg' => [512], 'carrier-mark.svg' => [512, 180], 'carrier-mark-flat.svg' => [32, 16]];

if (trim((string) shell_exec('command -v rsvg-convert')) === '') {
    echo "  rsvg-convert not found: skipped the PNG copies\n";
    exit;
}

foreach ($pngs as $svg => $sizes) {
    foreach ($sizes as $size) {
        $png = sprintf('%s/%s-%d.png', $out, basename($svg, '.svg'), $size);
        exec(sprintf('rsvg-convert -w %d -h %d %s -o %s', $size, $size, escapeshellarg("{$out}/{$svg}"), escapeshellarg($png)));
        echo '  wrote brand/' . basename($png) . "\n";
    }
}

// The social preview card: tools/brand/social.html in headless Chrome, 1280×640.
$chrome = '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';

if (! is_file($chrome)) {
    $chrome = trim((string) shell_exec('command -v google-chrome chromium 2>/dev/null | head -1'));
}

if ($chrome === '') {
    echo "  Chrome not found: skipped brand/carrier-social.png\n";
    exit;
}

exec(sprintf(
    '%s --headless=new --disable-gpu --hide-scrollbars --allow-file-access-from-files --virtual-time-budget=4000 --window-size=1280,640 --screenshot=%s %s 2>/dev/null',
    escapeshellarg($chrome),
    escapeshellarg("{$out}/carrier-social.png"),
    escapeshellarg('file://' . $root . '/tools/brand/social.html'),
));
echo "  wrote brand/carrier-social.png\n";
