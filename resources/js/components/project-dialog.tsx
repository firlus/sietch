import { router, usePage } from '@inertiajs/react';
import { useEffect, useState, type FormEvent } from 'react';
import { projectPath } from '@/lib/projects';
import { setUi, useUi } from '@/lib/ui-store';
import { LABEL_COLORS } from '@/types';
import { Dialog } from '@/ui/overlays';
import { Button, colorValue, cx, Input } from '@/ui/primitives';

const EMOJI_SUGGESTIONS = ['📁', '🏠', '💼', '💰', '🧾', '🛠️', '🌱', '✈️', '🎓', '❤️', '🏃', '🎨', '📚', '🧪', '🚀', '🗂️'];

/** Create or edit a project: name, optional emoji, a palette color or a custom one. */
export function ProjectDialog() {
    const state = useUi((ui) => ui.projectDialog);
    const projects = usePage().props.projects ?? [];
    const editing = state?.project;
    const [name, setName] = useState('');
    const [emoji, setEmoji] = useState('');
    const [color, setColor] = useState('gray');
    const [error, setError] = useState<string | undefined>();
    const [processing, setProcessing] = useState(false);

    useEffect(() => {
        if (state) {
            setName(editing?.name ?? '');
            setEmoji(editing?.emoji ?? '');
            setColor(editing?.color ?? LABEL_COLORS[(projects.length + 2) % LABEL_COLORS.length]);
            setError(undefined);
        }
    }, [state, editing, projects.length]);

    const close = () => setUi({ projectDialog: null });
    const custom = color.startsWith('#');

    const submit = (event?: FormEvent) => {
        event?.preventDefault();
        if (!name.trim()) {
            setError('Gib dem Projekt einen Namen.');

            return;
        }
        setProcessing(true);
        const data = { name: name.trim(), emoji: emoji.trim() || null, color };
        const options = {
            preserveScroll: true,
            onError: (errors: Record<string, string>) => setError(Object.values(errors)[0]),
            onSuccess: close,
            onFinish: () => setProcessing(false),
        };

        if (editing) {
            router.patch(`/projects/${editing.id}`, data, options);
        } else {
            router.post('/projects', { ...data, parent_id: state?.parentId ?? null, open: true }, options);
        }
    };

    const parentPath = !editing && state?.parentId ? projectPath(state.parentId, projects) : null;

    return (
        <Dialog
            open={!!state}
            onOpenChange={(open) => !open && close()}
            title={editing ? 'Projekt bearbeiten' : parentPath ? 'Neues Unterprojekt' : 'Neues Projekt'}
            description={parentPath ? `In „${parentPath}“` : undefined}
            onConfirm={() => submit()}
            footer={
                <>
                    <Button variant="ghost" onClick={close} shortcut="esc">
                        Abbrechen
                    </Button>
                    <Button variant="primary" onClick={() => submit()} shortcut="mod+enter" pending={processing} disabled={processing}>
                        {editing ? 'Speichern' : 'Anlegen'}
                    </Button>
                </>
            }
        >
            <form onSubmit={submit} className="sx-form-stack">
                <div className="sx-project-name-row">
                    <Input label="Emoji" className="sx-emoji-field" value={emoji} maxLength={8} placeholder="–" onChange={(event) => setEmoji(event.target.value)} aria-label="Emoji" />
                    <Input label="Name" className="sx-grow" autoFocus value={name} placeholder="Steuer 2026" onChange={(event) => setName(event.target.value)} error={error} />
                </div>
                <div className="sx-emoji-grid" role="group" aria-label="Emoji-Vorschläge">
                    {EMOJI_SUGGESTIONS.map((item) => (
                        <button key={item} type="button" className={cx('sx-emoji-btn', emoji === item && 'is-on')} onClick={() => setEmoji(emoji === item ? '' : item)} aria-label={`Emoji ${item}`}>
                            {item}
                        </button>
                    ))}
                </div>
                <div className="sx-field">
                    <span className="sx-field-label">Farbe</span>
                    <div className="sx-swatches" role="radiogroup" aria-label="Farbe">
                        {LABEL_COLORS.map((item) => (
                            <button key={item} type="button" role="radio" aria-checked={color === item} aria-label={item} className={cx('sx-swatch', color === item && 'is-on')} style={{ background: colorValue(item) }} onClick={() => setColor(item)} />
                        ))}
                        <label className={cx('sx-swatch sx-swatch-custom', custom && 'is-on')} style={custom ? { background: color } : undefined} title="Eigene Farbe">
                            <input type="color" value={custom ? color : '#888888'} onChange={(event) => setColor(event.target.value)} aria-label="Eigene Farbe" />
                        </label>
                    </div>
                </div>
            </form>
        </Dialog>
    );
}
