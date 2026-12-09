import { router } from '@inertiajs/react';
import { copyText } from '@/lib/clipboard';
import { openTaskPanel } from '@/lib/tasks';
import { setUi, type LinkSource } from '@/lib/ui-store';
import type { EntityRef, LinkedEntity } from '@/types';
import type { MenuEntry } from '@/ui/menu';

/** Props that show links; reloaded after a link change. */
const LINK_PROPS = ['openTask', 'doc', 'tasks', 'openThread'];

export const TYPE_LABELS: Record<EntityRef['type'], string> = { task: 'Aufgabe', doc: 'Doc', project: 'Projekt', mail: 'Mail' };

/** Open the palette in "Verknüpfen mit …" mode (L). */
export function startLinking(from: LinkSource): void {
    setUi({ palette: { open: true, linkFrom: from } });
}

export function linkEntities(from: { type: string; id: string }, to: { type: string; id: string }): void {
    router.post('/links', { source_type: from.type, source_id: from.id, target_type: to.type, target_id: to.id }, { preserveScroll: true, preserveState: true, only: LINK_PROPS });
}

export function unlink(linkId: string): void {
    router.delete(`/links/${linkId}`, { preserveScroll: true, preserveState: true, only: LINK_PROPS });
}

export function openEntity(entity: EntityRef): void {
    if (entity.trashed) {
        return;
    }
    if (entity.type === 'task') {
        openTaskPanel(entity.id);

        return;
    }
    router.visit(entity.url);
}

/** Context menu of an entry under "Verknüpft" or of a mention chip. */
export function linkedEntityMenu(entity: EntityRef, link?: Pick<LinkedEntity, 'kinds' | 'link_ids'>): MenuEntry[] {
    const entries: MenuEntry[] = [
        { type: 'label', label: `${TYPE_LABELS[entity.type]} · ${entity.title}` },
        { label: 'Öffnen', icon: 'arrow-up-right', shortcut: 'enter', disabled: entity.trashed, onSelect: () => openEntity(entity) },
        { label: 'Link kopieren', icon: 'link', disabled: entity.trashed, onSelect: () => copyText(new URL(entity.url, window.location.origin).toString(), 'Link kopiert') },
    ];
    if (link) {
        entries.push({ type: 'separator' });
        entries.push(
            link.link_ids.length > 0
                ? { label: 'Verknüpfung entfernen', icon: 'x', danger: true, onSelect: () => link.link_ids.forEach(unlink) }
                : { label: 'Durch Erwähnung im Text', icon: 'info', disabled: true },
        );
    }

    return entries;
}
