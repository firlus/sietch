import { usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { projectPath } from '@/lib/projects';
import { projectPickerEntries } from '@/lib/task-actions';
import { createTask, type TaskChanges } from '@/lib/tasks';
import { createTaskFromMail } from '@/lib/mails';
import { setUi, useUi } from '@/lib/ui-store';
import { addDays, formatDay, isoDate, today } from '@/lib/format';
import { PRIORITIES, type Priority } from '@/types';
import { DropdownMenu, type MenuEntry } from '@/ui/menu';
import { Dialog } from '@/ui/overlays';
import { PropertyPill } from '@/ui/data';
import { Button, Input, LabelDot, PRIORITY_LABELS, PriorityIcon } from '@/ui/primitives';

/**
 * Quick capture from anywhere (C outside a list, Q everywhere). Defaults come
 * from the current context (project, parent task).
 */
export function NewTaskDialog() {
    const state = useUi((ui) => ui.newTask);
    const projects = usePage().props.projects ?? [];
    const [title, setTitle] = useState('');
    const [fields, setFields] = useState<TaskChanges>({});
    const fromMail = state?.defaults.from_mail_id as string | undefined;

    useEffect(() => {
        if (state) {
            const { title: defaultTitle, from_mail_id: _mail, ...defaults } = state.defaults as TaskChanges & { title?: string; from_mail_id?: string };
            setTitle(defaultTitle ?? '');
            setFields(defaults);
        }
    }, [state]);

    const close = () => setUi({ newTask: null });
    const submit = (keepOpen = false) => {
        if (!title.trim()) {
            return;
        }
        if (fromMail) {
            createTaskFromMail(fromMail, { ...fields, title: title.trim() });
        } else {
            createTask({ ...fields, title: title.trim() });
        }
        if (keepOpen) {
            setTitle('');
        } else {
            close();
        }
    };

    const projectItems = projectPickerEntries(projects, fields.project_id ?? null, (projectId) => setFields({ ...fields, project_id: projectId }));
    const start = today();
    const dueItems: MenuEntry[] = [
        { label: 'Heute', icon: 'calendar', onSelect: () => setFields({ ...fields, due_date: isoDate(start) }) },
        { label: 'Morgen', icon: 'calendar-days', onSelect: () => setFields({ ...fields, due_date: isoDate(addDays(start, 1)) }) },
        { label: 'In einer Woche', icon: 'calendar-days', onSelect: () => setFields({ ...fields, due_date: isoDate(addDays(start, 7)) }) },
        { type: 'separator' },
        { label: 'Kein Datum', icon: 'x', onSelect: () => setFields({ ...fields, due_date: null }) },
    ];
    const priorityItems: MenuEntry[] = PRIORITIES.map((priority: Priority) => ({ label: PRIORITY_LABELS[priority], lead: <PriorityIcon priority={priority} />, onSelect: () => setFields({ ...fields, priority }) }));
    const project = projects.find((item) => item.id === fields.project_id);

    return (
        <Dialog
            open={!!state}
            onOpenChange={(open) => !open && close()}
            title={fromMail ? 'Aufgabe aus Mail' : fields.parent_id ? 'Neue Unteraufgabe' : 'Neue Aufgabe'}
            description={fromMail ? 'Die Aufgabe nennt die Mail und ist mit ihr verknüpft.' : undefined}
            width={520}
            onConfirm={() => submit()}
            footer={
                <>
                    <span className="sx-muted small sx-grow">
                        <span className="sx-kbd-inline">Shift+Enter</span> legt an und bleibt offen
                    </span>
                    <Button variant="primary" onClick={() => submit()} shortcut="enter" disabled={!title.trim()}>
                        Anlegen
                    </Button>
                </>
            }
        >
            <Input
                autoFocus
                size="lg"
                aria-label="Titel"
                placeholder="Was ist zu tun?"
                value={title}
                onChange={(event) => setTitle(event.target.value)}
                onKeyDown={(event) => {
                    if (event.key === 'Enter' && !event.metaKey && !event.ctrlKey) {
                        event.preventDefault();
                        submit(event.shiftKey);
                    }
                }}
            />
            <div className="sx-pill-row">
                <DropdownMenu items={projectItems} trigger={<PropertyPill lead={project ? project.emoji ? <span>{project.emoji}</span> : <LabelDot color={project.color} /> : undefined} icon="inbox" label={project ? projectPath(project.id, projects) ?? project.name : 'Eingang'} />} />
                <DropdownMenu items={dueItems} trigger={<PropertyPill icon="calendar-days" label={fields.due_date ? formatDay(fields.due_date) : undefined} placeholder="Fällig" />} />
                <DropdownMenu items={priorityItems} trigger={<PropertyPill lead={<PriorityIcon priority={fields.priority ?? 'none'} size={12} />} label={fields.priority && fields.priority !== 'none' ? PRIORITY_LABELS[fields.priority] : undefined} placeholder="Priorität" />} />
            </div>
        </Dialog>
    );
}
