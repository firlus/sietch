import { router } from '@inertiajs/react';
import type { Project, Tag } from '@/types';
import type { MenuEntry } from '@/ui/menu';
import { LabelDot } from '@/ui/primitives';
import { copyText } from './clipboard';
import { startLinking } from './link-actions';
import { mailUrl, trashThreads, updateThreads, type MailThread } from './mails';
import { lineageOf, projectPickerEntries } from './task-actions';

/**
 * The one action definition per mail conversation (design system: "Aktions-Registry"):
 * context menu, "…" menu, shortcuts and the command palette all use these entries.
 */
export function mailProjectEntries(threads: MailThread[], projects: Project[]): MenuEntry[] {
    const current = threads.length === 1 ? threads[0].project_id : undefined;

    return projectPickerEntries(projects, current, (projectId) => updateThreads(threads, { project_id: projectId }));
}

export function mailTagEntries(threads: MailThread[], tags: Tag[], projects: Project[]): MenuEntry[] {
    const lineages = threads.map((thread) => lineageOf(thread.project_id, projects));
    const usable = tags.filter((tag) => tag.project_id === null || lineages.every((lineage) => lineage.includes(tag.project_id!)));
    const allHave = (tagId: string) => threads.every((thread) => thread.tag_ids.includes(tagId));

    if (usable.length === 0) {
        return [{ label: 'Labels verwalten…', icon: 'tag', onSelect: () => router.visit('/tags') }];
    }

    return [
        ...usable.map((tag) => ({
            label: tag.name,
            lead: <LabelDot color={tag.color} />,
            checked: allHave(tag.id),
            onSelect: () =>
                threads.forEach((thread) =>
                    updateThreads([thread], { tag_ids: allHave(tag.id) ? thread.tag_ids.filter((id) => id !== tag.id) : [...new Set([...thread.tag_ids, tag.id])] }, { silent: true }),
                ),
        })),
        { type: 'separator' as const },
        { label: 'Labels verwalten…', icon: 'tag' as const, onSelect: () => router.visit('/tags') },
    ];
}

export function toggleRead(threads: MailThread[]): void {
    updateThreads(threads, { is_read: threads.some((thread) => thread.unread) });
}

export function toggleArchive(threads: MailThread[]): void {
    updateThreads(threads, { is_archived: !threads.every((thread) => thread.is_archived) });
}

function shortTitle(title: string): string {
    return title.length > 32 ? `${title.slice(0, 31)}…` : title;
}

export type MailMenuContext = {
    projects: Project[];
    tags: Tag[];
    open?: (thread: MailThread) => void;
    reply?: (thread: MailThread, mode: 'reply' | 'reply-all' | 'forward') => void;
    createTask?: (thread: MailThread) => void;
};

export function mailMenu(threads: MailThread[], context: MailMenuContext): MenuEntry[] {
    const single = threads.length === 1 ? threads[0] : null;
    const anyUnread = threads.some((thread) => thread.unread);
    const allArchived = threads.every((thread) => thread.is_archived);
    const incoming = threads.every((thread) => thread.direction === 'in');

    return [
        { type: 'label', label: single ? shortTitle(single.subject) : `${threads.length} Konversationen` },
        ...(single && context.open ? [{ label: 'Öffnen', icon: 'arrow-up-right' as const, shortcut: 'enter', onSelect: () => context.open?.(single) }] : []),
        ...(single && context.reply
            ? [
                  { label: 'Antworten', icon: 'reply' as const, shortcut: 'R', onSelect: () => context.reply?.(single, 'reply') },
                  { label: 'Allen antworten', icon: 'reply-all' as const, shortcut: 'shift+R', onSelect: () => context.reply?.(single, 'reply-all') },
                  { label: 'Weiterleiten', icon: 'forward' as const, shortcut: 'shift+F', onSelect: () => context.reply?.(single, 'forward') },
              ]
            : []),
        { type: 'separator' },
        { label: anyUnread ? 'Als gelesen markieren' : 'Als ungelesen markieren', icon: anyUnread ? 'mail-open' : 'mail', shortcut: 'U', onSelect: () => toggleRead(threads) },
        ...(incoming ? [{ label: allArchived ? 'Zurück in den Eingang' : 'Archivieren', icon: (allArchived ? 'archive-restore' : 'archive') as 'archive', shortcut: allArchived ? 'shift+E' : 'E', onSelect: () => toggleArchive(threads) }] : []),
        { label: 'Projekt', icon: 'folder-kanban', shortcut: 'M', items: mailProjectEntries(threads, context.projects) },
        { label: 'Labels', icon: 'tag', shortcut: 'shift+L', items: mailTagEntries(threads, context.tags, context.projects) },
        ...(single && context.createTask ? [{ label: 'Aufgabe daraus erstellen', icon: 'circle-check' as const, shortcut: 'T', onSelect: () => context.createTask?.(single) }] : []),
        ...(single ? [{ label: 'Verknüpfen mit …', icon: 'link' as const, shortcut: 'L', onSelect: () => startLinking({ type: 'mail', id: single.id, title: single.subject }) }] : []),
        { type: 'separator' },
        ...(single ? [{ label: 'Link kopieren', icon: 'link' as const, shortcut: 'shift+C', onSelect: () => copyText(mailUrl(single.id), 'Link kopiert') }] : []),
        { type: 'separator' },
        { label: 'In den Papierkorb', icon: 'trash-2', shortcut: '#', danger: true, onSelect: () => trashThreads(threads) },
    ];
}
