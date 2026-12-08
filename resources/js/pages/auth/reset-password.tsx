import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { PasswordInput } from '@/components/password-input';
import AuthLayout from '@/layouts/auth-layout';
import { Button, Input } from '@/ui/primitives';

export default function ResetPassword({ email, token }: { email: string; token: string }) {
    const form = useForm({ token, email, password: '', password_confirmation: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/reset-password', { onFinish: () => form.reset('password', 'password_confirmation') });
    };

    return (
        <AuthLayout title="Neues Passwort">
            <form className="sx-auth-form" onSubmit={submit}>
                <Input label="E-Mail" type="email" autoComplete="email" value={form.data.email} onChange={(event) => form.setData('email', event.target.value)} error={form.errors.email} required />
                <PasswordInput label="Neues Passwort" autoFocus autoComplete="new-password" value={form.data.password} onChange={(event) => form.setData('password', event.target.value)} error={form.errors.password} required />
                <PasswordInput label="Passwort wiederholen" autoComplete="new-password" value={form.data.password_confirmation} onChange={(event) => form.setData('password_confirmation', event.target.value)} required />
                <Button type="submit" variant="primary" size="lg" pending={form.processing} disabled={form.processing}>
                    Passwort speichern
                </Button>
            </form>
        </AuthLayout>
    );
}
