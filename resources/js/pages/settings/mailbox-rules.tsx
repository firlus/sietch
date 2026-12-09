import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import SettingsLayout from '@/layouts/settings-layout';
import { useDragSource, useDropZone } from '@/lib/dnd';
import { projectPath } from '@/lib/projects';
import { projectPickerEntries } from '@/lib/task-actions';
import type { Project } from '@/types';
import { PropertyPill } from '@/ui/data';
import { DropdownMenu, type MenuEntry } from '@/ui/menu';
import { SegmentedControl } from '@/ui/navigation';
import { toast } from '@/ui/overlays';
import { Button, cx, Icon, IconButton, Input, LabelDot } from '@/ui/primitives';

type Rule = { id: string; field: 'from' | 'to'; pattern: string; project_id: string; position: number };
type MailboxInfo = { id: string; name: string; email: string; project_id: string | null };

const options = { preserveScroll: true, preserveState: true } as const;

function offerApply(mailboxId: string): void {
    toast({
        title: 'Regel gespeichert',
        description: 'Neue Mails werden danach zugeordnet.',
        action: 'Auf vorhandene Mails anwenden',
        onAction: () => router.post(`/settings/mailboxes/${mailboxId}/rules/apply`, {}, options),
    });
}

function ProjectPick({ projectId, onPick, placeholder = 'Projekt wählen' }: { projectId: string | null; onPick: (id: string) => void; placeholder?: string }) {
    const { projects = [] } = usePage().props;
    const project = projects.find((item) => item.id === projectId);
    const items = projectPickerEntries(projects, projectId, (id) => id && onPick(id)).filter((entry) => !('label' in entry && entry.label === 'Eingang') && !('type' in entry && entry.type === 'separator'));

    return (
        <DropdownMenu
            items={items}
            trigger={<PropertyPill lead={project ? project.emoji ? <span>{project.emoji}</span> : <LabelDot color={project.color} /> : undefined} icon="folder-kanban" label={project ? projectPath(project.id, projects) ?? project.name : undefined} placeholder={placeholder} />}
        />
    );
}

function RuleRow({ rule, mailbox, rules, index }: { rule: Rule; mailbox: MailboxInfo; rules: Rule[]; index: number }) {
    const [pattern, setPattern] = useState(rule.pattern);
    const [error, setError] = useState<string | undefined>();
    const base = `/settings/mailboxes/${mailbox.id}/rules/${rule.id}`;
    const update = (data: Partial<Rule>) =>
        router.patch(base, data, {
            ...options,
            onError: (errors) => setError(errors.pattern),
            onSuccess: () => {
                setError(undefined);
                offerApply(mailbox.id);
            },
        });
    const move = (data: { before?: string; after?: string }) => router.post(`${base}/move`, data, { ...options, onSuccess: () => offerApply(mailbox.id) });

    const drag = useDragSource(`rule:${rule.id}`, { type: 'mailbox_rule', id: rule.id, label: rule.pattern });
    const drop = useDropZone(`rule-drop:${rule.id}`, {
        accepts: (data) => data.type === 'mailbox_rule' && data.id !== rule.id,
        zones: ['before', 'after'],
        onDrop: (data, zone) => data.type === 'mailbox_rule' && router.post(`/settings/mailboxes/${mailbox.id}/rules/${data.id}/move`, zone === 'before' ? { before: rule.id } : { after: rule.id }, { ...options, onSuccess: () => offerApply(mailbox.id) }),
    });
    const menu: MenuEntry[] = [
        { label: 'Nach oben', icon: 'arrow-up', disabled: index === 0, onSelect: () => move({ before: rules[index - 1].id }) },
        { label: 'Nach unten', icon: 'arrow-down', disabled: index === rules.length - 1, onSelect: () => move({ after: rules[index + 1].id }) },
        { type: 'separator' },
        { label: 'Löschen', icon: 'trash-2', danger: true, onSelect: () => router.delete(base, options) },
    ];

    return (
        <div ref={drop.setNodeRef}>
            {drop.zone === 'before' && <div className="sx-side-drop-line" />}
            <div className={cx('sx-rule-row', drag.isDragging && 'is-dragging')}>
                <span ref={drag.setNodeRef} {...drag.dragProps} className="sx-rule-grip" aria-label="Ziehen zum Sortieren">
                    <Icon name="grip-vertical" size={14} />
                </span>
                <span className="sx-rule-index">{index + 1}.</span>
                <SegmentedControl
                    size="sm"
                    value={rule.field}
                    onChange={(value) => update({ field: value as Rule['field'] })}
                    options={[
                        { value: 'from', label: 'Absender' },
                        { value: 'to', label: 'Empfänger' },
                    ]}
                />
                <Input
                    id={`rule-${rule.id}`}
                    value={pattern}
                    error={error}
                    onChange={(event) => setPattern(event.target.value)}
                    onBlur={() => pattern.trim().toLowerCase() !== rule.pattern && update({ pattern })}
                    onKeyDown={(event) => event.key === 'Enter' && (event.currentTarget as HTMLInputElement).blur()}
                />
                <Icon name="arrow-up-right" size={14} className="sx-muted" />
                <ProjectPick projectId={rule.project_id} onPick={(projectId) => update({ project_id: projectId })} />
                <DropdownMenu align="end" items={menu} trigger={<IconButton icon="ellipsis" label="Regel" size="sm" />} />
            </div>
            {drop.zone === 'after' && <div className="sx-side-drop-line" />}
        </div>
    );
}

function NewRule({ mailbox }: { mailbox: MailboxInfo }) {
    const [field, setField] = useState<Rule['field']>('from');
    const [pattern, setPattern] = useState('');
    const [projectId, setProjectId] = useState<string | null>(null);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const add = () =>
        router.post(`/settings/mailboxes/${mailbox.id}/rules`, { field, pattern, project_id: projectId }, {
            ...options,
            onError: (next) => setErrors(next),
            onSuccess: () => {
                setPattern('');
                setErrors({});
                offerApply(mailbox.id);
            },
        });

    return (
        <div className="sx-rule-row sx-rule-new">
            <span className="sx-rule-grip" />
            <span className="sx-rule-index">
                <Icon name="plus" size={14} />
            </span>
            <SegmentedControl
                size="sm"
                value={field}
                onChange={(value) => setField(value as Rule['field'])}
                options={[
                    { value: 'from', label: 'Absender' },
                    { value: 'to', label: 'Empfänger' },
                ]}
            />
            <Input id="rule-new" placeholder="name@firma.de oder *@firma.de" value={pattern} error={errors.pattern} onChange={(event) => setPattern(event.target.value)} onKeyDown={(event) => event.key === 'Enter' && add()} />
            <Icon name="arrow-up-right" size={14} className="sx-muted" />
            <ProjectPick projectId={projectId} onPick={setProjectId} />
            <Button size="sm" variant="primary" disabled={pattern.trim() === '' || projectId === null} onClick={add}>
                Hinzufügen
            </Button>
            {errors.project_id && <span className="sx-field-hint is-error">{errors.project_id}</span>}
        </div>
    );
}

export default function MailboxRules({ mailbox, rules }: { mailbox: MailboxInfo; rules: Rule[] }) {
    const { projects = [] } = usePage().props;
    const fallback: Project | undefined = projects.find((project) => project.id === mailbox.project_id);

    return (
        <SettingsLayout title="Postfächer" active="mailboxes">
            <section className="sx-section">
                <div className="sx-section-head">
                    <Button size="sm" icon="arrow-left" onClick={() => router.visit('/settings/mailboxes')} className="sx-back">
                        Postfächer
                    </Button>
                    <h2 className="title-2" style={{ margin: 0 }}>
                        Regeln für {mailbox.name}
                    </h2>
                    <p>Eingehende Mails kommen in das Projekt der ersten passenden Regel. Die erste passende Regel gewinnt; von Hand zugeordnete Mails bleiben, wo sie sind.</p>
                </div>
                <div className="sx-rule-list">
                    {rules.map((rule, index) => (
                        <RuleRow key={rule.id} rule={rule} rules={rules} index={index} mailbox={mailbox} />
                    ))}
                    <NewRule mailbox={mailbox} />
                    <div className="sx-rule-row sx-rule-fallback">
                        <span className="sx-rule-grip" />
                        <span className="sx-rule-index" />
                        <span>
                            Sonst: {fallback ? <>Standardprojekt „{projectPath(fallback.id, projects) ?? fallback.name}“</> : 'Eingang'}
                        </span>
                    </div>
                </div>
                <div className="sx-form-actions">
                    <Button size="sm" icon="refresh-cw" onClick={() => router.post(`/settings/mailboxes/${mailbox.id}/rules/apply`, {}, options)}>
                        Auf vorhandene Mails anwenden
                    </Button>
                </div>
            </section>
        </SettingsLayout>
    );
}
