import { useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { useDragSource, useDropZone, type DragData } from '@/lib/dnd';
import { daysFromToday, formatDay, formatDayLong } from '@/lib/format';
import { projectTree } from '@/lib/projects';
import { taskMenu } from '@/lib/task-actions';
import { createTask, positionBetween, updateTasks, type TaskChanges } from '@/lib/tasks';
import { PRIORITIES, TASK_STATUSES, type Project, type Tag, type Task } from '@/types';
import { EmptyState, ListGroupHeader } from '@/ui/data';
import { ContextMenu } from '@/ui/menu';
import { Button, cx, Icon, Kbd, PRIORITY_LABELS, PriorityIcon, STATUS_LABELS, StatusIcon } from '@/ui/primitives';
import { PropertyMenu, type PropertyKind, type PropertyMenuRequest } from './property-menu';
import { TaskRow } from './task-row';
import { useTaskKeyboard } from './use-task-keyboard';

export type GroupBy = 'status' | 'priority' | 'due' | 'project' | 'none';

type Group = { key: string; label: string; icon?: ReactNode; tasks: Task[]; defaults: TaskChanges; tone?: 'danger' };

function groupTasks(tasks: Task[], groupBy: GroupBy, projects: Project[]): Group[] {
    if (groupBy === 'none') {
        return [{ key: 'all', label: 'Aufgaben', tasks, defaults: {} }];
    }
    if (groupBy === 'status') {
        return TASK_STATUSES.map((status) => ({ key: status, label: STATUS_LABELS[status], icon: <StatusIcon status={status} />, tasks: tasks.filter((task) => task.status === status), defaults: { status } }));
    }
    if (groupBy === 'priority') {
        return PRIORITIES.map((priority) => ({ key: priority, label: priority === 'none' ? 'Ohne Priorität' : PRIORITY_LABELS[priority], icon: <PriorityIcon priority={priority} />, tasks: tasks.filter((task) => task.priority === priority), defaults: { priority } }));
    }
    if (groupBy === 'project') {
        const nodes = projectTree(projects);
        return [
            { key: 'inbox', label: 'Eingang', tasks: tasks.filter((task) => !task.project_id), defaults: { project_id: null } },
            ...nodes.map(({ project, path }) => ({ key: project.id, label: path, tasks: tasks.filter((task) => task.project_id === project.id), defaults: { project_id: project.id } })),
        ];
    }

    const byDay = new Map<string, Task[]>();
    const overdue: Task[] = [];
    const none: Task[] = [];
    for (const task of tasks) {
        if (!task.due_date) {
            none.push(task);
        } else if (daysFromToday(task.due_date) < 0 && task.status !== 'done') {
            overdue.push(task);
        } else {
            byDay.set(task.due_date, [...(byDay.get(task.due_date) ?? []), task]);
        }
    }
    const days = [...byDay.keys()].sort();

    return [
        { key: 'overdue', label: 'Überfällig', tasks: overdue, defaults: {}, tone: 'danger' as const },
        ...days.map((day) => ({ key: day, label: daysFromToday(day) <= 1 ? `${formatDay(day)} · ${formatDayLong(day)}` : formatDayLong(day), tasks: byDay.get(day) ?? [], defaults: { due_date: day } })),
        { key: 'none', label: 'Ohne Datum', tasks: none, defaults: { due_date: null } },
    ];
}

function QuickAdd({ defaults, onDone }: { defaults: TaskChanges; onDone: () => void }) {
    const [title, setTitle] = useState('');
    const input = useRef<HTMLInputElement>(null);
    useEffect(() => input.current?.focus(), []);

    return (
        <div className="sx-row sx-quickadd">
            <span className="sx-row-lead">
                <Icon name="plus" size={14} />
            </span>
            <input
                ref={input}
                className="sx-quickadd-input"
                placeholder="Was ist zu tun? Enter legt an, Esc schließt"
                value={title}
                onChange={(event) => setTitle(event.target.value)}
                onBlur={() => !title && onDone()}
                onKeyDown={(event) => {
                    if (event.key === 'Escape') {
                        event.preventDefault();
                        onDone();
                    } else if (event.key === 'Enter' && title.trim()) {
                        event.preventDefault();
                        createTask({ ...defaults, title: title.trim() });
                        setTitle('');
                    }
                }}
            />
            <Kbd keys="enter" size="sm" />
        </div>
    );
}

function DraggableRow({ task, tasks, context, groupTasks: siblings, reorder, children }: { task: Task; tasks: Task[]; context: { projects: Project[]; tags: Tag[]; open: (task: Task) => void }; groupTasks: Task[]; reorder: boolean; children: (props: { ref: (node: HTMLElement | null) => void; dragProps: object; isDragging: boolean; zone: string | null }) => ReactNode }) {
    const label = tasks.length > 1 ? `${tasks.length} Aufgaben` : task.title;
    const drag = useDragSource(`task:${task.id}`, { type: 'task', tasks, label }, task.id.startsWith('draft-'));
    const drop = useDropZone(`task-drop:${task.id}`, {
        accepts: (data: DragData) => reorder && data.type === 'task' && !data.tasks.some((item) => item.id === task.id),
        zones: ['before', 'after'],
        onDrop: (data, zone) => {
            if (data.type !== 'task') {
                return;
            }
            const others = siblings.filter((item) => !data.tasks.some((dragged) => dragged.id === item.id));
            const index = others.findIndex((item) => item.id === task.id);
            const before = zone === 'before' ? others[index - 1] : task;
            const after = zone === 'before' ? task : others[index + 1];
            const start = positionBetween(before, after);
            const step = ((after?.position ?? start + 1) - start) / (data.tasks.length + 1);
            data.tasks.forEach((dragged, offset) => updateTasks([dragged], { position: start + step * offset, ...(task.status !== dragged.status ? { status: task.status } : {}) }, { silent: true }));
        },
    });

    return (
        <ContextMenu items={() => taskMenu(tasks, context)}>
            {children({
                ref: (node) => {
                    drag.setNodeRef(node);
                    drop.setNodeRef(node);
                },
                dragProps: drag.dragProps,
                isDragging: drag.isDragging,
                zone: drop.zone,
            })}
        </ContextMenu>
    );
}

export function TaskList({
    tasks,
    projects,
    tags,
    groupBy,
    openKey,
    onOpen,
    onClose,
    defaults,
    hideProjectId,
    empty,
    reorder = true,
}: {
    tasks: Task[];
    projects: Project[];
    tags: Tag[];
    groupBy: GroupBy;
    openKey: string | null;
    onOpen: (task: Task) => void;
    onClose: () => void;
    defaults: TaskChanges;
    hideProjectId?: string | null;
    empty: { title: string; description: string };
    reorder?: boolean;
}) {
    const [cursorId, setCursorId] = useState<string | null>(null);
    const [selection, setSelection] = useState<Set<string>>(new Set());
    const [collapsed, setCollapsed] = useState<Set<string>>(new Set());
    const [adding, setAdding] = useState<TaskChanges | null>(null);
    const [propertyMenu, setPropertyMenu] = useState<PropertyMenuRequest>(null);
    const listRef = useRef<HTMLDivElement>(null);

    const groups = useMemo(() => groupTasks(tasks, groupBy, projects).filter((group) => group.tasks.length > 0), [tasks, groupBy, projects]);
    const order = useMemo(() => groups.filter((group) => !collapsed.has(group.key)).flatMap((group) => group.tasks), [groups, collapsed]);
    const openTask = tasks.find((task) => task.key === openKey);

    useEffect(() => {
        if (openTask) {
            setCursorId(openTask.id);
        } else if (!cursorId || !order.some((task) => task.id === cursorId)) {
            setCursorId(order[0]?.id ?? null);
        }
    }, [openTask?.id, order.length]);

    useEffect(() => {
        const ids = new Set(tasks.map((task) => task.id));
        if ([...selection].some((id) => !ids.has(id))) {
            setSelection(new Set([...selection].filter((id) => ids.has(id))));
        }
    }, [tasks]);

    const openProperty = (kind: PropertyKind, targets: Task[]) => {
        const row = document.querySelector(`[data-task-id="${targets[0].id}"]`);
        setPropertyMenu({ kind, tasks: targets, anchor: (row ?? listRef.current!)?.getBoundingClientRect() });
    };

    useTaskKeyboard({
        order,
        cursorId,
        setCursorId,
        selection,
        setSelection,
        openTask: onOpen,
        closeTask: onClose,
        isTaskOpen: !!openKey,
        newTask: () => setAdding(defaults),
        openProperty,
        enabled: !propertyMenu,
    });

    const context = { projects, tags, open: onOpen };
    const targetsFor = (task: Task) => (selection.has(task.id) ? order.filter((item) => selection.has(item.id)) : [task]);
    const toggleSelect = (task: Task) => {
        const next = new Set(selection);
        next.has(task.id) ? next.delete(task.id) : next.add(task.id);
        setSelection(next);
    };
    const selectRange = (task: Task) => {
        const from = order.findIndex((item) => item.id === cursorId);
        const to = order.findIndex((item) => item.id === task.id);
        const [start, end] = from < to ? [from, to] : [to, from];
        setSelection(new Set([...selection, ...order.slice(Math.max(start, 0), end + 1).map((item) => item.id)]));
    };
    const selected = order.filter((task) => selection.has(task.id));

    return (
        <div className="sx-list" ref={listRef} role="listbox" aria-multiselectable="true" aria-label="Aufgaben" tabIndex={-1}>
            {adding && <QuickAdd defaults={adding} onDone={() => setAdding(null)} />}
            {groups.length === 0 && !adding && <EmptyState icon="circle-check" title={empty.title} description={empty.description} action="Aufgabe anlegen" shortcut="C" onAction={() => setAdding(defaults)} />}
            {groups.map((group) => (
                <div key={group.key} className={cx('sx-list-group', group.tone === 'danger' && 'is-danger')}>
                    <ListGroupHeader
                        label={group.label}
                        icon={group.icon}
                        count={group.tasks.length}
                        collapsed={collapsed.has(group.key)}
                        onToggle={() => {
                            const next = new Set(collapsed);
                            next.has(group.key) ? next.delete(group.key) : next.add(group.key);
                            setCollapsed(next);
                        }}
                        onAdd={() => setAdding({ ...defaults, ...group.defaults })}
                    />
                    {!collapsed.has(group.key) &&
                        group.tasks.map((task) => (
                            <DraggableRow key={task.id} task={task} tasks={targetsFor(task)} context={context} groupTasks={group.tasks} reorder={reorder}>
                                {({ ref, dragProps, isDragging, zone }) => (
                                    <TaskRow
                                        ref={ref}
                                        {...dragProps}
                                        task={task}
                                        projects={projects}
                                        tags={tags}
                                        hideProjectId={hideProjectId}
                                        focused={task.id === cursorId}
                                        selected={selection.has(task.id)}
                                        className={cx(isDragging && 'is-dragging', zone === 'before' && 'is-drop-before', zone === 'after' && 'is-drop-after', task.key === openKey && 'is-open')}
                                        onCheck={() => toggleSelect(task)}
                                        onClick={(event) => {
                                            if (event.shiftKey) {
                                                selectRange(task);
                                            } else if (event.metaKey || event.ctrlKey) {
                                                toggleSelect(task);
                                            } else {
                                                setCursorId(task.id);
                                                if (!task.id.startsWith('draft-')) {
                                                    onOpen(task);
                                                }
                                            }
                                        }}
                                        onContextMenu={() => !selection.has(task.id) && setCursorId(task.id)}
                                    />
                                )}
                            </DraggableRow>
                        ))}
                </div>
            ))}
            {selected.length > 0 && (
                <div className="sx-bulkbar" role="toolbar" aria-label="Auswahl">
                    <span>
                        <b>{selected.length}</b> ausgewählt
                    </span>
                    <Button size="sm" variant="ghost" shortcut="S" onClick={() => openProperty('status', selected)}>
                        Status
                    </Button>
                    <Button size="sm" variant="ghost" shortcut="M" onClick={() => openProperty('project', selected)}>
                        Projekt
                    </Button>
                    <Button size="sm" variant="ghost" shortcut="E" onClick={() => updateTasks(selected, { status: 'done' })}>
                        Erledigt
                    </Button>
                    <Button size="sm" variant="ghost" shortcut="esc" onClick={() => setSelection(new Set())}>
                        Abwählen
                    </Button>
                </div>
            )}
            {groups.length > 0 && selected.length === 0 && (
                <div className="sx-list-hint" aria-hidden="true">
                    <span>
                        <Kbd keys="j" size="sm" />
                        <Kbd keys="k" size="sm" /> bewegen
                    </span>
                    <span>
                        <Kbd keys="x" size="sm" /> auswählen
                    </span>
                    <span>
                        <Kbd keys="e" size="sm" /> erledigt
                    </span>
                    <span>
                        <Kbd keys="." size="sm" /> oder Rechtsklick: Menü
                    </span>
                    <span>
                        <Kbd keys="mod+z" size="sm" /> rückgängig
                    </span>
                </div>
            )}
            <PropertyMenu request={propertyMenu} onClose={() => setPropertyMenu(null)} projects={projects} tags={tags} />
        </div>
    );
}
