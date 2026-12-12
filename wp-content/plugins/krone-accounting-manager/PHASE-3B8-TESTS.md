# Phase 3b.8 · Testprotokoll

Die Tests liefen in LocalWP mit VikBooking 1.8.23, MariaDB 10.4 und PHP 8.4.28. WP-Cron war deaktiviert. Der bekannte PHP-Startwarnhinweis zur fehlenden Imagick-DLL beeinträchtigte die Tests nicht.

| Prüfung | Ergebnis |
| --- | --- |
| Zehn Sprach- und Belegkombinationen | Bestanden. Rechnung, Storno, Ersatz, Anzahlung und Schlussrechnung auf Deutsch und Englisch. Sprachautomatik aus dem eingefrorenen Kundensnapshot. |
| Anrede, Firma und Sonderzeichen | Bestanden. Persönliche Anrede Herr Müller, Firmenname mit Ampersand, Umlaute und HTML-Escaping. Fehlende erforderliche Kundendaten blockieren mit Platzhalterbezug. |
| Vorlagen und Schutz | Bestanden. Gespeicherte Version erneut geladen. Unbekannte Tokens, Attributtokens und Script-Inhalte blockiert. Ereignisattribute und externe Bildquellen entfernt. |
| Zahlungsformulierungen | Bestanden. Direkte Zahlungsaufforderung bei Storno und Nullsaldo blockiert. Standardtext meldet Überzahlung zur manuellen Klärung. |
| Einreihung, Retry und Neuversand | Bestanden. Nach Vorlagenänderung blieben gerenderte Vorschau und Snapshot identisch. Retry akzeptierte den eingefrorenen Inhalt. Bewusster Neuversand verwendete die neue Version. |
| Mailpit und Dispatcher | Bestanden. Deutscher Einzelversand und englischer Versand durch den gezielt dispatchten, unveröffentlichten VikBooking-Testjob. MIME-PNG per CID und PDF-Anhang geprüft. Der PDF-SHA-256 stimmt mit der Archivquelle überein. |
| Capability und Nonce | Bestanden. Authentifizierter Menüaufruf und Vorschau HTTP 200, ungültiger Nonce HTTP 403, Gast zum Login weitergeleitet. |
| Editor | Der authentifizierte HTTP-Test lieferte beide WordPress-Tabs für Visuell und HTML-Text und eine im Sandbox-Frame gerenderte Vorschau. Die interaktive Umschaltung im Browser bleibt Teil der manuellen Abnahme. |
| Regressionen | Bestanden. Admin, Draft, native HTML-Vorschau, Design-, Recovery- und Versandsuiten ab Phase 3a bis 3b.7. Die Phase-3b.2-Suite deckt weiterhin acht parallele Versandanforderungen ab. PHP-Syntax zusätzlich unter 8.2 und 8.4 geprüft. |

## Visuelle Prüfung der Mailpit-Nachrichten

Die tatsächlich empfangenen MIME-Nachrichten wurden aus dem lokalen Mailpit gelesen. Für die Sichtprüfung wurde ausschließlich die empfangene CID-Grafik lokal aufgelöst. Die darauf basierenden HTML-Renderings zeigen Logo, Titel, Trennlinie, deutschen bzw. englischen Gruß und Kontaktfooter. Die Mailpit-IDs des dokumentierten Laufs sind UNGjptWKh2UcYZyy8C4tGF für Deutsch und 7qbbj8sxdAT4gVtvESYwB7 für Englisch. Der Anhang hatte in beiden Nachrichten den archivierten SHA-256 b2a7ef9fe1a5146fcc6b484692ff6b79b77635b05a8e33940f9daeb7c8ff7129.

Die visuelle Prüfung erfolgte als lokales Rendering der empfangenen Nachrichten. Die interaktive Browserabnahme sowie Darstellungsprüfungen in Outlook, Gmail und mobilen Clients stehen aus. Logs und Renderings liegen neben der Sicherung.

Ausführung der Integration aus dem Webroot mit **wp eval 'require "wp-content/plugins/krone-accounting-manager/tests/phase3b8.php";'**. Die Suite räumt den eigenen unveröffentlichten Testjob und temporäre Datenbank-Fixtures auf. Bereits empfangene Mailpit-Nachrichten und Originaldateien bleiben erhalten.
