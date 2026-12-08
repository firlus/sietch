import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { PasswordInput } from '@/components/password-input';
import AuthLayout from '@/layouts/auth-layout';
import { Button, Icon, Input } from '@/ui/primitives';

export default function SetupAccount() {
    const form = useForm({ name: '', email: '', password: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/setup');
    };

    return (
        <AuthLayout title="Sietch einrichten" description="Lege das erste Konto an. Es wird Administrator dieser Instanz." steps={[1, 2]}>
            <form className="sx-auth-form" onSubmit={submit}>
                <Input label="Name" autoFocus autoComplete="name" placeholder="Alex Berg" value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} error={form.errors.name} required />
                <Input label="E-Mail" type="email" autoComplete="email" placeholder="alex@example.org" value={form.data.email} onChange={(event) => form.setData('email', event.target.value)} error={form.errors.email} required />
                <PasswordInput label="Passwort" autoComplete="new-password" value={form.data.password} onChange={(event) => form.setData('password', event.target.value)} error={form.errors.password} hint="Mindestens 8 Zeichen." required />
                <div className="sx-notice">
                    <Icon name="info" size={14} />
                    <span>Keine Bestätigungsmail: Das Konto ist sofort aktiv. Danach entscheidest du, ob sich weitere Personen registrieren dürfen.</span>
                </div>
                <Button type="submit" variant="primary" size="lg" pending={form.processing} disabled={form.processing}>
                    Konto anlegen
                </Button>
            </form>
        </AuthLayout>
    );
}
