import { primaryKeys, useRegisteredShortcuts, usePendingPrefix } from '@/lib/shortcuts';
import { setUi, useUi } from '@/lib/ui-store';
import { Dialog } from '@/ui/overlays';
import { Kbd } from '@/ui/primitives';

/** "?": every shortcut active in the current context, read from the registry. */
export function ShortcutSheet() {
    const open = useUi((ui) => ui.shortcuts);
    const shortcuts = useRegisteredShortcuts().filter((shortcut) => !shortcut.hidden);

    const groups = new Map<string, Array<{ label: string; keys: string }>>();
    for (const shortcut of shortcuts) {
        const list = groups.get(shortcut.group) ?? [];
        if (!list.some((item) => item.label === shortcut.label)) {
            list.push({ label: shortcut.label, keys: primaryKeys(shortcut) });
        }
        groups.set(shortcut.group, list);
    }

    return (
        <Dialog open={open} onOpenChange={(value) => setUi({ shortcuts: value })} title="Tastenkürzel" description="Einzeltasten wirken nur, wenn kein Textfeld aktiv ist." width={720}>
            <div className="sx-keys">
                {[...groups.entries()].map(([group, items]) => (
                    <div key={group} className="sx-keys-group">
                        <h4>{group}</h4>
                        {items.map((item) => (
                            <div key={item.label} className="sx-keys-row">
                                <span>{item.label}</span>
                                <Kbd keys={item.keys} size="sm" />
                            </div>
                        ))}
                    </div>
                ))}
            </div>
        </Dialog>
    );
}

/** After "g": the possible targets, bottom left, for one second. */
export function SequenceHint() {
    const prefix = usePendingPrefix();
    const shortcuts = useRegisteredShortcuts();
    if (!prefix) {
        return null;
    }
    const targets = shortcuts.filter((shortcut) => (Array.isArray(shortcut.keys) ? shortcut.keys : [shortcut.keys]).some((keys) => keys.startsWith(prefix + ' ')));

    return (
        <div className="sx-seq-hint" role="status">
            {targets.map((shortcut) => (
                <span key={shortcut.id}>
                    <Kbd keys={primaryKeys(shortcut).split(' ')[1]} size="sm" />
                    {shortcut.label}
                </span>
            ))}
        </div>
    );
}
