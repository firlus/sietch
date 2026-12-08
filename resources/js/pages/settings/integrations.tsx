import { router } from '@inertiajs/react';
import { useState } from 'react';
import SettingsLayout from '@/layouts/settings-layout';
import { formatTimestamp } from '@/lib/format';
import { copyText } from '@/lib/task-actions';
import { Tabs } from '@/ui/navigation';
import { Icon, IconButton } from '@/ui/primitives';

type Connection = { client_id: string; name: string; connected_at: string | null; last_used_at: string | null };

function Code({ children }: { children: string }) {
    return (
        <div className="sx-code">
            <code>{children}</code>
            <IconButton icon="copy" label="Kopieren" size="sm" onClick={() => copyText(children, 'Kopiert')} />
        </div>
    );
}

/** In-app guide for connecting agents to the Sietch MCP server, plus connected clients. */
export default function Integrations({ mcpUrl, connections }: { mcpUrl: string; connections: Connection[] }) {
    const [client, setClient] = useState<'code' | 'desktop' | 'other'>('code');
    const isLocal = /localhost|127\.0\.0\.1|\.test\b/.test(mcpUrl) || mcpUrl.startsWith('http://');

    return (
        <SettingsLayout title="MCP und Agenten" active="integrations">
            <section className="sx-section">
                <div className="sx-section-head">
                    <h2 className="title-2" style={{ margin: 0 }}>Sietch mit einem Agenten verbinden</h2>
                    <p>Sietch hat einen MCP-Server. Agenten wie Claude können damit Projekte, Labels und Aufgaben lesen und ändern. Die Anmeldung läuft über den Browser, du bestätigst jeden Client einmal. Änderungen erscheinen sofort in allen offenen Ansichten, markiert mit dem Namen des Clients.</p>
                </div>
                <div className="sx-field">
                    <span className="sx-field-label">Server-Adresse</span>
                    <Code>{mcpUrl}</Code>
                </div>
            </section>

            <section className="sx-section">
                <Tabs
                    value={client}
                    onChange={(value) => setClient(value as typeof client)}
                    tabs={[
                        { value: 'code', label: 'Claude Code' },
                        { value: 'desktop', label: 'Claude Desktop und claude.ai' },
                        { value: 'other', label: 'Andere Clients' },
                    ]}
                />
                {client === 'code' && (
                    <ol className="sx-ol">
                        <li>
                            <b>Server hinzufügen</b> (im Terminal, gilt für alle Projekte):
                            <Code>{`claude mcp add --transport http --scope user sietch ${mcpUrl}`}</Code>
                        </li>
                        <li>
                            <b>Anmelden:</b> In Claude Code <span className="sx-kbd-inline">/mcp</span> eingeben, „sietch“ wählen und „Authenticate“. Der Browser öffnet Sietch, dort auf „Erlauben“ klicken.
                        </li>
                        <li>
                            <b>Ausprobieren:</b> „Was steht heute in Sietch an?“ oder „Leg im Projekt Steuer 2026 eine Aufgabe für Freitag an.“
                        </li>
                    </ol>
                )}
                {client === 'desktop' && (
                    <ol className="sx-ol">
                        <li>
                            <b>Connector anlegen:</b> In Claude unter Einstellungen › Connectors › „Custom Connector hinzufügen“. Name „Sietch“, URL:
                            <Code>{mcpUrl}</Code>
                        </li>
                        <li>
                            <b>Verbinden:</b> Auf „Verbinden“ klicken, im Sietch-Fenster anmelden und „Erlauben“ wählen.
                        </li>
                        <li>
                            <b>Im Chat aktivieren:</b> Über das Werkzeug-Menü im Eingabefeld die Sietch-Tools einschalten.
                        </li>
                        {isLocal && (
                            <li className="sx-notice">
                                <Icon name="info" size={14} />
                                <span>Diese Instanz läuft unter {new URL(mcpUrl).origin}. Claude Desktop und claude.ai verbinden sich über die Server von Anthropic und brauchen eine öffentlich erreichbare HTTPS-Adresse. Für rein lokale Tests: Claude Code nutzen oder einen Tunnel (z. B. Cloudflare Tunnel) vor Sietch schalten und APP_URL darauf setzen.</span>
                            </li>
                        )}
                    </ol>
                )}
                {client === 'other' && (
                    <ol className="sx-ol">
                        <li>
                            Jeder MCP-Client mit <b>Streamable HTTP</b> und <b>OAuth 2.1</b> (Dynamic Client Registration) funktioniert, etwa Cursor oder VS Code. Die URL ist oben.
                        </li>
                        <li>
                            Clients ohne OAuth-Unterstützung können über <span className="sx-kbd-inline">mcp-remote</span> verbinden:
                            <Code>{`npx mcp-remote ${mcpUrl}`}</Code>
                        </li>
                    </ol>
                )}
            </section>

            <section className="sx-section">
                <div className="sx-section-head">
                    <h2 className="title-2" style={{ margin: 0 }}>Verbundene Clients</h2>
                    <p>Trennen entzieht dem Client sofort den Zugriff. Er muss sich danach neu anmelden.</p>
                </div>
                {connections.length === 0 ? (
                    <p className="sx-muted">Noch kein Client verbunden.</p>
                ) : (
                    <table className="sx-table">
                        <thead>
                            <tr>
                                <th>Client</th>
                                <th>Verbunden</th>
                                <th>Zuletzt aktiv</th>
                                <th />
                            </tr>
                        </thead>
                        <tbody>
                            {connections.map((connection) => (
                                <tr key={connection.client_id}>
                                    <td>
                                        <span className="sx-inline-icon">
                                            <Icon name="bot" size={14} /> {connection.name}
                                        </span>
                                    </td>
                                    <td className="sx-muted">{connection.connected_at ? formatTimestamp(connection.connected_at) : '–'}</td>
                                    <td className="sx-muted">{connection.last_used_at ? formatTimestamp(connection.last_used_at) : '–'}</td>
                                    <td style={{ textAlign: 'right' }}>
                                        <button type="button" className="sx-btn sx-btn-ghost sx-btn-sm" onClick={() => router.delete(`/settings/integrations/${connection.client_id}`, { preserveScroll: true })}>
                                            <span className="sx-btn-label">Trennen</span>
                                        </button>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}
            </section>
        </SettingsLayout>
    );
}
