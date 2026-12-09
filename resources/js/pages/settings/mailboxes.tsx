import { router, useForm, usePage } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import SettingsLayout from '@/layouts/settings-layout';
import { formatTimestamp } from '@/lib/format';
import { projectPath } from '@/lib/projects';
import { projectPickerEntries } from '@/lib/task-actions';
import type { MailboxSettings, MailEncryption } from '@/types';
import { EmptyState, PropertyPill } from '@/ui/data';
import { DropdownMenu } from '@/ui/menu';
import { SegmentedControl } from '@/ui/navigation';
import { Dialog } from '@/ui/overlays';
import { Badge, Button, IconButton, Input, LabelDot } from '@/ui/primitives';

type MailboxForm = {
    id: string | null;
    name: string;
    email: string;
    from_name: string;
    imap_host: string;
    imap_port: number;
    imap_encryption: MailEncryption;
    imap_username: string;
    imap_password: string;
    smtp_host: string;
    smtp_port: number;
    smtp_encryption: MailEncryption;
    smtp_username: string;
    smtp_password: string;
    project_id: string | null;
};

const IMAP_PORTS: Record<MailEncryption, number> = { ssl: 993, starttls: 143, none: 143 };
const SMTP_PORTS: Record<MailEncryption, number> = { ssl: 465, starttls: 587, none: 25 };
const ENCRYPTION_OPTIONS = [
    { value: 'ssl', label: 'SSL/TLS' },
    { value: 'starttls', label: 'STARTTLS' },
    { value: 'none', label: 'Keine' },
];

function emptyForm(): MailboxForm {
    return {
        id: null,
        name: '',
        email: '',
        from_name: '',
        imap_host: '',
        imap_port: 993,
        imap_encryption: 'ssl',
        imap_username: '',
        imap_password: '',
        smtp_host: '',
        smtp_port: 465,
        smtp_encryption: 'ssl',
        smtp_username: '',
        smtp_password: '',
        project_id: null,
    };
}

function formFor(mailbox: MailboxSettings): MailboxForm {
    return {
        ...emptyForm(),
        ...mailbox,
        from_name: mailbox.from_name ?? '',
        smtp_username: mailbox.smtp_username ?? '',
        imap_password: '',
        smtp_password: '',
    };
}

export default function Mailboxes({ mailboxSettings }: { mailboxSettings: MailboxSettings[] }) {
    const { projects = [] } = usePage().props;
    const [editing, setEditing] = useState<MailboxForm | null>(null);
    const [deleting, setDeleting] = useState<MailboxSettings | null>(null);

    return (
        <SettingsLayout title="Postfächer" active="mailboxes">
            <section className="sx-section">
                <div className="sx-section-head">
                    <h2 className="title-2" style={{ margin: 0 }}>
                        Postfächer
                    </h2>
                    <p>IMAP und SMTP. Mails landen im Standardprojekt des Postfachs, sonst im Eingang; Regeln je Postfach gehen vor.</p>
                </div>
                {mailboxSettings.length === 0 ? (
                    <EmptyState icon="mail" title="Noch kein Postfach" description="Verbinde ein Postfach, um Mails in Sietch zu lesen, zu beantworten und Projekten zuzuordnen." action="Postfach verbinden" onAction={() => setEditing(emptyForm())} />
                ) : (
                    <>
                        {mailboxSettings.map((mailbox) => {
                            const project = projects.find((item) => item.id === mailbox.project_id);

                            return (
                                <div key={mailbox.id} className="sx-setting-row">
                                    <div>
                                        <div className="body-medium">
                                            {mailbox.name} <span className="sx-muted">· {mailbox.email}</span>
                                        </div>
                                        <p>
                                            {project ? <>Standardprojekt: {projectPath(project.id, projects) ?? project.name}</> : 'Ohne Standardprojekt (Eingang)'}
                                            {mailbox.last_synced_at && <> · Zuletzt synchronisiert {formatTimestamp(mailbox.last_synced_at)}</>}
                                        </p>
                                        {mailbox.last_error && (
                                            <p>
                                                <Badge tone="danger" icon="circle-alert">
                                                    {mailbox.last_error}
                                                </Badge>
                                            </p>
                                        )}
                                    </div>
                                    <div className="sx-form-actions">
                                        <Button size="sm" onClick={() => router.visit(`/settings/mailboxes/${mailbox.id}/rules`)}>
                                            Regeln
                                        </Button>
                                        <IconButton icon="pencil" label="Bearbeiten" size="sm" onClick={() => setEditing(formFor(mailbox))} />
                                        <IconButton icon="trash-2" label="Entfernen" size="sm" onClick={() => setDeleting(mailbox)} />
                                    </div>
                                </div>
                            );
                        })}
                        <div className="sx-form-actions">
                            <Button icon="plus" onClick={() => setEditing(emptyForm())}>
                                Postfach verbinden
                            </Button>
                        </div>
                    </>
                )}
            </section>

            {editing && <MailboxDialog key={editing.id ?? 'new'} initial={editing} onClose={() => setEditing(null)} />}

            <Dialog
                open={deleting !== null}
                onOpenChange={(open) => !open && setDeleting(null)}
                title={`„${deleting?.name}“ entfernen?`}
                description="Sietch vergisst das Postfach und alle daraus synchronisierten Mails. Auf dem Server bleibt alles erhalten."
                onConfirm={() => deleting && router.delete(`/settings/mailboxes/${deleting.id}`, { preserveScroll: true, onSuccess: () => setDeleting(null) })}
                footer={
                    <>
                        <Button onClick={() => setDeleting(null)}>Abbrechen</Button>
                        <Button variant="danger" shortcut="mod+enter" onClick={() => deleting && router.delete(`/settings/mailboxes/${deleting.id}`, { preserveScroll: true, onSuccess: () => setDeleting(null) })}>
                            Entfernen
                        </Button>
                    </>
                }
            />
        </SettingsLayout>
    );
}

function MailboxDialog({ initial, onClose }: { initial: MailboxForm; onClose: () => void }) {
    const { projects = [] } = usePage().props;
    const form = useForm<MailboxForm>(initial);
    const [testing, setTesting] = useState(false);
    const isNew = initial.id === null;
    const project = projects.find((item) => item.id === form.data.project_id);
    const set = <K extends keyof MailboxForm>(key: K, value: MailboxForm[K]) => form.setData((data) => ({ ...data, [key]: value }));

    const submit = (event?: FormEvent) => {
        event?.preventDefault();
        const options = { preserveScroll: true, onSuccess: onClose };
        if (isNew) {
            form.post('/settings/mailboxes', options);
        } else {
            form.patch(`/settings/mailboxes/${initial.id}`, options);
        }
    };
    const test = () => {
        setTesting(true);
        form.clearErrors();
        router.post('/settings/mailboxes/test', form.data, {
            preserveScroll: true,
            preserveState: true,
            onError: (errors) => form.setError(errors as Partial<Record<keyof MailboxForm, string>>),
            onFinish: () => setTesting(false),
        });
    };

    return (
        <Dialog
            open
            onOpenChange={(open) => !open && onClose()}
            title={isNew ? 'Postfach verbinden' : `„${initial.name}“ bearbeiten`}
            description="Die Verbindung wird vor dem Speichern getestet. Passwörter werden verschlüsselt gespeichert und nie wieder angezeigt."
            width={560}
            onConfirm={() => submit()}
            footer={
                <>
                    <Button onClick={test} pending={testing} disabled={testing}>
                        Verbindung testen
                    </Button>
                    <span style={{ flex: 1 }} />
                    <Button onClick={onClose}>Abbrechen</Button>
                    <Button variant="primary" shortcut="mod+enter" pending={form.processing} disabled={form.processing} onClick={() => submit()}>
                        {isNew ? 'Verbinden' : 'Speichern'}
                    </Button>
                </>
            }
        >
            <form className="sx-form-stack" onSubmit={submit}>
                <div className="sx-form-grid">
                    <Input id="mb-name" label="Anzeigename" placeholder="Privat, Arbeit …" value={form.data.name} onChange={(event) => set('name', event.target.value)} error={form.errors.name} autoFocus />
                    <Input
                        id="mb-email"
                        label="Adresse"
                        type="email"
                        value={form.data.email}
                        onChange={(event) => {
                            const email = event.target.value;
                            const domain = email.split('@')[1] ?? '';
                            form.setData({
                                ...form.data,
                                email,
                                imap_username: form.data.imap_username === '' || form.data.imap_username === form.data.email ? email : form.data.imap_username,
                                imap_host: form.data.imap_host === '' || form.data.imap_host === `imap.${(form.data.email.split('@')[1] ?? '')}` ? (domain ? `imap.${domain}` : '') : form.data.imap_host,
                                smtp_host: form.data.smtp_host === '' || form.data.smtp_host === `smtp.${(form.data.email.split('@')[1] ?? '')}` ? (domain ? `smtp.${domain}` : '') : form.data.smtp_host,
                            });
                        }}
                        error={form.errors.email}
                    />
                    <Input id="mb-from" label="Absendername" placeholder="Optional" value={form.data.from_name} onChange={(event) => set('from_name', event.target.value)} error={form.errors.from_name} />
                    <div className="sx-field">
                        <span className="sx-field-label">Standardprojekt</span>
                        <DropdownMenu
                            items={projectPickerEntries(projects, form.data.project_id, (projectId) => set('project_id', projectId))}
                            trigger={<PropertyPill lead={project ? project.emoji ? <span>{project.emoji}</span> : <LabelDot color={project.color} /> : undefined} icon="inbox" label={project ? projectPath(project.id, projects) ?? project.name : 'Eingang'} />}
                        />
                    </div>
                </div>

                <ServerFields prefix="imap" title="Eingang (IMAP)" form={form.data} errors={form.errors} set={set} ports={IMAP_PORTS} isNew={isNew} />
                <ServerFields prefix="smtp" title="Ausgang (SMTP)" form={form.data} errors={form.errors} set={set} ports={SMTP_PORTS} isNew={isNew} />
                <button type="submit" hidden />
            </form>
        </Dialog>
    );
}

function ServerFields({
    prefix,
    title,
    form,
    errors,
    set,
    ports,
    isNew,
}: {
    prefix: 'imap' | 'smtp';
    title: string;
    form: MailboxForm;
    errors: Partial<Record<keyof MailboxForm, string>>;
    set: <K extends keyof MailboxForm>(key: K, value: MailboxForm[K]) => void;
    ports: Record<MailEncryption, number>;
    isNew: boolean;
}) {
    const host = `${prefix}_host` as const;
    const port = `${prefix}_port` as const;
    const encryption = `${prefix}_encryption` as const;
    const username = `${prefix}_username` as const;
    const password = `${prefix}_password` as const;
    const optional = prefix === 'smtp';

    return (
        <div className="sx-form-stack">
            <div className="body-medium">{title}</div>
            <div className="sx-form-grid">
                <Input id={`mb-${prefix}-host`} label="Server" value={form[host]} onChange={(event) => set(host, event.target.value)} error={errors[host]} />
                <div className="sx-form-grid sx-form-grid-tight">
                    <Input id={`mb-${prefix}-port`} label="Port" type="number" value={String(form[port])} onChange={(event) => set(port, Number(event.target.value))} error={errors[port]} />
                    <div className="sx-field">
                        <span className="sx-field-label">Verschlüsselung</span>
                        <SegmentedControl
                            size="sm"
                            value={form[encryption]}
                            onChange={(value) => {
                                const next = value as MailEncryption;
                                set(encryption, next);
                                if (Object.values(ports).includes(form[port])) {
                                    set(port, ports[next]);
                                }
                            }}
                            options={ENCRYPTION_OPTIONS}
                        />
                    </div>
                </div>
                <Input id={`mb-${prefix}-user`} label="Benutzer" placeholder={optional ? 'Wie IMAP' : undefined} value={form[username]} onChange={(event) => set(username, event.target.value)} error={errors[username]} />
                <Input
                    id={`mb-${prefix}-password`}
                    label="Passwort"
                    type="password"
                    autoComplete="new-password"
                    placeholder={optional ? 'Wie IMAP' : isNew ? undefined : 'Unverändert'}
                    value={form[password]}
                    onChange={(event) => set(password, event.target.value)}
                    error={errors[password]}
                />
            </div>
        </div>
    );
}
