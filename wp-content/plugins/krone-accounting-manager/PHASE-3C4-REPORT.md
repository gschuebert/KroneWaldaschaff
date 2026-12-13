# A4 · Zahlungsabgleich 0.3.15

13.12.2026 · Basis 188a7d88, VikBooking 1.8.23. Vor Änderungen wurden Plugin und lokaler SQL-Dump unter %TEMP%/krone-a4-20261213144053 gesichert. Lokale Arbeitszeit laut Sitzungsuhr rund 16 Minuten einschließlich Entwicklung, mehrerer Testläufe und Dokumentation. Davon entfielen rund 9 Minuten auf Tests und begleitende Korrekturen. Keine reale Providerprüfung oder Hotelabnahme enthalten.

## Herkunft und Grenzen

- VBO orders liefert idpayment als Auswahl, total, totpaid, refund und Buchungsstand. Die unstrukturierte paymentlog wird nicht als Beweis interpretiert. Native Änderungen fließen in den Prüfhash ein.
- wp-vikstripe/stripe.php ab Zeile 686 übernimmt Intent und Treiber. Der VBO-Site-Controller schreibt amount_paid und P0/PN. Auch Setup kann den Verifikationsweg erreichen. Historienzeit und Einzugszeit können abweichen. Die lokale Historie belegt die erfolgreiche Charge nicht verlässlich.
- Der Admin-Controller schreibt PU mit dem Zuwachs bei erhöhter Zahlung. Nur ein passender Vorgang ist zulässig. Keine Rekonstruktion aus mehreren Summenänderungen. Bei fehlender Browserrückkehr braucht es eine passende PU und den separaten Stripe-Bericht mit Buchungsnummer. Ohne sichere Zuordnung bleibt der Fall offen zur Klärung.
- Die Oberfläche übernimmt Betrag, Buchungsbezug, native Referenzen und Prüfhinweise. Die Person bestätigt tatsächlichen Einzug, Währung, Zeitpunkt, Konto und Quellenabdeckung. Keine Providerabfrage. Freitext, Kartenangaben und Auszüge gehören nicht ins Formular.
- Bestätigte Eingänge stehen in krone_invoice_test_payments. Die bestehende Referenz und original_id sichern die Einzelzuordnung. Der Nullstand steht nur in krone_invoice_audit. Teil- und Überzahlungen bleiben gesperrt. RF, RU und Refund-Hinweise sperren auch bei reduziertem total. Keine Buchungs-, Storno- oder Auszahlungsaktion.
- Freigabe für maximal 15 Minuten als lokale Annahme. Identische Wiederholung verlängert sie nicht. Neue Prüfung nach Ablauf möglich. Alte Queue-Aufträge behalten ihre Prüf-ID. Bei verändertem Stand oder historischen Belegen ohne A4-Nachweis bleibt der Standardversand gesperrt. Spätere Eingänge ändern keine Originalbelege.

## Offene Nachweise

Vor Freigabe mit anonymisierten realen Stripe-Mustern Konto, Intent, Charge, tatsächlichen Capture in EUR, Uhrzeit und Buchungsbezug einschließlich fehlender Rückkehr, Autorisierung, Fehler und Dashboard-Refund abgleichen. Zwei unterschiedlich bezeichnete externe Belege derselben Bewegung ohne gemeinsame ID lassen sich technisch nicht sicher erkennen. Daher täglich in beide Richtungen prüfen und aktive Checkout-Links ausschließen. Externe Änderungen nach Berichtserstellung sind lokal nicht sichtbar. Unklare Fälle an die zuständige Buchhaltung übergeben. A5 bis A9 und Produktion bleiben gesperrt.
