/* eslint-disable @typescript-eslint/no-explicit-any */
import * as ContextMenuPrimitive from '@radix-ui/react-context-menu';
import * as DropdownMenuPrimitive from '@radix-ui/react-dropdown-menu';
import { useMemo, useState, type KeyboardEvent, type ReactNode } from 'react';
import type { IconName } from './icons';
import { cx, Icon, Kbd, type Keys } from './primitives';

export type MenuEntry =
    | {
          type?: 'item';
          label: string;
          icon?: IconName;
          lead?: ReactNode;
          shortcut?: Keys;
          checked?: boolean;
          danger?: boolean;
          hint?: string;
          disabled?: boolean;
          onSelect?: () => void;
          /** Renders a submenu. Submenus with many entries get a search field. */
          items?: MenuEntry[];
          /** Words that also match the search field of a parent submenu. */
          keywords?: string;
      }
    | { type: 'separator' }
    | { type: 'label'; label: string };

type MenuItemEntry = Extract<MenuEntry, { label: string; type?: 'item' }>;

type Kit = {
    Item: any;
    Separator: any;
    Label: any;
    Sub: any;
    SubTrigger: any;
    SubContent: any;
    Portal: any;
};

const SEARCH_THRESHOLD = 7;

function isItem(entry: MenuEntry): entry is MenuItemEntry {
    return entry.type === undefined || entry.type === 'item';
}

/** Matches a single-key shortcut of an entry against a keydown event. */
function matchesShortcut(entry: MenuItemEntry, event: KeyboardEvent): boolean {
    if (!entry.shortcut || Array.isArray(entry.shortcut) || event.metaKey || event.ctrlKey || event.altKey) {
        return false;
    }
    const shortcut = entry.shortcut.toLowerCase();
    if (shortcut === 'backspace') {
        return event.key === 'Backspace' || event.key === 'Delete';
    }
    if (shortcut.includes('+') || shortcut.includes(' ')) {
        return false;
    }

    return event.key.toLowerCase() === shortcut && !event.shiftKey;
}

function ItemBody({ entry }: { entry: MenuItemEntry }) {
    return (
        <>
            <span className="sx-menu-lead">
                {entry.checked !== undefined ? entry.checked ? <Icon name="check" size={14} /> : null : entry.icon ? <Icon name={entry.icon} size={14} /> : entry.lead ?? null}
            </span>
            <span className="sx-menu-text">{entry.label}</span>
            {entry.hint && <span className="sx-menu-hint">{entry.hint}</span>}
            {entry.shortcut && <Kbd keys={entry.shortcut} size="sm" />}
            {entry.items && <Icon name="chevron-right" size={12} className="sx-menu-sub" />}
        </>
    );
}

function SubMenu({ kit, entry }: { kit: Kit; entry: MenuItemEntry }) {
    const [query, setQuery] = useState('');
    const entries = entry.items ?? [];
    const searchable = entries.filter(isItem).length >= SEARCH_THRESHOLD;
    const filtered = useMemo(() => {
        const needle = query.trim().toLowerCase();
        if (!needle) {
            return entries;
        }

        return entries.filter((child) => isItem(child) && `${child.label} ${child.keywords ?? ''}`.toLowerCase().includes(needle));
    }, [entries, query]);

    return (
        <kit.Sub onOpenChange={(open: boolean) => !open && setQuery('')}>
            <kit.SubTrigger className={cx('sx-menu-item', entry.danger && 'is-danger')} disabled={entry.disabled}>
                <ItemBody entry={entry} />
            </kit.SubTrigger>
            <kit.Portal>
                <kit.SubContent className="sx-menu sx-menu-floating" sideOffset={4} alignOffset={-4} style={{ width: 232 }}>
                    {searchable && (
                        <div className="sx-menu-search">
                            <Icon name="search" size={14} />
                            <input
                                autoFocus
                                placeholder="Filtern…"
                                value={query}
                                onChange={(event) => setQuery(event.target.value)}
                                onKeyDown={(event) => {
                                    if (!['ArrowDown', 'ArrowUp', 'Escape', 'Enter', 'ArrowLeft'].includes(event.key)) {
                                        event.stopPropagation();
                                    }
                                }}
                            />
                        </div>
                    )}
                    <MenuEntries kit={kit} entries={filtered} />
                    {searchable && filtered.length === 0 && <div className="sx-menu-label">Nichts gefunden</div>}
                </kit.SubContent>
            </kit.Portal>
        </kit.Sub>
    );
}

function MenuEntries({ kit, entries }: { kit: Kit; entries: MenuEntry[] }) {
    return (
        <>
            {entries.map((entry, index) => {
                if (entry.type === 'separator') {
                    return <kit.Separator key={index} className="sx-menu-sep" />;
                }
                if (entry.type === 'label') {
                    return (
                        <kit.Label key={index} className="sx-menu-label">
                            {entry.label}
                        </kit.Label>
                    );
                }
                if (entry.items) {
                    return <SubMenu key={index} kit={kit} entry={entry} />;
                }

                return (
                    <kit.Item
                        key={index}
                        className={cx('sx-menu-item', entry.danger && 'is-danger', entry.disabled && 'is-disabled')}
                        disabled={entry.disabled}
                        onSelect={() => entry.onSelect?.()}
                        role={entry.checked !== undefined ? 'menuitemcheckbox' : 'menuitem'}
                        aria-checked={entry.checked}
                    >
                        <ItemBody entry={entry} />
                    </kit.Item>
                );
            })}
        </>
    );
}

/** Fires the entry whose single-key shortcut was pressed inside the open menu. */
function useShortcutKeys(entries: MenuEntry[], close: () => void) {
    return (event: KeyboardEvent) => {
        const hit = entries.filter(isItem).find((entry) => !entry.disabled && !entry.items && matchesShortcut(entry, event));
        if (hit) {
            event.preventDefault();
            event.stopPropagation();
            close();
            hit.onSelect?.();
        }
    };
}

/**
 * Right-click menu around any entity. Per the design system, every entity has
 * the same menu everywhere; build `items` from the entity's action definitions.
 */
export function ContextMenu({ items, children, onOpenChange, width = 232 }: { items: MenuEntry[] | (() => MenuEntry[]); children: ReactNode; onOpenChange?: (open: boolean) => void; width?: number }) {
    const [entries, setEntries] = useState<MenuEntry[]>([]);
    const close = () => document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
    const onKeyDown = useShortcutKeys(entries, close);

    return (
        <ContextMenuPrimitive.Root
            modal={false}
            onOpenChange={(open) => {
                if (open) {
                    setEntries(typeof items === 'function' ? items() : items);
                }
                onOpenChange?.(open);
            }}
        >
            <ContextMenuPrimitive.Trigger asChild>{children}</ContextMenuPrimitive.Trigger>
            <ContextMenuPrimitive.Portal>
                <ContextMenuPrimitive.Content className="sx-menu sx-menu-floating" style={{ width }} onKeyDown={onKeyDown} collisionPadding={8}>
                    <MenuEntries kit={ContextMenuPrimitive} entries={entries} />
                </ContextMenuPrimitive.Content>
            </ContextMenuPrimitive.Portal>
        </ContextMenuPrimitive.Root>
    );
}

/** Menu opened from a button ("…", property pills, view options). */
export function DropdownMenu({
    items,
    trigger,
    align = 'start',
    width = 232,
    open: controlledOpen,
    onOpenChange,
}: {
    items: MenuEntry[];
    trigger: ReactNode;
    align?: 'start' | 'end' | 'center';
    width?: number;
    open?: boolean;
    onOpenChange?: (open: boolean) => void;
}) {
    const [uncontrolledOpen, setUncontrolledOpen] = useState(false);
    const open = controlledOpen ?? uncontrolledOpen;
    const setOpen = (value: boolean) => {
        setUncontrolledOpen(value);
        onOpenChange?.(value);
    };
    const onKeyDown = useShortcutKeys(items, () => setOpen(false));
    const searchable = items.filter(isItem).length >= SEARCH_THRESHOLD;
    const [query, setQuery] = useState('');
    const visible = searchable && query ? items.filter((entry) => isItem(entry) && `${entry.label} ${entry.keywords ?? ''}`.toLowerCase().includes(query.toLowerCase())) : items;

    return (
        <DropdownMenuPrimitive.Root
            open={open}
            onOpenChange={(value) => {
                setOpen(value);
                if (!value) {
                    setQuery('');
                }
            }}
            modal={false}
        >
            <DropdownMenuPrimitive.Trigger asChild>{trigger}</DropdownMenuPrimitive.Trigger>
            <DropdownMenuPrimitive.Portal>
                <DropdownMenuPrimitive.Content className="sx-menu sx-menu-floating" align={align} sideOffset={4} style={{ width }} onKeyDown={searchable ? undefined : onKeyDown} collisionPadding={8}>
                    {searchable && (
                        <div className="sx-menu-search">
                            <Icon name="search" size={14} />
                            <input
                                autoFocus
                                placeholder="Filtern…"
                                value={query}
                                onChange={(event) => setQuery(event.target.value)}
                                onKeyDown={(event) => {
                                    if (!['ArrowDown', 'ArrowUp', 'Escape', 'Enter'].includes(event.key)) {
                                        event.stopPropagation();
                                    }
                                }}
                            />
                        </div>
                    )}
                    <MenuEntries kit={DropdownMenuPrimitive} entries={visible} />
                    {searchable && visible.length === 0 && <div className="sx-menu-label">Nichts gefunden</div>}
                </DropdownMenuPrimitive.Content>
            </DropdownMenuPrimitive.Portal>
        </DropdownMenuPrimitive.Root>
    );
}
