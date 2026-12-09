import { router } from '@inertiajs/react';
import { useState } from 'react';
import AppLayout from '@/layouts/app-layout';
import { useShortcuts } from '@/lib/shortcuts';
import { EmptyState } from '@/ui/data';
import type { IconName } from '@/ui/icons';
import { ContextMenu, type MenuEntry } from '@/ui/menu';
import { ViewHeader } from '@/ui/navigation';
import { Dialog, toast } from '@/ui/overlays';
import { Button, cx, Icon } from '@/ui/primitives';

type TrashType = 'task' | 'doc' | 'doc_folder' | 'mail';

type TrashItem = { type: TrashType; id: string; title: string; subtitle: string | null; included: number; deleted_at: string; purge_at: string };

const TYPES: Record<TrashType, { label: string; icon: IconName; restore: (id: string) => string }> = {
    task: { label: 'Aufgaben', icon: 'circle-check', restore: (id) => `/tasks/${id}/restore` },
    doc: { label: 'Docs', icon: 'notebook', restore: (id) => `/docs/${id}/restore` },
    doc_folder: { label: 'Ordner', icon: 'folder', restore: (id) => `/doc-folders/${id}/restore` },
    mail: { label: 'Mails', icon: 'mail', restore: (id) => `/mails/${id}/restore` },
};

const options = { preserveScroll: true, preserveState: true } as const;

function daysLeft(purgeAt: string): string {
    const days = Math.max(0, Math.ceil((new Date(purgeAt).getTime() - Date.now()) / 86_400_000));

    return days <= 1 ? 'Löscht sich morgen' : `Löscht sich in ${days} Tagen`;
}

/** Trash: restore or delete for good; everything goes after 30 days. */
export default function TrashIndex({ items }: { items: TrashItem[] }) {
    const [cursor, setCursor] = useState(0);
    const [confirm, setConfirm] = useState<TrashItem | 'all' | null>(null);
    const ordered = (Object.keys(TYPES) as TrashType[]).flatMap((type) => items.filter((item) => item.type === type));
    const current = ordered[cursor];

    const restore = (item: TrashItem) => router.post(TYPES[item.type].restore(item.id), {}, { ...options, onSuccess: () => toast({ title: `„${item.title}“ wiederhergestellt`, icon: 'undo', tone: 'success' }) });
    const purge = () => {
        if (confirm === 'all') {
            router.delete('/trash', options);
        } else if (confirm) {
            router.delete(`/trash/${confirm.type}/${confirm.id}`, options);
        }
        setConfirm(null);
    };

    const menu = (item: TrashItem): MenuEntry[] => [
        { type: 'label', label: item.title },
        { label: 'Wiederherstellen', icon: 'undo', shortcut: 'enter', onSelect: () => restore(item) },
        { type: 'separator' },
        { label: 'Endgültig löschen…', icon: 'trash-2', shortcut: 'shift+backspace', danger: true, onSelect: () => setConfirm(item) },
    ];

    useShortcuts([
        { id: 'trash-down', keys: ['j', 'down'], label: 'Cursor nach unten', group: 'Papierkorb', run: () => setCursor((index) => Math.min(ordered.length - 1, index + 1)) },
        { id: 'trash-up', keys: ['k', 'up'], label: 'Cursor nach oben', group: 'Papierkorb', run: () => setCursor((index) => Math.max(0, index - 1)) },
        { id: 'trash-restore', keys: ['enter', 'r'], label: 'Wiederherstellen', group: 'Papierkorb', run: () => current && restore(current) },
        { id: 'trash-purge', keys: 'shift+backspace', label: 'Endgültig löschen', group: 'Papierkorb', run: () => current && setConfirm(current) },
    ]);

    return (
        <AppLayout title="Papierkorb">
            <ViewHeader
                icon="trash-2"
                crumbs={['Papierkorb']}
                count={items.length}
                actions={
                    items.length > 0 && (
                        <Button size="sm" variant="ghost" onClick={() => setConfirm('all')}>
                            Papierkorb leeren
                        </Button>
                    )
                }
            />
            <div className="sx-page">
                {items.length === 0 ? (
                    <EmptyState icon="trash-2" title="Der Papierkorb ist leer" description="Gelöschte Aufgaben, Docs und Ordner liegen hier 30 Tage, bevor sie endgültig verschwinden." />
                ) : (
                    <div className="sx-trash">
                        {(Object.keys(TYPES) as TrashType[]).map((type) => {
                            const group = items.filter((item) => item.type === type);
                            if (group.length === 0) {
                                return null;
                            }

                            return (
                                <section key={type} className="sx-trash-group" aria-label={TYPES[type].label}>
                                    <div className="sx-docs-col-label">
                                        {TYPES[type].label} <span className="sx-muted">{group.length}</span>
                                    </div>
                                    {group.map((item) => (
                                        <ContextMenu key={item.id} items={() => menu(item)}>
                                            <div className={cx('sx-trash-row', current?.id === item.id && 'is-cursor')} onMouseEnter={() => setCursor(ordered.indexOf(item))}>
                                                <Icon name={TYPES[type].icon} size={14} />
                                                <span className="sx-trash-title">{item.title}</span>
                                                {item.included > 0 && <span className="sx-muted small">inkl. {item.included} {item.included === 1 ? 'Element' : 'Elementen'}</span>}
                                                <span className="sx-trash-sub">{item.subtitle}</span>
                                                <span className="sx-muted small sx-tabular">{daysLeft(item.purge_at)}</span>
                                                <Button size="sm" variant="ghost" icon="undo" onClick={() => restore(item)}>
                                                    Wiederherstellen
                                                </Button>
                                            </div>
                                        </ContextMenu>
                                    ))}
                                </section>
                            );
                        })}
                    </div>
                )}
            </div>
            <Dialog
                open={confirm !== null}
                onOpenChange={(open) => !open && setConfirm(null)}
                title={confirm === 'all' ? 'Papierkorb leeren?' : 'Endgültig löschen?'}
                description={confirm === 'all' ? `${items.length} Elemente werden mit Kommentaren, Verlauf und Verknüpfungen gelöscht. Das lässt sich nicht rückgängig machen.` : confirm ? `„${confirm.title}“ wird mit Kommentaren, Verlauf und Verknüpfungen gelöscht. Das lässt sich nicht rückgängig machen.` : undefined}
                onConfirm={purge}
                footer={
                    <>
                        <Button variant="ghost" shortcut="esc" onClick={() => setConfirm(null)}>
                            Abbrechen
                        </Button>
                        <Button variant="danger" shortcut="mod+enter" onClick={purge}>
                            Endgültig löschen
                        </Button>
                    </>
                }
            />
        </AppLayout>
    );
}
