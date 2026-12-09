import { router } from '@inertiajs/react';
import { useEffect, useRef, useState, type ComponentProps } from 'react';
import { useDragSource } from '@/lib/dnd';
import { copyText } from '@/lib/clipboard';
import { startLinking } from '@/lib/link-actions';
import { mailMenu, mailProjectEntries, mailTagEntries, toggleArchive, toggleRead, type MailMenuContext } from '@/lib/mail-actions';
import { createTaskFromMail, mailUrl, trashThreads, type MailThread } from '@/lib/mails';
import { useShortcuts, type Shortcut } from '@/lib/shortcuts';
import type { Project, Tag } from '@/types';
import { EmptyState } from '@/ui/data';
import { ContextMenu, DropdownMenu, type MenuEntry } from '@/ui/menu';
import { Button, cx, Kbd } from '@/ui/primitives';
import { MailRow } from './mail-row';

/** A mail row that can be dragged onto a project in the sidebar (the selection moves along). */
function DraggableMailRow({ dragThreads, thread, className, ...props }: ComponentProps<typeof MailRow> & { dragThreads: MailThread[] }) {
    const drag = useDragSource(`mail:${thread.id}`, { type: 'mail', threads: dragThreads, label: dragThreads.length > 1 ? `${dragThreads.length} Konversationen` : thread.subject });

    return <MailRow ref={drag.setNodeRef} {...drag.dragProps} {...props} thread={thread} className={cx(className, drag.isDragging && 'is-dragging')} />;
}

type MenuRequest = { items: MenuEntry[]; anchor: DOMRect } | null;

function AnchoredMenu({ request, onClose }: { request: MenuRequest; onClose: () => void }) {
    const [open, setOpen] = useState(false);
    useEffect(() => setOpen(request !== null), [request]);
    if (!request) {
        return null;
    }

    return (
        <DropdownMenu
            open={open}
            width={280}
            onOpenChange={(value) => {
                setOpen(value);
                if (!value) {
                    onClose();
                }
            }}
            items={request.items}
            trigger={<span aria-hidden="true" style={{ position: 'fixed', left: request.anchor.left + 180, top: request.anchor.bottom, width: 1, height: 1 }} />}
        />
    );
}

export type MailListProps = {
    threads: MailThread[];
    hasMore: boolean;
    projects: Project[];
    tags: Tag[];
    openId: string | null;
    onOpen: (thread: MailThread) => void;
    onClose: () => void;
    hideProjectId?: string | null;
    empty: { title: string; description: string };
    context?: Omit<MailMenuContext, 'projects' | 'tags' | 'open'>;
    onLoadMore?: () => void;
};

/**
 * The conversation list with the list keyboard model (design system: "Tastatur › Listen" and "Mail").
 * Actions apply to the selection, or to the row with the cursor.
 */
export function MailList({ threads, hasMore, projects, tags, openId, onOpen, onClose, hideProjectId, empty, context, onLoadMore }: MailListProps) {
    const [cursorId, setCursorId] = useState<string | null>(null);
    const [selection, setSelection] = useState<Set<string>>(new Set());
    const [menu, setMenu] = useState<MenuRequest>(null);
    const listRef = useRef<HTMLDivElement>(null);

    const openThread = threads.find((thread) => thread.ids.includes(openId ?? ''));
    const index = threads.findIndex((thread) => thread.id === cursorId);
    const cursor = index >= 0 ? threads[index] : undefined;

    useEffect(() => {
        if (openThread) {
            setCursorId(openThread.id);
        } else if (!cursorId || !threads.some((thread) => thread.id === cursorId)) {
            setCursorId(threads[Math.min(Math.max(index, 0), threads.length - 1)]?.id ?? null);
        }
    }, [openThread?.id, threads.length]);

    useEffect(() => {
        const ids = new Set(threads.map((thread) => thread.id));
        if ([...selection].some((id) => !ids.has(id))) {
            setSelection(new Set([...selection].filter((id) => ids.has(id))));
        }
    }, [threads]);

    const targets = (): MailThread[] => (selection.size ? threads.filter((thread) => selection.has(thread.id)) : cursor ? [cursor] : []);
    const menuContext: MailMenuContext = { projects, tags, open: onOpen, ...context };

    /** Run an action that removes rows: the cursor (and an open pane) moves on to the next conversation. */
    const removing = (action: (threads: MailThread[]) => void) => () => {
        const affected = targets();
        if (!affected.length) {
            return;
        }
        const after = threads.slice(index + 1).find((thread) => !affected.includes(thread)) ?? threads.slice(0, Math.max(index, 0)).reverse().find((thread) => !affected.includes(thread));
        action(affected);
        setSelection(new Set());
        setCursorId(after?.id ?? null);
        if (openId && affected.some((thread) => thread.ids.includes(openId))) {
            after ? onOpen(after) : onClose();
        }
    };

    const move = (delta: number, extend = false) => {
        if (threads.length === 0) {
            return;
        }
        const next = threads[Math.max(0, Math.min(threads.length - 1, (index < 0 ? -1 : index) + delta))];
        if (extend && cursor) {
            setSelection(new Set([...selection, cursor.id, next.id]));
        }
        setCursorId(next.id);
        if (openId) {
            onOpen(next);
        }
        document.querySelector(`[data-mail-id="${next.id}"]`)?.scrollIntoView({ block: 'nearest' });
    };

    const openMenu = (items: (threads: MailThread[]) => MenuEntry[]) => () => {
        const affected = targets();
        if (!affected.length) {
            return;
        }
        const row = document.querySelector(`[data-mail-id="${affected[0].id}"]`);
        setMenu({ items: items(affected), anchor: (row ?? listRef.current!).getBoundingClientRect() });
    };

    const group = 'Liste';
    const shortcuts: Shortcut[] = [
        { id: 'mail-down', keys: ['j', 'down'], label: 'Nächste Konversation', group, run: () => move(1) },
        { id: 'mail-up', keys: ['k', 'up'], label: 'Vorige Konversation', group, run: () => move(-1) },
        { id: 'mail-extend-down', keys: ['shift+j', 'shift+down'], label: 'Auswahl nach unten erweitern', group, run: () => move(1, true) },
        { id: 'mail-extend-up', keys: ['shift+k', 'shift+up'], label: 'Auswahl nach oben erweitern', group, run: () => move(-1, true) },
        { id: 'mail-home', keys: 'home', label: 'Zum Anfang', group, run: () => move(-threads.length) },
        { id: 'mail-end', keys: 'end', label: 'Zum Ende', group, run: () => move(threads.length) },
        {
            id: 'mail-select',
            keys: 'x',
            label: 'Aus- oder abwählen',
            group,
            run: () => {
                if (!cursor) {
                    return;
                }
                const next = new Set(selection);
                next.has(cursor.id) ? next.delete(cursor.id) : next.add(cursor.id);
                setSelection(next);
            },
        },
        { id: 'mail-select-all', keys: 'mod+a', label: 'Alle auswählen', group, run: () => setSelection(new Set(threads.map((thread) => thread.id))) },
        { id: 'mail-open', keys: ['enter', 'o'], label: 'Öffnen', group, run: () => cursor && onOpen(cursor) },
        {
            id: 'mail-escape',
            keys: 'esc',
            label: 'Auswahl aufheben, schließen',
            group,
            run: () => (selection.size ? setSelection(new Set()) : openId ? onClose() : undefined),
        },
        { id: 'mail-read', keys: 'u', label: 'Gelesen / ungelesen', group: 'Mail', run: () => toggleRead(targets()) },
        { id: 'mail-archive', keys: 'e', label: 'Archivieren', group: 'Mail', run: removing((affected) => toggleArchive(affected.map((thread) => ({ ...thread, is_archived: false })))) },
        { id: 'mail-unarchive', keys: 'shift+e', label: 'Zurück in den Eingang', group: 'Mail', run: removing((affected) => toggleArchive(affected.map((thread) => ({ ...thread, is_archived: true })))) },
        { id: 'mail-trash', keys: ['#', 'backspace', 'delete'], label: 'In den Papierkorb', group: 'Mail', run: removing(trashThreads) },
        { id: 'mail-project', keys: 'm', label: 'In Projekt verschieben', group: 'Mail', run: openMenu((affected) => mailProjectEntries(affected, projects)) },
        { id: 'mail-tags', keys: 'shift+l', label: 'Labels', group: 'Mail', run: openMenu((affected) => mailTagEntries(affected, tags, projects)) },
        {
            id: 'mail-link',
            keys: 'l',
            label: 'Verknüpfen mit …',
            group: 'Mail',
            run: () => cursor && startLinking({ type: 'mail', id: cursor.id, title: cursor.subject }),
        },
        { id: 'mail-copy-link', keys: 'shift+c', label: 'Link kopieren', group: 'Mail', run: () => cursor && copyText(mailUrl(cursor.id), 'Link kopiert') },
        { id: 'mail-menu', keys: '.', label: 'Kontextmenü', group, run: openMenu((affected) => mailMenu(affected, menuContext)) },
        ...(context?.reply
            ? [
                  { id: 'mail-reply', keys: 'r', label: 'Antworten', group: 'Mail', run: () => cursor && context.reply?.(cursor, 'reply') },
                  { id: 'mail-reply-all', keys: 'shift+r', label: 'Allen antworten', group: 'Mail', run: () => cursor && context.reply?.(cursor, 'reply-all') },
                  { id: 'mail-forward', keys: 'shift+f', label: 'Weiterleiten', group: 'Mail', run: () => cursor && context.reply?.(cursor, 'forward') },
              ]
            : []),
        ...(context?.createTask
            ? [
                  { id: 'mail-task', keys: 't', label: 'Aufgabe daraus erstellen', group: 'Mail', run: () => cursor && context.createTask?.(cursor) },
                  { id: 'mail-task-quick', keys: 'shift+t', label: 'Aufgabe sofort erstellen', group: 'Mail', run: () => cursor && createTaskFromMail(cursor.id) },
              ]
            : []),
    ];
    useShortcuts(shortcuts, !menu);

    const toggleSelect = (thread: MailThread) => {
        const next = new Set(selection);
        next.has(thread.id) ? next.delete(thread.id) : next.add(thread.id);
        setSelection(next);
    };
    const selected = threads.filter((thread) => selection.has(thread.id));
    const menuFor = (thread: MailThread) => () => mailMenu(selection.has(thread.id) ? selected : [thread], menuContext);

    return (
        <div className="sx-list" ref={listRef} role="listbox" aria-multiselectable="true" aria-label="Mails" tabIndex={-1}>
            {threads.length === 0 && <EmptyState icon="mail" title={empty.title} description={empty.description} />}
            {threads.map((thread) => (
                <ContextMenu key={thread.id} items={menuFor(thread)} width={260}>
                    <DraggableMailRow
                        dragThreads={selection.has(thread.id) ? selected : [thread]}
                        thread={thread}
                        projects={projects}
                        tags={tags}
                        hideProjectId={hideProjectId}
                        focused={thread.id === cursorId}
                        selected={selection.has(thread.id)}
                        className={openThread?.id === thread.id ? 'is-open' : undefined}
                        onCheck={() => toggleSelect(thread)}
                        onClick={(event) => {
                            if (event.metaKey || event.ctrlKey) {
                                toggleSelect(thread);
                            } else {
                                setCursorId(thread.id);
                                onOpen(thread);
                            }
                        }}
                        onContextMenu={() => !selection.has(thread.id) && setCursorId(thread.id)}
                    />
                </ContextMenu>
            ))}
            {hasMore && (
                <div className="sx-mail-more">
                    <Button size="sm" variant="ghost" onClick={onLoadMore ?? (() => router.reload())}>
                        Ältere laden
                    </Button>
                </div>
            )}
            {selected.length > 0 && (
                <div className="sx-bulkbar" role="toolbar" aria-label="Auswahl">
                    <span>
                        <b>{selected.length}</b> ausgewählt
                    </span>
                    <Button size="sm" variant="ghost" shortcut="E" onClick={removing((affected) => toggleArchive(affected.map((thread) => ({ ...thread, is_archived: false }))))}>
                        Archivieren
                    </Button>
                    <Button size="sm" variant="ghost" shortcut="U" onClick={() => toggleRead(selected)}>
                        Gelesen
                    </Button>
                    <Button size="sm" variant="ghost" shortcut="M" onClick={openMenu((affected) => mailProjectEntries(affected, projects))}>
                        Projekt
                    </Button>
                    <Button size="sm" variant="ghost" shortcut="esc" onClick={() => setSelection(new Set())}>
                        Abwählen
                    </Button>
                </div>
            )}
            {threads.length > 0 && selected.length === 0 && !openId && (
                <div className="sx-list-hint" aria-hidden="true">
                    <span>
                        <Kbd keys="j" size="sm" />
                        <Kbd keys="k" size="sm" /> bewegen
                    </span>
                    <span>
                        <Kbd keys="e" size="sm" /> archivieren
                    </span>
                    <span>
                        <Kbd keys="u" size="sm" /> gelesen
                    </span>
                    <span>
                        <Kbd keys="m" size="sm" /> Projekt
                    </span>
                    <span>
                        <Kbd keys="mod+z" size="sm" /> rückgängig
                    </span>
                </div>
            )}
            <AnchoredMenu request={menu} onClose={() => setMenu(null)} />
        </div>
    );
}
