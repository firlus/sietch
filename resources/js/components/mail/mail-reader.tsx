import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { LinkedEntities } from '@/components/linked-entities';
import { Timeline } from '@/components/timeline';
import { copyText } from '@/lib/clipboard';
import { formatDateTime, formatListDate } from '@/lib/format';
import { mailMenu, mailProjectEntries, mailTagEntries, toggleArchive, toggleRead, type MailMenuContext } from '@/lib/mail-actions';
import { addressLabel, formatBytes, mailUrl, updateMails, type MailAddress, type MailMessage, type MailThread, type OpenMail } from '@/lib/mails';
import { projectPath } from '@/lib/projects';
import { rememberEntity } from '@/lib/recent';
import type { Project, Tag } from '@/types';
import { PropertyList, PropertyPill } from '@/ui/data';
import { DropdownMenu } from '@/ui/menu';
import { Button, cx, Icon, IconButton, LabelDot, StatusIcon } from '@/ui/primitives';
import { MailBody } from './mail-body';

/** The open conversation as a list thread, so the shared actions work on it. */
export function threadFromOpen(open: OpenMail): MailThread {
    const latest = open.messages[open.messages.length - 1];

    return {
        id: open.mail.id,
        thread_key: open.mail.thread_key,
        ids: open.messages.map((message) => message.id),
        subject: open.mail.subject,
        snippet: latest?.snippet ?? null,
        participants: [],
        to: null,
        date: latest?.date ?? null,
        count: open.messages.length,
        unread: open.messages.some((message) => !message.is_read),
        is_archived: open.mail.is_archived,
        direction: open.mail.direction,
        mailbox_id: latest?.mailbox?.id ?? '',
        project_id: open.mail.project_id,
        tag_ids: open.mail.tag_ids,
        has_attachments: open.messages.some((message) => message.attachments.length > 0),
    };
}

function addresses(list: MailAddress[]): string {
    return list.map((address) => (address.name ? `${address.name} <${address.email}>` : address.email)).join(', ');
}

function Message({ message, collapsed, onToggle, single }: { message: MailMessage; collapsed: boolean; onToggle: () => void; single: boolean }) {
    if (collapsed) {
        return (
            <div className="sx-mail-msg is-collapsed" role="button" tabIndex={0} onClick={onToggle} onKeyDown={(event) => event.key === 'Enter' && onToggle()}>
                <span className={cx('sx-row-unread', !message.is_read && 'is-on')} />
                <span className="sx-mail-msg-from">{message.direction === 'out' ? 'Ich' : addressLabel(message.from)}</span>
                <span className="sx-mail-msg-snippet">{message.snippet}</span>
                <span className="sx-mail-msg-date">{formatListDate(message.date)}</span>
            </div>
        );
    }

    return (
        <article className="sx-mail-msg" data-message-id={message.id}>
            {!single && (
                <div className="sx-mail-msg-head" onClick={onToggle}>
                    <span className="sx-mail-msg-from">{message.direction === 'out' ? 'Ich' : addressLabel(message.from)}</span>
                    <span className="sx-mail-msg-to">an {message.to.map(addressLabel).join(', ')}</span>
                    <span className="sx-grow" />
                    <span className="sx-mail-msg-date">{message.date ? formatDateTime(message.date) : ''}</span>
                </div>
            )}
            {message.send_status === 'failed' && (
                <div className="sx-mail-failed">
                    <Icon name="circle-alert" size={14} />
                    <span className="sx-grow">Nicht gesendet: {message.send_error}</span>
                    <Button size="sm" variant="ghost" icon="refresh-cw" onClick={() => router.post(`/mails/${message.id}/retry`, {}, { preserveScroll: true, preserveState: true, only: ['openThread', 'threads'] })}>
                        Erneut senden
                    </Button>
                </div>
            )}
            {(message.send_status === 'queued' || message.send_status === 'sending') && <div className="sx-muted small">Wird gesendet …</div>}
            <MailBody message={message} />
            {message.attachments.length > 0 && (
                <div className="sx-mail-attachments">
                    {message.attachments.map((attachment) =>
                        attachment.url ? (
                            <a key={attachment.id} className="sx-mail-attachment" href={attachment.url} download>
                                <Icon name="paperclip" size={12} />
                                {attachment.filename}
                                <span className="sx-mail-attachment-size">{formatBytes(attachment.size)}</span>
                            </a>
                        ) : (
                            <span key={attachment.id} className="sx-mail-attachment" title="Zu groß, nicht gespeichert">
                                <Icon name="paperclip" size={12} />
                                {attachment.filename}
                                <span className="sx-mail-attachment-size">{formatBytes(attachment.size)}</span>
                            </span>
                        ),
                    )}
                </div>
            )}
        </article>
    );
}

/** The reading pane (design system: MailPage › Lesebereich). */
export function MailReader({ open, projects, tags, onClose, context = {} }: { open: OpenMail; projects: Project[]; tags: Tag[]; onClose: () => void; context?: Omit<MailMenuContext, 'projects' | 'tags' | 'open'> }) {
    const thread = threadFromOpen(open);
    const latest = open.messages[open.messages.length - 1];
    const opened = open.messages.find((message) => message.id === open.mail.id) ?? latest;
    const [expanded, setExpanded] = useState<Set<string>>(() => new Set(open.messages.filter((message) => !message.is_read || message.id === open.mail.id || message === latest).map((message) => message.id)));
    const project = projects.find((item) => item.id === open.mail.project_id);
    const mailTags = tags.filter((tag) => open.mail.tag_ids.includes(tag.id));
    const unreadRef = useRef(thread.unread);
    unreadRef.current = thread.unread;

    useEffect(() => {
        rememberEntity({ type: 'mail', id: open.mail.id, title: open.mail.subject, subtitle: addressLabel(opened?.from), url: `/mail?open=${open.mail.id}`, icon: 'mail', closed: open.mail.is_archived, trashed: false });
        const timer = window.setTimeout(() => {
            const unread = open.messages.filter((message) => !message.is_read).map((message) => message.id);
            if (unreadRef.current && unread.length) {
                updateMails(unread, { is_read: true });
            }
        }, 1000);

        return () => window.clearTimeout(timer);
    }, [open.mail.id]);

    const menuContext: MailMenuContext = { projects, tags, ...context };

    return (
        <div className="sx-detail" data-overlay-scope="detail">
            <div className="sx-detail-top">
                <span className="sx-detail-context">{opened?.mailbox?.name ?? 'Mail'}</span>
                <span className="sx-grow" />
                {context.reply && <IconButton icon="reply" label="Antworten" shortcut="R" size="sm" onClick={() => context.reply?.(thread, 'reply')} />}
                {context.createTask && <IconButton icon="circle-check" label="Aufgabe daraus erstellen" shortcut="T" size="sm" onClick={() => context.createTask?.(thread)} />}
                {thread.direction === 'in' && (
                    <IconButton icon={thread.is_archived ? 'archive-restore' : 'archive'} label={thread.is_archived ? 'Zurück in den Eingang' : 'Archivieren'} shortcut={thread.is_archived ? '⇧E' : 'E'} size="sm" onClick={() => toggleArchive([thread])} />
                )}
                <IconButton icon={thread.unread ? 'mail-open' : 'mail'} label={thread.unread ? 'Als gelesen markieren' : 'Als ungelesen markieren'} shortcut="U" size="sm" onClick={() => toggleRead([thread])} />
                <IconButton icon="link" label="Link kopieren" shortcut="⇧C" size="sm" onClick={() => copyText(mailUrl(open.mail.id), 'Link kopiert')} />
                <DropdownMenu align="end" width={260} items={mailMenu([thread], menuContext)} trigger={<IconButton icon="ellipsis" label="Mehr" size="sm" />} />
                <IconButton icon="x" label="Schließen" shortcut="Esc" size="sm" onClick={onClose} />
            </div>
            <h1 className="title-1 sx-detail-title">{open.mail.subject}</h1>
            <PropertyList
                rows={[
                    { label: 'Von', value: <span className="sx-prop-text">{opened ? addresses([opened.from]) : ''}</span> },
                    { label: 'An', value: <span className="sx-prop-text">{opened ? addresses(opened.to) : ''}</span> },
                    ...(opened && opened.cc.length ? [{ label: 'Cc', value: <span className="sx-prop-text">{addresses(opened.cc)}</span> }] : []),
                    { label: 'Datum', value: <span className="sx-prop-text">{opened?.date ? formatDateTime(opened.date) : ''}</span> },
                    {
                        label: 'Projekt',
                        value: (
                            <DropdownMenu
                                items={mailProjectEntries([thread], projects)}
                                width={280}
                                trigger={<PropertyPill lead={project ? project.emoji ? <span>{project.emoji}</span> : <LabelDot color={project.color} /> : <Icon name="inbox" size={12} />} label={project ? projectPath(project.id, projects) ?? project.name : 'Eingang'} shortcut="M" />}
                            />
                        ),
                    },
                    {
                        label: 'Labels',
                        value: (
                            <DropdownMenu
                                items={mailTagEntries([thread], tags, projects)}
                                trigger={<PropertyPill icon={mailTags.length ? undefined : 'tag'} lead={mailTags.length ? <span className="sx-tag-dots">{mailTags.map((tag) => <LabelDot key={tag.id} color={tag.color} size={6} />)}</span> : undefined} label={mailTags.map((tag) => tag.name).join(', ') || undefined} placeholder="Label hinzufügen" shortcut="shift+L" />}
                            />
                        ),
                    },
                ]}
            />
            {open.tasks.length > 0 && (
                <div className="sx-mail-tasks">
                    {open.tasks.map((task) => (
                        <button key={task.id} type="button" className="sx-mini-row" onClick={() => router.visit(`/tasks/all?open=${task.id}`)}>
                            <StatusIcon status={task.status} />
                            <span className="sx-mini-title">Aufgabe: {task.title}</span>
                        </button>
                    ))}
                </div>
            )}
            <div className="sx-mail-thread">
                {open.messages.map((message) => (
                    <Message
                        key={message.id}
                        message={message}
                        single={open.messages.length === 1}
                        collapsed={!expanded.has(message.id)}
                        onToggle={() => {
                            const next = new Set(expanded);
                            next.has(message.id) ? next.delete(message.id) : next.add(message.id);
                            setExpanded(next);
                        }}
                    />
                ))}
            </div>
            <LinkedEntities links={open.links} />
            <Timeline
                noun="mail"
                comments={open.comments}
                activities={open.activities}
                mentions={open.mentions}
                onSend={(body, done) => router.post(`/mails/${open.mail.id}/comments`, { body }, { preserveScroll: true, preserveState: true, only: ['openThread'], onSuccess: done })}
            />
        </div>
    );
}
