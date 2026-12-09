<p align="center"><img src="resources/images/brand/sietch-mark.svg" width="96" alt=""></p>

<h1 align="center">Sietch</h1>

<p align="center">Dein selbst gehosteter Ort für alles: Aufgaben, Docs, Mail, Projekte und bald Kalender, Kontakte und Dateien.</p>

<p align="center"><a href="https://github.com/firlus/sietch/actions/workflows/ci.yml"><img src="https://github.com/firlus/sietch/actions/workflows/ci.yml/badge.svg" alt="ci"></a></p>

- **Projekte als Rückgrat.** Projekte lassen sich beliebig tief verschachteln. Was in einem Unterprojekt liegt, zählt automatisch auch zu allen übergeordneten Projekten. Emoji und Farbe pro Projekt.
- **Ein Eingang für alles.** Was noch keinem Projekt gehört, landet im Eingang (`G I`): Aufgaben, Docs, Ordner und Mails zusammen, mit `M` schnell in ein Projekt verschoben. Aufgaben und Docs haben zusätzlich ihren eigenen Eingang.
- **Aufgaben wie in Linear oder Todoist.** Status, Priorität, Fälligkeit mit Uhrzeit, Dauer, Wiederholung, Unteraufgaben, Labels, Markdown-Beschreibung, Kommentare und ein vollständiger Verlauf. Als Liste oder Board, global (Eingang, Heute, Demnächst, Alle) oder pro Projekt; die Standardansicht stellst du im Profil ein und überschreibst sie je Projekt.
- **Docs wie in Obsidian.** Markdown-Dokumente mit Live-Vorschau: Formatierung erscheint beim Schreiben, die Syntax nur auf der Zeile mit dem Cursor. Ordner beliebig tief, Labels, Kommentare, Drag and Drop. Die Docs-Seite zeigt alle Projekte mit Unterprojekten, Ordnern und Docs als einen Baum, das gewählte Doc steht bearbeitbar daneben; im Projekt erscheinen die Docs der Unterprojekte als Projektordner.
- **Mail wie in Superhuman.** Beliebig viele IMAP/SMTP-Postfächer, synchronisiert jede Minute. Konversationen statt Einzelmails, Lesebereich daneben, alles per Tastatur: `J`/`K`, `E` archiviert, `U` gelesen, `R` antwortet, `M` verschiebt ins Projekt, `T` macht eine verknüpfte Aufgabe daraus. Projektregeln je Postfach (Absender oder Empfänger, `*@firma.de`) sortieren eingehende Mails, der Rest landet im Eingang. HTML-Mails laufen abgeschottet ohne Skripte, externe Bilder erst auf Klick. Senden lässt sich 10 Sekunden lang rückgängig machen.
- **Alles hängt zusammen.** `[[` oder `@` in Beschreibungen, Kommentaren und Docs erwähnt Aufgaben, Docs, Mails und Projekte. Jede Erwähnung verknüpft beide Seiten; „Verknüpft“ zeigt sie, `L` verknüpft ohne Text.
- **Papierkorb.** Gelöschte Aufgaben, Docs, Ordner und Mails liegen 30 Tage im Papierkorb (`G X`) und lassen sich wiederherstellen.
- **Tastatur zuerst.** `⌘K` findet alles, Einzeltasten-Kürzel für jede häufige Aktion, Rechtsklick-Menüs überall, Rückgängig mit `⌘Z`.
- **Live.** Änderungen erscheinen sofort in allen offenen Ansichten, auch wenn ein Agent sie macht.
- **Gebaut für Agenten.** Ein MCP-Server mit Anmeldung im Browser: Claude Code, Claude Desktop und andere Clients können Projekte, Labels, Aufgaben, Docs, Mails, Postfächer und Verknüpfungen lesen und ändern und Mails senden. Jede Änderung ist im Verlauf dem Agenten zugeordnet.
- **Deins.** Läuft auf deinem Server, lädt nichts von Dritten. Wer sich registrieren darf, entscheidest du.

## Installation

Sietch läuft als Docker-Compose-Stack aus sechs Containern: App (PHP-FPM und nginx), Reverb (WebSockets für Live-Updates), Queue-Worker, Scheduler, PostgreSQL 18 und Redis. Das Image `ghcr.io/firlus/sietch` gibt es für `amd64`.

### Voraussetzungen

- Ein Server mit Docker und Docker Compose v2, mindestens 1 GB RAM.
- Eine Domain, deren DNS auf den Server zeigt, z. B. `sietch.example.org`.
- [Traefik](https://doc.traefik.io/traefik/) als Reverse Proxy mit einem externen Docker-Netz `web`, einem Entrypoint `websecure` und einem Zertifikats-Resolver `myresolver`. Andere Proxys gehen auch, siehe [Ohne Traefik](#ohne-traefik).

### 1. Verzeichnis und Dateien

```bash
mkdir -p /opt/sietch && cd /opt/sietch
curl -fsSLO https://raw.githubusercontent.com/firlus/sietch/main/compose.production.yaml
curl -fsSL -o .env https://raw.githubusercontent.com/firlus/sietch/main/.env.example.production
mkdir -p storage pgsql redis && sudo chown -R 1000:1000 storage
```

`storage/` enthält Logs und die Schlüssel, mit denen der MCP-Server Anmeldungen signiert. `pgsql/` und `redis/` enthalten die Daten. Alle drei gehören ins Backup.

Ist das Repository privat, lade die beiden Dateien über die GitHub-Oberfläche und melde Docker einmal an der Registry an: `echo $GITHUB_TOKEN | docker login ghcr.io -u <github-user> --password-stdin` (Token mit `read:packages`).

### 2. `.env` ausfüllen

Die Vorlage erklärt jeden Wert. Mindestens:

| Variable | Wert |
|---|---|
| `APP_VERSION` | Die Version, z. B. `v1.0.0` (siehe [Releases](https://github.com/firlus/sietch/releases)) |
| `APP_URL`, `APP_HOST` | `https://sietch.example.org` und `sietch.example.org` |
| `APP_TIMEZONE` | Deine Zeitzone, z. B. `Europe/Berlin`. Bestimmt, wann „Heute“ beginnt und wann Aufgaben überfällig sind. Nachträglich ändern verschiebt gespeicherte Zeitpunkte um den Zeitzonenunterschied. |
| `APP_KEY` | `echo "base64:$(openssl rand -base64 32)"` |
| `DB_PASSWORD` | `openssl rand -hex 24` |
| `REVERB_APP_ID`, `REVERB_APP_KEY`, `REVERB_APP_SECRET` | `openssl rand -hex 3`, `openssl rand -hex 16`, `openssl rand -hex 32` |
| `REVERB_CLIENT_HOST`, `REVERB_ALLOWED_ORIGINS` | deine Domain, `sietch.example.org` |
| `MAIL_*` | SMTP für Passwort-Zurücksetzen-Mails |

### 3. Starten

```bash
docker compose -f compose.production.yaml up -d
docker compose -f compose.production.yaml ps
```

Beim ersten Start legt der App-Container die Datenbank an und erzeugt die OAuth-Schlüssel. Nach etwa einer halben Minute sind alle Container `healthy`.

### 4. Einrichten

Öffne `https://sietch.example.org`. Sietch führt dich durch die Einrichtung:

1. **Konto anlegen.** Name, E-Mail, Passwort. Dieses erste Konto ist Administrator der Instanz. Eine Bestätigungsmail gibt es nicht.
2. **Registrierung festlegen.** „Nur ich“ (Standard) oder „Andere dürfen sich registrieren“. Änderbar unter *Einstellungen › Instanz*. Jedes Konto sieht nur seine eigenen Daten.

Links unten in der Sidebar steht „Live“, wenn die WebSocket-Verbindung steht.

### 5. Agenten verbinden (optional)

Unter *Einstellungen › MCP und Agenten* stehen die Adresse des MCP-Servers (`https://sietch.example.org/mcp`) und Anleitungen für Claude Code, Claude Desktop und andere Clients. Kurz für Claude Code:

```bash
claude mcp add --transport http --scope user sietch https://sietch.example.org/mcp
```

Dann in Claude Code `/mcp` aufrufen, „sietch“ wählen und im Browser „Erlauben“ klicken. Verbundene Clients lassen sich dort jederzeit trennen.

Danach reicht ein Satz, zum Beispiel: „Lege im Projekt Steuer 2026 ein Doc ‚Belege‘ mit einer Checkliste an und verknüpfe es mit der Aufgabe ‚Belege sammeln‘.“ Oder mit Mail: „Mach aus der Mail von der Kanzlei eine Aufgabe im Projekt Steuer 2026 und antworte, dass ich mich bis Freitag melde.“ Agenten schreiben Erwähnungen als `[[task:Titel]]`, `[[doc:Titel]]` oder `[[project:Name]]`; Sietch macht daraus Verknüpfungen. Aufgaben haben keine Nummern, sie werden über ihre ID oder ihren exakten Titel gefunden.

### Mail

Postfächer verbindest du unter *Einstellungen › Postfächer* mit IMAP- und SMTP-Zugangsdaten. Abgerufen wird jede Minute über den Scheduler, gesendet über den Queue-Worker; beide laufen im Compose-Stack mit (`scheduler`, `queue`). Die Passwörter liegen mit `APP_KEY` verschlüsselt in der Datenbank: Sichere `.env` mit dem `APP_KEY`, sonst lassen sie sich nach einer Wiederherstellung nicht mehr entschlüsseln. Anhänge liegen in `storage/` (bis 25 MB je Datei).

### Updates

```bash
cd /opt/sietch
sed -i 's/^APP_VERSION=.*/APP_VERSION=v1.1.0/' .env
docker compose -f compose.production.yaml pull
docker compose -f compose.production.yaml up -d
```

Migrationen laufen beim Start des App-Containers automatisch.

### Backup

```bash
docker compose -f compose.production.yaml exec -T db pg_dump -U sietch sietch | gzip > sietch-$(date +%F).sql.gz
tar czf sietch-storage-$(date +%F).tgz storage .env
```

Wiederherstellen: `.env` und `storage/` zurücklegen, Stack starten, dann `gunzip -c sietch-….sql.gz | docker compose -f compose.production.yaml exec -T db psql -U sietch sietch`.

### Ohne Traefik

Ohne Traefik veröffentlichst du die Ports von `app` und `reverb` nur lokal, z. B. mit einer `compose.override.yaml` neben der Compose-Datei:

```yaml
services:
  app:
    ports: ["127.0.0.1:8090:8080"]
  reverb:
    ports: ["127.0.0.1:8091:8080"]
networks:
  web:
    external: false
```

Gestartet wird dann mit `docker compose -f compose.production.yaml -f compose.override.yaml up -d`; die Traefik-Labels stören nicht. Dein Proxy muss:

- `https://sietch.example.org/` an `app:8080` weiterleiten,
- `https://sietch.example.org/app/` an `reverb:8080` weiterleiten, mit WebSocket-Upgrade (`Upgrade`- und `Connection`-Header),
- `X-Forwarded-Proto` und `X-Forwarded-For` setzen.

Beispiel für Caddy:

```caddy
sietch.example.org {
    reverse_proxy /app/* 127.0.0.1:8091
    reverse_proxy 127.0.0.1:8090
}
```

### Fehlersuche

| Symptom | Ursache |
|---|---|
| App-Container startet nicht, „storage is not writable“ | `sudo chown -R 1000:1000 storage` |
| Sidebar zeigt „Offline · Live-Updates pausiert“ | `/app/` wird nicht an Reverb geleitet, oder `REVERB_CLIENT_HOST`/`REVERB_ALLOWED_ORIGINS` passen nicht zur Domain |
| Änderungen eines Agenten erscheinen erst nach Neuladen | Queue-Worker läuft nicht: `docker compose -f compose.production.yaml logs queue` |
| Links und Weiterleitungen zeigen `http://` | Der Proxy setzt `X-Forwarded-Proto` nicht |
| Claude Desktop verbindet nicht | Die Instanz muss per HTTPS aus dem Internet erreichbar sein |

Logs aller Container: `docker compose -f compose.production.yaml logs -f`.

## Entwicklung

Lokal mit [Laravel Sail](https://laravel.com/docs/sail) (PHP 8.5, PostgreSQL 18, Redis, Mailpit, GreenMail):

```bash
cp .env.example .env
docker run --rm -v "$(pwd):/app" -w /app composer:2 install --ignore-platform-reqs
vendor/bin/sail up -d
vendor/bin/sail artisan key:generate
vendor/bin/sail artisan reverb:install
vendor/bin/sail artisan passport:keys
vendor/bin/sail artisan migrate
vendor/bin/sail npm install
vendor/bin/sail composer run dev
```

`composer run dev` startet Vite, Reverb, den Queue-Worker und die Logs. Dann <http://localhost> öffnen: Die Einrichtung beginnt.

| Befehl | |
|---|---|
| `vendor/bin/sail artisan test --compact` | Tests (PHPUnit) |
| `vendor/bin/sail bin pint --dirty` | Code formatieren |
| `vendor/bin/sail npm run types` | TypeScript prüfen |
| `vendor/bin/sail npm run build` | Typen prüfen und Assets bauen |

Zum Ausprobieren des Mail-Clients läuft [GreenMail](https://greenmail-mail-test.github.io/greenmail/) als Test-Mailserver: Postfach `dev@sietch.test` (Passwort `dev`), Server `greenmail`, IMAP-Port 3143, SMTP-Port 3025, ohne Verschlüsselung. Jede Adresse `…@sietch.test` wird beim ersten Login angelegt. `GREENMAIL_HOST=greenmail` aktiviert die Integrationstests (`--group integration`).

Konventionen, Architektur und der Verweis auf das Designsystem stehen in [CLAUDE.md](CLAUDE.md). Commits folgen [gitmoji](https://gitmoji.dev).

### Releases

Jeder Push läuft durch [ci](.github/workflows/ci.yml) (Pint, TypeScript und Build, Tests auf PostgreSQL). Ein Tag `v*` baut zusätzlich das Image für `amd64`, veröffentlicht es als `ghcr.io/firlus/sietch:<tag>` und `:latest` und legt ein GitHub-Release an:

```bash
git tag v1.0.0 && git push origin v1.0.0
```

## Aufbau

Laravel 13, Inertia 3 mit React 19 und TypeScript, Tailwind 4, Laravel Reverb, Laravel MCP mit Passport (OAuth 2.1), PostgreSQL und Redis.

| Bereich | Wo |
|---|---|
| Fachlogik (eine Action pro Änderung, genutzt von UI und MCP) | `app/Actions` |
| MCP-Server und Tools | `app/Mcp` |
| Entitäten, Erwähnungen und Verknüpfungen | `app/Support/Entities.php`, `app/Support/Mentions.php`, `app/Actions/Links` |
| Markdown-Editor (CodeMirror 6, Live-Vorschau) | `resources/js/ui/markdown-editor` |
| Mail (IMAP über ImapEngine, SMTP über Symfony Mailer, Sync, Regeln) | `app/Mail/Client`, `app/Actions/Mail`, `app/Support/MailListPage.php` |
| Live-Updates | `app/Events/EntityChanged.php`, `routes/channels.php` |
| Oberfläche und Komponenten des Designsystems | `resources/js/pages`, `resources/js/ui` |
