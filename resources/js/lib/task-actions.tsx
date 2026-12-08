import { router } from '@inertiajs/react';
import { LABEL_COLORS, PRIORITIES, TASK_STATUSES, type Project, type Tag, type Task } from '@/types';
import type { MenuEntry } from '@/ui/menu';
import { toast } from '@/ui/overlays';
import { LabelDot, PRIORITY_LABELS, PriorityIcon, STATUS_LABELS, StatusIcon } from '@/ui/primitives';
import { addDays, isoDate, today } from './format';
import { projectTree } from './projects';
import { completeTasks, deleteTasks, taskUrl, updateTasks } from './tasks';
import { setUi } from './ui-store';

/**
 * The one action definition per task (design system: "Aktions-Registry").
 * Context menus, the "…" button, the bulk bar and the command palette are
 * all built from these entries.
 */
export function statusEntries(tasks: Task[]): MenuEntry[] {
    const current = tasks.length === 1 ? tasks[0].status : null;

    return TASK_STATUSES.map((status, index) => ({
        label: STATUS_LABELS[status],
        lead: <StatusIcon status={status} />,
        checked: current === status ? true : undefined,
        shortcut: String(index + 1),
        onSelect: () => updateTasks(tasks, { status }),
    }));
}

export function priorityEntries(tasks: Task[]): MenuEntry[] {
    const current = tasks.length === 1 ? tasks[0].priority : null;

    return PRIORITIES.map((priority) => ({
        label: PRIORITY_LABELS[priority],
        lead: <PriorityIcon priority={priority} />,
        checked: current === priority ? true : undefined,
        shortcut: priority === 'none' ? '0' : String(PRIORITIES.indexOf(priority) + 1),
        onSelect: () => updateTasks(tasks, { priority }),
    }));
}

export function dueEntries(tasks: Task[]): MenuEntry[] {
    const start = today();
    const nextMonday = addDays(start, ((8 - start.getDay()) % 7) || 7);
    const saturday = addDays(start, (6 - start.getDay() + 7) % 7 || 7);

    return [
        { label: 'Heute', icon: 'calendar', onSelect: () => updateTasks(tasks, { due_date: isoDate(start) }) },
        { label: 'Morgen', icon: 'calendar-days', onSelect: () => updateTasks(tasks, { due_date: isoDate(addDays(start, 1)) }) },
        { label: 'Am Wochenende', icon: 'calendar-days', hint: 'Sa', onSelect: () => updateTasks(tasks, { due_date: isoDate(saturday) }) },
        { label: 'Nächste Woche', icon: 'calendar-days', hint: 'Mo', onSelect: () => updateTasks(tasks, { due_date: isoDate(nextMonday) }) },
        { label: 'Datum wählen…', icon: 'calendar-clock', onSelect: () => setUi({ datePicker: { tasks } }) },
        { type: 'separator' },
        { label: 'Kein Datum', icon: 'x', onSelect: () => updateTasks(tasks, { due_date: null, due_time: null }) },
    ];
}

/** Project picker: inbox plus the project tree (searchable by path). */
export function projectPickerEntries(projects: Project[], current: string | null | undefined, onPick: (projectId: string | null) => void): MenuEntry[] {
    return [
        { label: 'Eingang', icon: 'inbox', checked: current === null ? true : undefined, onSelect: () => onPick(null) },
        { type: 'separator' },
        ...projectTree(projects.filter((project) => !project.archived_at)).map(({ project, depth, path }) => ({
            label: `${'\u2003'.repeat(depth)}${project.emoji ? project.emoji + ' ' : ''}${project.name}`,
            keywords: path,
            lead: project.emoji ? undefined : <LabelDot color={project.color} />,
            checked: current === project.id ? true : undefined,
            onSelect: () => onPick(project.id),
        })),
    ];
}

export function projectEntries(tasks: Task[], projects: Project[]): MenuEntry[] {
    const current = tasks.length === 1 ? tasks[0].project_id : undefined;

    return projectPickerEntries(projects, current, (projectId) => updateTasks(tasks, { project_id: projectId }));
}

/** Labels usable for the tasks: global ones plus those of their projects' lineage. */
export function tagEntries(tasks: Task[], tags: Tag[], projects: Project[]): MenuEntry[] {
    const lineages = tasks.map((task) => lineageOf(task.project_id, projects));
    const usable = tags.filter((tag) => tag.project_id === null || lineages.every((lineage) => lineage.includes(tag.project_id!)));
    const allHave = (tagId: string) => tasks.every((task) => task.tag_ids.includes(tagId));

    if (usable.length === 0) {
        return [{ label: 'Labels verwalten…', icon: 'tag', onSelect: () => router.visit('/tags') }];
    }

    return [
        ...usable.map((tag) => ({
            label: tag.name,
            lead: <LabelDot color={tag.color} />,
            checked: allHave(tag.id),
            onSelect: () =>
                tasks.forEach((task) =>
                    updateTasks([task], { tag_ids: allHave(tag.id) ? task.tag_ids.filter((id) => id !== tag.id) : [...new Set([...task.tag_ids, tag.id])] }, { silent: true }),
                ),
        })),
        { type: 'separator' as const },
        { label: 'Labels verwalten…', icon: 'tag' as const, onSelect: () => router.visit('/tags') },
    ];
}

export function lineageOf(projectId: string | null, projects: Project[]): string[] {
    const byId = new Map(projects.map((project) => [project.id, project]));
    const lineage: string[] = [];
    let cursor = projectId ? byId.get(projectId) : undefined;
    while (cursor && lineage.length < 64) {
        lineage.push(cursor.id);
        cursor = cursor.parent_id ? byId.get(cursor.parent_id) : undefined;
    }

    return lineage;
}

export async function copyText(text: string, title: string): Promise<void> {
    try {
        await navigator.clipboard.writeText(text);
        toast({ title, icon: 'link' });
    } catch {
        toast({ tone: 'danger', title: 'Kopieren nicht möglich', description: 'Der Browser hat den Zugriff auf die Zwischenablage verweigert.' });
    }
}

/**
 * The full context menu for one or more tasks, in the order the design
 * system prescribes: header, open, properties, entity actions, copy, destructive.
 */
export function taskMenu(tasks: Task[], context: { projects: Project[]; tags: Tag[]; open?: (task: Task) => void }): MenuEntry[] {
    const single = tasks.length === 1 ? tasks[0] : null;
    const allDone = tasks.every((task) => task.status === 'done');

    return [
        { type: 'label', label: single ? single.key : `${tasks.length} Aufgaben` },
        ...(single && context.open ? [{ label: 'Öffnen', icon: 'arrow-up-right' as const, shortcut: 'enter', onSelect: () => context.open?.(single) }] : []),
        { type: 'separator' },
        { label: 'Status', lead: <StatusIcon status={single?.status ?? 'todo'} />, shortcut: 'S', items: statusEntries(tasks) },
        { label: 'Priorität', lead: <PriorityIcon priority={single?.priority ?? 'high'} />, shortcut: 'P', items: priorityEntries(tasks) },
        { label: 'Fälligkeit', icon: 'calendar-days', shortcut: 'D', items: dueEntries(tasks) },
        { label: 'Projekt', icon: 'folder-kanban', shortcut: 'M', items: projectEntries(tasks, context.projects) },
        { label: 'Labels', icon: 'tag', shortcut: 'L', items: tagEntries(tasks, context.tags, context.projects) },
        { type: 'separator' },
        { label: allDone ? 'Wieder öffnen' : 'Als erledigt markieren', icon: 'circle-check', shortcut: 'E', onSelect: () => completeTasks(tasks) },
        ...(single ? [{ label: 'Unteraufgabe hinzufügen', icon: 'corner-down-right' as const, onSelect: () => setUi({ newTask: { defaults: { parent_id: single.id, project_id: single.project_id } } }) }] : []),
        { type: 'separator' },
        ...(single
            ? [
                  { label: 'Link kopieren', icon: 'link' as const, shortcut: 'shift+C', onSelect: () => copyText(taskUrl(single.key), 'Link kopiert') },
                  { label: 'ID kopieren', icon: 'copy' as const, onSelect: () => copyText(single.key, `${single.key} kopiert`) },
              ]
            : []),
        { type: 'separator' },
        { label: 'In den Papierkorb', icon: 'trash-2', shortcut: 'backspace', danger: true, onSelect: () => deleteTasks(tasks) },
    ];
}

export const PROJECT_COLORS = LABEL_COLORS;
