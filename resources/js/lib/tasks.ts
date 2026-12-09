import { router } from '@inertiajs/react';
import type { Errors, OptimisticCallback } from '@inertiajs/core';
import type { LinkedEntity, MentionMap, Priority, Task, TaskStatus } from '@/types';
import { toast } from '@/ui/overlays';
import { countTasks } from './format';
import { pushUndo } from './undo';

/**
 * Task mutations. Every mutation is optimistic (the UI changes in the same
 * frame, Inertia rolls back on error), undoable (mod+z) and reloads only the
 * props that show tasks.
 */
export type TaskChanges = Partial<{
    title: string;
    description: string | null;
    status: TaskStatus;
    priority: Priority;
    project_id: string | null;
    parent_id: string | null;
    due_date: string | null;
    due_time: string | null;
    start_date: string | null;
    duration_minutes: number | null;
    recurrence_rule: string | null;
    recurrence_mode: 'fixed' | 'after_completion';
    position: number;
    tag_ids: string[];
}>;

export type OpenTask = {
    task: Task;
    parent: { id: string; key: string; title: string } | null;
    subtasks: Task[];
    comments: Array<{ id: string; body: string; actor: { type: 'user' | 'agent'; name: string }; created_at: string }>;
    activities: Array<{ id: string; event: string; changes: Record<string, { from: unknown; to: unknown }> | null; actor: { type: 'user' | 'agent'; name: string }; created_at: string }>;
    links: LinkedEntity[];
    mentions: MentionMap;
};

type TaskProps = {
    tasks?: Task[];
    openTask?: OpenTask | null;
    dashboard?: { due: Task[]; upcoming: Task[] } & Record<string, unknown>;
};

const RELOAD = ['tasks', 'openTask', 'dashboard', 'overview', 'projects'];

/** Inertia types optimistic callbacks against the shared page props; ours touch only task props. */
const optimistic = (callback: (props: TaskProps) => Partial<TaskProps>): OptimisticCallback => callback as unknown as OptimisticCallback;

const baseOptions = {
    preserveScroll: true,
    preserveState: true,
    async: true,
    only: RELOAD,
    showProgress: false,
    onError: (errors: Errors) => {
        const message = Object.values(errors)[0];
        toast({ tone: 'danger', title: 'Änderung abgelehnt', description: typeof message === 'string' ? message : 'Der Server hat die Änderung nicht übernommen. Sie wurde zurückgenommen.' });
    },
};

function mapTasks(props: TaskProps, ids: string[], map: (task: Task) => Task | null): Partial<TaskProps> {
    const apply = (list: Task[] | undefined) => list?.map((task) => (ids.includes(task.id) ? map(task) : task)).filter((task): task is Task => task !== null);
    const result: Partial<TaskProps> = {};

    if (props.tasks) {
        result.tasks = apply(props.tasks);
    }
    if (props.openTask) {
        const mapped = ids.includes(props.openTask.task.id) ? map(props.openTask.task) : props.openTask.task;
        result.openTask = mapped ? { ...props.openTask, task: mapped, subtasks: apply(props.openTask.subtasks) ?? [] } : null;
    }
    if (props.dashboard) {
        result.dashboard = { ...props.dashboard, due: apply(props.dashboard.due) ?? [], upcoming: apply(props.dashboard.upcoming) ?? [] };
    }

    return result;
}

function applyLocally(task: Task, changes: TaskChanges): Task {
    const next = { ...task, ...changes } as Task;
    if (changes.status && changes.status !== task.status) {
        next.completed_at = changes.status === 'done' ? new Date().toISOString() : null;
    }

    return next;
}

/** Wording for the confirmation toast ("3 Aufgaben erledigt"). */
function verb(changes: TaskChanges): string {
    if (changes.status === 'done') {
        return 'erledigt';
    }
    if (changes.status === 'canceled') {
        return 'abgebrochen';
    }
    if (changes.status) {
        return 'Status geändert';
    }
    if ('project_id' in changes) {
        return 'verschoben';
    }
    if ('due_date' in changes) {
        return 'Datum geändert';
    }
    if (changes.priority) {
        return 'Priorität geändert';
    }
    if (changes.tag_ids) {
        return 'Labels geändert';
    }

    return 'geändert';
}

function send(ids: string[], changes: TaskChanges, onSuccess?: () => void): void {
    const options = {
        ...baseOptions,
        optimistic: optimistic((props) => mapTasks(props, ids, (task) => applyLocally(task, changes))),
        onSuccess,
    };

    if (ids.length === 1) {
        router.patch(`/tasks/${ids[0]}`, changes, options);
    } else {
        router.patch('/tasks/bulk', { ids, changes }, options);
    }
}

/**
 * Change tasks. Silent changes (inline title edits, reordering) skip the toast.
 */
export function updateTasks(tasks: Task[], changes: TaskChanges, { silent = false }: { silent?: boolean } = {}): void {
    if (tasks.length === 0) {
        return;
    }
    const ids = tasks.map((task) => task.id);
    const previous = tasks.map((task) => ({ id: task.id, values: Object.fromEntries(Object.keys(changes).map((key) => [key, task[key as keyof Task]])) as TaskChanges }));
    const label = `${countTasks(tasks.length)} ${verb(changes)}`;

    send(ids, changes);

    pushUndo({
        label: verb(changes) === 'geändert' ? 'Änderung' : label,
        undo: () => previous.forEach((entry) => send([entry.id], entry.values)),
        redo: () => send(ids, changes),
    });

    if (!silent) {
        toast({ title: label, action: 'Rückgängig', actionShortcut: 'mod+z', onAction: () => previous.forEach((entry) => send([entry.id], entry.values)) });
    }
}

export function completeTasks(tasks: Task[]): void {
    const open = tasks.filter((task) => task.status !== 'done');
    if (open.length === 0) {
        updateTasks(tasks, { status: 'todo' });

        return;
    }
    updateTasks(open, { status: 'done' });
}

function draftTask(input: TaskChanges & { title: string }): Task {
    const now = new Date().toISOString();

    return {
        id: `draft-${Math.random().toString(36).slice(2)}`,
        number: 0,
        key: 'TSK-…',
        title: input.title,
        description: input.description ?? null,
        status: input.status ?? 'todo',
        priority: input.priority ?? 'none',
        project_id: input.project_id ?? null,
        parent_id: input.parent_id ?? null,
        due_date: input.due_date ?? null,
        due_time: input.due_time ?? null,
        start_date: null,
        duration_minutes: null,
        recurrence_rule: null,
        recurrence_label: null,
        recurrence_mode: 'fixed',
        position: Number.MAX_SAFE_INTEGER,
        tag_ids: input.tag_ids ?? [],
        subtask_count: 0,
        subtask_done_count: 0,
        comment_count: 0,
        completed_at: null,
        created_at: now,
        updated_at: now,
    };
}

export function createTask(input: TaskChanges & { title: string }, { onCreated }: { onCreated?: (key: string) => void } = {}): void {
    const draft = draftTask(input);

    router.post('/tasks', input, {
        ...baseOptions,
        optimistic: optimistic((props) => {
            const result: Partial<TaskProps> = {};
            if (props.tasks && !input.parent_id) {
                result.tasks = [...props.tasks, draft];
            }
            if (props.openTask && input.parent_id === props.openTask.task.id) {
                result.openTask = { ...props.openTask, subtasks: [...props.openTask.subtasks, draft] };
            }

            return result;
        }),
        onSuccess: (page) => {
            const key = (page.flash as { created?: string } | undefined)?.created;
            if (!key) {
                return;
            }
            onCreated?.(key);
            pushUndo({
                label: 'Aufgabe anlegen',
                undo: () => router.delete(`/tasks/${key}`, baseOptions),
                redo: () => router.post(`/tasks/${key}/restore`, {}, baseOptions),
            });
        },
    });
}

export function deleteTasks(tasks: Task[]): void {
    if (tasks.length === 0) {
        return;
    }
    const ids = tasks.map((task) => task.id);
    const restore = () => ids.forEach((id) => router.post(`/tasks/${id}/restore`, {}, baseOptions));
    const remove = () => {
        const options = { ...baseOptions, optimistic: optimistic((props) => mapTasks(props, ids, () => null)) };
        if (ids.length === 1) {
            router.delete(`/tasks/${ids[0]}`, options);
        } else {
            router.delete('/tasks/bulk', { ...options, data: { ids } });
        }
    };

    remove();
    pushUndo({ label: 'Löschen', undo: restore, redo: remove });
    toast({ title: `${countTasks(tasks.length)} in den Papierkorb gelegt`, description: 'Liegt 30 Tage im Papierkorb (G X).', icon: 'trash-2', action: 'Rückgängig', actionShortcut: 'mod+z', onAction: restore });
}

/** Position between two neighbours, for drag and drop and moving rows. */
export function positionBetween(before: Task | undefined, after: Task | undefined): number {
    if (before && after) {
        return (before.position + after.position) / 2;
    }
    if (before) {
        return before.position + 1;
    }
    if (after) {
        return after.position - 1;
    }

    return 1;
}

export function taskUrl(key: string): string {
    const url = new URL(window.location.href);
    url.searchParams.set('open', key);

    return url.toString();
}

/** Opens a task in the current list view's detail panel, or in "Alle Aufgaben". */
export function openTaskPanel(key: string): void {
    const url = new URL(window.location.href);
    const isTaskView = url.pathname.startsWith('/tasks') || url.pathname.startsWith('/projects/');
    if (!isTaskView) {
        router.visit(`/tasks/all?open=${key}`);

        return;
    }
    url.searchParams.set('open', key);
    router.visit(url.pathname + url.search, { preserveState: true, preserveScroll: true, only: ['openTask'] });
}
