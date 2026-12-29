<?php

declare(strict_types=1);

namespace Teams;

use Pterodactyl\Models\Permission;
use Pterodactyl\Services\Servers\SubuserPermissionCatalog;

/** The rights there are: those of the panel and of the extensions that are switched on. Teams has none of its own. */
final class Rights
{
    /** Seeing the server at all. The panel gives it with every other right. */
    public const string SEE = 'websocket.connect';

    /** Whoever may let others in by hand could stay after the end of a key under another name. */
    public const array NEVER_FOR_GUESTS = ['user.create', 'user.update', 'user.delete'];

    /** An extension that is just being removed. Its rights go with it, and nobody took them away. */
    public static ?string $goes = null;

    /** @return list<string> */
    public static function all(): array
    {
        $all = app(SubuserPermissionCatalog::class)->keys();

        return self::$goes === null ? $all : array_values(array_filter($all, fn (string $one): bool => ! str_starts_with($one, 'ext.'.self::$goes.'.')));
    }

    /**
     * Only what exists, once each, in the order of the panel, and always with "see".
     *
     * @param  array<array-key, mixed>  $rights
     * @return list<string>
     */
    public static function clean(array $rights): array
    {
        return array_values(array_intersect(self::all(), [...array_filter($rights, is_string(...)), self::SEE]));
    }

    /**
     * For the page. The panel's own are named there in seven languages, those of extensions bring their sentences.
     *
     * @return list<array{id: string, name: string|null, rights: array<string, string|null>}>
     */
    public static function groups(): array
    {
        $own = Permission::permissions();
        $groups = [];
        foreach (app(SubuserPermissionCatalog::class)->groups() as $id => $group) {
            $ours = $own->has($id);
            $rights = [];
            foreach ($group['keys'] as $key => $text) {
                $rights["$id.$key"] = $ours ? null : (string) $text;
            }
            $groups[] = ['id' => (string) $id, 'name' => $ours ? null : (string) $group['description'], 'rights' => $rights];
        }

        return $groups;
    }
}
