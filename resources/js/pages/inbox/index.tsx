import { router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { MailReader } from '@/components/mail/mail-reader';
import { MailRow } from '@/components/mail/mail-row';
import { mailMenu, mailProjectEntries, toggleRead } from '@/lib/mail-actions';
import { openTaskFromMail, replyTo, setMailViewFilter, setOpenMail, trashThreads, updateThreads, type MailThread, type OpenMail } from '@/lib/mails';
import { TaskDetail } from '@/components/tasks/task-detail';
import { DueLabel, TaskMeta } from '@/components/tasks/task-row';
import AppLayout from '@/layouts/app-layout';
import { useDragSource, type DragData } from '@/lib/dnd';
import { docMenu, docUrl, folderMenu, moveDoc, moveFolder, trashDoc, trashFolder } from '@/lib/docs';
import { useShortcuts } from '@/lib/shortcuts';
import { projectEntries, projectPickerEntries, taskMenu } from '@/lib/task-actions';
import { completeTasks, deleteTasks, type OpenTask } from '@/lib/tasks';
import { setUi } from '@/lib/ui-store';
import { useCreateHere } from '@/lib/use-create-here';
import type { Doc, DocFolder, Project, Tag, Task } from '@/types';
import { EmptyState, ListGroupHeader, ListRow } from '@/ui/data';
import { ContextMenu, DropdownMenu, type MenuEntry } from '@/ui/menu';
import { ViewHeader } from '@/ui/navigation';
import { cx, Icon, PriorityIcon, StatusIcon } from '@/ui/primitives';
import { setOpenTask } from '../tasks/index';

type TaskSection = { type: 'task'; label: string; items: Task[] };
type DocSection = { type: 'doc'; label: string; folders: Array<DocFolder & { doc_count: number }>; items: Doc[] };
type MailSection = { type: 'mail'; label: string; items: MailThread[] };
type Section = TaskSection | DocSection | MailSection;

type Row = { kind: 'mail'; id: string; thread: MailThread } | { kind: 'task'; id: string; task: Task } | { kind: 'doc'; id: string; doc: Doc } | { kind: 'folder'; id: string; folder: DocFolder & { doc_count: number } };

type MenuRequest = { items: MenuEntry[]; anchor: DOMRect } | null;

/** Rows of a section in display order; a new entity type adds one case. */
function sectionRows(section: Section): Row[] {
    switch (section.type) {
        case 'task':
            return section.items.map((task) => ({ kind: 'task', id: task.id, task }));
        case 'mail':
            return section.items.map((thread) => ({ kind: 'mail', id: thread.id, thread }));
        case 'doc':
            return [...section.folders.map((folder) => ({ kind: 'folder' as const, id: folder.id, folder })), ...section.items.map((doc) => ({ kind: 'doc' as const, id: doc.id, doc }))];
    }
}

function rowMenu(row: Row, projects: Project[], tags: Tag[]): MenuEntry[] {
    switch (row.kind) {
        case 'task':
            return taskMenu([row.task], { projects, tags, open: (task) => setOpenTask(task.id) });
        case 'mail':
            return mailMenu([row.thread], { projects, tags, open: (thread) => setOpenMail(thread.id), createTask: openTaskFromMail });
        case 'doc':
            return docMenu(row.doc, { projects, tags });
        case 'folder':
            return folderMenu(row.folder, { projects });
    }
}

/** "In Projekt verschieben" (M) for every type, built from the shared actions. */
function moveEntries(row: Row, projects: Project[]): MenuEntry[] {
    switch (row.kind) {
        case 'task':
            return projectEntries([row.task], projects);
        case 'mail':
            return mailProjectEntries([row.thread], projects);
        case 'doc':
            return projectPickerEntries(projects, row.doc.project_id, (projectId) => moveDoc(row.doc, { project_id: projectId, folder_id: null }));
        case 'folder':
            return projectPickerEntries(projects, row.folder.project_id, (projectId) => moveFolder(row.folder, { project_id: projectId, parent_id: null }));
    }
}

function openRow(row: Row): void {
    if (row.kind === 'task') {
        setOpenTask(row.id);
    } else if (row.kind === 'mail') {
        setOpenMail(row.id);
    } else if (row.kind === 'doc') {
        router.visit(docUrl(row.doc));
    } else {
        router.visit('/docs/inbox');
    }
}

function dragData(row: Row): DragData {
    switch (row.kind) {
        case 'task':
            return { type: 'task', tasks: [row.task], label: row.task.title };
        case 'mail':
            return { type: 'mail', threads: [row.thread], label: row.thread.subject };
        case 'doc':
            return { type: 'doc', doc: row.doc, label: row.doc.title };
        case 'folder':
            return { type: 'doc_folder', folder: row.folder, label: row.folder.name };
    }
}

function InboxRow({ row, focused, open, onFocus }: { row: Row; focused: boolean; open: boolean; onFocus: () => void }) {
    const { projects = [], tags = [] } = usePage().props;
    const drag = useDragSource(`inbox:${row.id}`, dragData(row));

    const content =
        row.kind === 'mail' ? (
            <MailRow thread={row.thread} projects={projects} tags={tags} focused={focused} className={cx('is-dense', open && 'is-open')} />
        ) : row.kind === 'task' ? (
            <ListRow
                dense
                done={row.task.status === 'done'}
                focused={focused}
                className={open ? 'is-open' : undefined}
                leading={
                    <>
                        <PriorityIcon priority={row.task.priority} />
                        <button
                            type="button"
                            className="sx-status-btn"
                            aria-label="Als erledigt markieren"
                            onClick={(event) => {
                                event.stopPropagation();
                                completeTasks([row.task]);
                            }}
                        >
                            <StatusIcon status={row.task.status} />
                        </button>
                    </>
                }
                title={row.task.title}
                meta={<TaskMeta task={row.task} projects={projects} tags={tags} />}
                trailing={<DueLabel task={row.task} />}
            />
        ) : (
            <ListRow
                dense
                focused={focused}
                leading={<Icon name={row.kind === 'doc' ? 'notebook' : 'folder'} size={14} />}
                title={row.kind === 'doc' ? row.doc.title : row.folder.name}
                subtitle={row.kind === 'doc' ? row.doc.excerpt : undefined}
                trailing={row.kind === 'folder' ? <span className="sx-muted small">{row.folder.doc_count === 1 ? '1 Doc' : `${row.folder.doc_count} Docs`}</span> : undefined}
            />
        );

    return (
        <ContextMenu items={() => rowMenu(row, projects, tags)}>
            <div ref={drag.setNodeRef} {...drag.dragProps} data-inbox-id={row.id} className={drag.isDragging ? 'is-dragging' : undefined} onClick={() => openRow(row)} onMouseEnter={onFocus}>
                {content}
            </div>
        </ContextMenu>
    );
}

/**
 * The entity-agnostic inbox (G I): everything without a project, one section
 * per entity type. The goal is an empty inbox.
 */
export default function InboxIndex({ sections, openTask, openThread }: { sections: Section[]; openTask: OpenTask | null; openThread: OpenMail | null }) {
    const { projects = [], tags = [] } = usePage().props;
    const rows = sections.flatMap(sectionRows);
    const [cursorId, setCursorId] = useState<string | null>(null);
    const [menu, setMenu] = useState<MenuRequest>(null);
    const index = rows.findIndex((row) => row.id === cursorId);
    const cursor = index >= 0 ? rows[index] : undefined;

    useCreateHere(() => setUi({ newTask: { defaults: {} } }));

    const move = (delta: number) => {
        if (rows.length === 0) {
            return;
        }
        const next = rows[Math.max(0, Math.min(rows.length - 1, (index < 0 ? -1 : index) + delta))];
        setCursorId(next.id);
        if (openTask && next.kind === 'task') {
            setOpenTask(next.id);
        }
        if (openThread && next.kind === 'mail') {
            setOpenMail(next.id);
        }
        document.querySelector(`[data-inbox-id="${next.id}"]`)?.scrollIntoView({ block: 'nearest' });
    };

    const anchor = (row: Row) => document.querySelector(`[data-inbox-id="${row.id}"]`)?.getBoundingClientRect();

    useShortcuts(
        [
            { id: 'inbox-down', keys: ['j', 'down'], label: 'Cursor nach unten', group: 'Eingang', run: () => move(1) },
            { id: 'inbox-up', keys: ['k', 'up'], label: 'Cursor nach oben', group: 'Eingang', run: () => move(-1) },
            { id: 'inbox-open', keys: 'enter', label: 'Öffnen', group: 'Eingang', run: () => cursor && openRow(cursor) },
            {
                id: 'inbox-move',
                keys: 'm',
                label: 'In Projekt verschieben',
                group: 'Eingang',
                run: () => {
                    const rect = cursor && anchor(cursor);
                    if (cursor && rect) {
                        setMenu({ items: moveEntries(cursor, projects), anchor: rect });
                    }
                },
            },
            {
                id: 'inbox-complete',
                keys: 'e',
                label: 'Erledigen oder archivieren',
                group: 'Eingang',
                run: () => {
                    if (cursor?.kind === 'task') {
                        completeTasks([cursor.task]);
                    } else if (cursor?.kind === 'mail') {
                        move(1);
                        updateThreads([cursor.thread], { is_archived: true });
                    }
                },
            },
            { id: 'inbox-task', keys: 't', label: 'Aufgabe aus Mail', group: 'Eingang', run: () => cursor?.kind === 'mail' && openTaskFromMail(cursor.thread) },
            { id: 'inbox-read', keys: 'u', label: 'Gelesen / ungelesen', group: 'Eingang', run: () => cursor?.kind === 'mail' && toggleRead([cursor.thread]) },
            {
                id: 'inbox-delete',
                keys: ['backspace', 'delete'],
                label: 'In den Papierkorb',
                group: 'Eingang',
                run: () => {
                    if (!cursor) {
                        return;
                    }
                    move(1);
                    if (cursor.kind === 'mail') {
                        trashThreads([cursor.thread]);
                    } else if (cursor.kind === 'task') {
                        deleteTasks([cursor.task]);
                    } else if (cursor.kind === 'doc') {
                        trashDoc(cursor.doc);
                    } else {
                        trashFolder(cursor.folder);
                    }
                },
            },
            {
                id: 'inbox-menu',
                keys: '.',
                label: 'Kontextmenü',
                group: 'Eingang',
                run: () => {
                    const rect = cursor && anchor(cursor);
                    if (cursor && rect) {
                        setMenu({ items: rowMenu(cursor, projects, tags), anchor: rect });
                    }
                },
            },
        ],
        !menu,
    );

    const detail = openTask ? (
        <TaskDetail key={openTask.task.id} open={openTask} projects={projects} tags={tags} onClose={() => setOpenTask(null)} />
    ) : openThread ? (
        <MailReader key={openThread.mail.id} open={openThread} projects={projects} tags={tags} onClose={() => setOpenMail(null)} context={{ reply: (thread, mode) => replyTo(thread.id, mode), createTask: openTaskFromMail }} />
    ) : undefined;

    useEffect(() => setMailViewFilter((thread, changes) => ('is_archived' in changes && !!changes.is_archived) || ('project_id' in changes && changes.project_id !== null)), []);

    return (
        <AppLayout title="Eingang" detail={detail}>
            <ViewHeader icon="inbox" crumbs={['Eingang']} count={rows.length} />
            {rows.length === 0 ? (
                <EmptyState icon="inbox" title="Eingang ist leer" description="Alles ohne Projekt landet hier: Aufgaben, Docs, Ordner und Mails. Drücke C, um etwas zu erfassen." action="Neue Aufgabe" shortcut="C" onAction={() => setUi({ newTask: { defaults: {} } })} />
            ) : (
                <div className="sx-list" role="listbox" aria-label="Eingang">
                    {sections.map((section) => {
                        const sectionItems = sectionRows(section);

                        return sectionItems.length === 0 ? null : (
                            <div key={section.type} className="sx-list-group">
                                <ListGroupHeader label={section.label} count={sectionItems.length} />
                                {sectionItems.map((row) => (
                                    <InboxRow key={row.id} row={row} focused={row.id === cursorId} open={(row.kind === 'task' && openTask?.task.id === row.id) || (row.kind === 'mail' && !!openThread && row.thread.ids.includes(openThread.mail.id))} onFocus={() => setCursorId(row.id)} />
                                ))}
                            </div>
                        );
                    })}
                </div>
            )}
            {menu && (
                <DropdownMenu
                    open
                    onOpenChange={(value) => !value && setMenu(null)}
                    items={menu.items}
                    trigger={<span aria-hidden="true" style={{ position: 'fixed', left: menu.anchor.left + 96, top: menu.anchor.bottom, width: 1, height: 1 }} />}
                />
            )}
        </AppLayout>
    );
}
