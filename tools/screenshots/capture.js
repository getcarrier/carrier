// Drives the web terminal through the demo board and saves a PNG of each screen.
// Run by capture.sh with `browse execute --file`; `page`, `browse` and `state` are browse globals.

const BASE = 'http://127.0.0.1:8099/';
const OUT = '/private/tmp/carrier-shots';
const MAIN = /Arrows \+ Enter, or press a hotkey/;

const wait = (ms) => page.waitForTimeout(ms);
const key = async (k, ms = 150) => { await page.keyboard.press(k); await wait(ms); };
const type = async (text, ms = 150) => { await page.keyboard.type(text); await wait(ms); };
const screen = async () => (await page.evaluate("Array.from(document.querySelectorAll('.xterm-rows > div')).map(d => d.textContent)"));
const text = async () => (await screen()).join('\n');

async function until(pattern, timeout = 8000) {
    const end = Date.now() + timeout;
    while (Date.now() < end) {
        if (pattern.test(await text())) return true;
        await wait(100);
    }
    throw new Error(`Timed out waiting for ${pattern}`);
}

async function shot(name, settle = 600) {
    await wait(settle);
    await browse.screenshot({ selector: '#terminal', path: `${OUT}/${name}.png` });
    console.log(`saved ${name}.png`);
}

async function toMain() {
    for (let i = 0; i < 6; i++) {
        if (MAIN.test(await text())) return;
        await key(i % 2 ? 'q' : 'Escape', 700);
    }
    await until(MAIN, 3000);
}

// Glowcrawl: walk toward the nearest unexplored cell until the map has some shape.
async function explore(steps) {
    const walls = new Set(['▓', '▒', '░', '█']);
    const dirs = [[0, 1, 'l'], [0, -1, 'h'], [1, 0, 'j'], [-1, 0, 'k']];
    for (let step = 0; step < steps; step++) {
        const g = await screen();
        const rows = Math.min(g.length, 20);
        let sy = -1;
        let sx = -1;
        for (let y = 1; y < rows; y++) { const x = g[y].indexOf('@'); if (x >= 0) { sy = y; sx = x; break; } }
        if (sy < 0) return;
        const at = (y, x) => (y < 1 || y >= rows || x < 0 || x >= 80) ? '▓' : (g[y][x] ?? ' ');
        const from = new Map([[sy * 100 + sx, null]]);
        const queue = [[sy, sx]];
        let goal = null;
        while (queue.length && !goal) {
            const [y, x] = queue.shift();
            for (const [dy, dx] of dirs) {
                const ny = y + dy;
                const nx = x + dx;
                if (from.has(ny * 100 + nx)) continue;
                const c = at(ny, nx);
                if (c === ' ' && (y !== sy || x !== sx)) { goal = [y, x]; break; }
                if (c === ' ' || walls.has(c)) continue;
                from.set(ny * 100 + nx, [y, x]);
                queue.push([ny, nx]);
            }
        }
        if (!goal) return;
        let [y, x] = goal;
        for (;;) { const p = from.get(y * 100 + x); if (!p || (p[0] === sy && p[1] === sx)) break; [y, x] = p; }
        const move = dirs.find(([dy, dx]) => sy + dy === y && sx + dx === x);
        if (!move) return;
        await key(move[2], 35);
    }
}

// Viper: follow the food greedily; the head is the one block that is new since the last frame.
async function snake(length) {
    const cells = (g, ch) => { const out = []; g.forEach((row, y) => { for (let x = 0; x < row.length; x++) if (row[x] === ch) out.push([y, x]); }); return out; };
    const delta = { ArrowUp: [-1, 0], ArrowDown: [1, 0], ArrowLeft: [0, -1], ArrowRight: [0, 1] };
    const opposite = { ArrowUp: 'ArrowDown', ArrowDown: 'ArrowUp', ArrowLeft: 'ArrowRight', ArrowRight: 'ArrowLeft' };
    let previous = new Set(cells(await screen(), '█').map(([y, x]) => y * 100 + x));
    let dir = null;
    let head = null;
    for (let i = 0; i < 1500; i++) {
        const g = await screen();
        const body = cells(g, '█');
        const fresh = body.filter(([y, x]) => !previous.has(y * 100 + x));
        previous = new Set(body.map(([y, x]) => y * 100 + x));
        if (fresh.length === 1) {
            const [y, x] = fresh[0];
            if (head) dir = Object.keys(delta).find((d) => delta[d][0] === y - head[0] && delta[d][1] === x - head[1]) ?? dir;
            head = [y, x];
        }
        const food = cells(g, '♦')[0];
        if (body.length >= length || !food) return;
        if (head) {
            const free = (d) => { const c = g[head[0] + delta[d][0]]?.[head[1] + delta[d][1]]; return c === ' ' || c === '♦'; };
            const dist = (d) => Math.abs(head[0] + delta[d][0] - food[0]) + Math.abs(head[1] + delta[d][1] - food[1]);
            const best = Object.keys(delta).filter((d) => d !== opposite[dir] && free(d)).sort((a, b) => dist(a) - dist(b))[0];
            if (best && best !== dir) await page.keyboard.press(best);
        }
        await wait(25);
    }
}

// The page sizes its font to the window: 2100x1150 gives 32px, a 1280x800 terminal.
await page.goto(BASE);
await page.setViewportSize({ width: 2100, height: 1150 });
await page.evaluate('window.dispatchEvent(new Event("resize"))');
await until(/Press any key/, 10000);
await shot('connect');

await key('Enter');
await until(/Hang up/);
await shot('matrix', 1200);

await key('l', 800);
await type('Sysop');
await key('Enter', 400);
await type('demo-sysop');
await shot('login', 300);
await key('Enter');
await until(/Welcome back/);
await shot('logon');

// The logon sequence: new mail, bulletins, oneliners, last callers.
for (let i = 0; i < 12 && !MAIN.test(await text()); i++) {
    await until(/Read (it|them) now\?|Add a oneliner\?|Press any key|Arrows \+ Enter/);
    const now = await text();
    if (/House Rules/.test(now)) await shot('bulletin');
    if (/Add a oneliner\?/.test(now)) await shot('oneliners');
    if (/Last callers/.test(now) && /Press any key/.test(now)) await shot('last-callers');
    if (MAIN.test(now)) break;
    await key(/Read (it|them) now\?|Add a oneliner\?/.test(now) ? 'n' : 'Enter', 900);
}
await until(MAIN);
await shot('main-menu', 1000);

// Messages: the area list, a reply with a quote, the editor.
await key('m', 900);
await key('r');
await until(/Enter read/);
await shot('messages');
await key('ArrowDown');
await key('Enter');
await until(/Subj/);
await shot('message-read');
await key('r', 800);
await key('Enter', 400);
await key('Enter', 900);
await key('Escape', 400);
await key('q', 900);
await key('Enter');
await type('A 14.4k on a line my sister was always on. We had a');
await key('Enter');
await type('schedule taped to the fridge: modem after 9 pm only.');
await shot('editor');
await key('Escape', 400);
await key('a', 400);
await key('y', 900);
await toMain();

// E-mail.
await key('e', 1200);
await shot('mail');
await key('Enter');
await until(/Private mail/);
await shot('mail-read');
await toMain();

// Doors.
await key('d');
await until(/Choose your poison/);
await shot('doors', 1000);
await key('1');
await until(/Enter to descend/);
await key('Enter', 1000);
await explore(320);
await shot('glowcrawl');
await key('q', 400);
await key('y');
await until(/Press any key/);
await key('Enter');
await until(/Choose your poison/);
await key('2');
await until(/Enter to play/);
await key('Enter', 1600);
await snake(24);
await shot('viper', 50);
await key('q', 1500);
if (/Enter to play/.test(await text())) await key('q', 1200);
await until(/Choose your poison/);
await key('3');
await until(/Bet/);
await type('25');
await key('Enter');
await until(/Higher or Lower/);
await key('h');
await until(/Press any key/);
await shot('hilo');
await key('Enter');
await until(/Bet/);
await key('Enter', 1200);
await toMain();

// Who's online (the chatters are in the teleconference), then the teleconference itself.
await key('w');
await until(/Press any key/);
await shot('whos-online');
await key('Enter', 900);
await toMain();
await key('c');
await until(/Teleconference/);
await wait(800);
await type("Evening all. Who's up for a round of Viper?");
await key('Enter');
await shot('teleconference', 1200);
await type('/q');
await key('Enter', 1200);
await toMain();

// Voting booth, user list, system info.
await key('v', 1500);
await shot('voting');
await toMain();
await key('u', 1500);
await shot('user-list');
await toMain();
await key('i');
await until(/Press any key/);
await shot('system-info');
await key('Enter', 900);
await toMain();

// Settings, and the amber theme (themes are listed alphabetically: 1 amber, 2 default).
await key('s', 1500);
await shot('settings');
for (let i = 0; i < 4; i++) await key('ArrowDown');
await key('Enter', 900);
await type('1');
await key('Enter', 1200);
await key('Escape', 1200);
await toMain();
await shot('main-menu-amber', 1000);
await key('s', 1500);
for (let i = 0; i < 4; i++) await key('ArrowDown');
await key('Enter', 900);
await type('2');
await key('Enter', 1200);
await key('Escape', 1200);
await toMain();

// Sysop: the user editor.
await key('!', 1000);
await key('u', 1500);
await shot('sysop-users');
await key('ArrowDown');
await key('Enter', 1200);
await shot('sysop-user');
await toMain();

await key('g', 1200);
await key('y', 2000);
await shot('goodbye');
await page.close();
return 'done';
