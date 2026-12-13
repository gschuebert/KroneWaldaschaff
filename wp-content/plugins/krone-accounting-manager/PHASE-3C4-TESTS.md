# A4 · Lokale Prüfungen

13.12.2026 · PHP 8.4, LocalWP, Profil krone, isolierte WP-CLI mit deaktiviertem WP-Cron. tests/phase3c4.php über eval-file --use-include mit KRONE_ACCOUNTING_CLI_TEST=1, KRONE_ACCOUNTING_TEST_PROFILE=krone und KRONE_3B7_WPCLI als lokalem PHAR-Pfad. Themes, Breakfast Manager, Stripe und Channel Manager beim Testbootstrap überspringen, auch für Kindprozesse. VBO-Tabellen sind verbindungslokale Kopien der Struktur. Synthetische Register-, Audit- und Archivdaten bleiben lokal erhalten.

| Prüfung | Beobachtung |
|---|---|
| T05 | 200 EUR mit P0, zwei parallele PHP-Prozesse und Wiederholung ergeben einen Eingang. Fremde Buchung, anderer Betrag, Intent-Konflikt und Fremdwährung gesperrt. PU mit nachgereichtem Bericht nur mit Buchungsbezug. |
| T06 | 200 EUR offen mit Nullbeleg. Leere Quelle, Setup, Autorisierung, ausstehend und abgelehnt gesperrt. Erneute manuelle Nullprüfung nach gemeldeter Ablehnung möglich. 50, 210 und 199,99 EUR blockiert. |
| T07 | Bank, Kasse und Terminal mit PU und Beleg bestätigt, ohne Nachweis gesperrt. Zweiter Stripe-Versuch abgewiesen. Änderungen an Betrag, Zimmer oder Zahlungsstand und abgelaufene Prüfung blockiert. |
| 90 EUR | Vollzahlung und offen mit denselben Leistungswerten. Fehlversuch ohne Eingang. 50 und 100 EUR blockiert. Widerspruch bei Capture um einen Cent, RF, fehlende Berechtigung und ungeprüfte Generatorbuchung gesperrt. |
| Versand | Veralteter Auftrag vor Transport blockiert. Späterer Bankeingang bei ursprünglich offener Rechnung lässt die vollständige Dokumentzeile unverändert. |
| Sichtprüfung | Gerenderte Originale TST-2026-00000156 und TST-2026-00000157 zeigen jeweils 90 EUR brutto und gegenläufige Salden mit UTC-Stichtag. |

T05–T07 im Abschlusslauf bestanden. Regressionen Admin, Draft, Profilrichtlinie, 3a samt Recovery, 3b1 bis 3b8 einschließlich 3b6b, T02/T03 und T04 bestanden. Ältere synthetische Ausstellungsfälle laufen im CLI-Regressionsprofil. Der erste Generator-Paralleltest benötigte eine explizite Klassenabhängigkeit. Nach Korrektur bestanden. Für 3b4 und 3b8 wurden leere temporäre Mailtabellen verwendet, da Auftrag 502 bereits wartete. Nur lokale Testtransporte. Kein globaler Cronlauf. Keine produktive Aussage über Stripe.
