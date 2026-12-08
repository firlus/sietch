import { router } from '@inertiajs/react';
import SettingsLayout from '@/layouts/settings-layout';
import { toast } from '@/ui/overlays';
import { Switch } from '@/ui/primitives';

export default function Instance({ registrationOpen, userCount }: { registrationOpen: boolean; userCount: number }) {
    const update = (value: boolean) =>
        router.put('/settings/instance', { registration_open: value }, {
            preserveScroll: true,
            optimistic: () => ({ registrationOpen: value }),
            onSuccess: () => toast({ title: value ? 'Registrierung geöffnet' : 'Registrierung geschlossen' }),
        });

    return (
        <SettingsLayout title="Instanz" active="instance">
            <section className="sx-section">
                <div className="sx-section-head">
                    <h2 className="title-2" style={{ margin: 0 }}>Konten</h2>
                    <p>
                        {userCount === 1 ? 'Auf dieser Instanz gibt es ein Konto.' : `Auf dieser Instanz gibt es ${userCount} Konten.`} Die Daten jedes Kontos sind für andere unsichtbar.
                    </p>
                </div>
                <div className="sx-setting-row">
                    <div>
                        <div className="body-medium">Registrierung offen</div>
                        <p>Wenn aktiv, kann jede Person mit Zugang zu dieser Adresse unter /register ein eigenes Konto anlegen.</p>
                    </div>
                    <Switch checked={registrationOpen} onChange={update} />
                </div>
            </section>
        </SettingsLayout>
    );
}
