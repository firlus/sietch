import { router } from '@inertiajs/react';
import type { Errors, OptimisticCallback } from '@inertiajs/core';
import type { LinkedEntity, MentionMap, TaskStatus } from '@/types';
import type { Activity } from '@/lib/activity-text';
import { toast } from '@/ui/overlays';
import { getUi, setUi, type ComposeDraft } from './ui-store';
import { pushUndo } from './undo';

/**
 * Mail mutations: optimistic like tasks (the list changes in the same frame), undoable with
 * mod+z, and pushed to the mail server by the backend.
 */
export type MailFolder = 'inbox' | 'archive' | 'sent';

export type MailThread = {
    id: string;
    thread_key: string;
    ids: string[];
    subject: string;
    snippet: string | null;
    participants: string[];
    to: string | null;
    date: string | null;
    count: number;
    unread: boolean;
    is_archived: boolean;
    direction: 'in' | 'out';
    mailbox_id: string;
    project_id: string | null;
    tag_ids: string[];
    has_attachments: boolean;
};

export type MailAddress = { name: string | null; email: string };

export type MailMessage = {
    id: string;
    from: MailAddress;
    to: MailAddress[];
    cc: MailAddress[];
    reply_to: MailAddress[];
    date: string | null;
    mailbox: { id: string; name: string; email: string } | null;
    direction: 'in' | 'out';
    send_status: 'queued' | 'sending' | 'sent' | 'failed' | null;
    send_error: string | null;
    is_read: boolean;
    message_id: string | null;
    snippet: string | null;
    text: string | null;
    html: string | null;
    has_remote_images: boolean;
    attachments: Array<{ id: string; filename: string; mime_type: string | null; size: number; url: string | null }>;
};

export type OpenMail = {
    mail: { id: string; subject: string; project_id: string | null; project_source: string | null; tag_ids: string[]; is_read: boolean; is_archived: boolean; direction: 'in' | 'out'; thread_key: string };
    messages: MailMessage[];
    comments: Array<{ id: string; body: string; actor: { type: 'user' | 'agent' | 'system'; name: string }; created_at: string }>;
    activities: Activity[];
    links: LinkedEntity[];
    mentions: MentionMap;
    tasks: Array<{ id: string; title: string; status: TaskStatus }>;
};

export type MailChanges = Partial<{ is_read: boolean; is_archived: boolean; project_id: string | null; tag_ids: string[] }>;

type MailProps = { threads?: { data: MailThread[]; has_more: boolean }; openThread?: OpenMail | null; sections?: Array<{ type: string; items: unknown[] }> };

const RELOAD = ['threads', 'openThread', 'mailboxes', 'overview', 'inboxCount', 'sections', 'dashboard'];

const optimistic = (callback: (props: MailProps) => Partial<MailProps>): OptimisticCallback => callback as unknown as OptimisticCallback;

const baseOptions = {
    preserveScroll: true,
    preserveState: true,
    async: true,
    only: RELOAD,
    showProgress: false,
    onError: (errors: Errors) => {
        const message = Object.values(errors)[0];
        toast({ tone: 'danger', title: 'Änderung abgelehnt', description: typeof message === 'string' ? message : 'Der Server hat die Änderung nicht übernommen.' });
    },
};

/** Which conversations leave the current list after a change (e.g. archiving in the inbox). */
let leavesView: (thread: MailThread, changes: MailChanges) => boolean = () => false;

export function setMailViewFilter(filter: (thread: MailThread, changes: MailChanges) => boolean): void {
    leavesView = filter;
}

function applyThread(thread: MailThread, changes: MailChanges): MailThread {
    return {
        ...thread,
        ...('is_read' in changes ? { unread: !changes.is_read } : {}),
        ...('is_archived' in changes ? { is_archived: !!changes.is_archived } : {}),
        ...('project_id' in changes ? { project_id: changes.project_id ?? null } : {}),
        ...(changes.tag_ids ? { tag_ids: changes.tag_ids } : {}),
    };
}

function mapProps(props: MailProps, ids: string[], changes: MailChanges | null): Partial<MailProps> {
    const touches = (thread: MailThread) => thread.ids.some((id) => ids.includes(id));
    const result: Partial<MailProps> = {};
    const apply = (threads: MailThread[]) => threads.flatMap((thread) => (!touches(thread) ? [thread] : changes === null || leavesView(thread, changes) ? [] : [applyThread(thread, changes)]));
    if (props.threads) {
        result.threads = { ...props.threads, data: apply(props.threads.data) };
    }
    if (props.sections) {
        result.sections = props.sections.map((section) => (section.type === 'mail' ? { ...section, items: apply(section.items as MailThread[]) } : section));
    }
    if (props.openThread && props.openThread.messages.some((message) => ids.includes(message.id)) && changes) {
        const { mail } = props.openThread;
        result.openThread = {
            ...props.openThread,
            mail: { ...mail, ...('is_read' in changes ? { is_read: !!changes.is_read } : {}), ...('is_archived' in changes ? { is_archived: !!changes.is_archived } : {}), ...('project_id' in changes ? { project_id: changes.project_id ?? null } : {}), ...(changes.tag_ids ? { tag_ids: changes.tag_ids } : {}) },
            messages: 'is_read' in changes ? props.openThread.messages.map((message) => ({ ...message, is_read: !!changes.is_read })) : props.openThread.messages,
        };
    }

    return result;
}

function send(ids: string[], changes: MailChanges): void {
    router.patch('/mails', { ids, ...changes }, { ...baseOptions, optimistic: optimistic((props) => mapProps(props, ids, changes)) });
}

function label(count: number, changes: MailChanges): string {
    const noun = count === 1 ? 'Konversation' : `${count} Konversationen`;
    if ('is_archived' in changes) {
        return changes.is_archived ? `${noun} archiviert` : `${noun} zurück im Eingang`;
    }
    if ('is_read' in changes) {
        return changes.is_read ? `${noun} gelesen` : `${noun} ungelesen`;
    }
    if ('project_id' in changes) {
        return `${noun} verschoben`;
    }

    return `${noun} geändert`;
}

/** Change whole conversations. */
export function updateThreads(threads: MailThread[], changes: MailChanges, { silent = false }: { silent?: boolean } = {}): void {
    if (threads.length === 0) {
        return;
    }
    const ids = threads.flatMap((thread) => thread.ids);
    const undoChanges = threads.map((thread) => ({
        ids: thread.ids,
        values: {
            ...('is_read' in changes ? { is_read: !thread.unread } : {}),
            ...('is_archived' in changes ? { is_archived: thread.is_archived } : {}),
            ...('project_id' in changes ? { project_id: thread.project_id } : {}),
            ...('tag_ids' in changes ? { tag_ids: thread.tag_ids } : {}),
        } as MailChanges,
    }));
    const restore = () => undoChanges.forEach((entry) => send(entry.ids, entry.values));
    const text = label(threads.length, changes);

    send(ids, changes);
    pushUndo({ label: text, undo: restore, redo: () => send(ids, changes) });
    if (!silent) {
        toast({ title: text, action: 'Rückgängig', actionShortcut: 'mod+z', onAction: restore });
    }
}

/** Change single mails (the reading pane works on the opened message). */
export function updateMails(ids: string[], changes: MailChanges): void {
    send(ids, changes);
}

export function trashThreads(threads: MailThread[]): void {
    const ids = threads.flatMap((thread) => thread.ids);
    if (ids.length === 0) {
        return;
    }
    const restore = () => ids.forEach((id) => router.post(`/mails/${id}/restore`, {}, baseOptions));
    const remove = () =>
        ids.forEach((id, index) =>
            router.delete(`/mails/${id}`, { ...baseOptions, ...(index === 0 ? { optimistic: optimistic((props) => mapProps(props, ids, null)) } : {}) }),
        );

    remove();
    pushUndo({ label: 'Löschen', undo: restore, redo: remove });
    toast({ title: threads.length === 1 ? 'Konversation in den Papierkorb gelegt' : `${threads.length} Konversationen in den Papierkorb gelegt`, icon: 'trash-2', action: 'Rückgängig', actionShortcut: 'mod+z', onAction: restore });
}

/** Opens or closes the reading pane through the URL. */
export function setOpenMail(id: string | null): void {
    const url = new URL(window.location.href);
    if (id) {
        url.searchParams.set('open', id);
    } else {
        url.searchParams.delete('open');
    }
    router.visit(url.pathname + url.search, { preserveState: true, preserveScroll: true, only: ['openThread'], replace: !!id && url.searchParams.has('open') });
}

export function mailUrl(id: string): string {
    return `${window.location.origin}/mail?open=${id}`;
}

export function addressLabel(address: MailAddress | undefined): string {
    return address ? address.name || address.email : '';
}

export function formatBytes(bytes: number): string {
    if (bytes < 1024) {
        return `${bytes} B`;
    }
    if (bytes < 1024 * 1024) {
        return `${Math.round(bytes / 1024)} KB`;
    }

    return `${(bytes / 1024 / 1024).toFixed(1).replace('.', ',')} MB`;
}

const DRAFT_KEY = 'sietch.mail-draft.';

function draftKey(draft: Partial<ComposeDraft>): string {
    return DRAFT_KEY + (draft.reply_to_id ?? draft.forward_id ?? 'new');
}

/** A draft kept in localStorage until it is sent or discarded (no server-side drafts in v0.5.0). */
export function savedDraft(draft: Partial<ComposeDraft>): ComposeDraft | null {
    try {
        const raw = window.localStorage.getItem(draftKey(draft));

        return raw ? (JSON.parse(raw) as ComposeDraft) : null;
    } catch {
        return null;
    }
}

export function saveDraft(draft: ComposeDraft): void {
    try {
        window.localStorage.setItem(draftKey(draft), JSON.stringify(draft));
    } catch {
        // Storage full or disabled: the draft only lives in the dialog.
    }
}

export function discardDraft(draft: Partial<ComposeDraft>): void {
    window.localStorage.removeItem(draftKey(draft));
}

/** Open the compose dialog for a new mail (restoring an unsent draft). */
export function composeMail(defaults: Partial<ComposeDraft> = {}): void {
    const empty: ComposeDraft = { to: [], cc: [], bcc: [], subject: '', body: '', ...defaults };
    setUi({ compose: savedDraft(empty) ?? empty });
}

/** Open the compose dialog as reply, reply-all or forward of a mail. */
export function replyTo(mailId: string, mode: 'reply' | 'reply-all' | 'forward'): void {
    fetch(`/mails/${mailId}/draft?mode=${mode}`, { headers: { Accept: 'application/json' } })
        .then((response) => (response.ok ? response.json() : Promise.reject(response)))
        .then((draft: ComposeDraft) => {
            const saved = savedDraft(draft);
            setUi({ compose: saved && mode !== 'forward' ? saved : draft });
        })
        .catch(() => toast({ tone: 'danger', title: 'Entwurf konnte nicht geladen werden' }));
}

/** Send the draft; the toast offers undo while the server waits. */
export function sendMail(draft: ComposeDraft, files: File[], { onError, onSent }: { onError: (errors: Errors) => void; onSent: () => void }): void {
    router.post('/mails/send', { ...draft, files }, {
        ...baseOptions,
        forceFormData: true,
        onError,
        onSuccess: (page) => {
            const id = (page.flash as { created?: string } | undefined)?.created;
            discardDraft(draft);
            onSent();
            if (!id) {
                return;
            }
            toast({
                title: 'Mail wird gesendet',
                description: 'Du kannst sie noch 10 Sekunden zurückholen.',
                icon: 'send',
                action: 'Rückgängig',
                onAction: () =>
                    router.delete(`/mails/${id}/send`, {
                        ...baseOptions,
                        onSuccess: (next) => {
                            const restored = (next.flash as { draft?: Omit<ComposeDraft, 'reply_to_id'> } | undefined)?.draft;
                            if (restored && !getUi().compose) {
                                setUi({ compose: { ...draft, ...restored } });
                                toast({ title: 'Senden abgebrochen', description: 'Der Entwurf ist wieder offen.' });
                            }
                        },
                    }),
            });
        },
    });
}

/** Subject without Re:/Fwd: prefixes: the default title of a task made from a mail. */
export function taskTitleFor(thread: Pick<MailThread, 'subject' | 'participants'>): string {
    const subject = thread.subject.replace(/^(\s*(re|aw|antw|fwd?|wg)\s*:\s*)+/i, '').trim();

    return subject && subject !== '(kein Betreff)' ? subject : `Mail von ${thread.participants[0] ?? 'unbekannt'}`;
}

/** Create a task from a mail (linked "created from"); the toast opens it. */
export function createTaskFromMail(mailId: string, fields: Record<string, string | number | boolean | null | undefined | string[]> = {}): void {
    router.post(`/mails/${mailId}/task`, fields, {
        ...baseOptions,
        only: [...RELOAD, 'tasks', 'openTask'],
        onSuccess: (page) => {
            const id = (page.flash as { created?: string } | undefined)?.created;
            toast({ title: 'Aufgabe erstellt', description: 'Mit der Mail verknüpft.', icon: 'circle-check', ...(id ? { action: 'Öffnen', onAction: () => router.visit(`/tasks/all?open=${id}`) } : {}) });
            if (id) {
                pushUndo({ label: 'Aufgabe aus Mail', undo: () => router.delete(`/tasks/${id}`, baseOptions), redo: () => router.post(`/tasks/${id}/restore`, {}, baseOptions) });
            }
        },
    });
}

/** T: the task dialog, prefilled with title and project. */
export function openTaskFromMail(thread: MailThread): void {
    setUi({ newTask: { defaults: { from_mail_id: thread.id, title: taskTitleFor(thread), project_id: thread.project_id } } });
}
