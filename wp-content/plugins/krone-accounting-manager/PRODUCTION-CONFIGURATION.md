# Produktionskonfiguration · Entscheidungsblatt A1, A6, A7 und A8

Stand 14.12.2026 · A8 lokal. Produktive Ausstellung, Versand und Jobs bleiben gesperrt. Die Angaben unter **Krone Accounting → Produktionsvorbereitung** sind ein Entwurf. Keine Freigabe durch Installation, Speichern, Änderung von WP_ENVIRONMENT_TYPE oder Profilwechsel.

## Zeitsteuerung

Für A9 den [Cron-Betriebsentwurf](PRODUCTION-CRON-CONFIGURATION.md) prüfen. Vorgeschlagen sind ein Artfiles-Auslöser für WordPress-Cron, ein VBO-Generator alle 15 Minuten und ein Versandlauf alle fünf Minuten. Europe/Berlin, maximal drei Fälle je Lauf, 60 Sekunden Budget. Die Pausen im Rechnungsgenerator halten die jeweilige Automatik an. Weder Fortsetzen noch die VBO-Veröffentlichung erteilen eine Produktivfreigabe. Check-out und Startstichtag müssen fachlich bestätigt werden.

## Mailtransport für A9

- Artfiles-Host und erlaubte Absenderidentität vom Betreiber bestätigen lassen. Zentraler WordPress-Hook phpmailer_init mit SMTP-Authentifizierung und STARTTLS auf 587 oder implizitem TLS auf 465. Zertifikatsprüfung aktiv lassen. Zugangsdaten ausschließlich in der geschützten zentralen Konfiguration. Kein Debugmitschnitt. Ein reiner API- oder pre_wp_mail-Transport genügt diesem Adapter nicht.
- Hotelname und Mailadresse aus der freigegebenen A6-Identität. Dieselbe Adresse für From, Reply-To und Envelope-Sender. Erlaubnis für das authentifizierte Postfach, erreichbare Antworten und Rückläufer prüfen. Keine Kopien oder Weiterleitung.
- Für die echte Domain den Versandweg in SPF autorisieren, DKIM-Signatur und veröffentlichten Selektor prüfen. DMARC-Richtlinie und Berichte mit dem Betreiber festlegen. Alignment der From-Domain mit der erfolgreichen SPF- oder DKIM-Prüfung am empfangenen Header nachweisen. Keine DNS- oder SMTP-Prüfung in A7.
- Abnahmetest an kontrolliertes Hotelpostfach erst nach gesonderter Freigabe. Inhalt, Anhanghash, Logo, Antworten, Unzustellbarkeit und Fehlerprotokoll prüfen. Mailpit belegt ausschließlich den lokalen Empfang.

## Bestätigter Projektstand

- A2 bis A5 einschließlich PDF-Korrektur sind für die lokale Entwicklung abgenommen. VBO 1.8.23 führt Buchungen und Zahlungsabwicklung. Krone verarbeitet Belege und geprüfte Zuordnungen.
- Nur LocalWP mit deaktiviertem WP-Cron und aktiver Isolation. Die manuelle Mailvorschau gilt 15 Minuten. Der bestätigte Quellenabgleich endet um Mitternacht in Berlin oder bei einer relevanten Änderung. Betriebliche Bestätigung ausstehend.
- Es liegen in diesem Auftrag keine amtlich oder fachlich bestätigten Unternehmensdaten, Steuersätze oder Nummernstartwerte vor.

## Testwerte und Vorschläge

| Feld | Lokaler Stand | Vor Inbetriebnahme |
|---|---|---|
| Firma | VBO invcompanyinfo und sitelogo, bisherige feste Testfußzeile | Juristische Bezeichnung, Geschäftsanschrift, Steuer- oder USt-ID, Hotelname, Telefonnummer und Logo mit Nachweis prüfen. Abweichungen zum VBO-Kopf auflösen. |
| Kontakt und Bank | adminemail als Vorschlag, abweichende Rechnungsadresse möglich | Rechnungs-E-Mail verifizieren. Zahlungsinformationen und Ziel angeben. Bei Überweisung Bankverbindung prüfen. Keine echten Bankdaten in LocalWP. |
| Leistung | 7 € Speisen und 3 € Getränke je Person und Nacht sind ausschließlich Testwerte | Gültige versionierte Aufteilung und Leistungszeitraum bestätigen. |
| Betriebsbeginn | Vorschlag 01.01.2027, Hotelzeitzone Europe/Berlin | Stichtag, Zeitzone, Altbestand und Übergangsfälle abzeichnen. |
| Rechnung | Vorschlag RE-2027-000001 | Präfix RE und Start 1 ersetzen oder bestätigen. |
| Storno | Vorschlag ST-2027-000001 | Präfix ST und Start 1 ersetzen oder bestätigen. |
| Ersatz | Vorschlag ER-2027-000001 | Präfix ER und Start 1 ersetzen oder bestätigen. |
| Auslöser | Check-out vorgeschlagen | Check-in, Check-out oder belegte Bestätigung festlegen. VBO ts allein belegt die Bestätigung nicht. |
| Steuerung | Profil krone lokal, regression ausschließlich CLI | production bleibt technisch gesperrt. Ausstellung, Versand und Cron sind getrennte Entscheidungen. |

Präfixe sind verschieden, 2–12 Großbuchstaben oder Ziffern mit Buchstaben am Anfang, ohne TST. Sechs Stellen von 1 bis 999999. Start je Ausstellungsjahr und Belegart oberhalb des belegten Bestands festlegen. Vor jedem Jahreswechsel Folgejahr prüfen. Der Entwurf umfasst ein Zieljahr. Die Historie eines bereits genutzten Kreises darf nicht zurückgesetzt werden.

## Fachliche Freigabe A1

Für jeden Punkt Verantwortliche, Datum, Gültig-ab, Version und Belegreferenz festhalten.

- [ ] Rechtsform, Betreiber, Kopf, Fußzeile, Steuernummer, Logo und Rechnungsempfänger am PDF prüfen.
- [ ] Übernachtung, Frühstücksspeisen und Getränke jeweils mit Preis, Steuer, Personen, Nächten und Leistungsdatum bestätigen.
- [ ] VBO-Zusatzleistungen samt Options-ID, Name, Preisweg, Zuordnung und Steuer abnehmen. Nicht geprüfte Varianten ausschließen.
- [ ] Offene Rechnung, vollständige Vorauszahlung, Zeitpunkt der Leistung und Auslöser entscheiden. Frühere Buchung, Dezemberzahlung, Jahreswechsel und Altbelegkorrektur einzeln klären.
- [ ] Anspruchswegfall und historische Inversion, zulässige Ersatzgründe und Periodenzuordnung bestätigen. Gebühren, Einbehalte und Nichtantritt bleiben gesperrt.
- [ ] Nummernkreise gegen VBO, andere Altsysteme und offene Reservierungen abgleichen. Nummernlücken mit Vorgang und Ursache dokumentieren.

## Technische Produktionsblocker

1. **Native Doppelausstellung.** VBO-Invoice-Generator einschließlich aller Zeitgeber stoppen. Manuelle Rechnungserstellung, Sammelerzeugung, E-Invoicing und externe Aufrufer betrieblich und über Rechte sperren. Laufende Aufträge beenden. Letzten Stand und offene Fälle exportieren, abgleichen und von zwei Verantwortlichen bestätigen lassen. Während Krone zuständig ist, keine parallele VBO-Erzeugung. Bei Konflikt beide Wege anhalten, Originale sichern, Buchhaltung entscheiden lassen. VBO respektiert die Krone-Buchungssperre nicht.
2. **Nachweise.** Reale Zahlungs- und Refund-Quellen mit eindeutigen Referenzen, Vollständigkeit und Fristen nachweisen. Nur synthetische A4/A5-Wege sind implementiert. Rollen für Ausstellung, Korrektur und Downloads prüfen.
3. **A9.** KRONE_ACCOUNTING_ARCHIVE_ROOT als vorhandenes privates Verzeichnis außerhalb aller Webroots bereitstellen. Keine Webserver-Aliase, öffentliche Backups oder CDN-Freigaben. Datenbanktransaktionen, Schreibrechte, tmp, ZIP, Hashprüfung, Wiederherstellung und direkte HTTP-Zugriffe auf dem Zielhost testen. Lokale .htaccess allein genügt dort nicht.
4. **Freigabe.** Nach A1 und den technischen Nachweisen ist ein gesonderter geprüfter Freigabestand erforderlich. Diese Version enthält bewusst keinen bedienbaren Live-Schalter. A7 und A8 benötigen eigene Abnahmen einschließlich der Prüfzeit. Keine Migration von TST-Zählern, Testbelegen, Prüfvermerken oder lokalen Entwürfen als Freigaben.
