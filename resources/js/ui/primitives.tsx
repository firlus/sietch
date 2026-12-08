import { forwardRef, type ButtonHTMLAttributes, type CSSProperties, type InputHTMLAttributes, type ReactNode, type TextareaHTMLAttributes } from 'react';
import { ICONS, type IconName } from './icons';
import type { LabelColor, Priority, TaskStatus } from '@/types';

export const cx = (...classes: Array<string | false | null | undefined>): string => classes.filter(Boolean).join(' ');

export const isMac = typeof navigator !== 'undefined' && /Mac|iPhone|iPad/.test(navigator.platform);

export type IconProps = { name: IconName; size?: number; strokeWidth?: number; className?: string; style?: CSSProperties; label?: string };

/** Lucide icon by name; inherits `color`. */
export function Icon({ name, size = 14, strokeWidth = 1.75, className, style, label }: IconProps) {
    const Component = ICONS[name];

    return (
        <Component
            className={cx('sx-icon', className)}
            size={size}
            strokeWidth={strokeWidth}
            style={style}
            role={label ? 'img' : undefined}
            aria-label={label}
            aria-hidden={label ? undefined : true}
        />
    );
}

const KEY_GLYPHS: Record<string, string> = {
    cmd: '⌘',
    ctrl: '⌃',
    alt: isMac ? '⌥' : 'Alt',
    opt: '⌥',
    shift: '⇧',
    enter: '↵',
    esc: 'Esc',
    up: '↑',
    down: '↓',
    left: '←',
    right: '→',
    tab: 'Tab',
    backspace: '⌫',
    space: 'Space',
    home: 'Home',
    end: 'End',
};

export type Keys = string | string[];

/** Splits "mod+k" or "g i" into display parts. */
export function keyParts(keys: Keys): string[] {
    if (Array.isArray(keys)) {
        return keys;
    }
    if (/\s/.test(keys.trim())) {
        return keys.trim().split(/\s+/).flatMap((key, index) => (index ? ['then', key] : [key]));
    }

    return keys === '+' ? ['+'] : keys.split('+');
}

export function keyGlyph(key: string): string {
    const lower = key.toLowerCase();
    if (lower === 'mod') {
        return isMac ? '⌘' : 'Ctrl';
    }

    return KEY_GLYPHS[lower] ?? key.toUpperCase();
}

/** Keyboard hint. */
export function Kbd({ keys, size = 'md', className }: { keys: Keys; size?: 'sm' | 'md'; className?: string }) {
    return (
        <span className={cx('sx-kbd-group', size === 'sm' && 'sx-kbd-sm', className)}>
            {keyParts(keys).map((key, index) =>
                key === 'then' ? (
                    <span key={index} className="sx-kbd-then">
                        dann
                    </span>
                ) : (
                    <kbd key={index} className="sx-kbd">
                        {keyGlyph(key)}
                    </kbd>
                ),
            )}
        </span>
    );
}

export type ButtonProps = ButtonHTMLAttributes<HTMLButtonElement> & {
    variant?: 'primary' | 'secondary' | 'ghost' | 'danger';
    size?: 'sm' | 'md' | 'lg';
    icon?: IconName;
    iconRight?: IconName;
    shortcut?: Keys;
    pending?: boolean;
};

export const Button = forwardRef<HTMLButtonElement, ButtonProps>(function Button(
    { variant = 'secondary', size = 'md', icon, iconRight, shortcut, children, className, pending, type = 'button', ...rest },
    ref,
) {
    return (
        <button
            ref={ref}
            type={type}
            {...rest}
            className={cx('sx-btn', 'sx-btn-' + variant, 'sx-btn-' + size, !children && 'sx-btn-icononly', pending && 'is-pending', className)}
        >
            {icon && <Icon name={icon} size={size === 'sm' ? 12 : 14} />}
            {children && <span className="sx-btn-label">{children}</span>}
            {iconRight && <Icon name={iconRight} size={12} className="sx-btn-icon-right" />}
            {shortcut && <Kbd keys={shortcut} size="sm" className="sx-btn-kbd" />}
        </button>
    );
});

export type IconButtonProps = ButtonHTMLAttributes<HTMLButtonElement> & {
    icon: IconName;
    label: string;
    shortcut?: string;
    size?: 'sm' | 'md';
    variant?: 'ghost' | 'secondary';
};

export const IconButton = forwardRef<HTMLButtonElement, IconButtonProps>(function IconButton(
    { icon, label, size = 'md', variant = 'ghost', shortcut, className, type = 'button', ...rest },
    ref,
) {
    const title = shortcut ? `${label} (${shortcut})` : label;

    return (
        <button
            ref={ref}
            type={type}
            {...rest}
            aria-label={label}
            title={title}
            className={cx('sx-btn', 'sx-btn-' + variant, 'sx-btn-' + size, 'sx-btn-icononly', className)}
        >
            <Icon name={icon} size={size === 'sm' ? 14 : 16} />
        </button>
    );
});

export type InputProps = Omit<InputHTMLAttributes<HTMLInputElement>, 'size'> & {
    label?: string;
    icon?: IconName;
    hint?: ReactNode;
    error?: string;
    shortcut?: Keys;
    size?: 'md' | 'lg';
    trailing?: ReactNode;
};

export const Input = forwardRef<HTMLInputElement, InputProps>(function Input(
    { icon, size = 'md', error, hint, label, shortcut, id, className, trailing, ...rest },
    ref,
) {
    const inputId = id ?? (label ? 'in-' + label.replace(/\W+/g, '-').toLowerCase() : undefined);

    return (
        <div className={cx('sx-field', className)}>
            {label && (
                <label className="sx-field-label" htmlFor={inputId}>
                    {label}
                </label>
            )}
            <div className={cx('sx-input', 'sx-input-' + size, error && 'is-error')}>
                {icon && <Icon name={icon} size={14} className="sx-input-icon" />}
                <input ref={ref} id={inputId} aria-invalid={!!error || undefined} {...rest} />
                {trailing}
                {shortcut && <Kbd keys={shortcut} size="sm" />}
            </div>
            {(error || hint) && (
                <div className={cx('sx-field-hint', error && 'is-error')}>
                    {error && <Icon name="circle-alert" size={12} />}
                    {error || hint}
                </div>
            )}
        </div>
    );
});

export type TextareaProps = TextareaHTMLAttributes<HTMLTextAreaElement> & { label?: string; hint?: ReactNode };

export const Textarea = forwardRef<HTMLTextAreaElement, TextareaProps>(function Textarea({ label, hint, rows = 3, className, id, ...rest }, ref) {
    const textareaId = id ?? (label ? 'ta-' + label.replace(/\W+/g, '-').toLowerCase() : undefined);

    return (
        <div className={cx('sx-field', className)}>
            {label && (
                <label className="sx-field-label" htmlFor={textareaId}>
                    {label}
                </label>
            )}
            <textarea ref={ref} id={textareaId} className="sx-textarea" rows={rows} {...rest} />
            {hint && <div className="sx-field-hint">{hint}</div>}
        </div>
    );
});

export function Checkbox({
    checked,
    indeterminate,
    label,
    onChange,
    disabled,
    ...rest
}: {
    checked?: boolean;
    indeterminate?: boolean;
    label?: ReactNode;
    disabled?: boolean;
    onChange?: (checked: boolean) => void;
    'aria-label'?: string;
}) {
    return (
        <label className={cx('sx-check', disabled && 'is-disabled')}>
            <button
                type="button"
                role="checkbox"
                aria-checked={indeterminate ? 'mixed' : !!checked}
                disabled={disabled}
                className={cx('sx-check-box', (checked || indeterminate) && 'is-on')}
                onClick={(event) => {
                    event.stopPropagation();
                    onChange?.(!checked);
                }}
                {...rest}
            >
                {indeterminate ? <span className="sx-check-dash" /> : checked ? <Icon name="check" size={11} strokeWidth={3} /> : null}
            </button>
            {label && <span>{label}</span>}
        </label>
    );
}

export function Switch({ checked, label, onChange, disabled, id }: { checked?: boolean; label?: ReactNode; disabled?: boolean; onChange?: (checked: boolean) => void; id?: string }) {
    return (
        <label className={cx('sx-switch', disabled && 'is-disabled')}>
            <button
                id={id}
                type="button"
                role="switch"
                aria-checked={!!checked}
                disabled={disabled}
                className={cx('sx-switch-track', checked && 'is-on')}
                onClick={() => onChange?.(!checked)}
            >
                <span className="sx-switch-thumb" />
            </button>
            {label && <span>{label}</span>}
        </label>
    );
}

export function Badge({ tone = 'neutral', icon, children }: { tone?: 'neutral' | 'accent' | 'success' | 'warning' | 'danger' | 'info' | 'outline'; icon?: IconName; children?: ReactNode }) {
    return (
        <span className={cx('sx-badge', 'sx-badge-' + tone)}>
            {icon && <Icon name={icon} size={11} strokeWidth={2} />}
            {children}
        </span>
    );
}

/** Colored dot for projects and tags. Accepts a label color or a custom hex value. */
export function LabelDot({ color = 'gray', size = 8 }: { color?: LabelColor | string; size?: number }) {
    return <span className="sx-dot" style={{ width: size, height: size, background: colorValue(color) }} aria-hidden="true" />;
}

export function colorValue(color: string): string {
    return color.startsWith('#') ? color : `var(--label-${color})`;
}

const AVATAR_COLORS: LabelColor[] = ['orange', 'teal', 'blue', 'violet', 'pink', 'green', 'yellow', 'red'];

export function Avatar({ name = '?', size = 20, src }: { name: string; size?: 16 | 18 | 20 | 28; src?: string }) {
    const initials = name
        .split(/\s+/)
        .map((word) => word[0])
        .slice(0, 2)
        .join('')
        .toUpperCase();
    let hash = 0;
    for (const char of name) {
        hash = (hash * 31 + char.charCodeAt(0)) >>> 0;
    }
    const color = AVATAR_COLORS[hash % AVATAR_COLORS.length];

    return (
        <span className="sx-avatar" title={name} style={{ width: size, height: size, fontSize: Math.round(size * 0.42), ['--av' as string]: `var(--label-${color})` }}>
            {src ? <img src={src} alt="" /> : initials}
        </span>
    );
}

export const STATUS_LABELS: Record<TaskStatus, string> = {
    backlog: 'Backlog',
    todo: 'Offen',
    progress: 'In Arbeit',
    waiting: 'Wartet',
    done: 'Erledigt',
    canceled: 'Abgebrochen',
};

/** Task status, drawn like a progress ring. */
export function StatusIcon({ status = 'todo', size = 14 }: { status?: TaskStatus; size?: number }) {
    const radius = 5.5;
    const common = { width: size, height: size, viewBox: '0 0 14 14', className: 'sx-status sx-status-' + status, role: 'img', 'aria-label': STATUS_LABELS[status] };

    if (status === 'backlog') {
        return (
            <svg {...common}>
                <circle cx="7" cy="7" r={radius} fill="none" stroke="currentColor" strokeWidth="1.5" strokeDasharray="1.6 1.8" />
            </svg>
        );
    }
    if (status === 'todo') {
        return (
            <svg {...common}>
                <circle cx="7" cy="7" r={radius} fill="none" stroke="currentColor" strokeWidth="1.5" />
            </svg>
        );
    }
    if (status === 'progress' || status === 'waiting') {
        const fraction = status === 'progress' ? 0.5 : 0.75;
        const angle = 2 * Math.PI * fraction;
        const x = 7 + 3 * Math.sin(angle);
        const y = 7 - 3 * Math.cos(angle);

        return (
            <svg {...common}>
                <circle cx="7" cy="7" r={radius} fill="none" stroke="currentColor" strokeWidth="1.5" />
                <path d={`M7 7 L7 4 A3 3 0 ${fraction > 0.5 ? 1 : 0} 1 ${x.toFixed(2)} ${y.toFixed(2)} Z`} fill="currentColor" />
            </svg>
        );
    }
    if (status === 'done') {
        return (
            <svg {...common}>
                <circle cx="7" cy="7" r="6.25" fill="currentColor" />
                <path d="M4.4 7.2l1.8 1.8 3.5-3.7" fill="none" stroke="var(--bg-surface)" strokeWidth="1.6" strokeLinecap="round" strokeLinejoin="round" />
            </svg>
        );
    }

    return (
        <svg {...common}>
            <circle cx="7" cy="7" r="6.25" fill="currentColor" />
            <path d="M5 5l4 4M9 5l-4 4" stroke="var(--bg-surface)" strokeWidth="1.6" strokeLinecap="round" />
        </svg>
    );
}

export const PRIORITY_LABELS: Record<Priority, string> = { none: 'Keine', low: 'Niedrig', medium: 'Mittel', high: 'Hoch', urgent: 'Dringend' };

export function PriorityIcon({ priority = 'none', size = 14 }: { priority?: Priority; size?: number }) {
    const common = { width: size, height: size, viewBox: '0 0 14 14', role: 'img', 'aria-label': PRIORITY_LABELS[priority], className: 'sx-prio sx-prio-' + priority };

    if (priority === 'urgent') {
        return (
            <svg {...common}>
                <rect x="1" y="1" width="12" height="12" rx="3" fill="currentColor" />
                <path d="M7 3.8v4" stroke="var(--bg-surface)" strokeWidth="1.8" strokeLinecap="round" />
                <circle cx="7" cy="10.1" r="1" fill="var(--bg-surface)" />
            </svg>
        );
    }
    if (priority === 'none') {
        return (
            <svg {...common}>
                <path d="M2.5 7h2M6 7h2M9.5 7h2" stroke="currentColor" strokeWidth="1.5" strokeLinecap="round" />
            </svg>
        );
    }
    const level = { low: 1, medium: 2, high: 3 }[priority];

    return (
        <svg {...common}>
            {[0, 1, 2].map((index) => (
                <rect key={index} x={1.5 + index * 4} y={9 - index * 3} width="3" height={3 + index * 3} rx="1" fill="currentColor" opacity={index < level ? 1 : 0.3} />
            ))}
        </svg>
    );
}

export type EntityType = 'mail' | 'task' | 'event' | 'file' | 'project' | 'contact' | 'note' | 'action' | 'view' | 'tag';

const ENTITY: Record<EntityType, [IconName, string]> = {
    mail: ['mail', 'Mail'],
    task: ['circle-check', 'Aufgabe'],
    event: ['calendar', 'Termin'],
    file: ['file', 'Datei'],
    project: ['folder-kanban', 'Projekt'],
    contact: ['user', 'Kontakt'],
    note: ['notebook', 'Notiz'],
    action: ['command', 'Aktion'],
    view: ['layers', 'Ansicht'],
    tag: ['tag', 'Label'],
};

export function EntityIcon({ type, size = 14 }: { type: EntityType; size?: number }) {
    const [icon, label] = ENTITY[type] ?? ENTITY.action;

    return (
        <span className={'sx-entity sx-entity-' + type} title={label}>
            <Icon name={icon} size={size} label={label} />
        </span>
    );
}
