import type { EntityRef } from '@/types';

const KEY = 'sietch.recentEntities';
const LIMIT = 8;

type Recent = Pick<EntityRef, 'type' | 'id' | 'title' | 'subtitle' | 'url' | 'icon' | 'closed' | 'trashed'>;

/** Remember an opened entity for the palette's empty state. */
export function rememberEntity(entity: Recent): void {
    try {
        const list = recentEntities().filter((item) => !(item.type === entity.type && item.id === entity.id));
        window.localStorage.setItem(KEY, JSON.stringify([entity, ...list].slice(0, LIMIT)));
    } catch {
        // Storage may be unavailable (private mode); recents are a convenience.
    }
}

export function recentEntities(): Recent[] {
    try {
        return JSON.parse(window.localStorage.getItem(KEY) ?? '[]') as Recent[];
    } catch {
        return [];
    }
}
