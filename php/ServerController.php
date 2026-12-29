<?php

declare(strict_types=1);

namespace Teams;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Pterodactyl\Enum\Permissions;
use Pterodactyl\Models\Server;

/** On the page "Users" of a server: who is there because of a team or a key. */
final class ServerController
{
    public function show(Request $request, Server $server): JsonResponse
    {
        abort_unless($request->user()->can(Permissions::UserRead->value, $server), 403);

        return new JsonResponse(['people' => Page::server($server, $request->user())]);
    }
}
