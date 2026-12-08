import { router } from '@inertiajs/react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import ReactMarkdown from 'react-markdown';
import remarkGfm from 'remark-gfm';
import { formatDay, formatDue, formatDuration, formatTimestamp } from '@/lib/format';
import { projectPath } from '@/lib/projects';
import { useShortcuts } from '@/lib/shortcuts';
import { copyText, dueEntries, priorityEntries, projectEntries, statusEntries, tagEntries, taskMenu } from '@/lib/task-actions';
import { completeTasks, createTask, taskUrl, updateTasks, type OpenTask } from '@/lib/tasks';
import { setUi } from '@/lib/ui-store';
import type { Project, Tag, Task } from '@/types';
import { PropertyList, PropertyPill } from '@/ui/data';
import { DropdownMenu, type MenuEntry } from '@/ui/menu';
import { Dialog } from '@/ui/overlays';
import { Avatar, Button, cx, Icon, IconButton, Input, LabelDot, PRIORITY_LABELS, PriorityIcon, STATUS_LABELS, StatusIcon } from '@/ui/primitives';
import { DueLabel } from './task-row';

const PRESETS: Array<{ value: string; label: string }> = [
    { value: 'FREQ=DAILY', label: 'Täglich' },
    { value: 'FREQ=WEEKLY;BYDAY=MO,TU,WE,TH,FR', label: 'An Werktagen' },
    { value: 'FREQ=WEEKLY', label: 'Wöchentlich' },
    { value: 'FREQ=WEEKLY;INTERVAL=2', label: 'Alle 2 Wochen' },
    { value: 'FREQ=MONTHLY', label: 'Monatlich' },
    { value: 'FREQ=MONTHLY;INTERVAL=3', label: 'Vierteljährlich' },
    { value: 'FREQ=YEARLY', label: 'Jährlich' },
];

const FIELD_LABELS: Record<string, string> = {
    title: 'Titel',
    description: 'Beschreibung',
    status: 'Status',
    priority: 'Priorität',
    project_id: 'Projekt',
    parent_id: 'Übergeordnet',
    due_date: 'Fällig',
    due_time: 'Uhrzeit',
    start_date: 'Start',
    duration_minutes: 'Dauer',
    recurrence_rule: 'Wiederholung',
    recurrence_mode: 'Wiederholungsart',
    tags: 'Labels',
};

function describeValue(field: string, value: unknown): string {
    if (value === null || value === undefined || value === '' || (Array.isArray(value) && value.length === 0)) {
        return '–';
    }
    if (field === 'status') {
        return STATUS_LABELS[value as Task['status']] ?? String(value);
    }
    if (field === 'priority') {
        return PRIORITY_LABELS[value as Task['priority']] ?? String(value);
    }
    if (field === 'due_date' || field === 'start_date') {
        return formatDay(String(value));
    }
    if (field === 'duration_minutes') {
        return formatDuration(Number(value)) ?? '–';
    }
    if (field === 'recurrence_rule') {
        return PRESETS.find((preset) => preset.value === value)?.label ?? String(value);
    }
    if (Array.isArray(value)) {
        return value.join(', ');
    }

    return String(value);
}

function describeActivity(activity: OpenTask['activities'][number]): ReactNode {
    switch (activity.event) {
        case 'created':
            return 'hat die Aufgabe angelegt';
        case 'completed':
            return 'hat die Aufgabe erledigt';
        case 'completed_occurrence': {
            const to = activity.changes?.due_date?.to;
            return <>hat eine Wiederholung erledigt{to ? <> · weiter am {formatDay(String(to))}</> : null}</>;
        }
        case 'deleted':
            return 'hat die Aufgabe in den Papierkorb gelegt';
        case 'restored':
            return 'hat die Aufgabe wiederhergestellt';
    }
    const changes = Object.entries(activity.changes ?? {});
    if (changes.length === 0) {
        return 'hat die Aufgabe geändert';
    }

    return (
        <>
            {changes.map(([field, change], index) => (
                <span key={field}>
                    {index > 0 && ' · '}
                    {field === 'description' || field === 'title' ? (
                        <>{FIELD_LABELS[field]} geändert</>
                    ) : (
                        <>
                            {FIELD_LABELS[field] ?? field}: {describeValue(field, change.from)} → <b>{describeValue(field, change.to)}</b>
                        </>
                    )}
                </span>
            ))}
        </>
    );
}

function ActorMark({ actor }: { actor: { type: 'user' | 'agent'; name: string } }) {
    return actor.type === 'agent' ? (
        <span className="sx-agent-mark" title={`Agent: ${actor.name}`}>
            <Icon name="bot" size={12} />
        </span>
    ) : (
        <Avatar name={actor.name} size={16} />
    );
}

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

function Description({ task }: { task: Task }) {
    const [editing, setEditing] = useState(false);
    const [value, setValue] = useState(task.description ?? '');

    useEffect(() => setValue(task.description ?? ''), [task.description]);

    const save = () => {
        setEditing(false);
        if ((value.trim() || null) !== (task.description ?? null)) {
            updateTasks([task], { description: value.trim() || null }, { silent: true });
        }
    };

    if (editing) {
        return (
            <div className="sx-detail-editor">
                <textarea
                    className="sx-textarea reading"
                    autoFocus
                    rows={Math.max(6, value.split('\n').length + 1)}
                    value={value}
                    placeholder="Notizen, Links, Checklisten. Markdown wird unterstützt."
                    onChange={(event) => setValue(event.target.value)}
                    onKeyDown={(event) => {
                        if (event.key === 'Enter' && (event.metaKey || event.ctrlKey)) {
                            event.preventDefault();
                            save();
                        } else if (event.key === 'Escape') {
                            event.preventDefault();
                            event.stopPropagation();
                            setValue(task.description ?? '');
                            setEditing(false);
                        }
                    }}
                />
                <div className="sx-form-actions">
                    <Button size="sm" variant="primary" shortcut="mod+enter" onClick={save}>
                        Speichern
                    </Button>
                    <Button size="sm" variant="ghost" shortcut="esc" onClick={() => setEditing(false)}>
                        Abbrechen
                    </Button>
                </div>
            </div>
        );
    }

    return task.description ? (
        <div className="sx-markdown reading sx-editable" onDoubleClick={() => setEditing(true)}>
            <ReactMarkdown remarkPlugins={[remarkGfm]}>{task.description}</ReactMarkdown>
            <button type="button" className="sx-link sx-edit-link" onClick={() => setEditing(true)}>
                Bearbeiten
            </button>
        </div>
    ) : (
        <button type="button" className="sx-placeholder-btn" onClick={() => setEditing(true)}>
            Beschreibung hinzufügen…
        </button>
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
                    <button type="button" className="sx-subtask-title" onClick={() => router.visit(window.location.pathname + `?open=${subtask.key}`, { preserveState: true, preserveScroll: true, only: ['openTask'] })}>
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

function Timeline({ open }: { open: OpenTask }) {
    const [body, setBody] = useState('');
    const entries = [
        ...open.comments.map((comment) => ({ kind: 'comment' as const, at: comment.created_at, comment })),
        ...open.activities.map((activity) => ({ kind: 'activity' as const, at: activity.created_at, activity })),
    ].sort((a, b) => a.at.localeCompare(b.at));

    const send = () => {
        if (!body.trim()) {
            return;
        }
        router.post(`/tasks/${open.task.id}/comments`, { body: body.trim() }, { preserveScroll: true, preserveState: true, only: ['openTask', 'tasks'], onSuccess: () => setBody('') });
    };

    return (
        <div className="sx-detail-section">
            <span className="micro sx-muted">VERLAUF</span>
            {entries.map((entry) =>
                entry.kind === 'comment' ? (
                    <div key={entry.comment.id} className="sx-comment">
                        <div className="sx-activity">
                            <ActorMark actor={entry.comment.actor} />
                            <span>
                                <b>{entry.comment.actor.name}</b>
                            </span>
                            <span className="sx-muted">{formatTimestamp(entry.comment.created_at)}</span>
                        </div>
                        <div className="sx-markdown sx-comment-body">
                            <ReactMarkdown remarkPlugins={[remarkGfm]}>{entry.comment.body}</ReactMarkdown>
                        </div>
                    </div>
                ) : (
                    <div key={entry.activity.id} className="sx-activity">
                        <ActorMark actor={entry.activity.actor} />
                        <span>
                            <b>{entry.activity.actor.name}</b> {describeActivity(entry.activity)}
                        </span>
                        <span className="sx-muted">{formatTimestamp(entry.activity.created_at)}</span>
                    </div>
                ),
            )}
            <div className="sx-composer">
                <textarea
                    className="sx-textarea"
                    rows={2}
                    placeholder="Kommentar schreiben…"
                    value={body}
                    onChange={(event) => setBody(event.target.value)}
                    onKeyDown={(event) => {
                        if (event.key === 'Enter' && (event.metaKey || event.ctrlKey)) {
                            event.preventDefault();
                            send();
                        }
                    }}
                />
                <Button size="sm" variant="secondary" shortcut="mod+enter" onClick={send} disabled={!body.trim()}>
                    Senden
                </Button>
            </div>
        </div>
    );
}

/** The detail panel (420 px) for one task. */
export function TaskDetail({ open, projects, tags, onClose }: { open: OpenTask; projects: Project[]; tags: Tag[]; onClose: () => void }) {
    const { task } = open;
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
                <span className="sx-row-id">{task.key}</span>
                {open.parent && (
                    <button type="button" className="sx-crumb-btn" onClick={() => router.visit(window.location.pathname + `?open=${open.parent!.key}`, { preserveState: true, only: ['openTask'] })}>
                        <Icon name="corner-down-right" size={12} /> {open.parent.title}
                    </button>
                )}
                <span className="sx-grow" />
                <IconButton icon="link" label="Link kopieren" shortcut="⇧C" size="sm" onClick={() => copyText(taskUrl(task.key), 'Link kopiert')} />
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
                                trigger={<PropertyPill icon={taskTags.length ? undefined : 'tag'} lead={taskTags.length ? <span className="sx-tag-dots">{taskTags.map((tag) => <LabelDot key={tag.id} color={tag.color} size={6} />)}</span> : undefined} label={taskTags.map((tag) => tag.name).join(', ') || undefined} placeholder="Label hinzufügen" shortcut="L" />}
                            />
                        ),
                    },
                ]}
            />
            <div className="sx-detail-section">
                <span className="micro sx-muted">BESCHREIBUNG</span>
                <Description task={task} />
            </div>
            <Subtasks open={open} />
            <Timeline open={open} />
            <RecurrenceDialog task={task} open={recurrenceDialog} onClose={() => setRecurrenceDialog(false)} />
        </div>
    );
}
