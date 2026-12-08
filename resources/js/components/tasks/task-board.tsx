import { useEffect, useMemo, useState } from 'react';
import { useDragSource, useDropZone } from '@/lib/dnd';
import { taskMenu } from '@/lib/task-actions';
import { positionBetween, updateTasks, type TaskChanges } from '@/lib/tasks';
import { setUi } from '@/lib/ui-store';
import { TASK_STATUSES, type Project, type Tag, type Task, type TaskStatus } from '@/types';
import { ContextMenu } from '@/ui/menu';
import { cx, Icon, PriorityIcon, STATUS_LABELS, StatusIcon } from '@/ui/primitives';
import { PropertyMenu, type PropertyKind, type PropertyMenuRequest } from './property-menu';
import { DueLabel, TaskMeta } from './task-row';
import { useTaskKeyboard } from './use-task-keyboard';

function Card({ task, tasks, projects, tags, focused, selected, hideProjectId, column, onOpen, onClick }: { task: Task; tasks: Task[]; projects: Project[]; tags: Tag[]; focused: boolean; selected: boolean; hideProjectId?: string | null; column: Task[]; onOpen: (task: Task) => void; onClick: (event: React.MouseEvent) => void }) {
    const drag = useDragSource(`card:${task.id}`, { type: 'task', tasks, label: tasks.length > 1 ? `${tasks.length} Aufgaben` : task.title }, task.id.startsWith('draft-'));
    const drop = useDropZone(`card-drop:${task.id}`, {
        accepts: (data) => data.type === 'task' && !data.tasks.some((item) => item.id === task.id),
        zones: ['before', 'after'],
        onDrop: (data, zone) => {
            if (data.type !== 'task') {
                return;
            }
            const others = column.filter((item) => !data.tasks.some((dragged) => dragged.id === item.id));
            const index = others.findIndex((item) => item.id === task.id);
            const position = zone === 'before' ? positionBetween(others[index - 1], task) : positionBetween(task, others[index + 1]);
            data.tasks.forEach((dragged, offset) => updateTasks([dragged], { position: position + offset * 0.001, ...(dragged.status !== task.status ? { status: task.status } : {}) }, { silent: dragged.status === task.status }));
        },
    });
    const closed = task.status === 'done' || task.status === 'canceled';

    return (
        <ContextMenu items={() => taskMenu(tasks, { projects, tags, open: onOpen })}>
            <div
                ref={(node) => {
                    drag.setNodeRef(node);
                    drop.setNodeRef(node);
                }}
                {...drag.dragProps}
                role="option"
                aria-selected={selected}
                data-task-id={task.id}
                className={cx('sx-card', focused && 'is-focused', selected && 'is-selected', closed && 'is-done', drag.isDragging && 'is-dragging', drop.zone === 'before' && 'is-drop-before', drop.zone === 'after' && 'is-drop-after', task.id.startsWith('draft-') && 'is-pending')}
                onClick={onClick}
            >
                <div className="sx-card-top">
                    <PriorityIcon priority={task.priority} />
                    <span className="sx-row-id">{task.key}</span>
                    <span className="sx-grow" />
                    <DueLabel task={task} />
                </div>
                <div className="sx-card-title">{task.title}</div>
                <div className="sx-card-meta">
                    <TaskMeta task={task} projects={projects} tags={tags} hideProjectId={hideProjectId} />
                </div>
            </div>
        </ContextMenu>
    );
}

function Column({ status, tasks, children, onAdd }: { status: TaskStatus; tasks: Task[]; children: React.ReactNode; onAdd: () => void }) {
    const drop = useDropZone(`column:${status}`, {
        accepts: (data) => data.type === 'task',
        zones: ['inside'],
        onDrop: (data) => {
            if (data.type !== 'task') {
                return;
            }
            const last = tasks[tasks.length - 1];
            data.tasks.forEach((task, offset) => updateTasks([task], { status, position: (last?.position ?? 0) + 1 + offset }));
        },
    });

    return (
        <section ref={drop.setNodeRef} className={cx('sx-column', drop.zone && 'is-drop-target')} aria-label={STATUS_LABELS[status]}>
            <header className="sx-column-head">
                <StatusIcon status={status} />
                <span className="sx-group-label">{STATUS_LABELS[status]}</span>
                <span className="sx-group-count">{tasks.length}</span>
                <span className="sx-grow" />
                <button type="button" className="sx-group-add-btn" aria-label={`Aufgabe in „${STATUS_LABELS[status]}“ anlegen`} onClick={onAdd}>
                    <Icon name="plus" size={14} />
                </button>
            </header>
            <div className="sx-column-body">{children}</div>
        </section>
    );
}

/** Board view: columns by status, cards with the same slots and menu as list rows. */
export function TaskBoard({ tasks, projects, tags, openKey, onOpen, onClose, defaults, hideProjectId }: { tasks: Task[]; projects: Project[]; tags: Tag[]; openKey: string | null; onOpen: (task: Task) => void; onClose: () => void; defaults: TaskChanges; hideProjectId?: string | null }) {
    const [cursorId, setCursorId] = useState<string | null>(null);
    const [selection, setSelection] = useState<Set<string>>(new Set());
    const [propertyMenu, setPropertyMenu] = useState<PropertyMenuRequest>(null);

    const statuses = TASK_STATUSES.filter((status) => status !== 'canceled' || tasks.some((task) => task.status === 'canceled'));
    const columns = useMemo(() => statuses.map((status) => ({ status, tasks: tasks.filter((task) => task.status === status).sort((a, b) => a.position - b.position) })), [tasks, statuses.length]);
    const order = columns.flatMap((column) => column.tasks);
    const cursorColumn = columns.findIndex((column) => column.tasks.some((task) => task.id === cursorId));

    useEffect(() => {
        const open = tasks.find((task) => task.key === openKey);
        if (open) {
            setCursorId(open.id);
        } else if (!cursorId || !order.some((task) => task.id === cursorId)) {
            setCursorId(order[0]?.id ?? null);
        }
    }, [openKey, order.length]);

    const addIn = (status: TaskStatus) => setUi({ newTask: { defaults: { ...defaults, status } } });

    useTaskKeyboard({
        order: cursorColumn >= 0 ? columns[cursorColumn].tasks : order,
        cursorId,
        setCursorId,
        selection,
        setSelection,
        openTask: onOpen,
        closeTask: onClose,
        isTaskOpen: !!openKey,
        newTask: () => addIn(cursorColumn >= 0 ? columns[cursorColumn].status : 'todo'),
        openProperty: (kind: PropertyKind, targets: Task[]) => {
            const node = document.querySelector(`[data-task-id="${targets[0].id}"]`);
            if (node) {
                setPropertyMenu({ kind, tasks: targets, anchor: node.getBoundingClientRect() });
            }
        },
        moveColumn: (direction) => {
            let index = cursorColumn + direction;
            while (index >= 0 && index < columns.length && columns[index].tasks.length === 0) {
                index += direction;
            }
            const target = columns[index]?.tasks[0];
            if (target) {
                setCursorId(target.id);
            }
        },
        enabled: !propertyMenu,
    });

    const targetsFor = (task: Task) => (selection.has(task.id) ? order.filter((item) => selection.has(item.id)) : [task]);

    return (
        <div className="sx-board" role="listbox" aria-label="Board" aria-multiselectable="true">
            {columns.map((column) => (
                <Column key={column.status} status={column.status} tasks={column.tasks} onAdd={() => addIn(column.status)}>
                    {column.tasks.map((task) => (
                        <Card
                            key={task.id}
                            task={task}
                            tasks={targetsFor(task)}
                            projects={projects}
                            tags={tags}
                            column={column.tasks}
                            hideProjectId={hideProjectId}
                            focused={task.id === cursorId}
                            selected={selection.has(task.id)}
                            onOpen={onOpen}
                            onClick={(event) => {
                                if (event.metaKey || event.ctrlKey || event.shiftKey) {
                                    const next = new Set(selection);
                                    next.has(task.id) ? next.delete(task.id) : next.add(task.id);
                                    setSelection(next);
                                } else {
                                    setCursorId(task.id);
                                    onOpen(task);
                                }
                            }}
                        />
                    ))}
                </Column>
            ))}
            <PropertyMenu request={propertyMenu} onClose={() => setPropertyMenu(null)} projects={projects} tags={tags} />
        </div>
    );
}
