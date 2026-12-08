import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import AuthLayout from '@/layouts/auth-layout';
import { Button, cx } from '@/ui/primitives';

export default function SetupRegistration({ registrationOpen }: { registrationOpen: boolean }) {
    const form = useForm({ registration_open: registrationOpen });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/setup/registration');
    };

    const options = [
        { value: false, title: 'Nur ich', text: 'Niemand sonst kann ein Konto anlegen. Du kannst das später in den Einstellungen ändern.' },
        { value: true, title: 'Andere dürfen sich registrieren', text: 'Jede Person, die diese Adresse kennt, kann ein eigenes Konto anlegen. Ihre Daten bleiben getrennt von deinen.' },
    ];

    return (
        <AuthLayout title="Wer darf ein Konto anlegen?" description="Diese Einstellung gilt für die ganze Instanz." steps={[2, 2]}>
            <form className="sx-auth-form" onSubmit={submit}>
                <div className="sx-choice" role="radiogroup" aria-label="Registrierung">
                    {options.map((option) => (
                        <button
                            key={String(option.value)}
                            type="button"
                            role="radio"
                            aria-checked={form.data.registration_open === option.value}
                            className={cx('sx-choice-item', form.data.registration_open === option.value && 'is-on')}
                            onClick={() => form.setData('registration_open', option.value)}
                        >
                            <span className="sx-radio" />
                            <span>
                                <span className="body-medium">{option.title}</span>
                                <p>{option.text}</p>
                            </span>
                        </button>
                    ))}
                </div>
                <Button type="submit" variant="primary" size="lg" pending={form.processing} disabled={form.processing}>
                    Einrichtung abschließen
                </Button>
            </form>
        </AuthLayout>
    );
}
