# Phase 3b.8 · Umsetzungsbericht

Accounting Manager 0.3.11, VikBooking 1.8.23. Ausgangscommit 236bf713. Die vorhandenen Anpassungen aus der manuellen 3b.7-Abnahme bleiben enthalten, einschließlich des früheren Verarbeitungspunkts vor der Seitenausgabe und des ausgeblendeten Anzahlungsformulars für abgeschlossene Aufenthalte.

## Sicherung vor der Umsetzung

**%TEMP%/krone-phase3b8-20261212-182456**

| Datei | SHA-256 |
| --- | --- |
| plugin-0.3.10.zip | 83a695e201bb25dede6b8557fb95691621299ff2c2802bd822de72328ec5ceab |
| local.sql | 35f1fbc4cd9c7d5c9f721c475853f74ff208c3bfce8e479cb45d18fbc72fd989 |

Unter **Krone Accounting → E-Mail-Vorlagen** gibt es individuelle Vorlagen je Sprache und Belegart sowie einen gemeinsamen Gestaltungsrahmen. Die lokale Krone-Quelle war im unveröffentlichten VikBooking-Cronjob verfügbar. [Spezifikation, Quellenanalyse und Platzhalterreferenz](./PHASE-3B8-SPEC.md)

Der Mailer verwendet weiterhin die bestehenden Aufträge, Sicherungen und Integritätsprüfungen. Neu ist der unveränderliche Nachrichtensnapshot im Auftrag. Vorlagenänderungen betreffen neue Aufträge. Eine Wiederholung verwendet den eingefrorenen Nachrichteninhalt und den geprüften Originalanhang. Der Testversand bleibt manuell oder läuft über den bestehenden lokal begrenzten Testdispatcher. Original-PDFs und vorhandene Rechnungssnapshots wurden für diese Phase nicht bearbeitet.

Offen bleiben produktiver Absender und Empfängerquelle, redaktionelle Freigabe und Darstellungsabnahme in Outlook, Gmail und mobilen Clients. Die Vorlagen enthalten keine Tracking-Pixel oder extern geladenen Bilder. Fehlende historische Kundendetails sind bei optional verwendeten Platzhaltern ein kontrollierter Blocker. Phase 3b.6c, produktive Zahlungsintegration sowie Phase 4 und 5 bleiben gesperrt.
