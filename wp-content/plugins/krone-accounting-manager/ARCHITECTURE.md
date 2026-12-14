# Architecture – Krone Accounting Manager

## 3c.9 · Lokale Administration

`Krone_Accounting_Desk` ergänzt `vikbooking_display_view_editorder` und liefert der Buchungsliste Status über authentifiziertes WordPress-AJAX. Die Liste verwendet den DOM-Selektor `a.vbo-bookingid`. Bei einem VikBooking-Update auch die ausgeblendeten nativen Erstellungsbuttons prüfen. Die serverseitige Kollisionsprüfung bleibt maßgeblich. Bei inaktivem Channel Manager überspringt das lokale Backend den täglichen Benachrichtigungsabruf, da VikBooking 1.8.23 sonst den inaktiven KI-Client lädt.

Explizite Einzelstarts verwenden den nativen Dispatcher für genau eine unveröffentlichte Instanz je Job. Die Parameter für die Ausführung gelten nur während dieses Aufrufs. Die zentralen Generatorregeln, Zahlungsprüfung und A8-Sperren bleiben aktiv. Der lokale Versandlauf berücksichtigt nur Direktbuchungen. `pre_wp_mail` beendet den lokalen WordPress-Versand bei fehlender Mailpit-Prüfung ohne Ausweichtransport.

Die lokale Seite `krone-testbuchung` verwendet den nativen Such-Shortcode. Die Testzahlungsarten Vor Ort und Banküberweisung verwenden den nativen Treiber `bank_transfer`. Der bisherige Kartendatentreiber bleibt unveröffentlicht. `tests/phase3c9.php` prüft die vorbereiteten lokalen Beispielbelege lesend.

## 3c.8 · Zwei native Läufe

Die VBO-Factory lädt weiterhin nur die zwei vorhandenen Krone-Jobs. Die Basisklasse kontrolliert die Ausführung, hält die bestehende Generator-Sperre und hinterlegt je Jobtyp eine kompakte letzte Laufmeldung. Krone_Invoice_Automation bündelt Zulassung, Pause, native Konfliktprüfung und monotones Budget. Die Schalter krone_pause_generate und krone_pause_send können keine Freigabe erteilen. Einzelheiten und Zeitgeber im [Betriebsentwurf](PRODUCTION-CRON-CONFIGURATION.md).

Der Generator verwendet den bestehenden Cursor und den Issuer. Bei bestätigter Übergabe bindet der Issuer die Generatorregel im Snapshot. Nur ein dazu passender Beleg ohne Auftrag kommt für die Nachholung infrage. Der Schlüssel der Generatorübergabe hängt von Profil und Beleg ab. Der Versand beansprucht vorhandene Jobs mit der A7-Lease. Das native Laufprotokoll enthält Zähler und technische Gründe. Einzelheiten bleiben im Generatorlauf, Archiv und in der Versuchshistorie.

## 3c.7 · Rechnungsversand

Der Issuer bindet Buchung und VBO-Kontakt per SHA-256 im Beleg. Korrekturen übernehmen die Bindung. Krone_Mail_Recipient vergleicht sie mit den aktuellen Daten. Die Mailvorlage übernimmt das archivierte PNG. Der vorhandene Mailer friert zusätzlich einen Hash aus Datenhash und Prüfvermerk ohne Ablaufzeit ein. Eine andere Prüf-ID bei gleicher Semantik wird unter Buchungssperre auditiert. Das Original bleibt erhalten. Der Store serialisiert Folgeaufträge und Retry pro Dokument. Der Lease gilt 120 Sekunden.

Krone_Tracked_SMTP wertet die Antwort auf den Abschluss der SMTP-Datenübertragung aus. Lokal bleibt der verifizierte Mailpit auf Loopback. Krone_Production_Mail ist unabhängig gesperrt und übernimmt ausschließlich SMTP-Parameter aus dem WordPress-Hook. Ein neuer PHPMailer erhält die geprüften Bytes und einen Adressaten. Details im [A7-Bericht](PHASE-3C7-REPORT.md).

## 3c.6 · Produktionsvorbereitung

Das Profil unterscheidet lokalen Test, CLI-Regression und gesperrte Produktion. Krone_Production kapselt den Planungsentwurf, Unternehmensdaten, Zeitregeln, Jahreskreise und die native Konfliktprüfung. Die bestehende Zählertransaktion ist mit der Standardreservierung verbunden. Das Journal der Jahreskreise prüft Start und Fortschritt. Der Issuer friert das Logo ein. Die Integritätsprüfung vergleicht bei neuen lokalen Belegen zusätzlich den Datenhash im Audit. Neue temporäre PDFs liegen unter pending im geschützten Archiv.

Die drei Produktivfreigaben bleiben geschlossen. Ein gemeinsamer atomarer Ausschluss mit VBO ist nicht vorhanden. [Konfiguration und Betriebsprozess](PRODUCTION-CONFIGURATION.md).

## 3c.5 · Storno und Rückfluss

VBO führt die Buchung. Das A4-Register führt den Eingang. krone_invoice_refunds referenziert diesen über payment_id und hält je eindeutiger Referenz den letzten Status. Statuswechsel und Prüfvermerke liegen im bestehenden Audit. Die Buchungssperre und eine Transaktion mit Zeilensperren schützen die Zuordnung. Nur ein ausstehender Vorgang kann in einen Endstatus wechseln.

Krone_Refund_Review prüft VBO, Historie, Zimmer, A4 und Rückflüsse. Die gemeinsame payment_review bindet die Anspruchsentscheidung an diesen Stand. Der bestehende Correction Case invertiert die eingefrorenen Positionen und rechnet nur den verbleibenden Eingang auf den Ersatz an. Vor Festschreibung und Testversand wird erneut geprüft. [A5-Bericht](PHASE-3C5-REPORT.md)

## 3c.4 · Zahlungsabgleich

Im Profil krone ergänzt Krone_Payment_Review den Booking-Draft um einen separaten Prüfstand. Der Hash umfasst den steuerlichen Entwurf, die VBO-Buchung und deren Historie. Die Revision bindet zusätzlich die letzte Prüfung. Eine Buchungssperre serialisiert Bestätigung und Ausstellung. Das Register erzwingt eindeutige Referenzen. Eine Intent-Sperre schützt die zusätzliche Prüfung im Audit. Register und Audit werden gemeinsam transaktional geschrieben. original_id ordnet den Eingang nach Reservierung dem Standardbeleg zu. Die Aufteilung für Anzahlungen bleibt gesperrt.

Der Issuer liest unmittelbar vor Reservierung und nach dem Rendern erneut. Beim Wiederanlauf darf sich eine erneuerte Prüfung auf denselben eingefrorenen Stand beziehen. Die Versandvorschau bindet die Prüf-ID in den Nachrichtenhash ein. Vor Transport müssen Stand und ID unter Buchungssperre stimmen. [Details](PHASE-3C4-REPORT.md)

## 3c.3 · Native Festpreise

VBO bleibt Quelle für Buchungszeile, Menge, Preis und Steuerzuordnung. Krone_Native_Services beobachtet in der isolierten Umgebung die native Historienanlage. Nur für freigegebene Festpreise mit Menge eins wird ein zum Ereignis passender Nachweis gesichert. Die Liste KRONE_ACCOUNTING_FIXED_OPTIONS enthält ausschließlich ID und Bezeichnung. Fehlende Nachweise lassen sich nicht durch heutige Stammdaten ersetzen.

Der Booking Draft prüft die gespeicherten Werte und ordnet sie der jeweiligen Zimmerreservierung zu. Der zentrale Accounting Draft verarbeitet sie nach der Frühstücksaufteilung als separate_service. Generator, Issuer, Archiv und PDF teilen dieselben Positionen. Geänderte Zuordnungen erfordern eine neue Vorschau bzw. nach Ausstellung manuelle Prüfung. [Datenherkunft und Grenzen](PHASE-3C3-REPORT.md).

## 3c.2 · Zentrale Zulassung

`Krone_Accounting_Profile` trennt das Leserecht für das Archiv von lokalen Schreibaktionen. Vor jeder lokalen Aktion müssen WordPress-Umgebung, explizite Isolation, abgeschalteter WP-Cron, Profil und Identität zusammenpassen. Das Plugin setzt die Isolation nicht selbst. Nur das Profil `krone` ist standardmäßig aktiv. `regression` erfordert zusätzlich den ausdrücklich markierten CLI-Prozess. Es gibt keinen produktiven Modus. Die Aktionsliste ist geschlossen. Generator und Korrektur hängen von der Standardausstellung ab, Schluss und Zuordnung vom Anzahlungsweg.

Der Issuer und der Generator verwenden weiterhin `correctionBlockReason()` als gemeinsame Kettenprüfung. Die Sperre gilt unabhängig davon, ob die historische Belegart im Profil aktiv ist. Buchungssperre, Nonces, Rollenprüfungen, Integritätsprüfung und Versand-Leases bleiben bestehen. Die Profilkennung fließt in Vorschauhashes und Nachrichten ein. Der Versand prüft die Belegart vor Übernahme und erneut vor dem Transport. Gesperrte Belegarten belegen keine Batchplätze. Kein bestehender Snapshot wird umgeschrieben.

Vollstorno eines bereits teilbezahlten Originals ist kein Teilstorno. Die Zulassung trennt Zahlungsplanung, Belegart und späteren Rückfluss. A2 implementiert keine Zahlungs- oder Erstattungsschnittstelle. Siehe [Abnahme](PHASE-3C2-TESTS.md).

## Ausgabepfad

`Krone_Accounting_Draft` bleibt die einzige fachliche Centberechnung. Der Draft liefert Positionen, Steuergruppen und Blockerstatus. Der `Krone_Invoice_Issuer` akzeptiert nur einen status `calculated`-Draft.

Der Ausstellungspfad ist:

1. Draft validieren.
2. bestehendes issued-Dokument prüfen.
3. benannten MySQL-Lock für die Buchungs-ID holen.
4. native VikBooking-Designquelle, Logo und Rechnungseinstellungen lesen und im Snapshot festhalten.
5. Nummer im Prefix-Counter transaktional reservieren.
6. Dokument, Positionen, Steuergruppen und Layout-Snapshot speichern.
7. PDF ausschließlich aus den gespeicherten Beträgen und Renderingdaten rendern.
8. temporäre PDF final archivieren.
9. SHA-256 und Größe speichern.
10. Integrität prüfen und status `issued` setzen.

## VikBooking-Grenze

Der Pfad liest VikBooking-Buchungsdaten nur über die bestehenden Draft-Klassen. Er verwendet keine Methoden `generateBookingInvoice()` oder `generateCustomInvoice()` für die eigene Ausgabe. Er ruft keine E-Rechnungstreiber, Channel Manager oder Zahlungsservices auf.

TCPDF wird ausschließlich als lokale Rendering-Bibliothek aus dem VikBooking-Paket geladen. Der Core wird nicht verändert.

Das Kundenlayout folgt der lokalen `invoice_tmpl.php`-Vorlage und den zugehörigen VikBooking-Einstellungen. Der Snapshot speichert die Designversion, Hashes von Vorlage und Logo, Firmenkopf, Footer und Renderingparameter. Kunden-PDFs zeigen keine Regelversion oder Diagnosewerte. Der verwendete Betragssatz stammt unverändert aus `Krone_Accounting_Draft`.

## Datenmodell

Neue Tabellen:

- `krone_invoice_documents`
- `krone_invoice_positions`
- `krone_invoice_tax_groups`
- `krone_invoice_integrity_events`
- `krone_invoice_number_counter`
- `krone_invoice_audit`
- `krone_invoice_generator_runs`
- `krone_invoice_cron_state` (Phase 3b.4: cursor pro VikBooking-Cronjob-ID, Jobtyp und Konfigurationshash)

Ausgestellte Dokumente enthalten einen unveränderlichen JSON-Snapshot einschließlich Rechnungsdesign und Belegdaten. Nachträgliche Buchungsänderungen erzeugen eine neue Revision oder einen späteren Korrekturbeleg. Das Original-PDF wird nie überschrieben oder neu gerendert.

## Phase 3b.3 – Rechnungsgenerator

Der manuell gestartete Admin-Generator ist in `Krone_Invoice_Generator` getrennt von Versand und Nummernvergabe implementiert:

1. Konfiguration erfordert Trigger, Startdatum mit gespeicherter WordPress-Zeitzone, explizite Status-/Zahlungs-/Kanal-Allowlists, Batchlimit und eine durch eingeloggten Administrator bestätigte Richtlinienfreigabe.
2. Der Dry-Run liest Kandidaten, native VikBooking-Rechnungen und zentrale Draft-Ergebnisse. Er schreibt weder Generatorläufe noch Belege, Nummern, Warteschlangeneinträge oder Auditdaten.
3. Eine Bestätigung bindet die Ausstellung an den gehashten Vorschauzustand. Vor Verarbeitung wird ein globaler MySQL-Advisory-Lock bezogen und die Vorschau darunter erneut berechnet.
4. Jeder Kandidat wird ausschließlich über `Krone_Invoice_Issuer::issueBooking()` ausgestellt oder wiederaufgenommen. Der Issuer behält Buchungssperre, Nummernreservierung, PDF-Archivierung und Integritätsprüfung.
5. Generatorläufe speichern Konfigurations-Snapshot, Kandidatenresultate, Fehler und Zähler ohne Kundennamen. Ein optionaler `@example.test`-Handoff verwendet `Krone_Invoice_Mailer::queueOnly()` und ruft keinen Mailer auf.

Direkt-/manuell-/OTA-Klassifikation verwendet ausschließlich lokal beobachtete VikBooking-Felder: OTA setzt `idorderota` und `channel`; Direktbuchung erfordert keine OTA-ID, leeren `channel` und vorhandene `sid`; manuell erfasst erfordert keine OTA-ID, leeren `channel` und leere `sid`. Widersprüchliche Kombinationen werden als `unknown` blockiert. Diese Heuristik ist vor einer produktiven Freigabe mit dem fachlichen VikBooking-Buchungspfad zu bestätigen.

Die Adminoberfläche bleibt der zentrale Ort für die bestätigten Abrechnungsregeln. Seit Phase 3b.4 kann VikBooking den Generator zusätzlich über einen eigenständigen Cronjob-Typ dispatchen. Dieser Wrapper vergleicht seine Parameter strikt mit der freigegebenen Admin-Konfiguration und ändert sie nicht. Der lokale synthetische Modus filtert bereits in der Datenbankabfrage auf `channel='synthetic-local-test'`; Rechnungen behalten den isolierten `TST-`-Nummernkreis.

## Phase 3b.4 – VikBooking-Cronjobs

Der Plugin-Bootstrap erweitert über das VikBooking-Ereignis `onCreateCronJobsFactoryVikBooking` ausschließlich den Include-Pfad der nativen Cronjob-Factory. Der WordPress-Adapter mappt den Ereignisnamen auf `vikbooking_create_cron_jobs_factory`. Daraus lädt VikBooking die plugin-eigenen Klassen `VikBookingCronJobKroneGenerateInvoices` und `VikBookingCronJobKroneSendInvoices`; Core-Dateien bleiben unverändert.

- **Generate Invoices** ist ein Wrapper um den bestehenden Generator. Dry-Run und synthetische Einschränkung sind standardmäßig aktiv. Tatsächliche lokale Ausstellung bleibt `TST-`-/synthetic-only. Optionale Übergabe ruft `queueOnly()` auf; der Job versendet niemals selbst.
- **Send Invoices** verarbeitet nur bestehende Queuejobs über den Mailer. Es ruft weder Draft, Issuer noch native VikBooking-Rechnungsmethoden auf. Der Sender bleibt auf Mailpit und `@example.test` begrenzt; `unknown` wird nicht automatisch wiederholt.
- Der native Parameter-Renderer stellt unabhängige deutsch-/englischsprachige Jobparameter dar. Für den Generator sind die freigegebenen manuellen Einstellungen verbindlich; Abweichungen sperren die Ausführung.
- `krone_invoice_cron_state` speichert einen stabilen, pro Jobinstanz getrennten Generatorcursor. Dry-Run verändert weder Cursor noch Beleg-/Versanddaten.
- Plugin-Aktivierung und Factory-Registrierung erstellen, veröffentlichen oder terminieren keine Cronjob-Instanzen. Lokale Dispatcher-Tests verwenden ausschließlich temporäre unveröffentlichte Datensätze und entfernen sie nach dem Lauf.

Die Integrations- und Regressionsergebnisse stehen in [PHASE-3B4-TESTS.md](./PHASE-3B4-TESTS.md). Die getestete lokale Integration ist keine Freigabe für echte Rechnungsnummern, externe E-Mail, produktive Cronjobs oder Produktivbetrieb.

## Phase 3b.5 – Archivabfragen und Downloads

Krone_Invoice_Archive liest aus den bestehenden Beleg-, Versand-, Audit- und Integritätstabellen. Suche und Kanalfilter verwenden die eingefrorenen JSON-Felder. Die Listenabfrage liefert die angeforderte Seite. Eine getrennte SQL-Aggregation berechnet die Kennzahlen für identische Filter. Eine feste Sortier-Allowlist und die Beleg-ID als zweites Sortierkriterium sorgen für eine stabile Reihenfolge. Versand- und Integritätsstatus in der Liste referenzieren den jüngsten Datensatz nach ID.

Testbelege werden anhand des Nummernpräfixes TST- oder des Archivpfads test/ einem getrennten Archivbereich zugeordnet. Kennzahlen aggregieren ausgestellte Beträge je Währung. Die Detailansicht verwendet die eingefrorenen Belegspalten und Snapshots. Die bestehenden Felder document_type und original_document_id erlauben die Darstellung einer Belegfamilie. Erstellung, fachliche Beziehungstypen und Mehrfachreferenzen bleiben Aufgabe späterer Phasen.

Beide Download-Endpunkte werden vor dem WordPress-Admin-Menü auf admin_post registriert. WordPress-Nonce und manage_options schützen die Anforderung. Die ZIP-Erstellung überprüft Status, Archivbereich und Integrität für jeden ausgewählten Beleg, verifiziert auch die eingepackten Bytes und sendet nach erfolgreichem Abschluss Antwortdaten. Die temporäre ZIP-Datei liegt außerhalb des Webroots und wird nach Ausgabe oder Abbruch entfernt.


## Phase 3b.6 – Lokaler Vollstorno

Krone_Invoice_Correction prüft den unveränderlichen Ursprung und die lokale Freigabe local-unpaid-full-reversal-v1. Der zentrale Issuer verifiziert die Vorschau unter dem vorhandenen Buchungslock. Die gemeinsame Datenbanktransaktion reserviert die TST-STORNO-Nummer und speichert Beleg, Positionen, Steuern und die gerichtete reverses-Relation in krone_invoice_relations. Vorzeichenfähige Betragsspalten unterstützen den negativen Beleg. Der Wiederanlauf verwendet den reservierten Beleg mit demselben Snapshot und derselben Nummer. Der Renderer verwendet die Krone-Gestaltung mit eigenem Stornotitel und den eingefrorenen Referenzangaben.

Versand und Download bleiben belegeigene Aktionen. Der Saldo im Archiv wird aus ausgestellten Original- und Folgebelegen gebildet. Die ursprüngliche Rechnung bleibt unverändert. Weitere Fallgruppen und fachliche Freigaben stehen im [Bericht](./PHASE-3B6-REPORT.md).


## Phase 3b.6b – Lokaler Korrekturvorgang

Der Korrekturvorgang verbindet Original, Storno und optionalen Ersatz. Krone_Invoice_Correction_Case berechnet die eingefrorene Vorschau, prüft die sieben lokalen Fallregeln und stimmt synthetische Einzelzahlungen mit VikBooking ab. Fall, Einzelereignisse und die Zuordnungen bleiben getrennt gespeichert. Der Vorgang aktiviert die neue Zuordnung erst gemeinsam mit der Ausstellung.

Der zentrale Issuer reserviert Nummern und gerichtete Referenzen unter dem Buchungslock. Aus den eingefrorenen Snapshots erzeugte PDF-Dateien werden privat archiviert und geprüft. Erst danach setzt er beide Belege und den Korrekturvorgang transaktional auf ausgestellt. Generator und reguläre Ausstellung benutzen den Korrekturzustand für ihre Sperren. Historische Belegzeilen und PDF-Dateien bleiben unverändert. [Spezifikation](./PHASE-3B6B-SPEC.md) · [Umsetzungsbericht](./PHASE-3B6B-REPORT.md)


## Phase 3b.7 – Anzahlungen und Schlussrechnung

Booking-Lock, Nummernreservierung und Privatarchiv des zentralen Issuers gelten für deposit und final. Krone_Invoice_Advance prüft eingefrorene Pläne, Zahlungszuordnungen und Steuergruppen. Die vorhandene Testzahlungstabelle bleibt das Ereignisregister. Buchungsbezogene Ereignisse referenzieren über Zahlungszuordnungsrevisionen die Anzahlung oder den Zahlungsblock der Schlussrechnung. Erst ein ausgestellter Schlussbeleg aktiviert die darin gespeicherten Verrechnungsrelationen und löst offene Anzahlungsforderungen ab.

Der reguläre Generator erkennt die Belegkette vor Ausstellungsentscheidung und unter der Buchungssperre. Das Archiv trennt Anzahlungsvolumen, Zahlung sowie abgeschlossene Leistung und weist verknüpfte Belege eigenständig aus. [Spezifikation](./PHASE-3B7-SPEC.md) · [Umsetzungsbericht](./PHASE-3B7-REPORT.md)


## Phase 3b.8 – E-Mail-Vorlagen und eingefrorener Versandinhalt

Krone_Invoice_Mail_Template rendert zentrale DE-/EN-Vorlagen je Belegart. Krone_Invoice_Mail_Admin nutzt wp_editor mit Visual- und HTML-Modus. Der Mailer speichert beim Einreihen einen versionierten Snapshot mit Betreff, Inhalt, Logo und PDF-Identität. Der Dispatcher prüft Hash und Archiv-PDF und verwendet den eingefrorenen Inhalt. Alte Jobs ohne Snapshot nutzen die bisherige hashgebundene Prüfung. Das Krone-Logo wird lokal per CID eingebettet. [Spezifikation](./PHASE-3B8-SPEC.md)


## Sicherheit

Ausstellung und Download benötigen `manage_options` und WordPress-Nonces. Der PDF-Pfad liegt unter `WP_CONTENT_DIR/krone-private-invoices` mit Webschutzdateien. Downloads werden erst nach erneutem SHA-256-, Größen- und PDF-Headercheck ausgeliefert.

Die lokale Ausstellung ist durch `WP_ENVIRONMENT_TYPE=local`, `KRONE_ACCOUNTING_ISOLATED_TEST=true` und einen expliziten Testprefix begrenzt. Phase 3b.1 ruft weder Mail-/SMS-Funktionen noch Cron-, Channel-Manager-, Zahlungs- oder Versandpfade auf. Das Archiv bleibt unter `WP_CONTENT_DIR/krone-private-invoices` mit Webschutzdateien und ohne direkte HTTP-Auslieferung.

Die VikBooking-Cronjob-Wrapper erfordern zusätzlich `DISABLE_WP_CRON=true`. Das verhindert keine manuelle VikBooking-Dispatcher-Ausführung; deshalb bleiben sämtliche angelegten Instanzen bis zu einer gesonderten Freigabe unveröffentlicht.
