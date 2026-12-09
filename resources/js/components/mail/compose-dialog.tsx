import { usePage } from '@inertiajs/react';
import { useEffect, useRef, useState, type KeyboardEvent } from 'react';
import { discardDraft, formatBytes, saveDraft, sendMail } from '@/lib/mails';
import { setUi, useUi, type ComposeDraft } from '@/lib/ui-store';
import { MarkdownEditor } from '@/ui/markdown-editor';
import { DropdownMenu } from '@/ui/menu';
import { Dialog } from '@/ui/overlays';
import { PropertyPill } from '@/ui/data';
import { Button, Icon, IconButton, Input } from '@/ui/primitives';

type Suggestion = { email: string; name: string | null };

/** Recipient chips with suggestions from known senders; Enter, comma or Tab add an address. */
function RecipientInput({ label, value, onChange, error, autoFocus }: { label: string; value: string[]; onChange: (value: string[]) => void; error?: string; autoFocus?: boolean }) {
    const [text, setText] = useState('');
    const [suggestions, setSuggestions] = useState<Suggestion[]>([]);
    const [active, setActive] = useState(0);

    useEffect(() => {
        const query = text.trim();
        if (query.length < 2) {
            setSuggestions([]);

            return;
        }
        const controller = new AbortController();
        const timer = window.setTimeout(() => {
            fetch(`/mail/addresses?q=${encodeURIComponent(query)}`, { headers: { Accept: 'application/json' }, signal: controller.signal })
                .then((response) => (response.ok ? response.json() : { addresses: [] }))
                .then((data: { addresses: Suggestion[] }) => {
                    setSuggestions(data.addresses.filter((address) => !value.includes(address.email)));
                    setActive(0);
                })
                .catch(() => undefined);
        }, 120);

        return () => {
            window.clearTimeout(timer);
            controller.abort();
        };
    }, [text]);

    const add = (address: string) => {
        const clean = address.trim().replace(/^.*<(.+)>$/, '$1').trim().toLowerCase();
        if (clean && !value.includes(clean)) {
            onChange([...value, clean]);
        }
        setText('');
        setSuggestions([]);
    };

    const onKeyDown = (event: KeyboardEvent<HTMLInputElement>) => {
        if (suggestions.length && (event.key === 'ArrowDown' || event.key === 'ArrowUp')) {
            event.preventDefault();
            setActive((active + (event.key === 'ArrowDown' ? 1 : suggestions.length - 1)) % suggestions.length);
        } else if ((event.key === 'Enter' || event.key === 'Tab') && suggestions.length) {
            event.preventDefault();
            add(suggestions[active].email);
        } else if ((event.key === 'Enter' || event.key === ',' || event.key === ';' || (event.key === 'Tab' && text.trim())) && text.trim()) {
            event.preventDefault();
            add(text);
        } else if (event.key === 'Backspace' && text === '' && value.length) {
            onChange(value.slice(0, -1));
        }
    };

    return (
        <div className="sx-compose-row">
            <span className="sx-compose-label">{label}</span>
            <div className="sx-recipients">
                {value.map((address) => (
                    <span key={address} className="sx-recipient">
                        {address}
                        <button type="button" aria-label={`${address} entfernen`} onClick={() => onChange(value.filter((item) => item !== address))}>
                            <Icon name="x" size={10} />
                        </button>
                    </span>
                ))}
                <input
                    className="sx-recipient-input"
                    aria-label={label}
                    autoFocus={autoFocus}
                    value={text}
                    onChange={(event) => setText(event.target.value)}
                    onKeyDown={onKeyDown}
                    onBlur={() => text.trim() && add(text)}
                    onPaste={(event) => {
                        const pasted = event.clipboardData.getData('text');
                        if (/[,;\s]/.test(pasted.trim())) {
                            event.preventDefault();
                            const added = pasted.split(/[,;\s]+/).map((part) => part.trim().replace(/^<|>$/g, '').toLowerCase()).filter((part) => part.includes('@'));
                            onChange([...new Set([...value, ...added])]);
                        }
                    }}
                />
                {suggestions.length > 0 && (
                    <div className="sx-recipient-menu" role="listbox">
                        {suggestions.map((suggestion, index) => (
                            <button
                                key={suggestion.email}
                                type="button"
                                role="option"
                                aria-selected={index === active}
                                className={index === active ? 'is-active' : undefined}
                                onMouseDown={(event) => {
                                    event.preventDefault();
                                    add(suggestion.email);
                                }}
                            >
                                {suggestion.name && <b>{suggestion.name}</b>} {suggestion.email}
                            </button>
                        ))}
                    </div>
                )}
            </div>
            {error && <span className="sx-field-hint is-error">{error}</span>}
        </div>
    );
}

/**
 * New mail, reply or forward (design system: MailPage › Schreiben). Mod+Enter sends; the draft
 * survives closing the dialog until it is sent or discarded.
 */
export function ComposeDialog() {
    const initial = useUi((ui) => ui.compose);
    const mailboxes = usePage().props.mailboxes ?? [];
    const [draft, setDraft] = useState<ComposeDraft | null>(initial);
    const [files, setFiles] = useState<File[]>([]);
    const [showCopies, setShowCopies] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [sending, setSending] = useState(false);
    const fileInput = useRef<HTMLInputElement>(null);
    const sendingRef = useRef(false);

    useEffect(() => {
        setDraft(initial ? { ...initial, mailbox_id: initial.mailbox_id ?? mailboxes[0]?.id } : null);
        setFiles([]);
        setErrors({});
        setSending(false);
        sendingRef.current = false;
        setShowCopies(!!initial && (initial.cc.length > 0 || initial.bcc.length > 0));
    }, [initial]);

    useEffect(() => {
        if (draft) {
            saveDraft(draft);
        }
    }, [draft]);

    if (!draft) {
        return null;
    }

    const update = (patch: Partial<ComposeDraft>) => setDraft({ ...draft, ...patch });
    const close = () => setUi({ compose: null });
    const discard = () => {
        discardDraft(draft);
        close();
    };
    const mailbox = mailboxes.find((item) => item.id === draft.mailbox_id);
    const title = draft.forward_id ? 'Weiterleiten' : draft.reply_to_id ? 'Antworten' : 'Neue Mail';
    const send = () => {
        if (sendingRef.current) {
            return;
        }
        sendingRef.current = true;
        setSending(true);
        sendMail(draft, files, {
            onError: (next) => {
                setErrors(Object.fromEntries(Object.entries(next).map(([key, message]) => [key.replace(/\.\d+$/, ''), String(message)])));
                setSending(false);
                sendingRef.current = false;
            },
            onSent: close,
        });
    };
    const totalSize = files.reduce((sum, file) => sum + file.size, 0);

    return (
        <Dialog
            open
            onOpenChange={(open) => !open && close()}
            title={title}
            width={680}
            onConfirm={send}
            footer={
                <>
                    <IconButton icon="paperclip" label="Anhang hinzufügen" onClick={() => fileInput.current?.click()} />
                    <input
                        ref={fileInput}
                        type="file"
                        multiple
                        hidden
                        onChange={(event) => {
                            setFiles([...files, ...Array.from(event.target.files ?? [])]);
                            event.target.value = '';
                        }}
                    />
                    <span className="sx-muted small sx-grow">{errors.files ?? (draft.forward_id ? 'Anhänge der Mail werden mitgesendet.' : '')}</span>
                    <Button variant="ghost" onClick={discard}>
                        Verwerfen
                    </Button>
                    <Button variant="primary" icon="send" shortcut="mod+enter" onClick={send} disabled={sending || draft.to.length === 0}>
                        Senden
                    </Button>
                </>
            }
        >
            <div
                className="sx-compose"
                onDragOver={(event) => event.preventDefault()}
                onDrop={(event) => {
                    if (event.dataTransfer.files.length) {
                        event.preventDefault();
                        setFiles([...files, ...Array.from(event.dataTransfer.files)]);
                    }
                }}
            >
                <div className="sx-compose-row">
                    <span className="sx-compose-label">Von</span>
                    <DropdownMenu
                        items={mailboxes.map((item) => ({ label: `${item.name} <${item.email}>`, icon: 'mail' as const, checked: item.id === draft.mailbox_id ? true : undefined, onSelect: () => update({ mailbox_id: item.id }) }))}
                        trigger={<PropertyPill icon="mail" label={mailbox ? `${mailbox.name} <${mailbox.email}>` : undefined} placeholder="Postfach wählen" />}
                    />
                    {errors.mailbox_id && <span className="sx-field-hint is-error">{errors.mailbox_id}</span>}
                </div>
                <RecipientInput label="An" value={draft.to} onChange={(to) => update({ to })} error={errors.to} autoFocus={draft.to.length === 0} />
                {showCopies ? (
                    <>
                        <RecipientInput label="Cc" value={draft.cc} onChange={(cc) => update({ cc })} error={errors.cc} />
                        <RecipientInput label="Bcc" value={draft.bcc} onChange={(bcc) => update({ bcc })} error={errors.bcc} />
                    </>
                ) : (
                    <button type="button" className="sx-compose-copies" onClick={() => setShowCopies(true)}>
                        Cc / Bcc
                    </button>
                )}
                <Input id="compose-subject" aria-label="Betreff" placeholder="Betreff" value={draft.subject} error={errors.subject} onChange={(event) => update({ subject: event.target.value })} />
                <MarkdownEditor
                    className="sx-compose-body"
                    variant="compact"
                    value={draft.body}
                    onChange={(body) => update({ body })}
                    onSave={send}
                    mentionSearch={false}
                    autoFocus={draft.to.length > 0}
                    placeholder="Text (Markdown)"
                    ariaLabel="Text"
                />
                {files.length > 0 && (
                    <div className="sx-mail-attachments">
                        {files.map((file, index) => (
                            <span key={`${file.name}-${index}`} className="sx-mail-attachment">
                                <Icon name="paperclip" size={12} />
                                {file.name}
                                <span className="sx-mail-attachment-size">{formatBytes(file.size)}</span>
                                <button type="button" aria-label="Entfernen" className="sx-recipient-x" onClick={() => setFiles(files.filter((_, other) => other !== index))}>
                                    <Icon name="x" size={10} />
                                </button>
                            </span>
                        ))}
                        {totalSize > 25 * 1024 * 1024 && <span className="sx-field-hint is-error">Zusammen größer als 25 MB.</span>}
                    </div>
                )}
            </div>
        </Dialog>
    );
}
