import { useEffect, useRef } from 'react';
import { setUi } from '@/lib/ui-store';

/** Makes C ("Neu im aktuellen Bereich") run `create` while the calling page is mounted. */
export function useCreateHere(create: () => void): void {
    const ref = useRef(create);
    ref.current = create;

    useEffect(() => {
        const handler = () => ref.current();
        setUi({ createHere: handler });

        return () => setUi({ createHere: null });
    }, []);
}
