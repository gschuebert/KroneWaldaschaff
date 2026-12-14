## Stand 14.12.2026 · Phase 3c.8

A7 ist manuell abgenommen. A8 ist lokal vorbereitet. [T14](PHASE-3C8-TESTS.md) · [Manuelle Abnahme ausstehend](PHASE-3C8-USER-GUIDE.md). Der [Zeitgeberentwurf](PRODUCTION-CRON-CONFIGURATION.md) verlangt einen einzigen Auslöser, bestätigte Geschäftsregeln, kontrollierten Ausschluss nativer Parallelfakturierung und einen überwachten Wiederanlauf. Hosting, echte Quellen, Zustellung und Betriebsabnahme sind offen. Keine Freigabe für A9 oder Produktion.

## Stand 13.12.2026 · Phase 3c.7

A6 ist manuell abgenommen. A7 ist lokal vorbereitet. [T13](PHASE-3C7-TESTS.md) und [manuelle Abnahme](PHASE-3C7-USER-GUIDE.md). Vor Betrieb sind der Tagesabgleich, die finalen Texte und Unternehmensdaten, Artfiles, Absenderrechte, DNS und ein kontrollierter Empfang einschließlich Header und Rückläufer nachzuweisen. Die früheren Fristen in den folgenden historischen Abschnitten ersetzt die [A7-Regel](PHASE-3C7-REPORT.md). A8, A9 und alle drei Produktionsfreigaben bleiben gesperrt.

## Stand 13.12.2026 · Phase 3c.6

A5 ist manuell abgenommen. A6 ist lokal vorbereitet. [T12](PHASE-3C6-TESTS.md) wurde isoliert geprüft. [Manuelle Abnahme ausstehend](PHASE-3C6-USER-GUIDE.md). Offen bleiben insbesondere A1, echte Nachweise, Ausschluss der parallelen VBO-Rechnungserstellung, Jahresstartwerte, Betriebsrechte und Hostingprüfung. [Entscheidungsblatt](PRODUCTION-CONFIGURATION.md). Produktion sowie A7 bis A9 bleiben gesperrt.

## Stand 13.12.2026 · Phase 3c.5

A4 ist manuell abgenommen. A5 wurde lokal mit synthetischen Nachweisen geprüft. [Manuelle Abnahme ausstehend](PHASE-3C5-USER-GUIDE.md). Vor Betriebsbeginn sind reale Zahlungs- und Rückflussnachweise, Zuständigkeiten und die fachlichen Regeln für Anspruch, Gebühren, Nichtantritt und Periode zu klären. Die 15-Minuten-Grenze ist mit A7/A8 zu überprüfen. [Restgrenzen](PHASE-3C5-REPORT.md). A6 bis A9 und Produktion bleiben gesperrt.

## Stand 13.12.2026 · Phase 3c.4

A3 einschließlich PDF-Korrektur ist manuell abgenommen. A4 ist in 0.3.15 lokal mit synthetischen Nachweisen getestet. Die [Abnahme](PHASE-3C4-USER-GUIDE.md) steht aus. Vor einem Start sind der reale Stripe-Bericht, der eindeutige VBO-Bezug auch ohne Browserrückkehr, vollständige Tagesabschlüsse, die Zeitgrenze und Zuständigkeiten zu prüfen. [Restgrenzen](PHASE-3C4-REPORT.md). A1 bleibt fachlich offen. A5 bis A9 und Produktion bleiben gesperrt.

## Stand 13.12.2026 · Phase 3c.3

Der reduzierte Fahrplan 3c.1b ist freigegeben, A2 manuell abgenommen. A3 ist in 0.3.13 lokal umgesetzt. [T04](PHASE-3C3-TESTS.md) ist für synthetische Festpreise bestanden. Die [manuelle Abnahme](PHASE-3C3-USER-GUIDE.md) steht aus. Es gibt lokal nur Frühstücksoptionen. Vor dem Start historische Zuordnungen klären und jede tatsächlich angebotene separate Variante mit echtem Nachweis abnehmen oder aus der Automatik aussteuern. [Grenzen](PHASE-3C3-REPORT.md). A1 bleibt fachlich zu bestätigen. A4–A9 bleiben bis zur jeweiligen Freigabe gesperrt. Keine Produktionsfreigabe.

## Planungsstand · Phase 3c.1b · 13.12.2026

Für den 01.01.2027 gelten als neuer Planungsvorschlag das [Produktionsminimum](PRODUCTION-MVP.md) und die [17 Abnahmefälle](PRODUCTION-MVP-TESTS.md). Keine Startfreigabe. Die ursprüngliche Fassung folgt unverändert zur Rückverfolgung. Ihre Termine, Paketnummern und Kategorien sind historisch.

| Kategorie | Umfang |
|---|---|
| A · vor Start | Neun Pflichtpakete für freigegebene Standardfälle, native Extras, Storno, automatisierte Ausstellung und Versand einschließlich Restore und Endabnahme |
| B · manuell | Nachweisprüfung je Lauf, Storno- und Refund-Freigabe, Schichtübergabe für Ausnahmen. Vor Start mit Vertretung erproben. |
| C · später | Weitere Varianten, Importkomfort, Booking.com nach Kontozugang und gegebenenfalls zusätzliche Belegarten. Keine Produktentwicklung für den Vertrieb im Startbudget. |

Neu geschätzt sind 41–71 h Codex-gestützte Entwicklung, 26–42 h technische Tests und 16–30 h manuelle Einrichtung, Abnahme und Einweisung. Gesamt 83–143 h gegenüber ursprünglich 180–304 h. Externe Wartezeit und laufende Schichtarbeit kommen hinzu. Fehlende Nachweise, nicht reproduzierbare Extras oder ungesicherte Refund-Wege gefährden den Termin. Ohne bestandene Abnahme bleibt die neue Automatik deaktiviert und der vorab geprüfte Ersatzbetrieb übernimmt.

---

# Gasthaus Zur Krone · Produktionsfahrplan zum 01.01.2027

Planungsstand 13.12.2026 · Vorschlag zur Freigabe · Derzeit keine Startfreigabe

## A · Zwingend vor dem Start

Schätzung in Personentagen (PT zu acht Stunden) für Umsetzung, lokale Tests und Abnahmebegleitung ab Freigabe. Externe Wartezeiten, Feiertage und unerwartete Herstelleränderungen sind nicht enthalten. Die Termine sind späteste Zieltermine, keine bestätigten Kapazitäten. Abnahmekriterien gelten kumulativ.

| Paket und Zieltermin | PT | Voraussetzung und Leitung | Abnahme |
|---|---:|---|---|
| A1 Betriebs- und Steuerentscheidungen · 15.12. | 1–2 | Hotel und Steuerberatung, sofort | Schriftliche Freigabe für Leistungstermin, vollständige Vorauszahlung ohne Anzahlungsbeleg, Frühstücksaufteilung, Extras, Rechnungsempfänger, Storno und Berichtigungsperiode. Ungeklärte Gebühren und Nichtantritt gesperrt mit benanntem Klärweg. |
| A2 Zahlungsnachweise und Rückerstattungswege · 16.12. | 1–2 | Hotel und Technik, parallel A1 | Anonymisierte Nachweise für Vollzahlung, Ausfall der Browserrückkehr, Dashboard-, Teil- und ausstehenden Refund sowie Bank, Kasse und Terminal eindeutig zuordenbar. Ein Ausführungsweg pro Fall, Schutz vor konkurrierendem Gast-Refund nachgewiesen. Berichtslücken sind Startblocker für den betroffenen Pflichtweg. |
| A3 Betriebsprofil und Rechte · 18.12. | 2–3 | Technik, A1 | Test- und Produktivdaten einschließlich Geheimnissen getrennt. Nur freigegebene Module aktiv. Rezeption, Buchhaltung, Administration und Cron mit minimalen Rechten getestet. Deaktivierte Module über Oberfläche, direkte Requests, Dienst und Warteschlange gesperrt. Keine offene Kette umgangen. |
| A4 Leistungen und Stammdaten · 21.12. | 3–5 | Technik und Hotel, A1 | Alle angebotenen VBO-Extras einschließlich Mengen, Personen, Nächten, Steuergruppen und Änderungen mit Referenzbuchungen centgenau. Übernachtung, Speisen und Getränke getrennt. Firmen- und Steuerdaten, Logo und Kontakt in PDF und Mail geprüft. |
| A5 Vollzahlung und Abgleich · 21.12. | 3–5 | Technik und Buchhaltung, A2, Integration mit A3 | Vollständiger Stripe-Einzug einmal bestätigt, Setup und fehlgeschlagene Versuche ohne Effekt. Fehlender Callback nachholbar. Bank, Bar und Karte jeweils einmal erfasst. Ungeplante Teilzahlung, Dublette mit abweichenden Werten und Centdifferenz sperren Automatik. Tagesabgleich mit Verantwortlichem dokumentiert. |
| A6 Storno, Ersatz und Refund · 24.12. | 3–5 | Technik und Buchhaltung, A1, A5 | Alle zwölf Fälle der [Spezifikation](PHASE-3C1-SPEC.md) einschließlich paralleler Wiederholung bestanden. Keine doppelte Erstattung, kein automatisches Storno aus Refund, offene Rückflüsse sichtbar. Historische Belege unverändert. |
| A7 Ausstellung, Nummern und Archiv · 24.12. | 2–4 | Technik und Buchhaltung, A1, A3, A4, A5 | Nummernfolge je Standard-, Storno- und Ersatzbeleg mit Startwert und Jahreswechsel genehmigt. Keine Kollision mit Altbestand oder nativer Ausstellung. Paralleltest und Absturz nach Reservierung ohne Doppelnummer. Offene und bezahlte Standardrechnung, Hash, privates PDF und Zugriff geprüft. |
| A8 Automatischer Versand · 24.12. | 2–3 | Technik und Hotel, A3, A4, vorbereitend mit Belegmustern | Absenderdomain, Rückläufer, Empfängerquelle, Transport und DE/EN-Texte freigegeben. Lokaler Transporttest mit richtigem Anhang, veraltetem Saldo, Fehler und unklarer Annahme. Keine automatische Wiederholung bei unklarer Annahme. Freigegebener Zustellnachweis für späteren Produktivtransport vor Aktivierung erforderlich. |
| A9 Generator und Zeitsteuerung · 28.12. | 1–2 | Betrieb und Technik, A6–A8 | Genau ein Zeitgeber für die VBO-Jobs. Vorschlag alle 15 Minuten Generator, danach Versand, Europe/Berlin. Zeitzone, Laufgrenzen, Überlappung, ausgefallener Lauf, Alarm und Nachholung geprüft. Je freigegebener Abreise genau ein Beleg und ein Versandauftrag. Keine parallele native Rechnungsautomatik. |
| A10 Installation, Migration und Rückfall · 28.12. | 2–3 | Betrieb, A3, A7, A8 | Versionen, Pfade, Schreibrechte und private Ablage geprüft. Installation und erneute Migration auf isolierter Kopie ohne Testdaten. Jahresübergreifende Aufenthalte, Altzahlungen, offene Stornos, Nummern und Versandstichtag abgeglichen. DB, PDFs, Konfiguration und Audit gesichert und gemeinsam wiederhergestellt. Rückfall ohne verlorene Nummern oder erneuten Versand geprobt. |
| A11 Endabnahme · 30.12. | 2–3 | Hotel, Buchhaltung und Technik, A1–A10 | Lokale Gesamtkette Buchung bis Archiv, Versand, Storno, Ersatz und Refund mit synthetischen Fällen bestanden. Regressionen 3a–3b.8 und Rollenprüfung dokumentiert. Spätere separat autorisierte Betriebsnachweise für Transport und Anbieter liegen vor. Schichtübergabe und Eskalation geprobt. |
| A12 Startentscheidung und Übergabe · 31.12. | 0,5–1 | Hotelleitung, A11 | Abnahmeprotokoll, letzte Sicherung, offene Fälle und Zuständigkeit am 01.01. bestätigt. Freigabe je Quelle, Nummernkreis und Job dokumentiert. Ohne vollständige Pflichtabnahme bleibt der neue Betrieb aus. |

## Kritischer Pfad und Entscheidung

Gesamt **22,5–38 PT**. Der längste fachliche Pfad führt über A2 → A5 → A6 bzw. A7 → A9 bzw. A10 → A11 → A12. A1 → A4 → A7 kann ebenso terminbestimmend werden. A3 und A8 früh parallel vorbereiten. Eine einzelne Person kann den Umfang bis Silvester nicht leisten. Auch parallele Arbeit garantiert den Termin bei ausbleibenden Nachweisen nicht.

- **15.–16.12.** Verfügbarkeit von mindestens drei parallelen Arbeitssträngen für Zahlungswege, Rechnung und Betrieb sowie fachliche Abnahmen über die Feiertage bestätigen. Bei Lücken Termin neu bewerten. Kein spontaner Eigenbau einer Stripe-Schnittstelle.
- **28.12.** Funktionsstand einfrieren. Nur abnahmerelevante Fehler korrigieren und betroffene Prüfungen wiederholen.
- **31.12.** Bei offenem Pflichtpunkt auf einen vorab vom Hotel freigegebenen Ersatzprozess zurückfallen. Verantwortliche führen offene Buchungen und Belege zur späteren Dublettenprüfung. Keine parallele Ausstellung.
- **01.01.** Nur nach Freigabe erste fällige Buchung, Nummer, Zahlungsbezug, PDF, Versandannahme und nächste Joblaufzeit prüfen. Bei Doppelbeleg, ungeklärtem Geldfluss oder Fehlversand betroffene Automatik sofort stoppen, Daten sichern und Buchhaltung informieren. Kein blindes Zurückspielen über neue Belege.

## B · Nur bei freier Kapazität

Zweite Wiederherstellungsprobe, zusätzliche Lasttests und erweiterte Mailclient-Vorschauen. Booking.com-Übernahmecheckliste bei verfügbarem Konto vorbereiten. Keine OTA-Automatik im Startprofil. Bei tatsächlichen OTA-Buchungen vor Start wird deren sichere Aussteuerung in die manuelle Prüfung Teil von A11.

## C · Nach stabilisiertem Start

Booking.com nach Kontozugang und separater Abnahme anbinden. Bedarf an Teilzahlungen, Anzahlungen, Schlussbelegen und Differenzkorrekturen neu entscheiden.

## D · Außerhalb des Startplans

Kommerzielle Weiterentwicklung erhält keine Startkapazität. Siehe [Produktfahrplan](PRODUCT-ROADMAP.md).
