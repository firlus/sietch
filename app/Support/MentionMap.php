<?php

namespace App\Support;

use App\Models\User;

/**
 * Resolves all mention tokens of the given texts, so the UI can render chips
 * with the current title without extra requests.
 */
final class MentionMap
{
    /**
     * @return array<string, array<string, mixed>> keyed by "type:id"
     */
    public static function for(User $user, ?string ...$texts): array
    {
        $refs = [];
        foreach ($texts as $text) {
            foreach (Mentions::parse($text) as $ref) {
                $refs[$ref['type'].':'.$ref['id']] = $ref;
            }
        }

        if ($refs === []) {
            return [];
        }

        $entities = Entities::findMany($user, array_values($refs), withTrashed: true);
        $map = [];
        foreach ($refs as $key => $ref) {
            $map[$key] = isset($entities[$key])
                ? Entities::present($entities[$key])
                : ['type' => $ref['type'], 'id' => $ref['id'], 'title' => 'Gelöscht', 'subtitle' => null, 'url' => '', 'icon' => 'trash-2', 'closed' => false, 'trashed' => true];
        }

        return $map;
    }
}
