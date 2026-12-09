import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { formatDue, formatDuration } from '@/lib/format';
import { projectPath } from '@/lib/projects';
import { useShortcuts } from '@/lib/shortcuts';
import { copyText, dueEntries, priorityEntries, projectEntries, statusEntries, tagEntries, taskMenu } from '@/lib/task-actions';
import { completeTasks, createTask, taskUrl, updateTasks, type OpenTask } from '@/lib/tasks';
import { rememberEntity } from '@/lib/recent';
import { setUi } from '@/lib/ui-store';
import { useAutosave } from '@/lib/use-autosave';
import type { MentionMap, Project, Tag, Task } from '@/types';
import { PropertyList, PropertyPill } from '@/ui/data';
import { MarkdownEditor } from '@/ui/markdown-editor';
import { LinkedEntities } from '@/components/linked-entities';
import { Timeline } from '@/components/timeline';
import { RECURRENCE_PRESETS as PRESETS } from '@/lib/activity-text';
import { DropdownMenu, type MenuEntry } from '@/ui/menu';
import { Dialog } from '@/ui/overlays';
import { Button, cx, Icon, IconButton, Input, LabelDot, PRIORITY_LABELS, PriorityIcon, STATUS_LABELS, StatusIcon } from '@/ui/primitives';
import { DueLabel } from './task-row';

function EditableTitle({ task }: { task: Task }) {
    const [editing, setEditing] = useState(false);
    const [value, setValue] = useState(task.title);
    const ref = useRef<HTMLTextAreaElement>(null);

    useEffect(() => setValue(task.title), [task.title]);
    useEffect(() => {
        if (editing) {
            ref.current?.focus();
            ref.current?.select();
        }
    }, [editing]);

    useShortcuts([{ id: 'detail-edit-title', keys: 'f2', label: 'Titel bearbeiten', group: 'Detailansicht', run: () => setEditing(true) }]);

    const save = () => {
        setEditing(false);
        if (value.trim() && value.trim() !== task.title) {
            updateTasks([task], { title: value.trim() }, { silent: true });
        } else {
            setValue(task.title);
        }
    };

    if (!editing) {
        return (
            <h1 className="title-1 sx-detail-title sx-editable" onClick={() => setEditing(true)} title="Bearbeiten (F2)">
                {task.title}
            </h1>
        );
    }

    return (
        <textarea
            ref={ref}
            className="title-1 sx-detail-title sx-title-input"
            value={value}
            rows={Math.max(1, Math.ceil(value.length / 38))}
            onChange={(event) => setValue(event.target.value.replace(/\n/g, ''))}
            onBlur={save}
            onKeyDown={(event) => {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    save();
                } else if (event.key === 'Escape') {
                    event.preventDefault();
                    event.stopPropagation();
                    setValue(task.title);
                    setEditing(false);
                }
            }}
        />
    );
}

function Description({ task, mentions }: { task: Task; mentions: MentionMap }) {
    return <DescriptionEditor key={task.id} task={task} mentions={mentions} />;
}

/** Live-preview description; autosaves after a pause and when leaving the task. */
function DescriptionEditor({ task, mentions }: { task: Task; mentions: MentionMap }) {
    const [value, setValue] = useState(task.description ?? '');
    const latestTask = useRef(task);
    latestTask.current = task;
    const focused = useRef(false);
    const { flush, reset } = useAutosave(value, (next) => updateTasks([latestTask.current], { description: next.trim() === '' ? null : next }, { silent: true }));

    useEffect(() => {
        const incoming = task.description ?? '';
        if (!focused.current && incoming !== value) {
            reset(incoming);
            setValue(incoming);
        }
        // Only react to changes from the server.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [task.description]);

    return (
        <MarkdownEditor
            variant="inline"
            value={value}
            mentions={mentions}
            placeholder="Beschreibung hinzufügen… [[ verknüpft Aufgaben und Docs"
            ariaLabel="Beschreibung"
            onChange={setValue}
            onFocus={() => {
                focused.current = true;
            }}
            onBlur={() => {
                focused.current = false;
                flush();
            }}
        />
    );
}

function RecurrenceDialog({ task, open, onClose }: { task: Task; open: boolean; onClose: () => void }) {
    const [rule, setRule] = useState(task.recurrence_rule ?? '');
    useEffect(() => setRule(task.recurrence_rule ?? ''), [task.recurrence_rule, open]);
    const save = () => {
        updateTasks([task], { recurrence_rule: rule.trim() || null });
        onClose();
    };

    return (
        <Dialog
            open={open}
            onOpenChange={(value) => !value && onClose()}
            title="Eigene Wiederholung"
            description="Regel im RRULE-Format, zum Beispiel FREQ=WEEKLY;BYDAY=MO,TH oder FREQ=MONTHLY;BYMONTHDAY=1."
            onConfirm={save}
            footer={
                <>
                    <Button variant="ghost" onClick={onClose}>
                        Abbrechen
                    </Button>
                    <Button variant="primary" onClick={save} shortcut="mod+enter">
                        Übernehmen
                    </Button>
                </>
            }
        >
            <Input label="Regel" autoFocus value={rule} onChange={(event) => setRule(event.target.value.toUpperCase())} placeholder="FREQ=WEEKLY;BYDAY=MO" />
        </Dialog>
    );
}

function Subtasks({ open }: { open: OpenTask }) {
    const [title, setTitle] = useState('');
    const { task, subtasks } = open;

    return (
        <div className="sx-detail-section">
            <div className="sx-section-row">
                <span className="micro sx-muted">UNTERAUFGABEN</span>
                {subtasks.length > 0 && <span className="micro sx-muted">{subtasks.filter((item) => item.status === 'done').length}/{subtasks.length}</span>}
            </div>
            {subtasks.map((subtask) => (
                <div key={subtask.id} className={cx('sx-subtask', (subtask.status === 'done' || subtask.status === 'canceled') && 'is-done', subtask.id.startsWith('draft-') && 'is-pending')}>
                    <button type="button" className="sx-status-btn" aria-label="Erledigt umschalten" onClick={() => completeTasks([subtask])}>
                        <StatusIcon status={subtask.status} />
                    </button>
                    <button type="button" className="sx-subtask-title" onClick={() => router.visit(window.location.pathname + `?open=${subtask.id}`, { preserveState: true, preserveScroll: true, only: ['openTask'] })}>
                        {subtask.title}
                    </button>
                    <DueLabel task={subtask} />
                </div>
            ))}
            <input
                className="sx-subtask-add"
                placeholder="Unteraufgabe hinzufügen"
                value={title}
                onChange={(event) => setTitle(event.target.value)}
                onKeyDown={(event) => {
                    if (event.key === 'Enter' && title.trim()) {
                        createTask({ title: title.trim(), parent_id: task.id, project_id: task.project_id });
                        setTitle('');
                    } else if (event.key === 'Escape') {
                        (event.target as HTMLInputElement).blur();
                    }
                }}
            />
        </div>
    );
}

function TaskTimeline({ open }: { open: OpenTask }) {
    return (
        <Timeline
            noun="task"
            comments={open.comments}
            activities={open.activities}
            mentions={open.mentions}
            onSend={(body, done) => router.post(`/tasks/${open.task.id}/comments`, { body }, { preserveScroll: true, preserveState: true, only: ['openTask', 'tasks'], onSuccess: done })}
        />
    );
}

/** The detail panel (420 px) for one task. */
export function TaskDetail({ open, projects, tags, onClose }: { open: OpenTask; projects: Project[]; tags: Tag[]; onClose: () => void }) {
    const { task } = open;
    useEffect(() => {
        rememberEntity({ type: 'task', id: task.id, title: task.title, subtitle: projectPath(task.project_id, projects) ?? 'Eingang', url: `/tasks/all?open=${task.id}`, icon: 'circle-check', closed: task.status === 'done' || task.status === 'canceled', trashed: false });
    }, [task, projects]);
    const [recurrenceDialog, setRecurrenceDialog] = useState(false);
    const project = projects.find((item) => item.id === task.project_id);
    const taskTags = tags.filter((tag) => task.tag_ids.includes(tag.id));
    const due = formatDue(task.due_date, task.due_time);
    const overdue = task.due_date && task.status !== 'done' && new Date(task.due_date) < new Date(new Date().toDateString());

    const recurrenceItems: MenuEntry[] = [
        ...PRESETS.map((preset) => ({ label: preset.label, checked: task.recurrence_rule === preset.value ? true : undefined, onSelect: () => updateTasks([task], { recurrence_rule: preset.value, ...(task.due_date ? {} : { due_date: new Date().toISOString().slice(0, 10) }) }) })),
        { label: 'Eigene Regel…', icon: 'pencil', onSelect: () => setRecurrenceDialog(true) },
        { type: 'separator' },
        { label: 'Vom Fälligkeitsdatum aus', checked: task.recurrence_mode === 'fixed', onSelect: () => updateTasks([task], { recurrence_mode: 'fixed' }) },
        { label: 'Ab Erledigung', checked: task.recurrence_mode === 'after_completion', onSelect: () => updateTasks([task], { recurrence_mode: 'after_completion' }) },
        { type: 'separator' },
        { label: 'Nicht wiederholen', icon: 'x', onSelect: () => updateTasks([task], { recurrence_rule: null }) },
    ];

    return (
        <div className="sx-detail" data-overlay-scope="detail">
            <div className="sx-detail-top">
                <span className="sx-detail-context">{projectPath(task.project_id, projects) ?? 'Eingang'}</span>
                {open.parent && (
                    <button type="button" className="sx-crumb-btn" onClick={() => router.visit(window.location.pathname + `?open=${open.parent!.id}`, { preserveState: true, only: ['openTask'] })}>
                        <Icon name="corner-down-right" size={12} /> {open.parent.title}
                    </button>
                )}
                <span className="sx-grow" />
                <IconButton icon="link" label="Link kopieren" shortcut="⇧C" size="sm" onClick={() => copyText(taskUrl(task.id), 'Link kopiert')} />
                <DropdownMenu align="end" items={taskMenu([task], { projects, tags })} trigger={<IconButton icon="ellipsis" label="Mehr" size="sm" />} />
                <IconButton icon="x" label="Schließen" shortcut="Esc" size="sm" onClick={onClose} />
            </div>
            <EditableTitle task={task} />
            <PropertyList
                rows={[
                    { label: 'Status', value: <DropdownMenu items={statusEntries([task])} trigger={<PropertyPill lead={<StatusIcon status={task.status} size={12} />} label={STATUS_LABELS[task.status]} shortcut="S" />} /> },
                    { label: 'Priorität', value: <DropdownMenu items={priorityEntries([task])} trigger={<PropertyPill lead={<PriorityIcon priority={task.priority} size={12} />} label={task.priority === 'none' ? undefined : PRIORITY_LABELS[task.priority]} placeholder="Keine" shortcut="P" />} /> },
                    { label: 'Fällig', value: <DropdownMenu items={dueEntries([task])} trigger={<PropertyPill icon="calendar-days" label={due ?? undefined} placeholder="Datum setzen" shortcut="D" tone={overdue ? 'danger' : undefined} />} /> },
                    { label: 'Dauer', value: <PropertyPill icon="timer" label={formatDuration(task.duration_minutes) ?? undefined} placeholder="Dauer schätzen" onClick={() => setUi({ datePicker: { tasks: [task] } })} /> },
                    { label: 'Wiederholung', value: <DropdownMenu items={recurrenceItems} trigger={<PropertyPill icon="repeat" label={task.recurrence_label ?? undefined} placeholder="Nicht" />} /> },
                    {
                        label: 'Projekt',
                        value: (
                            <DropdownMenu
                                items={projectEntries([task], projects)}
                                width={280}
                                trigger={<PropertyPill lead={project ? project.emoji ? <span>{project.emoji}</span> : <LabelDot color={project.color} /> : <Icon name="inbox" size={12} />} label={project ? projectPath(project.id, projects) ?? project.name : 'Eingang'} shortcut="M" />}
                            />
                        ),
                    },
                    {
                        label: 'Labels',
                        value: (
                            <DropdownMenu
                                items={tagEntries([task], tags, projects)}
                                trigger={<PropertyPill icon={taskTags.length ? undefined : 'tag'} lead={taskTags.length ? <span className="sx-tag-dots">{taskTags.map((tag) => <LabelDot key={tag.id} color={tag.color} size={6} />)}</span> : undefined} label={taskTags.map((tag) => tag.name).join(', ') || undefined} placeholder="Label hinzufügen" shortcut="shift+L" />}
                            />
                        ),
                    },
                ]}
            />
            <div className="sx-detail-section">
                <span className="micro sx-muted">BESCHREIBUNG</span>
                <Description task={task} mentions={open.mentions} />
            </div>
            <Subtasks open={open} />
            <LinkedEntities links={open.links} />
            <TaskTimeline open={open} />
            <RecurrenceDialog task={task} open={recurrenceDialog} onClose={() => setRecurrenceDialog(false)} />
        </div>
    );
}
