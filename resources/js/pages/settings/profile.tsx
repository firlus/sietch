import { router, useForm, usePage } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { PasswordInput } from '@/components/password-input';
import SettingsLayout from '@/layouts/settings-layout';
import { ACCENTS, currentAccent, currentTheme, setAccent, toggleTheme, type Accent } from '@/lib/theme';
import { toast } from '@/ui/overlays';
import { SegmentedControl } from '@/ui/navigation';
import { Button, cx, Input } from '@/ui/primitives';

export default function Profile() {
    const user = usePage().props.auth.user!;
    const profile = useForm({ name: user.name, email: user.email });
    const password = useForm({ current_password: '', password: '', password_confirmation: '' });
    const [theme, setThemeState] = useState(currentTheme());
    const [accent, setAccentState] = useState<Accent>(currentAccent());

    const saveProfile = (event: FormEvent) => {
        event.preventDefault();
        profile.put('/user/profile-information', { errorBag: 'updateProfileInformation', preserveScroll: true, onSuccess: () => toast({ title: 'Profil gespeichert' }) });
    };
    const savePassword = (event: FormEvent) => {
        event.preventDefault();
        password.put('/user/password', { errorBag: 'updatePassword', preserveScroll: true, onSuccess: () => { password.reset(); toast({ title: 'Passwort geändert' }); } });
    };

    return (
        <SettingsLayout title="Profil" active="profile">
            <section className="sx-section">
                <div className="sx-section-head">
                    <h2 className="title-2" style={{ margin: 0 }}>Profil</h2>
                </div>
                <form className="sx-form-stack" onSubmit={saveProfile}>
                    <Input label="Name" value={profile.data.name} onChange={(event) => profile.setData('name', event.target.value)} error={profile.errors.name} />
                    <Input label="E-Mail" type="email" value={profile.data.email} onChange={(event) => profile.setData('email', event.target.value)} error={profile.errors.email} />
                    <div className="sx-form-actions">
                        <Button type="submit" variant="primary" pending={profile.processing} disabled={profile.processing || !profile.isDirty}>
                            Speichern
                        </Button>
                    </div>
                </form>
            </section>

            <section className="sx-section">
                <div className="sx-section-head">
                    <h2 className="title-2" style={{ margin: 0 }}>Darstellung</h2>
                    <p>Gilt für diesen Browser.</p>
                </div>
                <div className="sx-setting-row">
                    <div>
                        <div className="body-medium">Theme</div>
                        <p>Wechseln mit ⌘⇧L.</p>
                    </div>
                    <SegmentedControl
                        size="sm"
                        value={theme}
                        onChange={(value) => {
                            if (value !== theme) {
                                setThemeState(toggleTheme());
                            }
                        }}
                        options={[
                            { value: 'dark', label: 'Dunkel', icon: 'moon' },
                            { value: 'light', label: 'Hell', icon: 'sun' },
                        ]}
                    />
                </div>
                <div className="sx-setting-row">
                    <div>
                        <div className="body-medium">Akzentfarbe</div>
                        <p>Für Fokus, Auswahl und die Primäraktion.</p>
                    </div>
                    <div className="sx-swatches" role="radiogroup" aria-label="Akzentfarbe">
                        {ACCENTS.map((item) => (
                            <button
                                key={item.value}
                                type="button"
                                role="radio"
                                aria-checked={accent === item.value}
                                title={item.label}
                                aria-label={item.label}
                                className={cx('sx-swatch', accent === item.value && 'is-on')}
                                style={{ background: `var(--accent-${item.value})` }}
                                onClick={() => {
                                    setAccent(item.value);
                                    setAccentState(item.value);
                                }}
                            />
                        ))}
                    </div>
                </div>
            </section>

            <section className="sx-section">
                <div className="sx-section-head">
                    <h2 className="title-2" style={{ margin: 0 }}>Aufgaben</h2>
                </div>
                <div className="sx-setting-row">
                    <div>
                        <div className="body-medium">Aufgaben-Ansicht</div>
                        <p>Wie Aufgabenansichten öffnen. Projekte können das im Projektmenü überschreiben.</p>
                    </div>
                    <SegmentedControl
                        size="sm"
                        value={user.task_layout}
                        onChange={(value) =>
                            router.put('/settings/preferences', { task_layout: value }, { preserveScroll: true, onSuccess: () => toast({ title: 'Gespeichert' }) })
                        }
                        options={[
                            { value: 'list', label: 'Liste', icon: 'list' },
                            { value: 'board', label: 'Board', icon: 'square-kanban' },
                        ]}
                    />
                </div>
            </section>

            <section className="sx-section">
                <div className="sx-section-head">
                    <h2 className="title-2" style={{ margin: 0 }}>Passwort</h2>
                </div>
                <form className="sx-form-stack" onSubmit={savePassword}>
                    <PasswordInput label="Aktuelles Passwort" autoComplete="current-password" value={password.data.current_password} onChange={(event) => password.setData('current_password', event.target.value)} error={password.errors.current_password} />
                    <PasswordInput label="Neues Passwort" autoComplete="new-password" value={password.data.password} onChange={(event) => password.setData('password', event.target.value)} error={password.errors.password} />
                    <PasswordInput label="Neues Passwort wiederholen" autoComplete="new-password" value={password.data.password_confirmation} onChange={(event) => password.setData('password_confirmation', event.target.value)} />
                    <div className="sx-form-actions">
                        <Button type="submit" variant="secondary" pending={password.processing} disabled={password.processing || !password.data.password}>
                            Passwort ändern
                        </Button>
                    </div>
                </form>
            </section>
        </SettingsLayout>
    );
}
