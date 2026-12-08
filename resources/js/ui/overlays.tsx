import * as DialogPrimitive from '@radix-ui/react-dialog';
import * as TooltipPrimitive from '@radix-ui/react-tooltip';
import { useSyncExternalStore, type ReactNode } from 'react';
import type { IconName } from './icons';
import { cx, Icon, Kbd, type Keys } from './primitives';

export function TooltipProvider({ children }: { children: ReactNode }) {
    return <TooltipPrimitive.Provider delayDuration={500}>{children}</TooltipPrimitive.Provider>;
}

/** Tooltip with an optional shortcut hint, shown after 500 ms hover. */
export function Tooltip({ label, shortcut, side = 'top', children }: { label: ReactNode; shortcut?: Keys; side?: 'top' | 'bottom' | 'left' | 'right'; children: ReactNode }) {
    return (
        <TooltipPrimitive.Root>
            <TooltipPrimitive.Trigger asChild>{children}</TooltipPrimitive.Trigger>
            <TooltipPrimitive.Portal>
                <TooltipPrimitive.Content side={side} sideOffset={6} className="sx-tip sx-tip-floating">
                    {label}
                    {shortcut && <Kbd keys={shortcut} size="sm" />}
                </TooltipPrimitive.Content>
            </TooltipPrimitive.Portal>
        </TooltipPrimitive.Root>
    );
}

/**
 * Modal dialog. Per the design system, dialogs are only for irreversible
 * actions and focused input; `mod+enter` confirms, `Esc` cancels.
 */
export function Dialog({
    open,
    onOpenChange,
    title,
    description,
    children,
    footer,
    width = 440,
    onConfirm,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    title: string;
    description?: ReactNode;
    children?: ReactNode;
    footer?: ReactNode;
    width?: number;
    onConfirm?: () => void;
}) {
    return (
        <DialogPrimitive.Root open={open} onOpenChange={onOpenChange}>
            <DialogPrimitive.Portal>
                <DialogPrimitive.Overlay className="sx-scrim" />
                <DialogPrimitive.Content
                    className="sx-dialog sx-dialog-floating"
                    style={{ width }}
                    onKeyDown={(event) => {
                        if (onConfirm && event.key === 'Enter' && (event.metaKey || event.ctrlKey)) {
                            event.preventDefault();
                            onConfirm();
                        }
                    }}
                >
                    <div className="sx-dialog-head">
                        <div>
                            <DialogPrimitive.Title className="title-2">{title}</DialogPrimitive.Title>
                            {description ? (
                                <DialogPrimitive.Description className="sx-dialog-desc">{description}</DialogPrimitive.Description>
                            ) : (
                                <DialogPrimitive.Description className="sr-only">{title}</DialogPrimitive.Description>
                            )}
                        </div>
                        <DialogPrimitive.Close className="sx-btn sx-btn-ghost sx-btn-sm sx-btn-icononly" aria-label="Schließen">
                            <Icon name="x" size={14} />
                        </DialogPrimitive.Close>
                    </div>
                    {children && <div className="sx-dialog-body">{children}</div>}
                    {footer && <div className="sx-dialog-foot">{footer}</div>}
                </DialogPrimitive.Content>
            </DialogPrimitive.Portal>
        </DialogPrimitive.Root>
    );
}

export type ToastTone = 'neutral' | 'success' | 'danger' | 'warning' | 'info' | 'pending';

export type ToastData = {
    id: number;
    tone?: ToastTone;
    title: string;
    description?: string;
    action?: string;
    actionShortcut?: Keys;
    onAction?: () => void;
    icon?: IconName;
};

export function Toast({ tone = 'neutral', title, description, action, actionShortcut, onAction, icon }: Omit<ToastData, 'id'>) {
    const icons: Record<ToastTone, IconName> = { neutral: icon ?? 'check', success: 'circle-check', danger: 'circle-alert', warning: 'triangle-alert', info: 'info', pending: 'loader-circle' };

    return (
        <div role="status" className={cx('sx-toast', 'sx-toast-' + tone)}>
            <Icon name={icons[tone]} size={14} className={cx('sx-toast-icon', tone === 'pending' && 'sx-spin')} />
            <div className="sx-toast-text">
                <div className="sx-toast-title">{title}</div>
                {description && <div className="sx-toast-desc">{description}</div>}
            </div>
            {action && (
                <button type="button" className="sx-toast-action" onClick={onAction}>
                    {action}
                    {actionShortcut && <Kbd keys={actionShortcut} size="sm" />}
                </button>
            )}
        </div>
    );
}

let toasts: ToastData[] = [];
let nextToastId = 1;
const listeners = new Set<() => void>();
const emit = () => listeners.forEach((listener) => listener());

/** Shows a toast. Toasts with an action stay 8 s, others 4 s; danger toasts stay 8 s. */
export function toast(data: Omit<ToastData, 'id'>): number {
    const id = nextToastId++;
    toasts = [...toasts.slice(-2), { ...data, id }];
    emit();
    const lifetime = data.action || data.tone === 'danger' ? 8000 : 4000;
    window.setTimeout(() => dismissToast(id), lifetime);

    return id;
}

export function dismissToast(id: number): void {
    toasts = toasts.filter((item) => item.id !== id);
    emit();
}

export function ToastHost() {
    const items = useSyncExternalStore(
        (listener) => {
            listeners.add(listener);

            return () => listeners.delete(listener);
        },
        () => toasts,
    );

    return (
        <div className="sx-toast-host sx-toast-stack" aria-live="polite">
            {items.map((item) => (
                <Toast
                    key={item.id}
                    {...item}
                    onAction={
                        item.onAction
                            ? () => {
                                  item.onAction?.();
                                  dismissToast(item.id);
                              }
                            : undefined
                    }
                />
            ))}
        </div>
    );
}
