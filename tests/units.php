<?php

// The arithmetic of an entry, the words, the shape of a key.
declare(strict_types=1);

use Teams\Hand;
use Teams\Keys;
use Teams\Options;
use Teams\Refused;
use Teams\Rights;
use Teams\Words;

require __DIR__.'/tools.php';
$see = 'websocket.connect';
$exist = [$see, 'a', 'b', 'c', 'd'];
$held = fn (array $more = []): array => $more + ['stood' => false, 'hand' => [], 'given' => [], 'off' => [], 'out' => false, 'wrote' => null];
$all = fn (Hand $one): array => [$one->stood, $one->hand, $one->off, $one->out];

$is('nothing there yet', [false, [], [], false], $all(Hand::read(null, null, $exist)));
$is('an entry by hand', [true, ['a'], [], false], $all(Hand::read(['a'], null, $exist)));
$is('as we left it', [false, [], [], false], $all(Hand::read(['a', $see], $held(['given' => ['a'], 'wrote' => ['a', $see]]), $exist)));
$is('something added by hand', [false, ['b'], [], false], $all(Hand::read(['a', 'b', $see], $held(['given' => ['a'], 'wrote' => ['a', $see]]), $exist)));
$is('something of ours taken away by hand', [false, [], ['a'], false], $all(Hand::read([$see], $held(['given' => ['a'], 'wrote' => ['a', $see]]), $exist)));
$is('a right that went with its extension is not taken away', [false, [], [], false], $all(Hand::read([$see], $held(['given' => ['gone'], 'wrote' => ['gone', $see]]), $exist)));
$is('taken away and given by hand again', [false, ['a'], [], false], $all(Hand::read(['a', $see], $held(['given' => [], 'off' => ['a'], 'wrote' => [$see]]), $exist)));
$is('the whole entry taken away by hand', [false, [], [], true], $all(Hand::read(null, $held(['given' => ['a'], 'wrote' => ['a']]), $exist)));
$is('still away', [false, [], [], true], $all(Hand::read(null, $held(['out' => true]), $exist)));
$is('let in by hand after that', [true, ['b'], [], false], $all(Hand::read(['b'], $held(['out' => true, 'off' => ['a']]), $exist)));
$is('a hand-given right taken away by hand', [true, [], ['a'], false], $all(Hand::read([$see], $held(['stood' => true, 'hand' => ['a'], 'given' => ['a'], 'wrote' => ['a', $see]]), $exist)));

$is('nothing wanted, nothing by hand', null, (new Hand(false, [], [], false))->with([]));
$is('nothing wanted, only seeing by hand', null, (new Hand(false, [$see], [], false))->with([]));
$is('nothing wanted, something added', ['a', $see], (new Hand(false, ['a'], [], false))->with([]));
$is('back to the hand', ['a'], (new Hand(true, ['a'], [], false))->with([]));
$is('back to an entry without rights', [], (new Hand(true, [], [], false))->with([]));
$is('both together', ['a', 'b', $see], (new Hand(true, ['a'], [], false))->with(['b', 'a']));

// Anything somebody does by hand, in any order, and then the team goes: exactly what the hand left is there.
mt_srand(7);
$bad = 0;
for ($round = 0; $round < 4000; $round++) {
    $some = fn (): array => array_values(array_filter(['a', 'b', 'c', 'd'], fn (): bool => mt_rand(0, 1) === 1));
    $now = mt_rand(0, 2) ? null : Hand::list([...$some(), $see]);
    $by = $now ?? [];
    $row = null;
    $give = [];
    foreach (range(1, mt_rand(1, 6)) as $_) {
        if (mt_rand(0, 1)) {
            $give = $some();
        } elseif ($now !== null) {
            $next = Hand::list([...$some(), $see]);
            $by = Hand::list([...array_diff($by, array_diff($now, $next)), ...array_diff($next, $now)]);
            $now = $next;
        }
        $hand = Hand::read($now, $row, $exist);
        $gives = $give === [] ? [] : Hand::list([...array_diff($give, $hand->off), $see]);
        $now = $hand->with($gives);
        $row = ['stood' => $hand->stood, 'hand' => $hand->hand, 'given' => $gives, 'off' => $hand->off, 'out' => $hand->out, 'wrote' => $now];
        array_diff($give, $hand->off, $now ?? []) === [] || $bad++;
    }
    $hand = Hand::read($now, $row, $exist);
    array_diff(array_diff($hand->with([]) ?? [], [$see]), $by) === [] && array_diff(array_diff($by, [$see]), $hand->with([]) ?? []) === [] || $bad++;
}
$is('four thousand rounds of everything', 0, $bad);

$key = Keys::make();
$is('a key', [43, 1, 64, false], [strlen($key), preg_match('/^[\w-]+$/', $key), strlen(Keys::hash($key)), $key === Keys::make()]);
$is('what is no key finds nothing', [null, null, null], [Keys::find(''), Keys::find(str_repeat('a', 43)), Keys::find("' or 1=1 --")]);
$is('only rights that exist', ['websocket.connect', 'control.console'], Rights::clean(['control.console', 'control.console', 'nothing', '*', 7]));
$is('as it is without anybody choosing', ['all', true, 30, 25, false, 'take'], array_map(Options::get(...), ['who', 'keys', 'key_days', 'key_uses', 'accounts', 'removed']));

// Every word that can be said is there in every language.
$said = 0;
foreach (glob(dirname(__DIR__).'/php/*.php') as $file) {
    preg_match_all("/new Refused\('(\w+)'/", file_get_contents($file), $words);
    foreach (array_unique($words[1]) as $one) {
        foreach (Words::LANGUAGES as $language) {
            $text = Words::say("no.$one", [], $language);
            $text === '' || str_contains($text, "no.$one") ? $is("no.$one in $language", 'a sentence', $text) : $said++;
        }
    }
}
foreach (['yours', 'out', 'full', 'empty', 'has'] as $one) {
    foreach (Words::LANGUAGES as $language) {
        str_contains(Words::say("no.key_$one", [], $language), "key_$one") ? $is("key_$one in $language", 'a sentence', '') : $said++;
    }
}
$is('refusals have words', true, $said > 150);
$ui = require dirname(__DIR__).'/resources/lang/en/ui.php';
foreach (Rights::groups() as $group) {
    foreach (array_keys($group['rights']) as $right) {
        $is("$right has a name", true, is_string(Illuminate\Support\Arr::get($ui['right'], $right)));
    }
    $is("$group[id] has a name", true, isset($ui['kind'][$group['id']]));
}
preg_match_all("/(?:->log\(|Log::add\([^,]+(?:->[^,]+)?, [^,]+, )(?:\\\$\w+ \? )?'(\w+)'(?: : '(\w+)')?/", implode(array_map(file_get_contents(...), glob(dirname(__DIR__).'/php/*.php'))), $kinds);
$kinds = array_unique(array_filter([...$kinds[1], ...$kinds[2]]));
$is('everything in the record has words', [true, []], [count($kinds) > 15, array_values(array_diff($kinds, array_keys($ui['record'])))]);
$end();
