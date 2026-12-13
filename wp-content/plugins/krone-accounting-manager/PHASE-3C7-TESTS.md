# A7 · Testnachweis vom 13.12.2026

LocalWP, PHP 8.4.28, WP-CLI mit deaktiviertem WP-Cron. Keine externen Dienste. Für die Krone-Fälle temporäre VBO-Buchungen und lokale Testnachweise. Synthetische Belege, Versuche und Mailpit-Nachrichten bleiben zur Prüfung erhalten.

## T13

| Prüfung | Ergebnis |
|---|---|
| tests/phase3c7.php | Erfolgreich. Sieben empfangene [Muster](PHASE-3C7-USER-GUIDE.md) einschließlich Wiederaufnahme |
| Mailpit über lokale HTTP-API | Absender, Empfänger, keine Kopien, HTML, persönliche Anrede, CID, Inline-Bild, Zeitraum, Betrag, genau ein PDF, Name, MIME-Typ, Größe und SHA-256 gegen Archiv geprüft |
| Standard, Storno und Ersatz | Deutsch bezahlt, Englisch offen, ausstehender und bestätigter Rückfluss, offener Ersatz und Guthaben geprüft |
| Empfänger | Fehlend, ungültig, OTA, Booking.com, abweichende Rechnungsadresse, Kontaktkonflikt, Request-Manipulation und Änderung nach Einreihung gesperrt. Konsistente Firma zugelassen |
| Integrität und Freigabe | Geänderter Nachrichtentext, PDF-Bytes, Zahlung, bestätigter statt ausstehender Rückfluss und abgelaufener Quellenstand gesperrt. Anzahlung, Schluss und direkter Produktivaufruf gesperrt |
| Fristen | Signierte Vorschau nach 901 Sekunden gesperrt. Prüfzeit der synthetischen Buchung um 31 Minuten zurückgesetzt. Generator und Versand erfolgreich. Veralteten Prüfvermerk simuliert, anschließend gleicher Abgleich mit neuer ID, identischer Snapshot, Audit und idempotente Wiederaufnahme |
| Produktivadapter | Isolierte PHPMailer-Konfiguration mit reserviertem Testhost und flüchtigem Kennwort. Nur MIME-Aufbau per preSend, kein Verbindungsaufbau. Reply-To, Envelope, Anhänge, CID, Zusatzempfänger und manipulierte Anlage geprüft |
| tests/phase3b2.php | Einzelversand, acht konkurrierende Aufrufe, Ablehnung, Retry, unklarer Ausgang, Prozessabbruch, Lease-Recovery, bestätigter Neuversand und Anhanghash erfolgreich |
| Altbestand | Alle 851 vor A7 erfassten PDF-Pfade und SHA-256 unverändert. Nach den Testläufen 1031 PDFs vorhanden |

## Regression

Erfolgreiche Durchläufe von admin, draft, phase3c2-policy, phase3a, phase3a-recovery, phase3b1 bis phase3b8 einschließlich phase3b6b, phase3c2, T04, phase3c4, phase3c5, phase3c6 und phase3c6-issuer. Die Tests für die leere Versandqueue und die Vorlagen liefen mit isolierten Warteschlangentabellen. Kein globaler Zeitgeber und keine Verarbeitung des historischen Rückstands.

Die lokale Annahme durch Mailpit und der isolierte MIME-Test lassen die Zustellung über Artfiles offen. Empfang, DNS, Rückläufer und echte Nachweise sind separat abzunehmen.
