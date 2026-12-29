<?php

declare(strict_types=1);

namespace Teams;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Pterodactyl\Models\User;

/** Everybody who is signed in, for their own map; administrators for any, with "of". What each may do is looked at in Change. */
final class ClientController
{
    use Answers;

    public function show(Request $request): JsonResponse
    {
        return $this->say(fn (): array => Page::map($this->owner($request), $request->user()));
    }

    public function mine(Request $request): JsonResponse
    {
        return $this->say(fn (): array => Page::mine($request->user()));
    }

    public function log(Request $request): JsonResponse
    {
        $asked = $request->validate(['before' => ['nullable', 'integer', 'min:1'], 'who' => ['nullable', 'string', 'max:191']]);

        return $this->say(fn (): array => Log::read($this->owner($request)->id, isset($asked['before']) ? (int) $asked['before'] : null, $asked['who'] ?? null));
    }

    public function servers(Request $request): JsonResponse
    {
        $asked = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1', 'max:1000']]);

        return $this->say(fn (): array => Page::pick($this->owner($request), trim((string) ($asked['q'] ?? '')), (int) ($asked['page'] ?? 1)));
    }

    public function folders(Request $request): JsonResponse
    {
        return $this->say(fn (): array => ['folders' => Page::folders($this->owner($request))]);
    }

    public function group(Request $request, ?int $id = null): JsonResponse
    {
        $new = $request->validate(['name' => self::NAME, 'every' => ['sometimes', 'boolean:strict'], 'servers' => ['sometimes', 'array', 'list', 'max:2000'], 'servers.*' => ['required', 'string', 'uuid']]);

        return $this->say(fn (): array => ['id' => $this->change($request)->group($id, trim($new['name']), $new['every'] ?? null, $new['servers'] ?? null)]);
    }

    public function dropGroup(Request $request, int $id): JsonResponse
    {
        return $this->done(fn () => $this->change($request)->dropGroup($id));
    }

    public function team(Request $request, ?int $id = null): JsonResponse
    {
        $new = $request->validate(['name' => self::NAME]);

        return $this->say(fn (): array => ['id' => $this->change($request)->team($id, trim($new['name']))]);
    }

    public function dropTeam(Request $request, int $id): JsonResponse
    {
        return $this->done(fn () => $this->change($request)->dropTeam($id));
    }

    public function alone(Request $request): JsonResponse
    {
        $new = $request->validate(['email' => self::EMAIL, 'until' => $this->until()]);

        return $this->say(fn (): array => ['id' => $this->change($request)->alone($new['email'], $new['until'] ?? null)]);
    }

    public function join(Request $request, int $id): JsonResponse
    {
        $new = $request->validate(['email' => self::EMAIL, 'until' => $this->until(), 'leads' => ['sometimes', 'boolean:strict']]);

        return $this->done(fn () => $this->others($request)->join($id, $new['email'], $new['until'] ?? null, $new['leads'] ?? false));
    }

    public function member(Request $request, int $id, int $person): JsonResponse
    {
        $new = $request->validate(['until' => $this->until(), 'leads' => ['required', 'boolean:strict']]);

        return $this->done(fn () => $this->change($request)->member($id, $person, $new['until'] ?? null, $new['leads']));
    }

    public function leave(Request $request, int $id, int $person): JsonResponse
    {
        return $this->done(fn () => $this->others($request)->leave($id, $person));
    }

    public function line(Request $request, int $team, int $group): JsonResponse
    {
        $new = $request->validate(['rights' => self::RIGHTS, 'rights.*' => ['required', 'string', 'max:120'], 'version' => ['nullable', 'integer', 'min:1']]);

        return $this->done(fn () => $this->change($request)->line($team, $group, $new['rights'], isset($new['version']) ? (int) $new['version'] : null));
    }

    public function cut(Request $request, int $team, int $group): JsonResponse
    {
        return $this->done(fn () => $this->change($request)->cut($team, $group));
    }

    public function key(Request $request): JsonResponse
    {
        $new = $request->validate([
            'name' => self::NAME, 'group' => ['nullable', 'integer', 'required_without:server', 'prohibits:server'], 'server' => ['nullable', 'string', 'uuid'],
            'rights' => self::RIGHTS, 'rights.*' => ['required', 'string', 'max:120'], 'ends_at' => ['required', 'integer', 'max:4102444800'], 'uses' => ['required', 'integer', 'min:1', 'max:1000'],
        ]);

        return $this->say(fn (): array => $this->change($request)->key(trim($new['name']), isset($new['group']) ? (int) $new['group'] : null, $new['server'] ?? null, $new['rights'], (int) $new['ends_at'], (int) $new['uses']));
    }

    public function extend(Request $request, int $id): JsonResponse
    {
        $new = $request->validate(['ends_at' => ['required', 'integer', 'max:4102444800'], 'uses' => ['required', 'integer', 'min:1', 'max:1000']]);

        return $this->done(fn () => $this->change($request)->extend($id, (int) $new['ends_at'], (int) $new['uses']));
    }

    public function again(Request $request, int $id): JsonResponse
    {
        return $this->say(fn (): array => ['key' => $this->change($request)->again($id)]);
    }

    public function endKey(Request $request, int $id): JsonResponse
    {
        return $this->done(fn () => $this->change($request)->endKey($id));
    }

    public function dropGuest(Request $request, int $id, int $person): JsonResponse
    {
        return $this->done(fn () => $this->others($request)->dropGuest($id, $person));
    }

    public function giveAgain(Request $request): JsonResponse
    {
        $new = $request->validate(['server' => ['required', 'integer'], 'user' => ['required', 'integer']]);

        return $this->done(fn () => $this->change($request)->giveAgain((int) $new['server'], (int) $new['user']));
    }

    // Somebody with a key. It comes in the body, never in an address: those stand in the log of every web server.

    public function look(Request $request): JsonResponse
    {
        return $this->say(fn (): array => Guest::look($this->secret($request), $request->user()));
    }

    public function enter(Request $request): JsonResponse
    {
        return $this->say(fn (): array => ['server' => Guest::enter($this->secret($request), $request->user())]);
    }

    public function account(Request $request): JsonResponse
    {
        $new = $request->validate(['email' => self::EMAIL]);

        return $this->done(fn () => Guest::join($this->secret($request), $new['email']));
    }

    private const array NAME = ['required', 'string', 'max:60', 'regex:/\S/u', 'not_regex:/[\p{C}]/u'];

    private const array EMAIL = ['required', 'string', 'email:strict', 'between:1,191'];

    private const array RIGHTS = ['required', 'array', 'list', 'max:500'];

    /** @return list<mixed> */
    private function until(): array
    {
        return ['nullable', 'integer', 'min:'.(time() + 60), 'max:4102444800'];
    }

    private function secret(Request $request): string
    {
        return $request->validate(['key' => ['required', 'string', 'max:100']])['key'];
    }

    private function owner(Request $request): User
    {
        $of = $request->integer('of');
        if ($of === 0 || $of === $request->user()->id) {
            return $request->user();
        }

        return ($request->user()->root_admin ? User::query()->find($of) : null) ?? throw new Refused('gone');
    }

    private function change(Request $request): Change
    {
        return new Change($this->owner($request), $request->user());
    }

    /** For those who lead a team or leave one: the map belongs to somebody else. Change looks whether they are in it. */
    private function others(Request $request): Change
    {
        $of = $request->integer('of');

        return new Change($of === 0 ? $request->user() : (User::query()->find($of) ?? throw new Refused('gone')), $request->user());
    }
}
