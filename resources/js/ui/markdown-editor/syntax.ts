import type { EntityType } from '@/types';

/** Stored mention token: [[task:ULID]], [[doc:ULID|Alias]] … (see App\Support\Mentions). */
export const MENTION_SOURCE = String.raw`\[\[(task|doc|project|mail):([0-9a-hjkmnp-tv-z]{26})(?:\|([^\]\n]+))?\]\]`;

export type MentionToken = { from: number; to: number; type: EntityType; id: string; alias: string | null };

/** All stored mention tokens in a text, with offsets. */
export function findMentions(text: string, offset = 0): MentionToken[] {
    const pattern = new RegExp(MENTION_SOURCE, 'gi');
    const tokens: MentionToken[] = [];
    for (const match of text.matchAll(pattern)) {
        tokens.push({
            from: offset + (match.index ?? 0),
            to: offset + (match.index ?? 0) + match[0].length,
            type: match[1].toLowerCase() as EntityType,
            id: match[2].toLowerCase(),
            alias: match[3] ?? null,
        });
    }

    return tokens;
}

export function mentionToken(type: EntityType, id: string, alias?: string | null): string {
    return `[[${type}:${id}${alias ? `|${alias}` : ''}]]`;
}

/** "[ ]" ↔ "[x]" for a GFM task marker. */
export function toggledTaskMarker(marker: string): string {
    return /\[[xX]\]/.test(marker) ? '[ ]' : '[x]';
}

/** Wrap a selection in a marker, or remove the marker when it is already wrapped. */
export function wrapText(text: string, marker: string): string {
    if (text.length >= marker.length * 2 && text.startsWith(marker) && text.endsWith(marker)) {
        return text.slice(marker.length, text.length - marker.length);
    }

    return `${marker}${text}${marker}`;
}

export type MentionQuery = { from: number; text: string; types: EntityType[] };

const TYPE_PREFIXES: Record<string, EntityType> = { t: 'task', d: 'doc', j: 'project' };

/**
 * The mention query being typed before the cursor: "[[steuer" or "@steu".
 * An "@" inside a word (a@b.de) does not count. `t:`, `d:`, `j:` narrow the type.
 */
export function mentionQueryBefore(textBefore: string, lineStart: number): MentionQuery | null {
    const bracket = /\[\[([^\]\n[]*)$/.exec(textBefore);
    const at = bracket ? null : /(^|\s)@([^\s@]*)$/.exec(textBefore);
    if (!bracket && !at) {
        return null;
    }

    let text = bracket ? bracket[1] : at![2];
    const from = lineStart + (bracket ? bracket.index : at!.index + at![1].length);
    let types: EntityType[] = [];
    const prefix = /^([tdj]):/i.exec(text);
    if (prefix) {
        types = [TYPE_PREFIXES[prefix[1].toLowerCase()]];
        text = text.slice(2);
    }

    return { from, text: text.trim(), types };
}
