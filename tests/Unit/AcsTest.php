<?php

declare(strict_types=1);

use Carrier\Auth\User;
use Carrier\Acs\Acs;
use Carrier\Acs\AcsParser;
use Carrier\Acs\AcsSyntaxError;
use Carrier\Session\NodeManager;
use Carrier\Session\Session;
use Carrier\Terminal\Terminal;

function acs_session(int $level = 20, string $flags = '', array $groups = ['users'], string $protocol = 'telnet', bool $secure = false): Session
{
    $user = new User();
    $user->handle = 'Tester';
    $user->securityLevel = $level;
    $user->flags = $flags;
    $user->groups = $groups;
    $user->calls = 5;
    $user->posts = 2;
    $user->createdAt = new DateTimeImmutable('-10 days');
    $connection = fake_connection($protocol, $secure);
    $session = new Session(3, new Terminal($connection), $connection, container()->get(NodeManager::class));
    $session->user = $user;

    return $session;
}

it('parses with ! tighter than AND tighter than OR', function () {
    expect((new AcsParser('SL10 | !SL20 & NC5'))->parse())->toBe(
        ['or', ['code', 'SL', 10, []], ['and', ['not', ['code', 'SL', 20, []]], ['code', 'NC', 5, []]]],
    );
});

it('treats adjacent terms as AND and reads [lists]', function () {
    expect((new AcsParser('GM[users,elite] NC5'))->parse())->toBe(
        ['and', ['code', 'GM', null, ['users', 'elite']], ['code', 'NC', 5, []]],
    );
});

it('rejects broken strings', function (string $acs) {
    (new AcsParser($acs))->parse();
})->with(['SL20 &', '(SL20', 'GM[users', '20'])->throws(AcsSyntaxError::class);

it('evaluates against the caller', function (string $acs, bool $expected) {
    $session = acs_session(level: 50, flags: 'AB', groups: ['users', 'elite']);

    expect(container()->get(Acs::class)->check($acs, $session))->toBe($expected);
})->with([
    ['SL50', true],
    ['SL51', false],
    ['FL[C] | FL[B]', true],
    ['GM[elite] & NC5', true],
    ['GM[sysops]', false],
    ['!SY', true],
    ['(SL100 | GM[elite]) NN3', true],
    ['NN[1,2]', false],
    ['AA7 & NP2', true],
    ['PR[telnet]', true],
    ['SC', false],
    ['', true],
]);

it('denies unknown codes instead of guessing', function () {
    expect(container()->get(Acs::class)->check('ZZ1', acs_session()))->toBeFalse()
        ->and(container()->get(Acs::class)->validate('ZZ1'))->toBe('Unknown ACS code ZZ');
});

it('lets applications add codes', function () {
    $acs = container()->get(Acs::class);
    $acs->extend('XP', static fn (Session $s, ?int $n) => $n === 42);

    expect($acs->check('XP42', acs_session()))->toBeTrue()
        ->and($acs->check('XP41', acs_session()))->toBeFalse();
});

it('knows an SSH caller is on a secure connection', function () {
    expect(acs_session(protocol: 'ssh', secure: true)->can('SC & PR[ssh]'))->toBeTrue();
});
