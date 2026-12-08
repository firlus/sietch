import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import AppLayout from '@/layouts/app-layout';
import { projectPath } from '@/lib/projects';
import { projectPickerEntries } from '@/lib/task-actions';
import { LABEL_COLORS, type Tag } from '@/types';
import { PropertyPill } from '@/ui/data';
import { ContextMenu, DropdownMenu, type MenuEntry } from '@/ui/menu';
import { ViewHeader } from '@/ui/navigation';
import { toast } from '@/ui/overlays';
import { Button, Input, LabelDot } from '@/ui/primitives';

const COLOR_NAMES: Record<string, string> = { gray: 'Grau', red: 'Rot', orange: 'Orange', yellow: 'Gelb', green: 'Grün', teal: 'Petrol', blue: 'Blau', violet: 'Violett', pink: 'Pink' };

function tagMenu(tag: Tag, rename: () => void): MenuEntry[] {
    return [
        { type: 'label', label: tag.name },
        { label: 'Aufgaben mit diesem Label', icon: 'list-todo', onSelect: () => router.visit(`/tasks/all?tags=${tag.id}`) },
        { label: 'Umbenennen', icon: 'pencil', onSelect: rename },
        { label: 'Farbe', icon: 'palette', items: LABEL_COLORS.map((color) => ({ label: COLOR_NAMES[color], lead: <LabelDot color={color} />, checked: tag.color === color, onSelect: () => router.patch(`/tags/${tag.id}`, { color }, { preserveScroll: true }) })) },
        { type: 'separator' },
        { label: 'Löschen', icon: 'trash-2', danger: true, onSelect: () => router.delete(`/tags/${tag.id}`, { preserveScroll: true, onSuccess: () => toast({ title: `Label „${tag.name}“ gelöscht` }) }) },
    ];
}

/** Labels: global or scoped to a project (then usable inside its subtree). */
export default function TagsIndex({ usage }: { usage: Record<string, number> }) {
    const { tags = [], projects = [] } = usePage().props;
    const [name, setName] = useState('');
    const [color, setColor] = useState<string>('blue');
    const [projectId, setProjectId] = useState<string | null>(null);
    const [error, setError] = useState<string>();
    const [renaming, setRenaming] = useState<string | null>(null);
    const [renameValue, setRenameValue] = useState('');

    const create = () => {
        if (!name.trim()) {
            return;
        }
        router.post('/tags', { name: name.trim(), color, project_id: projectId }, { preserveScroll: true, onSuccess: () => { setName(''); setError(undefined); }, onError: (errors) => setError(Object.values(errors)[0]) });
    };

    const scopes = [null, ...new Set(tags.map((tag) => tag.project_id).filter((id): id is string => !!id))];

    return (
        <AppLayout title="Labels">
            <ViewHeader icon="tag" crumbs={['Labels']} count={tags.length} />
            <div className="sx-page">
                <div className="sx-page-narrow">
                    <section className="sx-section">
                        <div className="sx-section-head">
                            <h2 className="title-2" style={{ margin: 0 }}>Neues Label</h2>
                            <p>Globale Labels passen zu jeder Aufgabe. Projekt-Labels nur zu Aufgaben in diesem Projekt und seinen Unterprojekten.</p>
                        </div>
                        <div className="sx-inline-form">
                            <Input aria-label="Name" placeholder="z. B. Warten auf Antwort" value={name} onChange={(event) => setName(event.target.value)} onKeyDown={(event) => event.key === 'Enter' && create()} error={error} className="sx-grow" />
                            <DropdownMenu items={LABEL_COLORS.map((item) => ({ label: COLOR_NAMES[item], lead: <LabelDot color={item} />, checked: color === item, onSelect: () => setColor(item) }))} trigger={<PropertyPill lead={<LabelDot color={color} />} label={COLOR_NAMES[color]} />} />
                            <DropdownMenu items={projectPickerEntries(projects, projectId, setProjectId).map((entry) => ('label' in entry && entry.label === 'Eingang' ? { ...entry, label: 'Global', icon: 'tag' as const } : entry))} width={280} trigger={<PropertyPill icon="folder-kanban" label={projectId ? projectPath(projectId, projects) ?? '' : 'Global'} />} />
                            <Button variant="primary" onClick={create} disabled={!name.trim()}>
                                Anlegen
                            </Button>
                        </div>
                    </section>

                    {scopes.map((scope) => {
                        const list = tags.filter((tag) => tag.project_id === scope);
                        if (list.length === 0) {
                            return null;
                        }

                        return (
                            <section key={scope ?? 'global'} className="sx-section">
                                <h3 className="title-3" style={{ margin: 0 }}>{scope ? projectPath(scope, projects) : 'Global'}</h3>
                                <div className="sx-tag-list">
                                    {list.map((tag) => (
                                        <ContextMenu key={tag.id} items={() => tagMenu(tag, () => { setRenaming(tag.id); setRenameValue(tag.name); })}>
                                            <div className="sx-row sx-tag-row" onDoubleClick={() => { setRenaming(tag.id); setRenameValue(tag.name); }}>
                                                <LabelDot color={tag.color} />
                                                {renaming === tag.id ? (
                                                    <input
                                                        className="sx-quickadd-input"
                                                        autoFocus
                                                        value={renameValue}
                                                        onChange={(event) => setRenameValue(event.target.value)}
                                                        onBlur={() => setRenaming(null)}
                                                        onKeyDown={(event) => {
                                                            if (event.key === 'Enter') {
                                                                router.patch(`/tags/${tag.id}`, { name: renameValue }, { preserveScroll: true, onError: (errors) => toast({ tone: 'danger', title: 'Umbenennen nicht möglich', description: String(Object.values(errors)[0]) }) });
                                                                setRenaming(null);
                                                            } else if (event.key === 'Escape') {
                                                                setRenaming(null);
                                                            }
                                                        }}
                                                    />
                                                ) : (
                                                    <span className="sx-row-title">{tag.name}</span>
                                                )}
                                                <span className="sx-grow" />
                                                <button type="button" className="sx-link small" onClick={() => router.visit(`/tasks/all?tags=${tag.id}`)}>
                                                    {usage[tag.id] ?? 0} Aufgaben
                                                </button>
                                            </div>
                                        </ContextMenu>
                                    ))}
                                </div>
                            </section>
                        );
                    })}
                    {tags.length === 0 && <p className="sx-muted">Noch keine Labels. Rechtsklick auf ein Label öffnet später Umbenennen, Farbe und Löschen.</p>}
                </div>
            </div>
        </AppLayout>
    );
}
