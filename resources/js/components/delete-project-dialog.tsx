import { router } from '@inertiajs/react';
import { useState } from 'react';
import { setUi, useUi } from '@/lib/ui-store';
import { Dialog } from '@/ui/overlays';
import { Button, cx } from '@/ui/primitives';

/**
 * Deleting a project is the one project action with a dialog: it decides
 * what happens to everything inside.
 */
export function DeleteProjectDialog() {
    const project = useUi((ui) => ui.deleteProject);
    const [mode, setMode] = useState<'lift' | 'cascade'>('lift');
    const close = () => setUi({ deleteProject: null });

    const submit = () => {
        if (!project) {
            return;
        }
        router.delete(`/projects/${project.id}`, { data: { mode }, onSuccess: close });
    };

    const options = [
        { value: 'lift' as const, title: 'Inhalt behalten', text: project?.parent_id ? 'Unterprojekte, Aufgaben und Labels wandern ins übergeordnete Projekt.' : 'Unterprojekte wandern auf die oberste Ebene, Aufgaben in den Eingang, Labels werden global.' },
        { value: 'cascade' as const, title: 'Alles löschen', text: 'Das Projekt, alle Unterprojekte und ihre Aufgaben kommen in den Papierkorb.' },
    ];

    return (
        <Dialog
            open={!!project}
            onOpenChange={(open) => !open && close()}
            title={`„${project?.name ?? ''}“ löschen?`}
            description="Archivieren blendet ein Projekt nur aus und ist jederzeit umkehrbar."
            onConfirm={submit}
            footer={
                <>
                    <Button variant="ghost" onClick={close} shortcut="esc">
                        Abbrechen
                    </Button>
                    <Button variant="danger" onClick={submit} shortcut="mod+enter">
                        Projekt löschen
                    </Button>
                </>
            }
        >
            <div className="sx-choice" role="radiogroup">
                {options.map((option) => (
                    <button key={option.value} type="button" role="radio" aria-checked={mode === option.value} className={cx('sx-choice-item', mode === option.value && 'is-on')} onClick={() => setMode(option.value)}>
                        <span className="sx-radio" />
                        <span>
                            <span className="body-medium">{option.title}</span>
                            <p>{option.text}</p>
                        </span>
                    </button>
                ))}
            </div>
        </Dialog>
    );
}
