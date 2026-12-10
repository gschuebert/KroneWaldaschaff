# Krone Accounting Manager - Phase 3b Storno-, Korrektur- und Zahlungsbelegspezifikation

**Status:** technische Spezifikation, keine Implementierungsfreigabe  
**Voraussetzungen:** Phase 3a Issuer/Archiv; Phase-3b-Pakete 3b.1 finales Design und 3b.5 Archivgrundlage  
**Grenze:** keine produktiven Nummern, keine externe Zustellung, keine steuerliche Berechnung ohne gesonderte schriftliche Freigabe.

## 1. Zweck und Leitprinzipien

Storno- und Korrekturfälle sind reguläre Hotelprozesse. Dieses Dokument legt die technisch notwendigen Abläufe fest, ohne nicht bestätigte steuerliche Regeln vorwegzunehmen.

- Ein ausgestellter Beleg ist unveränderlich. Korrektur bedeutet immer ein neues, eigenes Dokument mit eigenem Snapshot und Belegbezug.
- Es gibt keine Aktualisierung, Löschung oder Wiederverwendung einer ausgestellten Rechnungsnummer.
- Eine Buchungsänderung, Zahlung oder Rückerstattung ändert nicht automatisch eine ausgestellte Rechnung.
- Zahlungsstatus, Rechnungsstatus, Korrekturstatus und Versandstatus sind getrennte Dimensionen.
- Nicht freigegebene steuerliche oder fachliche Berechnung wird vor Nummernreservierung blockiert.
- Jeder erzeugte Beleg wird ausschließlich über den zentralen `Krone_Invoice_Issuer` festgeschrieben; kein nativer VikBooking-Generator oder nativer Nummernkreis.

## 2. Belegtypen und Beziehungen

### 2.1 Vorgeschlagene Typen

Die endgültigen extern sichtbaren Bezeichnungen und Nummernkreise sind fachlich freizugeben:

- `invoice`: reguläre Rechnung.
- `cancellation`: vollständiger Storno-/Gegenbeleg zu einer Rechnung, soweit das freigegebene Verfahren dies vorsieht.
- `correction`: Korrektur eines oder mehrerer konkreter ursprünglicher Rechnungsinhalte.
- `deposit`: Anzahlungsrechnung/-beleg, sofern dies nach Freigabe für den konkreten Fall erforderlich ist.
- `final`: Schlussrechnung mit transparentem Bezug auf die zuvor ausgestellten Anzahlungsbelege und deren anrechenbare Beträge.
- `refund_record`: technischer Zahlungs-/Erstattungsdatensatz. Ob dafür ein eigener steuerlicher Belegtyp erforderlich ist, bleibt offen; ein Erstattungsdatensatz darf nicht ohne Entscheidung eine Rechnung ersetzen.

Jeder neue Beleg hat:

- unveränderliche `document_id`, Typ, Nummer, Ausstellungszeitpunkt, Regel-/Designversion und Status;
- eigenen Kunden-, Buchungs-, Zahlungs- und Positionssnapshot;
- `related_document_id` als unmittelbaren Vorgänger sowie explizite Beziehungstypen, damit Original, Storno, Korrektur, Anzahlung und Schlussbeleg navigierbar bleiben;
- Begründung/Korrekturgrund, auslösenden Benutzer, Zeit und Audit-Ereignis;
- eigene PDF-Datei, SHA-256, Größe und private Archivposition.

Beziehungsdaten werden als additive Relationstabelle modelliert (Quelle, Ziel, Beziehungstyp, Betrag in Cent falls fachlich freigegeben, Erstellungszeit und Actor). Die Ausgestaltung ist vor Implementierung mit dem vorhandenen Store abzugleichen. Ein Dokument kann mehrere Anzahlungsbelege in einer Schlussrechnung referenzieren; zyklische Korrekturbezüge und Verweise auf nicht ausgestellte Belege sind unzulässig.

## 3. Gemeinsamer Zustandsablauf

Vorgeschlagene technische Zustände:

`draft` → `blocked` oder `ready_for_issue` → Nummernreservierung → PDF/Archiv → `issued`.

- `draft` ist änderbar und nicht nummeriert.
- `blocked` enthält verständlichen fachlichen/steuerlichen Grund; keine Nummer, PDF, Versand-Queue oder steuerliche Erfolgssimulation.
- `ready_for_issue` ist ein validierter, noch nicht festgeschriebener Snapshot mit zugehöriger Regelversion.
- `issued` wird erst nach vollständiger Archivierung und Integritätsprüfung gesetzt.
- Fehler nach Nummernreservierung folgt dem Phase-3a-Recovery: gleiche Nummer, gleicher Snapshot, kein neuer Issuer-Lauf mit neuer Nummer.

Die Belegausstellung ist atomar gegen Wiederholung und Parallelität zu schützen. Idempotenzschlüssel berücksichtigt Buchung, Ursprungsversion, Belegzweck und Vorgänger. Bei Wiederholung desselben Vorgangs wird derselbe bestehende Beleg zurückgegeben; eine bewusste neue Korrektur benötigt eine neue protokollierte Anforderung.

## 4. Vollständige Stornierung

### Technisch implementierbar

1. Nutzer wählt eine `issued`-Rechnung und fordert eine vollständige Stornierung an.
2. System prüft, dass kein bereits ausgestellter Storno-/Gegenbeleg dieselbe Ursprungsrechnung vollständig abschließt.
3. System kopiert den unveränderlichen Ursprung als Referenzsnapshot und markiert die vollständige Beziehung. Original bleibt `issued` und unverändert.
4. Vor Ausgabe prüft die zentrale Regelengine die freigegebene Behandlung aller Positionen, Steuergruppen, bereits erfolgter Teilkorrekturen, Anzahlungen und Zahlungen.
5. Ist der Fall vollständig freigegeben, erzeugt der zentrale Issuer ein neues Korrektur-/Stornodokument mit eigener Nummer, eigenem PDF und direktem Originalbezug.
6. Bei unklarer Behandlung, fehlenden Zahlungsdaten, bereits teilweise korrigiertem Beleg ohne kumulierbare Regel oder unzulässigem Status wird `blocked` gesetzt.

### Steuerlich/fachlich freizugeben

- Ob ein vollständiger Storno als negative Rechnung, Stornorechnung, Gutschrift oder andere zulässige Belegform auszugeben ist.
- Vorzeichen, Umsatzsteuerbehandlung und Steuerzeitpunkt pro ursprünglicher Position.
- Behandlung von bereits geleisteten Zahlungen, nicht erstatteten Beträgen, Anzahlungen und Gebühren.
- Pflichttext, Nummernkreis, Ausstellungsdatum und zulässiger Leistungsbezug.
- Ob ein Storno wegen Buchungsstornierung oder wegen Nichtantritt unterschiedliche Regeln erfordert.

Kein Stornodokument wird ausgegeben, bevor diese Fälle als Regelversion konkret freigegeben sind. Das Stornodokument begründet nicht automatisch eine Zahlungserstattung.

## 5. Teilkorrekturen und Korrekturrechnungen

### Technisch implementierbar

- Korrekturantrag bezieht sich auf genau eine ausgestellte Ursprungsrechnung und enthält Pflichtgrund, betroffene Positionen/Felder und gewünschte fachliche Änderung.
- Das System speichert Vorher-/Nachherwerte als neuen Korrektursnapshot; keine SQL-Änderung am Original.
- Bei mehreren aufeinanderfolgenden Korrekturen wird eine eindeutige Vorgängerkette zum Original geführt und der bereits korrigierte Restbestand ermittelt.
- Eine Position kann nur bis zum nach freigegebener Regel maximal korrigierbaren Betrag korrigiert werden. Ohne definierte Summierungs-/Rundungsregel wird blockiert.
- Es wird ein eigener Beleg mit eigenem Nummernwert und PDF erstellt und dauerhaft mit Original sowie vorherigen Korrekturbelegen verknüpft.
- Wiederholte Anforderung mit gleichem Idempotenzschlüssel liefert denselben Korrekturbeleg.

### Steuerlich/fachlich freizugeben

- Zulässige Form und Wortlaut von Teilkorrektur/Korrekturrechnung.
- Ob nur Differenzbeträge oder vollständige korrigierte Positionen auszuweisen sind.
- Behandlung und Verteilung von Preis-/Mengenänderungen über unterschiedliche Steuersätze.
- Rundungs- und Restcentverteilung, Rabatt/Gutschein, Frühstück und zusätzliche Leistungen.
- Nummernkreis, Vorzeichen, Steuerzeitpunkt, Leistungszeitraum und Pflichtverweise.

## 6. Nachträgliche Buchungsänderungen

Eine nach Ausstellung festgestellte Änderung erzeugt zuerst einen Prüfhinweis, keine automatische Neuausstellung:

1. Änderungserkennung vergleicht den aktuellen Buchungszustand mit dem gespeicherten `booking_revision`-Snapshot.
2. Der ausgestellte Beleg und sein PDF bleiben erhalten und weiterhin lesbar.
3. System klassifiziert nur technisch, dass sich relevante Felder geändert haben; es entscheidet nicht selbst über steuerliche Auswirkung.
4. Nicht relevante Felder können gemäß fachlich freigegebener Feldliste als ohne Belegkorrektur geschlossen werden.
5. Relevante Änderung erzeugt einen `correction_review`-Fall mit Diff, Actor/Quelle, Datum und Belegbezug.
6. Nach Freigabe wird ein Korrekturdraft erstellt; eine neue Rechnung für dieselbe ursprüngliche Leistung darf nicht ohne explizite Regel und Bezug erzeugt werden.

Änderungen an Check-in/Checkout, Zimmer, Personen, Leistungspreisen, Zahlungen, Rechnungsempfänger und Kanalherkunft gelten bis zur Freigabe der Feldklassifikation als korrekturrelevant und werden nicht automatisiert verarbeitet.

## 7. Rückerstattungen

Eine Rückerstattung ist zunächst ein Zahlungsereignis, keine automatische Rechnungskorrektur.

### Technisch implementierbar

- Zahlungsereignis referenziert Buchung, Betrag, Währung, Zahlungsweg, Zeit, Status und wenn vorhanden das ursprüngliche Zahlungsevent.
- Rückerstattungsereignis referenziert die konkrete Zahlung, erfasst Betrag in Minor Units (Cent), Grund, externe Referenz (redigiert/ohne Geheimnisse) und Actor.
- Summenvalidierung verhindert Rückerstattung über den noch nicht zurückerstatteten Betrag derselben Zahlung; Parallelitätslock verhindert doppelte Refund-Erfassung.
- Refund und Rechnungsdokumente sind getrennt verknüpft. Eine Erstattung verändert kein PDF und ruft keine Zahlungs-API auf.
- Bei abweichender Währung, nicht eindeutigem Zahlungsevent oder unklarem Rechnungseinfluss wird der Vorgang blockiert und eskaliert.

### Steuerlich/fachlich freizugeben

- Ob und wann eine Erstattung eine Rechnungskorrektur oder ein weiteres Dokument benötigt.
- Zuordnung zu Steuersätzen, Teil-/Vollrückerstattung, Gebühren und nicht erstattungsfähigen Beträgen.
- Rundungsregeln, Wechselkurs, Erstattungsdatum und Belegtext.
- Trennung von Zahlungsdienst-Status und buchhalterisch bestätigtem Rückfluss.

Der Accounting Manager führt in dieser Spezifikation keine echte Zahlung oder Rückerstattung aus.

## 8. Anzahlungs- und Schlussrechnungen

### Technisch implementierbar

- Anzahlungsdraft referenziert eine Buchung/Leistung und eine explizit freigegebene, gewünschte Summe.
- Eine `deposit`-Ausstellung besitzt eigenen Snapshot, eigene Nummer, PDF und Zahlungs-/Belegbeziehungen. Zahlungseingang ist getrennt und darf nicht als automatisch eingegangen angenommen werden.
- Eine Schlussrechnung kann mehrere bereits `issued` Anzahlungsbelege referenzieren. Für jeden Bezug werden Ursprungsnummer, Betrag und Verrechnungssumme im Snapshot gespeichert.
- Der Schlussrechnungsdraft berechnet technisch den offenen Rest aus freigegebenen Eingangspositionen und bestätigten anzurechnenden Anzahlungsbeträgen. Berechnungsgrundlage und Behandlung von Teil-/Überzahlungen müssen freigegeben sein.
- Es gelten Locks/Unique-Constraints je Buchung/Abrechnungszweck; parallele Schlussrechnungen dürfen dieselbe Anzahlung nicht doppelt verrechnen.
- Abbruch nach Nummernreservierung wird mit derselben Nummer und demselben Snapshot wiederaufgenommen.
- Keine Anzahlung oder Schlussrechnung ändert/überschreibt ein vorheriges PDF.

### Steuerlich/fachlich freizugeben

- Ob Anzahlung vor Leistungserbringung erforderlich/zulässig ist und welche Pflichtangaben enthalten sein müssen.
- Steuerzeitpunkt und Steuersatzbehandlung der Anzahlung sowie Abgleich bei Leistungsänderung.
- Anrechenbare Beträge, Teilzahlungen, Überzahlung, Rückzahlung, Fremdwährung und Rundungscent.
- Inhalt und Ausweis der Schlussrechnung, Verknüpfungsform, Nummernkreis und Korrekturprozess.
- Verhalten bei Storno nach Anzahlung oder zwischen Anzahlung und Leistungserbringung.

Ohne Freigabe eines der benötigten Regeln bleibt der Beleg `blocked`; der Systembetrieb darf nicht auf einen unbestätigten „Brutto minus Zahlungen“-Ansatz zurückfallen.

## 9. Archiv, Nummern und Versandbeziehung

- Original, Storno/Korrektur, Anzahlungen, Schlussbeleg, Zahlungen und Rückerstattungen müssen als zusammengehörige Gruppe auffindbar sein.
- Filter/Suche müssen nach Belegtyp, Ursprung, Buchung, Zeitraum, Status und Integrität möglich sein.
- Nummern werden nur durch den zentralen Issuer vergeben; Nummernkreise für Korrektur-/Stornobelege sind vor Produktivbetrieb festzulegen.
- Jede ausgestellte Revision bleibt als eigener Beleg verfügbar; Archiv darf Relationen nicht durch Update/Soft-delete des Originals brechen.
- Versand wird je ausgestelltem Dokument separat verwaltet. Eine Korrektur erhält keine implizite Empfängerübernahme oder automatische Versandanweisung, sofern dies nicht ausdrücklich freigegeben und konfiguriert wurde.
- Korrekturversand und Kenntnisnahme der ursprünglichen Rechnung sind getrennte Versandereignisse.

## 10. Berechtigung und Audit

Erstellung des Korrekturantrags, fachliche Freigabe, Ausstellung, Zahlungsereignis, Rückerstattungsereignis, Versand und Archivdownload sind getrennte auditierbare Aktionen. Rollen-/Capability-Trennung wird vor Implementierung mit dem bestehenden Adminmodell festgelegt.

Auditdaten umfassen mindestens:

- Actor/Systemjob, Zeit, Aktion, Beleg- und Buchungsreferenz;
- Original-/Zieldokument, Korrekturgrund und Regelversion;
- geänderte Felder oder Beträge als Snapshot/Diff;
- Ergebnis, Blockierungsgrund und Retry-/Idempotenzreferenz;
- PDF-Hash und Nummer nur bei tatsächlich ausgestelltem Dokument.

Keine geheimen Payment-Credentials oder vollständigen Zahlungsdaten protokollieren.

## 11. Testmatrix und Abnahme

Tests sind ausschließlich lokal, synthetisch und mit Testnummern durchzuführen. Kein Test ruft externe Zahlungs- oder Maildienste auf.

| Nr. | Fall | Soll |
|---|---|---|
| C01 | Vollständiger Storno einer Testrechnung | eigener verknüpfter Beleg nach freigegebener Regel; Originalhash bleibt gleich |
| C02 | Wiederholung desselben Stornoantrags | gleicher Beleg/Idempotenzantwort, keine zweite Nummer |
| C03 | Teilkorrektur einer Position | nur Korrektursnapshot geändert; Original/PDF unverändert |
| C04 | Zwei Korrekturen derselben Position | kumulierter Korrekturbetrag geprüft; Überkorrektur blockiert |
| C05 | Korrektur von Positionen mit mehreren Steuersätzen | ohne bestätigte Allokationsregel blockiert |
| C06 | Nachträgliche Datums-/Zimmer-/Personenänderung | Prüfhinweis; keine automatische Neuerstellung |
| C07 | Unkritische Feldänderung | nur nach freigegebener Feldklassifikation ohne Korrektur abschließbar |
| C08 | Rückerstattung unter offenem Zahlbetrag | Zahlungsereignis protokolliert; kein impliziter Rechnungskorrekturbeleg |
| C09 | Rückerstattung über offenem Zahlbetrag | blockiert; parallele Anforderung erzeugt keine Übererstattung |
| C10 | Anzahlung ausgestellt, Zahlung nicht bestätigt | keine als bezahlt ausgewiesene Schlussrechnung |
| C11 | Teilweise bestätigte Anzahlung | Schlussbeleg nur nach freigegebener Anrechnungsregel |
| C12 | Mehrere Anzahlungen in Schlussrechnung | jeder Bezug einmalig und summenrichtig; Originalbelege unverändert |
| C13 | Über-/Unterzahlung und Rundungscent | gemäß freigegebener Regel oder blockiert; keine stillschweigende Differenz |
| C14 | Storno nach Anzahlung | Vorgang blockiert, falls Zusammenwirken steuerlich/fachlich nicht freigegeben |
| C15 | Parallele Schlussbeleganforderung | höchstens ein Schlussbeleg je freigegebenem Abrechnungszweck |
| C16 | Archivnavigation Beleggruppe | alle gerichteten Beziehungen korrekt, keine Zyklen/fehlenden Ursprünge |
| C17 | Fehler nach Nummernreservierung | gleicher Beleg/Snapshot/Nummer wiederaufgenommen |
| C18 | Nicht bestätigte Regelversion | `blocked`, keine Nummer, kein PDF, kein Versand |

Abnahme erfordert fachlich freigegebene Regelversionen für die jeweils aktivierte Fallgruppe, vollständige Soll-/Ist-Ergebnisse, Hashvergleiche der Originale, Parallelitätsnachweis und getestete Wiederaufnahme. Nicht freigegebene Fallgruppen müssen nachweislich blockiert bleiben.

## 12. Offene Freigaben

Vor produktiver Nutzung sind mindestens die in den Abschnitten 4-8 markierten steuerlichen Fragen schriftlich zu entscheiden. Zusätzlich sind Verantwortliche und Vier-Augen-Freigabe, Korrektur-/Stornonummernkreis, Aufbewahrung, Dokumenttexte, Empfänger- und Versandregel sowie die fachliche Quelle für bestätigte Zahlungseingänge festzulegen.

Dieses Dokument ist eine technische Grundlage und keine steuerliche oder rechtliche Beurteilung.
