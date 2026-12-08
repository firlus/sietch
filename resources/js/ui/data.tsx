import { forwardRef, type HTMLAttributes, type ReactNode } from 'react';
import type { IconName } from './icons';
import { Button, Checkbox, cx, Icon, Kbd, type Keys } from './primitives';

type ListRowProps = Omit<HTMLAttributes<HTMLDivElement>, 'title'> & {
    leading?: ReactNode;
    title: ReactNode;
    subtitle?: ReactNode;
    meta?: ReactNode;
    trailing?: ReactNode;
    /** Keyboard cursor. Exactly one per list. */
    focused?: boolean;
    selected?: boolean;
    /** Optimistic mutation not yet confirmed by the server. */
    pending?: boolean;
    done?: boolean;
    dense?: boolean;
    /** Defined = render the selection checkbox slot. */
    checkbox?: boolean;
    onCheck?: (checked: boolean) => void;
};

/** The universal list row. Tasks, mails, files and contacts are all ListRows with different slots. */
export const ListRow = forwardRef<HTMLDivElement, ListRowProps>(function ListRow(
    { leading, title, subtitle, meta, trailing, focused, selected, pending, done, checkbox, onCheck, dense, className, ...rest },
    ref,
) {
    return (
        <div
            ref={ref}
            role="option"
            aria-selected={!!selected}
            data-focused={focused || undefined}
            className={cx('sx-row', className, focused && 'is-focused', selected && 'is-selected', pending && 'is-pending', done && 'is-done', dense && 'is-dense')}
            {...rest}
        >
            {checkbox !== undefined && (
                <span className={cx('sx-row-check', (selected || checkbox) && 'is-visible')}>
                    <Checkbox checked={!!selected} onChange={onCheck} aria-label="Auswählen" />
                </span>
            )}
            {leading && <span className="sx-row-lead">{leading}</span>}
            <span className="sx-row-main">
                <span className="sx-row-title">{title}</span>
                {subtitle && <span className="sx-row-sub">{subtitle}</span>}
            </span>
            {meta && <span className="sx-row-meta">{meta}</span>}
            {trailing && <span className="sx-row-trail">{trailing}</span>}
        </div>
    );
});

export function ListGroupHeader({ label, count, icon, collapsed, onToggle, onAdd }: { label: string; count?: number; icon?: ReactNode; collapsed?: boolean; onToggle?: () => void; onAdd?: () => void }) {
    return (
        <div className="sx-group" role="presentation">
            <button type="button" className="sx-group-toggle" onClick={onToggle} aria-expanded={!collapsed}>
                <Icon name={collapsed ? 'chevron-right' : 'chevron-down'} size={12} />
                {icon}
                <span className="sx-group-label">{label}</span>
                {count != null && <span className="sx-group-count">{count}</span>}
            </button>
            {onAdd && (
                <button type="button" className="sx-group-add-btn" aria-label="Aufgabe in dieser Gruppe anlegen" onClick={onAdd}>
                    <Icon name="plus" size={14} className="sx-group-add" />
                </button>
            )}
        </div>
    );
}

type PropertyPillProps = Omit<HTMLAttributes<HTMLButtonElement>, 'title'> & {
    icon?: IconName;
    lead?: ReactNode;
    label?: ReactNode;
    placeholder?: string;
    shortcut?: string;
    tone?: 'danger' | 'warning';
};

/** Compact property button (status, priority, date, project, label). Click or its shortcut opens a menu. */
export const PropertyPill = forwardRef<HTMLButtonElement, PropertyPillProps>(function PropertyPill({ icon, lead, label, placeholder, shortcut, tone, className, ...rest }, ref) {
    const empty = label === undefined || label === null || label === '';

    return (
        <button ref={ref} type="button" {...rest} className={cx('sx-pill', empty && 'is-empty', tone && 'sx-pill-' + tone, className)} title={shortcut ? `Ändern (${shortcut})` : undefined}>
            {lead ?? (icon && <Icon name={icon} size={12} />)}
            <span>{empty ? placeholder : label}</span>
        </button>
    );
});

export function PropertyList({ rows }: { rows: Array<{ label: string; value: ReactNode }> }) {
    return (
        <dl className="sx-props">
            {rows.map((row) => (
                <div className="sx-props-row" key={row.label}>
                    <dt>{row.label}</dt>
                    <dd>{row.value}</dd>
                </div>
            ))}
        </dl>
    );
}

export function Widget({ title, icon, count, action, actionShortcut, onAction, children, span = 1 }: { title: string; icon?: IconName; count?: number; action?: string; actionShortcut?: Keys; onAction?: () => void; children?: ReactNode; span?: 1 | 2 }) {
    return (
        <section className="sx-widget" style={{ gridColumn: `span ${span}` }}>
            <header className="sx-widget-head">
                {icon && <Icon name={icon} size={14} className="sx-widget-icon" />}
                <h3 className="sx-widget-title">{title}</h3>
                {count != null && <span className="sx-widget-count">{count}</span>}
                {action && (
                    <button type="button" className="sx-widget-link" onClick={onAction}>
                        {action}
                        {actionShortcut && <Kbd keys={actionShortcut} size="sm" />}
                    </button>
                )}
            </header>
            <div className="sx-widget-body">{children}</div>
        </section>
    );
}

export function EmptyState({ icon = 'inbox', title, description, action, shortcut, onAction }: { icon?: IconName; title: string; description?: string; action?: string; shortcut?: Keys; onAction?: () => void }) {
    return (
        <div className="sx-empty">
            <Icon name={icon} size={24} strokeWidth={1.5} className="sx-empty-icon" />
            <div className="title-2">{title}</div>
            {description && <p className="sx-empty-desc">{description}</p>}
            {action && (
                <Button variant="secondary" shortcut={shortcut} onClick={onAction}>
                    {action}
                </Button>
            )}
        </div>
    );
}
