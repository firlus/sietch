<?php

namespace App\Support;

use App\Models\Doc;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;

/**
 * Mention tokens in markdown: [[task:ULID]], [[doc:ULID]], [[project:ULID]],
 * optionally with an alias ([[doc:ULID|Belege]]). Shorthands ([[TSK-12]],
 * [[doc:Exact title]], [[project:Name]]) are resolved on save. Tokens inside
 * code are ignored.
 */
final class Mentions
{
    public const PATTERN = '/\[\[(?:(task|doc|project):)?([^\]|\n]+?)(?:\|([^\]\n]+))?\]\]/u';

    private const ULID = '/^[0-9a-hjkmnp-tv-z]{26}$/i';

    /**
     * References in stored (ID) form.
     *
     * @return array<int, array{type: string, id: string, alias: string|null}>
     */
    public static function parse(?string $text): array
    {
        $refs = [];
        foreach (self::tokens((string) $text) as $token) {
            if ($token['type'] !== null && preg_match(self::ULID, $token['value'])) {
                $refs[$token['type'].':'.strtolower($token['value'])] = ['type' => $token['type'], 'id' => strtolower($token['value']), 'alias' => $token['alias']];
            }
        }

        return array_values($refs);
    }

    /**
     * Replace shorthands with the ID form. Unresolvable tokens stay as written.
     */
    public static function normalize(User $user, ?string $text): ?string
    {
        if ($text === null || ! str_contains($text, '[[')) {
            return $text;
        }

        $masked = self::mask($text);

        return preg_replace_callback(self::PATTERN, function (array $match) use ($user, $masked) {
            [$whole, $offset] = $match[0];
            if (substr($masked, $offset, strlen($whole)) !== $whole) {
                return $whole;
            }

            $type = $match[1][0] !== '' ? $match[1][0] : null;
            $value = trim($match[2][0]);
            $alias = isset($match[3]) && $match[3][0] !== '' ? $match[3][0] : null;
            $id = self::resolve($user, $type, $value);

            if ($id === null) {
                return $whole;
            }

            return '[['.$id['type'].':'.$id['id'].($alias !== null ? '|'.$alias : '').']]';
        }, $text, flags: PREG_OFFSET_CAPTURE) ?? $text;
    }

    /**
     * @return array{type: string, id: string}|null
     */
    private static function resolve(User $user, ?string $type, string $value): ?array
    {
        if ($type !== null && preg_match(self::ULID, $value)) {
            return null;
        }

        if ($type === null || $type === 'task') {
            if (preg_match('/^(?:'.Task::KEY_PREFIX.'-|#)(\d+)$/i', $value, $matches)) {
                $id = Task::query()->ownedBy($user)->where('number', (int) $matches[1])->value('id');

                return $id ? ['type' => 'task', 'id' => $id] : null;
            }
            if ($type === null) {
                return null;
            }
        }

        $ids = match ($type) {
            'doc' => Doc::query()->ownedBy($user)->whereRaw('lower(title) = ?', [mb_strtolower($value)])->limit(2)->pluck('id'),
            'project' => Project::query()->ownedBy($user)->whereRaw('lower(name) = ?', [mb_strtolower($value)])->limit(2)->pluck('id'),
            'task' => Task::query()->ownedBy($user)->whereRaw('lower(title) = ?', [mb_strtolower($value)])->limit(2)->pluck('id'),
            default => collect(),
        };

        return $ids->count() === 1 ? ['type' => $type, 'id' => $ids->first()] : null;
    }

    /**
     * @return array<int, array{type: string|null, value: string, alias: string|null}>
     */
    private static function tokens(string $text): array
    {
        preg_match_all(self::PATTERN, self::mask($text), $matches, PREG_SET_ORDER);

        return array_map(fn (array $match) => [
            'type' => $match[1] !== '' ? $match[1] : null,
            'value' => trim($match[2]),
            'alias' => isset($match[3]) && $match[3] !== '' ? $match[3] : null,
        ], $matches);
    }

    /**
     * Blank out fenced code blocks and inline code (same length, so offsets stay valid).
     */
    private static function mask(string $text): string
    {
        $blank = fn (array $match) => preg_replace('/[^\n]/u', ' ', $match[0]) ?? '';
        $text = preg_replace_callback('/^(```|~~~)[^\n]*\n.*?(?:^\1[^\n]*$|\z)/msu', $blank, $text) ?? $text;

        return preg_replace_callback('/(`+)(?!`).+?(?<!`)\1(?!`)/su', $blank, $text) ?? $text;
    }
}
