import { Link } from '@inertiajs/react';
import { forwardRef, type ComponentPropsWithoutRef, type ReactNode } from 'react';
import type { IconName } from './icons';
import { cx, Icon, LabelDot } from './primitives';

type SidebarItemProps = Omit<ComponentPropsWithoutRef<typeof Link>, 'title'> & {
    icon?: IconName;
    dot?: string;
    emoji?: string | null;
    label: string;
    count?: number;
    active?: boolean;
    shortcut?: string;
    depth?: number;
    trailing?: ReactNode;
    leading?: ReactNode;
};

/** Sidebar entry. `depth` indents nested projects. */
export const SidebarItem = forwardRef<HTMLAnchorElement, SidebarItemProps>(function SidebarItem(
    { icon, label, count, active, dot, emoji, shortcut, depth = 0, trailing, leading, className, ...rest },
    ref,
) {
    return (
        <Link
            ref={ref}
            {...rest}
            className={cx('sx-side-item', active && 'is-active', className)}
            aria-current={active ? 'page' : undefined}
            title={shortcut ? `${label} (${shortcut})` : undefined}
            style={depth ? { paddingLeft: 8 + depth * 14 } : undefined}
        >
            {leading}
            <span className="sx-side-lead">{emoji ? <span className="sx-side-emoji">{emoji}</span> : dot ? <LabelDot color={dot} /> : icon ? <Icon name={icon} size={16} /> : null}</span>
            <span className="sx-side-label">{label}</span>
            {trailing}
            {count != null && count > 0 && <span className="sx-side-count">{count}</span>}
        </Link>
    );
});

export type SyncState = 'synced' | 'syncing' | 'offline' | 'error';

export function SyncIndicator({ state = 'synced', pending = 0, label }: { state?: SyncState; pending?: number; label?: string }) {
    const map: Record<SyncState, [IconName, string]> = {
        synced: ['cloud', 'Synchronisiert'],
        syncing: ['refresh-cw', pending ? `${pending} ${pending === 1 ? 'Änderung wird' : 'Änderungen werden'} gesendet` : 'Synchronisiere…'],
        offline: ['cloud-off', 'Offline · Live-Updates pausiert'],
        error: ['circle-alert', 'Sync-Fehler'],
    };
    const [icon, text] = map[state];

    return (
        <span className={cx('sx-sync', 'sx-sync-' + state)} role="status">
            <Icon name={icon} size={12} className={state === 'syncing' ? 'sx-spin' : undefined} />
            {label ?? text}
        </span>
    );
}

/** Header above every list or detail view: breadcrumb, filters, view switch, actions. */
export function ViewHeader({ crumbs = [], icon, lead, actions, children, count }: { crumbs: ReactNode[]; icon?: IconName; lead?: ReactNode; actions?: ReactNode; children?: ReactNode; count?: number }) {
    return (
        <header className="sx-vh">
            <div className="sx-vh-crumbs">
                {lead ?? (icon && <Icon name={icon} size={16} className="sx-vh-icon" />)}
                {crumbs.map((crumb, index) => (
                    <span key={index} className={cx('sx-vh-crumb', index === crumbs.length - 1 && 'is-last')}>
                        {index > 0 && <Icon name="chevron-right" size={12} className="sx-vh-sep" />}
                        {crumb}
                    </span>
                ))}
                {count != null && <span className="sx-vh-count">{count}</span>}
            </div>
            <div className="sx-vh-mid">{children}</div>
            <div className="sx-vh-actions">{actions}</div>
        </header>
    );
}

export type SegmentOption = { value: string; label?: string; icon?: IconName; title?: string; shortcut?: string };

export function SegmentedControl({ options, value, onChange, size = 'md' }: { options: SegmentOption[]; value: string; onChange?: (value: string) => void; size?: 'sm' | 'md' }) {
    return (
        <div className={cx('sx-seg', 'sx-seg-' + size)} role="radiogroup">
            {options.map((option) => (
                <button
                    key={option.value}
                    type="button"
                    role="radio"
                    aria-checked={value === option.value}
                    aria-label={option.label ?? option.title}
                    className={cx('sx-seg-item', value === option.value && 'is-on')}
                    onClick={() => onChange?.(option.value)}
                    title={option.shortcut ? `${option.label ?? option.title} (${option.shortcut})` : option.title}
                >
                    {option.icon && <Icon name={option.icon} size={14} />}
                    {option.label}
                </button>
            ))}
        </div>
    );
}

export function FilterChip({ label, value, icon, operator = 'ist', onRemove }: { label: string; value: string; icon?: IconName; operator?: string; onRemove?: () => void }) {
    return (
        <span className="sx-filter">
            {icon && <Icon name={icon} size={12} />}
            <span className="sx-filter-k">{label}</span>
            <span className="sx-filter-op">{operator}</span>
            <span className="sx-filter-v">{value}</span>
            <button type="button" aria-label="Filter entfernen" className="sx-filter-x" onClick={onRemove}>
                <Icon name="x" size={12} />
            </button>
        </span>
    );
}

export function Tabs({ tabs, value, onChange }: { tabs: Array<{ value: string; label: string; count?: number; href?: string }>; value: string; onChange?: (value: string) => void }) {
    return (
        <div className="sx-tabs" role="tablist">
            {tabs.map((tab) =>
                tab.href ? (
                    <Link key={tab.value} href={tab.href} role="tab" aria-selected={value === tab.value} className={cx('sx-tab', value === tab.value && 'is-on')} prefetch preserveScroll>
                        {tab.label}
                        {tab.count != null && <span className="sx-tab-count">{tab.count}</span>}
                    </Link>
                ) : (
                    <button key={tab.value} type="button" role="tab" aria-selected={value === tab.value} className={cx('sx-tab', value === tab.value && 'is-on')} onClick={() => onChange?.(tab.value)}>
                        {tab.label}
                        {tab.count != null && <span className="sx-tab-count">{tab.count}</span>}
                    </button>
                ),
            )}
        </div>
    );
}
