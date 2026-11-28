<?php

/**
 * Fills a freshly migrated and seeded database with callers, posts, mail and scores so the
 * screenshots show a board in use. Run through tools/screenshots/capture.sh, which points
 * DB_DATABASE at a scratch file first; never run it against a real board.
 */

declare(strict_types=1);

use App\Models\Caller;
use App\Models\DoorScore;
use App\Models\Mail;
use App\Models\Message;
use App\Models\MessageArea;
use App\Models\Oneliner;
use App\Models\PollOption;
use App\Models\PollVote;
use Carrier\Auth\User;
use Tempest\Core\Tempest;

$root = dirname(__DIR__, 2);
require $root . '/vendor/autoload.php';

if (! str_contains((string) getenv('DB_DATABASE'), 'screenshots')) {
    fwrite(STDERR, "Refusing to run: DB_DATABASE must point at the screenshots database.\n");
    exit(1);
}

Tempest::boot($root, internalStorage: $root . '/.carrier');

$at = static fn (string $ago) => new DateTimeImmutable("-{$ago}");

$users = [];
foreach ([
    ['Sysop', 255, ['users', 'sysops'], 'Bergen, NO', 412],
    ['Phosphor', 50, ['users'], 'Leeds, UK', 188],
    ['Ghost', 30, ['users'], 'Portland, OR', 97],
    ['NoCarrier', 30, ['users'], 'Turku, FI', 64],
    ['Zer0Page', 20, ['users'], 'Lyon, FR', 23],
    ['Amberline', 20, ['users'], 'Oslo, NO', 11],
    ['Vector', 20, ['users'], 'Austin, TX', 5],
] as [$handle, $level, $groups, $location, $calls]) {
    $user = User::register($handle, 'demo-' . strtolower($handle), $level, $groups, location: $location);
    $user->calls = $calls;
    $user->posts = intdiv($calls, 4);
    $user->createdAt = $at(($calls + 30) . ' days');
    $user->lastLoginAt = $at(rand(1, 72) . ' hours');
    $user->save();
    $users[$handle] = $user;
}

$area = static fn (string $key) => MessageArea::select()->where('key = ?', $key)->first();
$post = static function (string $areaKey, string $from, string $to, string $subject, string $body, string $ago, ?Message $replyTo = null) use ($area, $users, $at): Message {
    return Message::create(
        areaId: $area($areaKey)->id->value,
        replyToId: $replyTo?->id->value,
        userId: $users[$from]?->key(),
        fromName: $from,
        toName: $to,
        subject: $subject,
        body: $body,
        createdAt: $at($ago),
    );
};

// The stock welcome thread is created "now"; move it back so the newer demo posts follow it.
foreach (Message::select()->orderBy('id')->limit(2)->all() as $i => $stock) {
    $stock->createdAt = $at((6 - $i) . ' days');
    $stock->save();
}

$lobby = [
    ['Phosphor', 'All', 'Back after twenty years', "Last time I dialled a board it was on a US Robotics Sportster and the\nphone bill nearly got me grounded. Good to see the ANSI is still alive.", '3 days'],
    ['Ghost', 'Phosphor', 'Re: Back after twenty years', "> phone bill nearly got me grounded\n\nSame. Local boards only, or else. Welcome back.", '3 days'],
    ['NoCarrier', 'All', 'Which terminal are you all using?', "SyncTERM here, with the 80x25 VGA font. Tried it over SSH from Ghostty\ntoo and the colours come through exactly.", '2 days'],
    ['Zer0Page', 'NoCarrier', 'Re: Which terminal are you all using?', "NetRunner on the laptop, the web terminal on my phone. Teleconference\nworks fine from both at once.", '1 day'],
    ['Amberline', 'All', 'Amber theme', "Switched to the amber theme in settings. Feels like my old Hercules\nmonitor. Now I need a monochrome bulletin to go with it.", '9 hours'],
    ['Vector', 'All', 'New caller', "Found this place through a link on a retro forum. What should I try first?", '2 hours'],
];
$previous = null;
foreach ($lobby as [$from, $to, $subject, $body, $ago]) {
    $previous = $post('lobby', $from, $to, $subject, $body, $ago, str_starts_with($subject, 'Re:') ? $previous : null);
}

$post('retro', 'Ghost', 'All', 'Amiga 1200 recap', "Recapped the board this weekend. It boots, the floppy clicks, all is well.", '4 days');
$post('retro', 'Phosphor', 'Ghost', 'Re: Amiga 1200 recap', "Nice. Did you swap the PSU too? The originals are tired by now.", '4 days');
$post('bbsdev', 'NoCarrier', 'All', 'Writing a door in PHP', "The #[Door] attribute plus a Module class is all it takes. Mine is a\ndice game, about 120 lines.", '1 day');
$post('ansi', 'Amberline', 'All', 'New matrix screen', "Drew a new login screen in Moebius. Dropping it in as matrix3.ans so it\nshows up in the rotation.", '6 hours');

$sysop = $users['Sysop'];
foreach ([
    ['Phosphor', 'Thanks for the account', "Thanks for setting me up so quickly. Is there a way to get the message\nareas as a QWK packet?", '20 hours'],
    ['Ghost', 'Door idea', "How about a BBS version of a trade game? Happy to help test.", '5 hours'],
    ['Vector', 'Hello', "Just wanted to say hi. Nice board.", '1 hour'],
] as [$from, $subject, $body, $ago]) {
    Mail::create(fromUserId: $users[$from]->key(), toUserId: $sysop->key(), fromName: $from, subject: $subject, body: $body, createdAt: $at($ago));
}

foreach ([
    ['Phosphor', 'the green glow never really left', '2 days'],
    ['Ghost', '2400 baud forever', '1 day'],
    ['Zer0Page', 'just beat the viper high score. come at me', '10 hours'],
    ['Amberline', 'amber theme or nothing', '8 hours'],
    ['Vector', 'hello from a first-time caller', '2 hours'],
] as [$handle, $text, $ago]) {
    Oneliner::create(userId: $users[$handle]->key(), handle: $handle, text: $text, createdAt: $at($ago));
}

foreach ([
    ['Vector', 3, 'web', 'xterm.js', 'R O', '2 hours'],
    ['Amberline', 1, 'ssh', 'xterm-ghostty', 'S M', '8 hours'],
    ['Zer0Page', 2, 'telnet', 'syncterm', 'D C', '10 hours'],
    ['NoCarrier', 1, 'telnet', 'syncterm', 'P M', '1 day'],
    ['Ghost', 4, 'rlogin', 'netrunner', 'R E', '1 day'],
    ['Phosphor', 2, 'ssh', 'xterm-256color', 'R P', '2 days'],
] as [$handle, $node, $protocol, $terminal, $actions, $ago]) {
    Caller::create(userId: $users[$handle]->key(), node: $node, protocol: $protocol, address: '192.0.2.' . $node, terminal: $terminal, actions: $actions, loggedInAt: $at($ago), loggedOutAt: $at($ago)->modify('+25 minutes'));
}

foreach ([['viper', 'Zer0Page', 412], ['viper', 'Ghost', 365], ['viper', 'Phosphor', 290], ['viper', 'Vector', 118], ['glowcrawl', 'NoCarrier', 2840], ['glowcrawl', 'Phosphor', 1975], ['glowcrawl', 'Amberline', 760], ['hilo', 'Ghost', 940], ['hilo', 'Zer0Page', 610]] as [$door, $handle, $score]) {
    DoorScore::create(door: $door, userId: $users[$handle]->key(), handle: $handle, score: $score, createdAt: $at(rand(1, 96) . ' hours'));
}

$options = PollOption::select()->all();
foreach (['Phosphor' => 3, 'Ghost' => 0, 'NoCarrier' => 0, 'Zer0Page' => 1, 'Amberline' => 3, 'Vector' => 4] as $handle => $choice) {
    PollVote::create(pollId: $options[$choice]->pollId, pollOptionId: $options[$choice]->id->value, userId: $users[$handle]->key(), createdAt: $at('1 day'));
}

echo "Demo board ready.\n";
