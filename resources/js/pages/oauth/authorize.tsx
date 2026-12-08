import { usePage } from '@inertiajs/react';
import AuthLayout from '@/layouts/auth-layout';
import { Button, Icon } from '@/ui/primitives';

type Props = {
    client: { id: string; name: string };
    scopes: Array<{ id: string; description: string }>;
    state: string | null;
    authToken: string;
    csrfToken: string;
};

/**
 * OAuth consent screen for MCP clients. Plain HTML forms on purpose: approving
 * redirects to the client's callback URL, which Inertia must not follow.
 */
export default function Authorize({ client, state, authToken, csrfToken }: Props) {
    const user = usePage().props.auth.user;
    const hidden = (
        <>
            <input type="hidden" name="_token" value={csrfToken} />
            <input type="hidden" name="state" value={state ?? ''} />
            <input type="hidden" name="client_id" value={client.id} />
            <input type="hidden" name="auth_token" value={authToken} />
        </>
    );

    return (
        <AuthLayout title={`„${client.name}“ verbinden?`} description={`Angemeldet als ${user?.email ?? ''}.`}>
            <div className="sx-consent">
                <div className="sx-consent-row">
                    <Icon name="bot" size={16} />
                    <span>
                        <b>{client.name}</b> erhält Zugriff auf deine Projekte, Labels und Aufgaben und kann sie lesen, anlegen, ändern und löschen.
                    </span>
                </div>
                <div className="sx-consent-row sx-muted">
                    <Icon name="history" size={16} />
                    <span>Jede Änderung erscheint im Verlauf mit dem Namen dieses Clients. Trennen kannst du ihn jederzeit unter Einstellungen › MCP und Agenten.</span>
                </div>
            </div>
            <div className="sx-consent-actions">
                <form method="post" action="/oauth/authorize">
                    {hidden}
                    <Button type="submit" variant="primary" size="lg" autoFocus>
                        Erlauben
                    </Button>
                </form>
                <form method="post" action="/oauth/authorize">
                    <input type="hidden" name="_method" value="DELETE" />
                    {hidden}
                    <Button type="submit" variant="ghost" size="lg">
                        Ablehnen
                    </Button>
                </form>
            </div>
        </AuthLayout>
    );
}
