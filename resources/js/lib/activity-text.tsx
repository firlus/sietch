import type { ReactNode } from 'react';
import { formatDay, formatDuration } from '@/lib/format';
import { TYPE_LABELS } from '@/lib/link-actions';
import type { EntityRef, Task } from '@/types';
import { Avatar, Icon, PRIORITY_LABELS, STATUS_LABELS } from '@/ui/primitives';

export type Activity = { id: string; event: string; changes: Record<string, { from: unknown; to: unknown }> | null; actor: { type: 'user' | 'agent' | 'system'; name: string }; created_at: string };

export const RECURRENCE_PRESETS: Array<{ value: string; label: string }> = [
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
    folder_id: 'Ordner',
    is_archived: 'Archiviert',
    body: 'Inhalt',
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
        return RECURRENCE_PRESETS.find((preset) => preset.value === value)?.label ?? String(value);
    }
    if (Array.isArray(value)) {
        return value.join(', ');
    }

    return String(value);
}

export type ActivityNoun = 'task' | 'doc' | 'mail';

/** One history line; `noun` names the subject (task, doc or mail). */
export function describeActivity(activity: Activity, noun: ActivityNoun = 'task'): ReactNode {
    const subject = noun === 'doc' ? 'das Doc' : noun === 'mail' ? 'die Mail' : 'die Aufgabe';
    switch (activity.event) {
        case 'received':
            return 'hat die Mail empfangen';
        case 'sent':
            return 'hat die Mail gesendet';
        case 'created':
            return `hat ${subject} angelegt`;
        case 'completed':
            return `hat ${subject} erledigt`;
        case 'completed_occurrence': {
            const to = activity.changes?.due_date?.to;
            return <>hat eine Wiederholung erledigt{to ? <> · weiter am {formatDay(String(to))}</> : null}</>;
        }
        case 'deleted':
            return `hat ${subject} in den Papierkorb gelegt`;
        case 'restored':
            return `hat ${subject} wiederhergestellt`;
        case 'linked':
        case 'unlinked': {
            const target = activity.changes?.target?.to as { type?: EntityRef['type']; title?: string } | undefined;
            const label = target?.type ? TYPE_LABELS[target.type] : 'Eintrag';

            return activity.event === 'linked' ? <>hat {label} „{target?.title}“ verknüpft</> : <>hat die Verknüpfung zu „{target?.title}“ entfernt</>;
        }
    }
    const changes = Object.entries(activity.changes ?? {});
    if (changes.length === 0) {
        return `hat ${subject} geändert`;
    }

    return (
        <>
            {changes.map(([field, change], index) => (
                <span key={field}>
                    {index > 0 && ' · '}
                    {field === 'body' ? (
                        <>hat den Inhalt bearbeitet</>
                    ) : field === 'description' || field === 'title' ? (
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

export function ActorMark({ actor }: { actor: { type: 'user' | 'agent' | 'system'; name: string } }) {
    if (actor.type === 'system') {
        return (
            <span className="sx-agent-mark" title={actor.name}>
                <Icon name="mail" size={12} />
            </span>
        );
    }

    return actor.type === 'agent' ? (
        <span className="sx-agent-mark" title={`Agent: ${actor.name}`}>
            <Icon name="bot" size={12} />
        </span>
    ) : (
        <Avatar name={actor.name} size={16} />
    );
}

