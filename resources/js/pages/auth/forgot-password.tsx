import { Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import AuthLayout from '@/layouts/auth-layout';
import { Button, Icon, Input } from '@/ui/primitives';

export default function ForgotPassword({ status }: { status?: string }) {
    const form = useForm({ email: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/forgot-password');
    };

    return (
        <AuthLayout title="Passwort zurücksetzen" description="Wir schicken dir einen Link, mit dem du ein neues Passwort setzt." footer={<Link href="/login">Zurück zur Anmeldung</Link>}>
            {status && (
                <div className="sx-notice sx-notice-success">
                    <Icon name="circle-check" size={14} />
                    <span>{status}</span>
                </div>
            )}
            <form className="sx-auth-form" onSubmit={submit}>
                <Input label="E-Mail" type="email" autoFocus autoComplete="email" value={form.data.email} onChange={(event) => form.setData('email', event.target.value)} error={form.errors.email} required />
                <Button type="submit" variant="primary" size="lg" pending={form.processing} disabled={form.processing}>
                    Link senden
                </Button>
            </form>
        </AuthLayout>
    );
}
