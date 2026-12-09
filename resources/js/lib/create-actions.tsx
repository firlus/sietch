import { usePage } from '@inertiajs/react';
import { createDoc, createFolder } from '@/lib/docs';
import { composeMail } from '@/lib/mails';
import { setUi } from '@/lib/ui-store';
import type { Project } from '@/types';
import type { IconName } from '@/ui/icons';
import type { MenuEntry } from '@/ui/menu';

export type NewEntityContext = { projectId: string | null; inDocs: boolean; hasMailbox?: boolean };

export type NewEntityAction = {
    id: string;
    /** Label in the "Neu" menu. */
    label: string;
    /** Title of the same command in the command palette. */
    command: string;
    icon: IconName;
    shortcut?: string;
    keywords: string;
    run: () => void;
};

/**
 * Everything that can be created, in the current context. The sidebar's
 * "Neu" menu and the command palette both read from this one list.
 */
export function newEntityActions({ projectId, inDocs, hasMailbox }: NewEntityContext): NewEntityAction[] {
    const inProject = projectId ? { project_id: projectId } : {};

    return [
        { id: 'new-task', label: 'Aufgabe', command: 'Neue Aufgabe', icon: 'circle-check', shortcut: inDocs ? undefined : 'C', keywords: 'erstellen anlegen task', run: () => setUi({ newTask: { defaults: inProject } }) },
        { id: 'new-doc', label: 'Doc', command: 'Neues Doc', icon: 'notebook', shortcut: inDocs ? 'C' : undefined, keywords: 'dokument notiz erstellen anlegen', run: () => createDoc(inProject) },
        ...(inDocs ? [{ id: 'new-folder', label: 'Ordner', command: 'Neuer Ordner', icon: 'folder-plus' as IconName, keywords: 'docs ordner erstellen anlegen', run: () => createFolder({ project_id: projectId }) }] : []),
        ...(hasMailbox ? [{ id: 'new-mail', label: 'Mail', command: 'Neue Mail', icon: 'mail' as IconName, keywords: 'schreiben e-mail senden verfassen', run: () => composeMail({ project_id: projectId }) }] : []),
        { id: 'new-project', label: 'Projekt', command: 'Neues Projekt', icon: 'folder-kanban', keywords: 'erstellen anlegen', run: () => setUi({ projectDialog: {} }) },
    ];
}

export function newEntityEntries(context: NewEntityContext): MenuEntry[] {
    return newEntityActions(context).map((action) => ({ label: action.label, icon: action.icon, shortcut: action.shortcut, onSelect: action.run }));
}

/** The creation context of the current page: its project and whether it is a docs page. */
export function useNewEntityContext(): NewEntityContext {
    const { props } = usePage<{ project?: Project; tree?: unknown; openDoc?: { doc: { project_id: string | null } } | null }>();

    return {
        projectId: props.project?.id ?? props.openDoc?.doc.project_id ?? null,
        inDocs: props.tree !== undefined,
        hasMailbox: (props.mailboxes ?? []).length > 0,
    };
}
