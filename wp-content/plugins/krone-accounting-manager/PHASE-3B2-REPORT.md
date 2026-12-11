# Phase 3b.2 – Implementierungsbericht

**Status:** lokal implementiert und technisch getestet; manuelle Abnahme steht aus.

**Plugin-Version:** 0.3.4

**Ausgangscommit:** `72891606`

**Produktivfreigabe:** nicht erteilt.

**Umfang:** lokaler Einzelversand bereits ausgestellter synthetischer Testbelege. 3b.3–3b.7 sind nicht umgesetzt.

## 1. Sicherheits- und Betriebsgrenzen

- Versand ist nur bei `WP_ENVIRONMENT_TYPE=local`, gesetztem `KRONE_ACCOUNTING_ISOLATED_TEST` und einem ausgestellten Beleg mit `TST-`-Nummer möglich.
- Empfänger sind fest auf gültige Adressen unter `@example.test` beschränkt. Ein fehlender, ungültiger oder externer Empfänger wird vor dem Transport blockiert.
- Der Transport verwendet ausschließlich `127.0.0.1:10001`; `wp_mail()`, eine externe SMTP-Konfiguration und ein Fallback sind nicht vorgesehen.
- Die Mailpit-API und der SMTP-Gruß werden unmittelbar vor dem Versand auf LocalWP-Mailpit geprüft. Die lokale Integration lief gegen Mailpit `v1.24.1`.
- Der Versanddienst liest nur den archivierten `issued`-Datensatz. Vor Übergabe und unmittelbar im Transport werden Pfad, PDF-Kopf, SHA-256 und Dateigröße geprüft. Das PDF wird weder erzeugt noch verändert.
- Versand ändert weder Rechnungsnummer, Snapshot, Original-PDF noch Nummerncounter. Es wurden keine VikBooking-Core- oder Breakfast-Manager-Dateien geändert, keine Cronjobs aktiviert und keine produktiven Nummern verwendet.
- `accepted_by_mailer` bedeutet ausschließlich Annahme durch Mailpit/SMTP, nicht tatsächliche Zustellung.

Die technische Empfänger-Allowlist verhindert, dass der Accounting Manager eine externe Empfängeradresse an den Mailer übergibt. Eine systemweite Firewall- oder Egress-Regel wurde nicht eingerichtet. Die LocalWP-Mailpit-Integration wurde als lokaler Catcher geprüft; eine allgemeine Netzwerksperre oder eine Prüfung beliebiger Mailpit-Relay-Konfigurationen ist damit nicht behauptet. Für jede spätere Änderung an Transport oder Empfängerdomain ist eine gesonderte Sicherheitsprüfung erforderlich.

## 2. Implementierung

- Neuer zentraler Maildienst mit deutsch-/englischer HTML- und Textnachricht, konfigurierbaren Betreff-/Textvorlagen und unterstützten Platzhaltern.
- Zweistufige Adminaktion: zuerst Vorschau mit Empfänger, Betreff, Inhalt und PDF-Hash/Größe, danach ausdrückliche Versand- oder Neuversandbestätigung. Ändert sich die Vorschau, wird der Versand abgelehnt.
- Der Nachrichtenhash wird ohne den vollständigen Mailinhalt gespeichert und beim tatsächlichen Versand erneut verglichen.
- Additive Tabellen für Versandaufträge und einzelne Versuche; getrennte Versandzustände, Empfängerquelle, Idempotenzschlüssel, Lease, Fehlerdetails sowie Attachment-Hash/-Größe.
- Dokumentbezogener MySQL-Advisory-Lock schützt Auftragserstellung und Beanspruchung. Doppelte Schlüssel liefern denselben Auftrag; ein anderer aktiver Auftrag für denselben Beleg wird blockiert.
- Kontrollierter Retry nur bei eindeutigem Fehler, mit mindestens 60 Sekunden Abstand und höchstens drei Versuchen. `unknown` und `accepted_by_mailer` werden nicht automatisch wiederholt. Ein bewusster Neuversand ist eine neue, ausdrücklich bestätigte Anforderung.
- Abgelaufene `sending`-Leases wechseln zu `unknown`; sie werden nicht automatisch erneut versendet.
- Historie und Fehler-/Blockierungsgründe sind im bestehenden Rechnungsarchiv sichtbar.

## 3. Mailpit-Nachweise

Der erfolgreiche Abschlusslauf hat genau zwei neue Testnachrichten in Mailpit angenommen:

| Mailpit-ID | Empfänger | Sprache | Betreff | PDF-Dateiname | PDF-SHA-256 |
|---|---|---|---|---|---|
| `Y6jnFd5PqMZ8PyAdx6xuQ5` | `single@example.test` | Deutsch | `Ihre Rechnung TST-3B2-8E41987CD5-00000001 – Hotel Krone` | `TST-3B2-8E41987CD5-00000001.pdf` | `b2a7ef9fe1a5146fcc6b484692ff6b79b77635b05a8e33940f9daeb7c8ff7129` |
| `5WH698bzM2KLWwgAMLKLvD` | `parallel@example.test` | Englisch | `Your invoice TST-3B2-8E41987CD5-00000001 – Hotel Krone` | `TST-3B2-8E41987CD5-00000001.pdf` | `b2a7ef9fe1a5146fcc6b484692ff6b79b77635b05a8e33940f9daeb7c8ff7129` |

Die Integrationstests haben für beide Nachrichten Absendername/-adresse, Empfänger, Betreff, HTML-Inhalt, genau einen PDF-Anhang, Dateiname, MIME-Typ, Größe und SHA-256 geprüft. Der Attachment-Hash stimmt mit dem archivierten Original überein. Alle in der geprüften Mailpit-Nachrichtenliste gefundenen Empfänger lagen unter `@example.test`.

Die Details zum lokalen Transport und zu seinen Grenzen stehen in [PHASE-3B2-MAIL-TRANSPORT.md](./PHASE-3B2-MAIL-TRANSPORT.md).

## 4. Regression und Unveränderlichkeit

Bestanden:

- Accounting-Draft- und Admin-Regressionsprüfungen einschließlich 199 Rundungsfällen.
- 12 bestehende Parser-/Runtime-Fixtures.
- Phase 3a: bestehende synthetische Belege idempotent zurückgegeben; zentrale PDF-Hashes unverändert.
- Phase 3b.1: zehn Layoutbelege, Seiten-/Summen-/Hashprüfungen bestanden; vorhandene PDF-Hashes unverändert.
- Phase 3b.2: vollständige lokale Versandmatrix; siehe [PHASE-3B2-TESTS.md](./PHASE-3B2-TESTS.md).
- Die 3b.2-Suite vergleicht vor/nach den Versandfällen Nummern, Snapshots, Hashes, Dateigrößen und Nummerncounter der ausgestellten synthetischen Testbelege.

Das destruktive Phase-3a-Recovery-Skript wurde nicht ausgeführt: Es setzt ausgestellte Dokumente absichtlich zurück und würde sie neu erzeugen. Das wäre mit der Vorgabe zur Unverändertheit ausgestellter Rechnungen unvereinbar.

Die verwendete LocalWP-PHP-Konfiguration meldet beim Start eine nicht ladbare `php_imagick.dll`. PHP-Lint und die genannten Tests liefen trotzdem erfolgreich; die bestehende Konfigurationswarnung wurde nicht verändert.

## 5. Geänderte Dateien

- `includes/class-invoice-mailer.php` (neu)
- `includes/class-invoice-store.php`
- `includes/class-invoice-admin.php`
- `krone-accounting-manager.php`
- `tests/phase3b2.php` (neu)
- `tests/phase3b2-parallel-worker.php` (neu)
- `CHANGELOG.md`
- `PHASE-3B2-REPORT.md` (dieser Bericht)
- `PHASE-3B2-TESTS.md`
- `PHASE-3B2-MAIL-TRANSPORT.md`

Keine Änderungen an VikBooking-Core, Breakfast Manager oder bereits ausgestellten Rechnungsdateien.

## 6. Offene Entscheidungen vor weiterer Freigabe

1. Fachlich freigegebene produktive Absender-, Reply-To- und Unternehmensangaben.
2. Freigegebene Quelle und Nachweis der tatsächlichen Kundenempfängeradresse; aktuell ist nur ein manueller lokaler Test-Override enthalten.
3. Endgültige Mailtexte, Datenschutz-/Begleittexte und fachliche Sprachwahl.
4. Produktive Wiederholungsgrenzen, Abstände und manuelle Eskalation; die lokalen Werte sind keine Produktivfreigabe.
5. Explizite Betriebsregel für Mailpit-Relay-/Netzwerk-Egress vor jeder Änderung weg von Loopback und `@example.test`.
6. Manuelle Abnahme der Adminvorschau und der Versandhistorie.

## 7. Abschlussgrenze

Phase 3b.2 ist ausschließlich lokal umgesetzt. Es wurden keine Automatismen, Cronjobs, produktiven Empfänger oder Produktivtransporte aktiviert. Die Implementierung hält hier an und wartet auf manuelle Abnahme. Arbeitspakete 3b.3–3b.7 bleiben unangetastet.
