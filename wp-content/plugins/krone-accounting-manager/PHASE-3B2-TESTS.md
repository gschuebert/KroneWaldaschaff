# Phase 3b.2 – Testbericht

## 1. Umgebung

- LocalWP, WordPress-Umgebung `local`
- PHP CLI 8.4.28 mit der gerenderten LocalWP-PHP-Konfiguration
- LocalWP Mailpit `v1.24.1` (API `127.0.0.1:10000`, SMTP `127.0.0.1:10001`)
- Ausschließlich synthetische `TST-`-Belege und Empfänger unter `@example.test`
- WP-Cron nicht aktiviert; keine Änderungen an `wp-config.php`

Beim Start von PHP erscheint eine bestehende Warnung zur fehlenden `php_imagick.dll`. Sie beeinträchtigte Syntaxprüfung und Tests nicht.

## 2. Phase-3b.2-Integrationsmatrix

| Fall | Prüfung | Ergebnis |
|---|---|---|
| Einzelversand | Deutsche Nachricht mit archiviertem PDF an Mailpit | Bestanden |
| Wiederholte identische Anfrage | Gleicher Auftrag/Status, keine zweite Annahme | Bestanden |
| Acht parallele Anfragen | Gleiche Idempotenzanforderung, genau ein Versuch | Bestanden |
| Vorschau geändert | Geänderte Vorlage nach Einreihen blockiert vor Maileraufruf | Bestanden |
| Empfänger fehlt | Vor Transport blockiert | Bestanden |
| Empfänger ungültig | Vor Transport blockiert | Bestanden |
| Externe Empfängerdomain | `outside@example.com` wird abgewiesen; Transport nicht aufgerufen | Bestanden |
| Archiv-PDF fehlt | Versand blockiert | Bestanden |
| Archiv-PDF manipuliert | Hash-/Größenprüfung blockiert Versand | Bestanden |
| Beleg nicht `issued` | Versand blockiert | Bestanden |
| Eindeutiger Mailerfehler | Status `failed` | Bestanden |
| Kontrollierter Retry | Nach Mindestabstand separater Versuch, Annahme erfasst | Bestanden |
| Unklarer Ausgang | Status `unknown`, gleiche Anfrage wird nicht wiederholt | Bestanden |
| Prozessabbruch | Lease-Recovery setzt `unknown`, kein automatischer Neuversand | Bestanden |
| Bewusster Neuversand | Neue bestätigte Anforderung nach `unknown` | Bestanden |
| Unberechtigter Archivzugriff | Adminansicht verweigert ohne Berechtigung | Bestanden |
| Mailpit-Nachrichten | Absender, Empfänger, Betreff, HTML und PDF-Metadaten | Bestanden |
| PDF-Anlage | Dateiname, MIME-Typ, Größe und SHA-256 des Original-PDFs | Bestanden |
| Unveränderlichkeit | Rechnungsnummern, Snapshots, PDF-Hashes/-Größen und Nummerncounter | Bestanden |

Abschlusslauf: exakt zwei neue Mailpit-Annahmen (deutsch/englisch). Beide Anlagen hatten SHA-256 `b2a7ef9fe1a5146fcc6b484692ff6b79b77635b05a8e33940f9daeb7c8ff7129`, identisch mit dem archivierten PDF. IDs und vollständige Nachweisdaten stehen in [PHASE-3B2-REPORT.md](./PHASE-3B2-REPORT.md).

## 3. Regressionsläufe

| Test | Ergebnis |
|---|---|
| `tests/draft.php` | Bestanden: Referenzfälle, Blocker und 199 Rundungsfälle |
| `tests/admin.php` | Bestanden: Einstellungen, Regelhistorie, native Erkennung und Vorschau |
| `tests/run.php` | Bestanden: 12 synthetische Parser-/Runtime-Szenarien |
| `tests/phase3a.php` | Bestanden: bestehende TST-Belege idempotent, Hashes konsistent |
| `tests/phase3b1.php` | Bestanden: zehn Testbelege, Sollbeträge, Seiten und PDF-Hashes |
| PHP `-l` | Bestanden: alle geänderten/neuen PHP-Dateien |
| `git diff --check` | Bestanden |

`tests/phase3a-recovery.php` wurde nicht ausgeführt, weil das Skript ausgestellte Testbelege absichtlich zurücksetzt und neu rendert.

## 4. Ausführung

Die Datenbank- und Mailpit-Integration wurde mit dem LocalWP-WP-CLI, `--skip-plugins --skip-themes`, ausgeführt. Die Testdatei wurde nach dem WordPress-Bootstrap geladen; `KRONE_ACCOUNTING_ISOLATED_TEST` wurde nur für diesen lokalen CLI-Test gesetzt. Der Achtfach-Worker verwendet dieselbe lokale PHP-Konfiguration.

Keine produktiven Nummern, Kundenempfänger, externen SMTP-Hosts oder Cronjobs wurden verwendet.
