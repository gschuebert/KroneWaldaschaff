# A5 · Storno und Rückerstattungen

13.12.2026 · 0.3.16 auf Basis 5666d15a, VBO 1.8.23. A4 manuell abgenommen, A5 lokal implementiert. Plugin und Datenbank vor Änderungen unter %TEMP%/krone-a5-20261213151542 gesichert. SQL-Dump mit Abschlussmarke und SHA-256 D53BD699DFFAAA9B701553B7829B2B6A7A7F223630454E1EA12CA5757E3CE02D.

## Umfang

| Fall | Verhalten |
|---|---|
| Kostenlos storniert, ohne Original | Keine Rechnung oder Inversion. Geprüfter Eingang bleibt bis zum belegten Rückfluss erhalten. |
| Original offen oder bezahlt | Manuell bestätigtes Vollstorno aus den gespeicherten Positionen und Steuern. Keine automatische Auszahlung. |
| Refund bei aktiver Buchung | Eingang und Rückfluss getrennt dokumentiert. Anspruch manuell klären. |
| Genehmigte Leistungskorrektur | Bestehende Ersatzvarianten und Belegkette. Nur verbleibenden Eingang zuordnen. |
| Gebühr, Einbehalt, No-Show, unklare Salden | Gesperrt. Kein steuerlicher Schluss aus einer Teilrückzahlung. |
| Fehlender A4-Eingang, fremde Referenz, Übererstattung, Fremdwährung | Keine Bestätigung. Ursache am externen Nachweis klären. |

VBO admin/controller.php schreibt bei einer nativen Erstattung RF mit amount_paid und reduziert gegebenenfalls total und totpaid. RU dokumentiert eine Änderung der Erstattungssumme. Diese Angaben dienen dem Vergleich. Ein vom Dashboard gemeldeter Rückfluss kann bei unveränderter VBO-Summe belegt werden. Eine eindeutige externe Refund-ID und der A4-Ursprung bleiben erforderlich. Bank nur mit gebuchter Belastung, Kasse mit quittiertem Beleg und Terminal mit bestätigter Rückzahlung abgleichen. Bei Timeout ausstehend wählen.

Die Referenz ist im Rückflussregister eindeutig. Eine wiederholte Meldung über VBO und Dashboard desselben Stripe-Objekts behält die Erstquelle. Statuswechsel vom offenen zum endgültigen Stand werden auditiert. Nur Erfolg mindert den Eingang. Die Anzeige trennt Guthaben von noch nicht vorgemerkten Beträgen. Keine Auszahlungsfunktion.

## Grenzen

Nur lokale synthetische EUR-Buchungen mit höchstens einem bestätigten A4-Eingang. Fehlt bei einer bereits stornierten Buchung der A4-Ursprung, bleibt die Zuordnung zur manuellen Klärung gesperrt. Keine Übernahme realer Providerdaten getestet. Auch bei bestätigtem Rückfluss bleiben Versandtexte neutral. Das alte separate Vollstorno und die frühere manuelle Zahlungseingabe sind im Startprofil gesperrt.

Die Anspruchsprüfung nutzt das A4-Audit und seine 15 Minuten. Eine neue Prüfung bindet Buchungsdaten, Zimmer, Historie, Zahlung und Refund-Register. Veränderte Daten verhindern Abschluss oder Versand. Eine inhaltlich gleiche erneute Prüfung erlaubt Wiederanlauf. Bereits erzeugte Versandaufträge sind an ihre konkrete Prüf-ID gebunden. Bei geändertem Ersatzsaldo bleibt der Versand gesperrt. A7 und A8 müssen Laufzeiten und Übergaben klären. A6 bis A9 und Produktion bleiben gesperrt.

## Aufwand

Rund 11 Minuten lokale Sitzungszeit ab Sicherung einschließlich Implementierung, Testentwicklung, Dokumentation und Prüfungen. Davon rund fünf Minuten mit Testläufen, PDF-Sichtprüfung und begleitenden Korrekturen. Keine Hotelabnahme oder reale Providerprüfung enthalten. [Testprotokoll](PHASE-3C5-TESTS.md) · [Abnahme](PHASE-3C5-USER-GUIDE.md)
