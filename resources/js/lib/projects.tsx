import { router } from '@inertiajs/react';
import type { Project, TaskLayout } from '@/types';
import type { MenuEntry } from '@/ui/menu';
import { toast } from '@/ui/overlays';
import { setUi } from './ui-store';
import { pushUndo } from './undo';

export type ProjectNode = { project: Project; depth: number; path: string; hasChildren: boolean };

/** Depth-first, position-ordered flattening of the project hierarchy. */
export function projectTree(projects: Project[], collapsed: Set<string> = new Set()): ProjectNode[] {
    const children = new Map<string | null, Project[]>();
    const ids = new Set(projects.map((project) => project.id));
    for (const project of projects) {
        const parent = project.parent_id && ids.has(project.parent_id) ? project.parent_id : null;
        children.set(parent, [...(children.get(parent) ?? []), project]);
    }
    for (const list of children.values()) {
        list.sort((a, b) => a.position - b.position);
    }

    const result: ProjectNode[] = [];
    const walk = (parentId: string | null, depth: number, prefix: string) => {
        for (const project of children.get(parentId) ?? []) {
            const path = prefix ? `${prefix} / ${project.name}` : project.name;
            const hasChildren = (children.get(project.id) ?? []).length > 0;
            result.push({ project, depth, path, hasChildren });
            if (!collapsed.has(project.id)) {
                walk(project.id, depth + 1, path);
            }
        }
    };
    walk(null, 0, '');

    return result;
}

export function projectPath(projectId: string | null, projects: Project[]): string | null {
    if (!projectId) {
        return null;
    }

    return projectTree(projects).find((node) => node.project.id === projectId)?.path ?? null;
}

const options = { preserveScroll: true, preserveState: true, async: true, showProgress: false };

export function moveProject(project: Project, parentId: string | null, position?: number): void {
    const previous = { parent_id: project.parent_id, position: project.position };
    const send = (parent: string | null, pos?: number) =>
        router.patch(`/projects/${project.id}/move`, { parent_id: parent, position: pos ?? null }, {
            ...options,
            optimistic: (props: { projects?: Project[] }) => ({
                projects: props.projects?.map((item) => (item.id === project.id ? { ...item, parent_id: parent, position: pos ?? item.position } : item)),
            }),
            onError: (errors) => toast({ tone: 'danger', title: 'Verschieben nicht möglich', description: String(Object.values(errors)[0] ?? '') }),
        });

    send(parentId, position);
    pushUndo({ label: 'Verschieben', undo: () => send(previous.parent_id, previous.position), redo: () => send(parentId, position) });
}

export function archiveProject(project: Project, archived: boolean): void {
    const send = (value: boolean) => router.patch(`/projects/${project.id}/archive`, { archived: value }, options);
    send(archived);
    pushUndo({ label: archived ? 'Archivieren' : 'Wiederherstellen', undo: () => send(!archived), redo: () => send(archived) });
    toast({ title: archived ? `„${project.name}“ archiviert` : `„${project.name}“ wiederhergestellt`, action: 'Rückgängig', actionShortcut: 'mod+z', onAction: () => send(!archived) });
}

/** Set or clear (null = user setting) the project's default task layout. */
export function setProjectTaskLayout(project: Project, layout: TaskLayout | null): void {
    router.patch(`/projects/${project.id}`, { task_layout: layout }, { ...options, onSuccess: () => toast({ title: 'Aufgaben-Ansicht gespeichert' }) });
}

/** The context menu of a project, wherever it appears (sidebar, breadcrumb, header). */
export function projectMenu(project: Project): MenuEntry[] {
    return [
        { type: 'label', label: project.name },
        { label: 'Öffnen', icon: 'arrow-up-right', onSelect: () => router.visit(`/projects/${project.id}`) },
        { label: 'Aufgaben', icon: 'circle-check', onSelect: () => router.visit(`/projects/${project.id}/tasks`) },
        { label: 'Docs', icon: 'notebook', onSelect: () => router.visit(`/projects/${project.id}/docs`) },
        { type: 'separator' },
        { label: 'Neue Aufgabe hier', icon: 'plus', shortcut: 'C', onSelect: () => setUi({ newTask: { defaults: { project_id: project.id } } }) },
        { label: 'Neues Unterprojekt', icon: 'folder-plus', onSelect: () => setUi({ projectDialog: { parentId: project.id } }) },
        { type: 'separator' },
        { label: 'Umbenennen, Emoji und Farbe…', icon: 'pencil', onSelect: () => setUi({ projectDialog: { project } }) },
        {
            label: 'Aufgaben-Ansicht',
            icon: 'square-kanban',
            items: [
                { label: 'Wie in den Einstellungen', checked: project.task_layout === null, onSelect: () => setProjectTaskLayout(project, null) },
                { label: 'Liste', icon: 'list', checked: project.task_layout === 'list', onSelect: () => setProjectTaskLayout(project, 'list') },
                { label: 'Board', icon: 'square-kanban', checked: project.task_layout === 'board', onSelect: () => setProjectTaskLayout(project, 'board') },
            ],
        },
        { label: 'Auf oberste Ebene verschieben', icon: 'arrow-left', disabled: !project.parent_id, onSelect: () => moveProject(project, null) },
        project.archived_at
            ? { label: 'Wiederherstellen', icon: 'archive', onSelect: () => archiveProject(project, false) }
            : { label: 'Archivieren', icon: 'archive', onSelect: () => archiveProject(project, true) },
        { type: 'separator' },
        { label: 'Link kopieren', icon: 'link', onSelect: () => navigator.clipboard.writeText(`${window.location.origin}/projects/${project.id}`).then(() => toast({ title: 'Link kopiert', icon: 'link' })) },
        { type: 'separator' },
        { label: 'Löschen…', icon: 'trash-2', danger: true, onSelect: () => setUi({ deleteProject: project }) },
    ];
}
