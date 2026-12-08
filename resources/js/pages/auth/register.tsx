import { Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { PasswordInput } from '@/components/password-input';
import AuthLayout from '@/layouts/auth-layout';
import { Button, Input } from '@/ui/primitives';

export default function Register() {
    const form = useForm({ name: '', email: '', password: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/register');
    };

    return (
        <AuthLayout title="Konto anlegen" description="Deine Daten sind nur für dich sichtbar." footer={<Link href="/login">Ich habe schon ein Konto</Link>}>
            <form className="sx-auth-form" onSubmit={submit}>
                <Input label="Name" autoFocus autoComplete="name" value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} error={form.errors.name} required />
                <Input label="E-Mail" type="email" autoComplete="email" value={form.data.email} onChange={(event) => form.setData('email', event.target.value)} error={form.errors.email} required />
                <PasswordInput label="Passwort" autoComplete="new-password" value={form.data.password} onChange={(event) => form.setData('password', event.target.value)} error={form.errors.password} hint="Mindestens 8 Zeichen." required />
                <Button type="submit" variant="primary" size="lg" pending={form.processing} disabled={form.processing}>
                    Konto anlegen
                </Button>
            </form>
        </AuthLayout>
    );
}
