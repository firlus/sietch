import { Link, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { PasswordInput } from '@/components/password-input';
import AuthLayout from '@/layouts/auth-layout';
import { Button, Checkbox, Icon, Input } from '@/ui/primitives';

export default function Login({ status }: { status?: string }) {
    const { instance } = usePage().props;
    const form = useForm({ email: '', password: '', remember: true });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/login', { onFinish: () => form.reset('password') });
    };

    return (
        <AuthLayout
            title="Anmelden"
            footer={
                <>
                    <Link href="/forgot-password">Passwort vergessen?</Link>
                    {instance.registrationOpen && <Link href="/register">Konto anlegen</Link>}
                </>
            }
        >
            {status && (
                <div className="sx-notice sx-notice-success">
                    <Icon name="circle-check" size={14} />
                    <span>{status}</span>
                </div>
            )}
            <form className="sx-auth-form" onSubmit={submit}>
                <Input label="E-Mail" type="email" autoFocus autoComplete="email" value={form.data.email} onChange={(event) => form.setData('email', event.target.value)} error={form.errors.email} required />
                <PasswordInput label="Passwort" autoComplete="current-password" value={form.data.password} onChange={(event) => form.setData('password', event.target.value)} error={form.errors.password} required />
                <Checkbox label="Angemeldet bleiben" checked={form.data.remember} onChange={(checked) => form.setData('remember', checked)} />
                <Button type="submit" variant="primary" size="lg" pending={form.processing} disabled={form.processing}>
                    Anmelden
                </Button>
            </form>
        </AuthLayout>
    );
}
