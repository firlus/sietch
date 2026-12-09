import { useCallback, useEffect, useRef } from 'react';

/**
 * Saves a value after a pause in typing and when the component unmounts
 * (or flush() is called on blur). Never saves the same value twice.
 */
export function useAutosave(value: string, save: (value: string) => void, delay = 800) {
    const saved = useRef(value);
    const latest = useRef(value);
    const saveRef = useRef(save);
    saveRef.current = save;
    latest.current = value;

    const flush = useCallback(() => {
        if (latest.current !== saved.current) {
            saved.current = latest.current;
            saveRef.current(latest.current);
        }
    }, []);

    /** Treat a value from the server as saved (no echo save). */
    const reset = useCallback((next: string) => {
        saved.current = next;
        latest.current = next;
    }, []);

    useEffect(() => {
        if (value === saved.current) {
            return;
        }
        const timer = window.setTimeout(flush, delay);

        return () => window.clearTimeout(timer);
    }, [value, delay, flush]);

    useEffect(() => () => flush(), [flush]);

    return { flush, reset };
}
