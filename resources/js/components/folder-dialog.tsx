import { router } from '@inertiajs/react';
import { useEffect, useState, type FormEvent } from 'react';
import { setUi, useUi } from '@/lib/ui-store';
import { Dialog } from '@/ui/overlays';
import { Button, Input } from '@/ui/primitives';

/** Create or rename a doc folder. */
export function FolderDialog() {
    const state = useUi((ui) => ui.folderDialog);
    const [name, setName] = useState('');
    const [error, setError] = useState<string | undefined>();
    const [processing, setProcessing] = useState(false);

    useEffect(() => {
        if (state) {
            setName(state.folder?.name ?? '');
            setError(undefined);
        }
    }, [state]);

    const close = () => setUi({ folderDialog: null });

    const submit = (event?: FormEvent) => {
        event?.preventDefault();
        if (!name.trim()) {
            setError('Gib dem Ordner einen Namen.');

            return;
        }
        setProcessing(true);
        const options = {
            preserveScroll: true,
            preserveState: true,
            onError: (errors: Record<string, string>) => setError(Object.values(errors)[0]),
            onSuccess: close,
            onFinish: () => setProcessing(false),
        };
        if (state?.folder) {
            router.patch(`/doc-folders/${state.folder.id}`, { name: name.trim() }, options);
        } else {
            router.post('/doc-folders', { ...state?.defaults, name: name.trim() }, options);
        }
    };

    return (
        <Dialog
            open={!!state}
            onOpenChange={(open) => !open && close()}
            title={state?.folder ? 'Ordner umbenennen' : 'Neuer Ordner'}
            onConfirm={() => submit()}
            footer={
                <>
                    <Button variant="ghost" onClick={close} shortcut="esc">
                        Abbrechen
                    </Button>
                    <Button variant="primary" onClick={() => submit()} shortcut="mod+enter" pending={processing} disabled={processing}>
                        {state?.folder ? 'Speichern' : 'Anlegen'}
                    </Button>
                </>
            }
        >
            <form onSubmit={submit} className="sx-form-stack">
                <Input label="Name" autoFocus value={name} placeholder="Belege" onChange={(event) => setName(event.target.value)} error={error} />
            </form>
        </Dialog>
    );
}
