import { useEffect, useRef, useSyncExternalStore } from 'react';
import { isMac } from '@/ui/primitives';

/**
 * The one shortcut registry (design system: "Tastatur").
 *
 * - Keys are written as "mod+k", "shift+c", "e" or sequences like "g t".
 * - Shortcuts never fire while a text field, menu or dialog has focus,
 *   unless marked `allowInInput` (mod+k); native undo keeps working in fields.
 * - Later registrations win over earlier ones for the same keys, so an inner
 *   context (detail panel, list) overrides the global one while mounted.
 * - Buttons, menus, tooltips and the "?" sheet read labels from here.
 */
export type Shortcut = {
    id: string;
    keys: string | string[];
    label: string;
    group: string;
    run: (event: KeyboardEvent) => void;
    when?: () => boolean;
    /** Also fire while a text field, menu or dialog has focus (e.g. mod+k). */
    allowInInput?: boolean;
    /** Hide from the "?" sheet. */
    hidden?: boolean;
};

type Entry = Shortcut & { order: number };

let entries: Entry[] = [];
let order = 0;
let snapshot: Entry[] = [];
const listeners = new Set<() => void>();

let pendingPrefix: string | null = null;
let pendingTimer: number | undefined;
const prefixListeners = new Set<() => void>();

let singleKeyShortcutsEnabled = true;

function emit(): void {
    snapshot = [...entries];
    listeners.forEach((listener) => listener());
}

function setPrefix(prefix: string | null): void {
    pendingPrefix = prefix;
    window.clearTimeout(pendingTimer);
    if (prefix) {
        pendingTimer = window.setTimeout(() => setPrefix(null), 1000);
    }
    prefixListeners.forEach((listener) => listener());
}

export function registerShortcuts(shortcuts: Shortcut[]): () => void {
    const added = shortcuts.map((shortcut) => ({ ...shortcut, order: order++ }));
    entries = [...entries, ...added];
    emit();

    return () => {
        entries = entries.filter((entry) => !added.includes(entry));
        emit();
    };
}

export function setSingleKeyShortcutsEnabled(enabled: boolean): void {
    singleKeyShortcutsEnabled = enabled;
}

/** Turns a keydown event into the registry notation, e.g. "mod+shift+z", "?" or "shift+c". */
export function normalizeEvent(event: KeyboardEvent): string {
    const parts: string[] = [];
    const mod = isMac ? event.metaKey : event.ctrlKey;
    if (mod) {
        parts.push('mod');
    }
    if (event.altKey) {
        parts.push('alt');
    }

    let key = event.key;
    const named: Record<string, string> = { ' ': 'space', ArrowUp: 'up', ArrowDown: 'down', ArrowLeft: 'left', ArrowRight: 'right', Escape: 'esc', Enter: 'enter', Backspace: 'backspace', Delete: 'delete', Tab: 'tab', Home: 'home', End: 'end', F2: 'f2' };
    key = named[key] ?? key.toLowerCase();

    const isLetter = /^[a-z]$/.test(key);
    const isNamed = Object.values(named).includes(key);
    if (event.shiftKey && (isLetter || isNamed || mod)) {
        parts.push('shift');
    }
    parts.push(key);

    return parts.join('+');
}

function isTypingTarget(target: EventTarget | null): boolean {
    if (!(target instanceof HTMLElement)) {
        return false;
    }

    return target.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName);
}

function isInsideOverlay(target: EventTarget | null): boolean {
    return target instanceof HTMLElement && !!target.closest('[role="menu"], [role="dialog"], [data-overlay]');
}

function keysOf(entry: Entry): string[] {
    return (Array.isArray(entry.keys) ? entry.keys : [entry.keys]).map((keys) => keys.toLowerCase());
}

function isSingleKey(combo: string): boolean {
    return !combo.includes('mod+') && !combo.includes('alt+');
}

function handleKeyDown(event: KeyboardEvent): void {
    if (event.defaultPrevented || event.isComposing) {
        return;
    }
    const combo = normalizeEvent(event);
    if (['shift', 'meta', 'control', 'alt'].includes(combo.split('+').pop() ?? '')) {
        return;
    }
    const typing = isTypingTarget(event.target);
    const inOverlay = isInsideOverlay(event.target);
    const candidates = [...entries].sort((a, b) => b.order - a.order).filter((entry) => !entry.when || entry.when());

    const sequence = pendingPrefix ? `${pendingPrefix} ${combo}` : null;
    if (sequence) {
        setPrefix(null);
        const hit = candidates.find((entry) => keysOf(entry).includes(sequence));
        if (hit) {
            event.preventDefault();
            hit.run(event);

            return;
        }
    }

    const hit = candidates.find((entry) => keysOf(entry).includes(combo));
    const blockedByTyping = (entry: Entry) => (typing || inOverlay) && !entry.allowInInput;
    if (hit && !blockedByTyping(hit) && (singleKeyShortcutsEnabled || !isSingleKey(combo) || combo === 'esc')) {
        event.preventDefault();
        hit.run(event);

        return;
    }

    if (!typing && !inOverlay && singleKeyShortcutsEnabled && candidates.some((entry) => keysOf(entry).some((keys) => keys.startsWith(combo + ' ')))) {
        event.preventDefault();
        setPrefix(combo);
    }
}

let installed = false;

export function installShortcutListener(): void {
    if (installed || typeof window === 'undefined') {
        return;
    }
    installed = true;
    window.addEventListener('keydown', handleKeyDown);
}

/** Registers shortcuts for the lifetime of the calling component. The latest `run` closures are always used. */
export function useShortcuts(shortcuts: Shortcut[], enabled = true): void {
    const ref = useRef(shortcuts);
    ref.current = shortcuts;
    const signature = shortcuts.map((shortcut) => `${shortcut.id}:${String(shortcut.keys)}`).join('|');

    useEffect(() => {
        if (!enabled) {
            return;
        }

        return registerShortcuts(
            ref.current.map((shortcut, index) => ({
                ...shortcut,
                run: (event) => ref.current[index]?.run(event),
                when: () => ref.current[index]?.when?.() ?? true,
            })),
        );
    }, [signature, enabled]);
}

export function useRegisteredShortcuts(): Shortcut[] {
    return useSyncExternalStore(
        (listener) => {
            listeners.add(listener);

            return () => listeners.delete(listener);
        },
        () => snapshot,
    );
}

export function usePendingPrefix(): string | null {
    return useSyncExternalStore(
        (listener) => {
            prefixListeners.add(listener);

            return () => prefixListeners.delete(listener);
        },
        () => pendingPrefix,
    );
}

/** Display form of the first key binding, e.g. for tooltips. */
export function primaryKeys(shortcut: Pick<Shortcut, 'keys'>): string {
    return Array.isArray(shortcut.keys) ? shortcut.keys[0] : shortcut.keys;
}
