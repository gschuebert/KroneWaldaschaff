# Changelog – Krone Accounting Manager

## 0.3.25 – Lokale Gesamtabnahme

Der Generator unterscheidet Rezeption und Homepage anhand der VikBooking-Erstellungshistorie. Eine Sitzungskennung kommt bei beiden Quellen vor. Fehlende oder widersprüchliche Herkunft sperrt die automatische Auswahl. Der Pluginheader verlangt wegen der mit 0.3.24 eingeführten Array-Syntax PHP 8.1.

## 0.3.24 – Lokaler OTA-Abgleich

Hotel Collect und das lokale Booking.com-Inkassomodell nutzen das Zahlungsregister, die Belegkette und den Mailpit-Versand. Der Hotelzugang ist keine zweite Gastzahlung. Die zwei manuellen Jobs lassen sich auf eine Buchungsnummer begrenzen.

Vor externer Freigabe müssen je Vertrag Leistungsempfänger, Inkassovollmacht, Nachweis der Gastzahlung, Kartenbelastung, Netto- oder Bruttoauszahlung, Provision und deren Korrekturen belegt sein. Gebühren, No-Show, Rückbelastungen und unklare Empfänger bleiben gesperrt. Zahlungslinks, Zahlungserinnerungen, alternative Gastansichten und Relay-Zustellung mit PDF sind mit echten Kanalabläufen zu prüfen. Die lokale Anzeige allein sperrt keine externen Zahlungswege.

## 0.3.23 – OTA-Testbuchungen

VikBooking zeigt die OTA-Sperre und optional Testdaten mit Bruttoaufteilung an. Der lokale Simulator bleibt ein separates Plugin.

## 0.3.22 – Vollerstattungen in der Stripe-Sandbox

Beim Öffnen einer stornierten Direktbuchung mit eindeutigem VikBooking-Erstattungsereignis prüft die Administration den vollständigen Rückfluss lesend bei Stripe. Zahlung und Erstattung werden gemeinsam abgeglichen. Bei vorhandener Krone-Originalrechnung steht die Stornovorschau zur Bestätigung bereit. Teilbeträge, widersprüchliche Daten und mehrere Erstattungen erfordern eine Einzelprüfung.

## 0.3.21 – Stripe-Abgleich in LocalWP

Beim Öffnen der Zahlungsprüfung oder VikBooking-Buchung gleicht der Accounting Manager eindeutige direkte Stripe-Zahlungen mit der Sandbox ab. Der Abruf erfolgt als angemeldeter Administrator über das SDK von VikStripe. Checkout-Buchungsnummer, Einzug, Währung, Betrag und Erstattungsstatus müssen übereinstimmen. Der Prüfvermerk nennt die Quelle `stripe_sandbox_api`. Bei Abweichungen bleibt die manuelle Prüfung verfügbar.

## 0.3.20 – Phase 3c.9 · LocalWP

VikBooking zeigt Zahlungs-, Beleg- und Versandstatus mit Buchungslinks. Sechs Verwaltungsbereiche bündeln Prüfung, Ausstellung, Korrekturen und gezielte Cronläufe. Im isolierten lokalen Betrieb gehen Buchungs- und Rechnungsmails ausschließlich an Mailpit. Die Rechnungsadresse bleibt an die Buchung gebunden. Ein leerer Vor-Ort-Zahlungsstand erfordert die ausdrückliche Prüfung des Nullstands.

## 0.3.19 – Phase 3c.8 · A8

Gemeinsame Sperre der nativen Krone-Jobs, Dreierbatches, Laufzeitbudget, kontrollierte Nachholung, getrennte Pausen und kompakte Betriebsübersicht. T14 lokal mit unveröffentlichten Testinstanzen und Mailpit. Alle Produktionssperren bleiben aktiv. [Bericht](PHASE-3C8-REPORT.md) · [Abnahme](PHASE-3C8-USER-GUIDE.md)

## 0.3.18 – Phase 3c.7 · A7

VBO-Empfängerbindung, Beträge mit Belegstichtag, signierte Versandvorschau und erneute Freigabe unveränderter Aufträge. Tagesabgleich für A4/A5. Getrennter, gesperrter WordPress-SMTP-Adapter. [Tests](PHASE-3C7-TESTS.md) · [Abnahme](PHASE-3C7-USER-GUIDE.md)

## 0.3.17 – Phase 3c.6 · A6

Produktionsplanung mit getrennten Sperren, Jahreskreisen und Stichtagsprüfung. Gemeinsame Reservierung von Standardnummer und Beleg, zusätzliche native Konfliktprüfung, geschützte Zwischenablage, Logo im Snapshot und Datenhash. Empfängeranschrift aus strukturierten Feldern. [Tests](PHASE-3C6-TESTS.md) · [Abnahme](PHASE-3C6-USER-GUIDE.md)

## 0.3.16 – Phase 3c.5 · A5

Lokaler Rückflussabgleich für synthetische A4-Eingänge, Vollstorno und Ersatz über die bestehende Belegkette. Standprüfung für Korrektur und Versand, getrennte Darstellung von Rückfluss und Vormerkung. [Abnahme](PHASE-3C5-USER-GUIDE.md) · [Tests](PHASE-3C5-TESTS.md)

## 0.3.15 – Phase 3c.4 · A4

Lokaler Zahlungsabgleich für Stripe, Bank, Kasse und externes Terminal. Prüfvermerke, Einzelzuordnung, Salden mit Stichtag und Sperren bei Ausstellung und Testversand. [Tests](PHASE-3C4-TESTS.md) · [Bedienung](PHASE-3C4-USER-GUIDE.md)

## 0.3.14 – Phase 3c.3 · PDF-Spalten

Bei TST-2026-00000129 und TST-2026-00000130 übernahm TCPDF die Breiten aus dem Tabellenkopf nicht für die Datenzellen. Nur der Anzahlungszweig wiederholte sie seit 3b.7 explizit. Das colspan im Aufenthaltsblock war unabhängig davon.

Alle Belegarten nutzen nun dieselbe Zellenausgabe mit expliziten Prozentbreiten für Kopf und Daten. Die Positionen behalten 31/7/15/14/9/11/13, die Steuerübersicht und die Anzahlungsverrechnung 40/20/14/13/13. Alle Zahlen einschließlich der Steuersätze sind rechtsbündig. Berechnung und archivierte Originale bleiben unverändert.

Sichtprüfung der gerenderten Tabellen und Messung der rechten Kanten in Positionen und Steuerübersicht mit `python tests/phase3c3-layout.py DATEI.pdf [...]` (PyMuPDF, deutsche EUR-Testbelege mit beiden Tabellen auf Seite eins, Toleranz 0,5 Punkt). Bestanden für TST-2026-00000131, TST-2026-00000142, TST-STORNO-00000120, TST-ERSATZ-00000060, TST-ANZ-00000124 und TST-SCHLUSS-00000067. Die Gegenprobe mit TST-2026-00000129 erkennt den Versatz bei Menge.

## 0.3.13 – Phase 3c.3 · Native Festpreise

- Lokale Übernahme geprüfter VBO-Festpreise mit historischem Preis- und Steuernachweis in die bestehende Rechnungskette.
- Sperren für Frühstücksüberschneidungen, fehlende Nachweise, Preisvarianten, Dubletten und Änderungen. Keine automatische Neubewertung ausgestellter Belege.
- T04 und Regression lokal geprüft. Keine Freigabe der zwei vorhandenen Frühstücksoptionen als separate Extras.

## 0.3.12 – Phase 3c.2 · Lokales Krone-Startprofil

- Zentrale Aktionsprüfung, Profilanzeige und expliziter isolierter CLI-Regressionskontext. Die lokale Isolation muss außerhalb des Plugins definiert sein.
- Anzahlungen, Schlussrechnungen, Teilzahlungsplanung und Teil-/Differenzkorrekturen im Startprofil gesperrt. Berechtigte historische Downloads bleiben verfügbar.
- Profilgebundene Vorschauen und Versandaufträge, erneute Prüfung im Wiederanlauf und unter Buchungssperre. Keine Produktivfreigabe.

## 0.3.11 – Phase 3b.8 Krone-E-Mail-Vorlagen

- Zentrale WordPress-Editorverwaltung für fünf Belegarten in Deutsch und Englisch, mit Platzhaltern, Vorschau und explizitem Mailpit-Testversand.
- Lokales Krone-Logo per CID und gemeinsames E-Mail-Layout. Sprachautomatik aus dem Kundensnapshot oder der Standardsprache.
- Eingereihte Nachrichten behalten Version, Inhalt und PDF-Identität über Vorlagenänderungen und Retries hinweg.
- Anpassungen aus der 3b.7-Abnahme im lokalen Anzahlungs- und Schlussrechnungsformular übernommen.


## 0.3.10 – Phase 3b.7 lokale Anzahlungs- und Schlussrechnungen

- Feste und prozentuale Anzahlungen sowie mehrere Raten mit eigener TST-Nummer. Der zentrale Issuer speichert die Belegkette und übernimmt den Wiederanlauf.
- Synthetische Zahlungseingänge und deren Zuordnungen sowie steuerliche Verrechnung ohne doppelten Abzug in der Schlussrechnung.
- Getrennte Archivkennzahlen, gesperrte Stornoprüfung bei vereinnahmter Anzahlung und Sperren für reguläre Vollrechnungen.
- Vorhandene Formularerhaltung aus 3b.6b separat übernommen. Die späteren Phasen bleiben gesperrt.


## 0.3.9 – Phase 3b.6b lokale Storno- und Ersatzrechnungen

- Sieben freigegebene synthetische Fälle mit bestätigter Vorschau, dokumentbezogener Zahlungszuordnung und eigener Ersatznummer ergänzt.
- Storno und Ersatz werden gemeinsam festgeschrieben. Wiederanlauf verwendet dieselben Nummern, Snapshots und bereits gültigen PDF-Dateien.
- Archiv zeigt Belegkette, Vorzeichen und Zahlungsaufteilung. Der Generator berücksichtigt reservierte und abgeschlossene Korrekturen.
- Die Korrektur löst keine Zahlungsanforderungen oder Rückerstattungen aus. Phase 3b.6c und die späteren Phasen bleiben gesperrt.


## 0.3.8 – Phase 3b.6 lokaler Vollstorno

- Freigegebenes Vollstorno für unbezahlte synthetische Testrechnungen mit bestätigter Vorschau, eigenem TST-STORNO-Nummernkreis und unverändertem Original.
- Zentraler Issuer mit atomarer Belegreservierung, Originalreferenz und Wiederanlauf. Das Krone-PDF enthält Stornotitel, Originalbezug und Korrekturgrund.
- Vorzeichenrichtige Beträge, Archiveinträge und Salden. Bestehende Download- und lokale Mailpit-Versandpfade unterstützen den neuen Beleg.
- Teilkorrekturen, Betragskorrekturen, formelle Korrekturen und Neuausstellung warten auf fachliche Regeln. Phase 3b.7, 3b.8 sowie Phase 4 und 5 bleiben gesperrt.


## 0.3.7 – Phase 3b.5 erweitertes Rechnungsarchiv

- Archivübersicht mit vorbereiteten Such- und Filterabfragen, Sortierung, serverseitiger Pagination und filterbezogenen Kennzahlen je Währung.
- Detailansicht mit eingefrorenen Rechnungsdaten, Belegreferenzen, PDF-Metadaten, Dokument- und Versandhistorie.
- Geschützter ZIP-Download integritätsgeprüfter Original-PDFs und aktualisierte Registrierung des Einzel-PDF-Endpunkts.
- Getrennte Archivbereiche für Testbelege und den übrigen Bestand. Phase 3b.6 bis 3b.8 sowie Phase 4 und 5 bleiben gesperrt.


## 0.3.6 – Phase 3b.4 lokale VikBooking-Cronjob-Integration

- Buchungsentwurf lädt seine Entwurfsklasse auch außerhalb von `admin_menu`. Dadurch funktioniert tatsächliche lokale Ausstellung über den nativen VikBooking-Dispatcher.
- Synthetischen Legacy-Recovery-Test auf das aktuelle Snapshotmodell umgestellt und beide Wiederanlauffälle sowie die ergänzenden Phase-3b.4-Integrationsergebnisse dokumentiert.

- Eigenständige VikBooking-Cronjob-Typen **Krone – Generate Invoices** und **Krone – Send Invoices** über die native Factory-Erweiterung registriert; keine VikBooking-Core-Änderung und keine automatische Instanzanlage.
- Generatorjob verwendet ausschließlich den bestehenden zentralen Generator/Issuer, verlangt übereinstimmende freigegebene Regeln und bleibt standardmäßig Dry-Run sowie synthetisch beschränkt.
- Versandjob verwendet ausschließlich die bestehende Queue, Integritätsprüfung und lokale Mailpit-Allowlist; keine Ausstellung oder PDF-Erzeugung, `unknown` wird nicht automatisch wiederholt.
- Additive, pro Cronjob-ID getrennte Fortschrittsablage und kontrollierte Retrykandidaten-Abfrage ergänzt.
- Native VikBooking-Formulare, Parameter-Roundtrip, acht parallele Dry-Run-Dispatches und leerer Versandlauf lokal getestet.
- Phase-3b.4-Bericht, Testprotokoll und Benutzerhandbuch ergänzt. Keine Cronjob-Instanz veröffentlicht oder aktiviert.
- Phase 3b.5–3b.8 bleiben gesperrt; das finale E-Mail-Design gehört weiterhin ausschließlich zu 3b.8.

## 0.3.5 – Phase 3b.3 lokaler Rechnungsgenerator

- Manuelle Adminoberfläche für Dry-Run, Kandidatenvorschau, Batchfortsetzung und ausdrücklich bestätigte lokale Testausstellung ergänzt.
- Generator verarbeitet Buchungen nur über den bestehenden Booking-Draft und `Krone_Invoice_Issuer`; keine eigene Berechnung, Nummernvergabe oder PDF-Erzeugung.
- Fachliche Trigger-, Startdatum-, Status-, Zahlungs-, Kanal- und Batchregeln fail-closed konfigurierbar; Freigabe wird mit Administrator und Zeitpunkt gespeichert.
- Native VikBooking-Rechnungen, vorhandene Krone-Belege, Refunds, unbekannte Zahlungs-/Kanalkonstellationen und steuerliche Draft-Blocker werden angezeigt und blockiert.
- Globaler Generator-Lock plus bestehender Issuer-Lock schützen parallele Läufe und doppelte Ausstellung.
- Lokale synthetische Testläufe bleiben auf `synthetic-local-test` und `TST-` begrenzt; optionale `@example.test`-Übergabe reiht ausschließlich queue-only ein und versendet nicht.
- Additive Laufhistorie ohne Kundennamen; keine Cronjobs registriert oder aktiviert.
- Phase 3b.8 wurde ausschließlich in `PHASE-3B-SPEC.md` dokumentiert und bleibt gesperrt; 3b.4–3b.7 bleiben ebenfalls gesperrt.

## 0.3.4 – Phase 3b.2 lokaler Rechnungsversand

- Zentralen Versanddienst für ausschließlich ausgestellte, archivierte und unmittelbar vor Versand integritätsgeprüfte synthetische Test-PDFs ergänzt.
- Lokalen Mailpit-Transport ohne `wp_mail()`-Fallback oder externen SMTP-Host; Empfänger nur unter `@example.test`.
- Getrennte Versandaufträge und Versuchshistorie mit Idempotenz, Dokument-Lock, Lease-Recovery sowie Zuständen `queued`, `sending`, `accepted_by_mailer`, `failed`, `unknown` und `blocked`.
- Kontrollierte Wiederholungsversuche nur nach eindeutigem Fehler; keine automatische Wiederholung bei `unknown` oder Mailerannahme.
- Adminvorschau, Deutsch-/Englisch-Vorlagen, bestätigter Testversand, bewusster Neuversand und Versandhistorie ergänzt.
- Lokale Mailpit-Integrationssuite und Dokumentation in den Phase-3b.2-Berichten ergänzt.
- Keine Cronjobs, produktiven E-Mails, Produktivnummern oder Arbeitspakete 3b.3–3b.7 aktiviert.

## 0.3.3 – Phase 3b.1 Rechnungsdesign (lokale Testversion)

- Native Krone-Rechnungsgestaltung mit Logo, Firmenkopf, Empfängerblock, Aufenthaltsdaten, Positions-/Steuerspalten, Steuerzusammenfassung und Firmenfooter übernommen.
- Centbeträge werden ausschließlich aus dem zentralen Accounting-Draft gerendert; interne Regel- und Diagnoseangaben entfallen.
- Designversion, Vorlagen-/Logohash, Renderingparameter und Zimmer-/Aufenthaltsdaten werden im unveränderlichen Beleg-Snapshot gesichert.
- Mehrseitige PDFs mit TCPDF erzeugt und mit synthetischen Testbuchungen geprüft.
- Keine Versand-, Cron-, Korrektur- oder DATEV-Funktion aktiviert.

## 0.3.2 – Admin-PDF-Download

- PDF-Download auf den frühen `admin-post.php`-Handler verlegt.
- Dadurch werden PDF-Header vor jedem WordPress-Admin-HTML ausgegeben.
- Download behält nonce, `manage_options`, Integritäts- und Statusprüfung bei.
- Ausgabe-Puffer werden vor der PDF-Ausgabe geleert.

## 0.3.1 – Bootstrap-Korrektur

- `Krone_Invoice_Admin` lädt `Krone_Invoice_Integrity` und `Krone_Invoice_Issuer` ausdrücklich vor der Instanziierung.
- Behebt einen Admin-Fatalfehler durch fehlende Klassen-Initialisierung.

## 0.3.0 – Phase 3a

- Eigene lokale PDF-Rechnungsausgabe aus dem centgenauen Accounting-Draft.
- Datenbanktabellen für Belegdokumente, Positionen, Steuersätze, Nummerncounter, Integritätsereignisse und Audit.
- Lokale Testnummern mit Prefix `TST-2026` und atomarer Datenbankreservierung.
- Schutz vor wiederholter und paralleler Ausstellung derselben Buchung.
- Private PDF-Ablage, SHA-256-, Größen- und PDF-Strukturprüfung.
- Administrationsansicht für Belegliste, Integritätsprüfung, Wiederanlauf und sicheren Download.
- Keine Integration in VikBooking-Rechnungsgenerator, Channel Manager, Payment oder Versandpfad.
- Nicht bestätigte Steuerfälle werden vor der Festschreibung blockiert.
- Vorbereitung von Korrekturbelegen bleibt als Datenmodell erhalten, ohne aktive DATEV- oder Versandfunktionen.
