# Changelog – Krone Accounting Manager

## 0.3.3 – Phase 3b.1 Rechnungsdesign (lokale Testversion)

- Native Krone-Rechnungsgestaltung mit Logo, Firmenkopf, Empfängerblock, Aufenthaltsdaten, Positions-/Steuerspalten, Steuerzusammenfassung und Firmenfooter übernommen.
- Centbeträge werden ausschließlich aus dem zentralen Accounting-Draft gerendert; interne Regel- und Diagnoseangaben entfallen.
- Designversion, Vorlagen-/Logohash, Renderingparameter und Zimmer-/Aufenthaltsdaten werden im unveränderlichen Beleg-Snapshot gesichert.
- Mehrseitige PDFs mit TCPDF erzeugt und mit synthetischen Testbuchungen geprüft.
- Keine Versand-, Cron-, Korrektur- oder DATEV-Funktion aktiviert.

## 0.3.2 – Admin-PDF-Download

- PDF-Download auf den frühen `admin-post.php`-Handler verlegt.
- Dadurch werden PDF-Header vor jedem WordPress-Admin-HTML ausgegeben.
- Download behält nonce, `manage_options`, Integritäts- und Statusprüfung bei.
- Ausgabe-Puffer werden vor der PDF-Ausgabe geleert.

## 0.3.1 – Bootstrap-Korrektur

- `Krone_Invoice_Admin` lädt `Krone_Invoice_Integrity` und `Krone_Invoice_Issuer` ausdrücklich vor der Instanziierung.
- Behebt einen Admin-Fatalfehler durch fehlende Klassen-Initialisierung.

## 0.3.0 – Phase 3a

- Eigene lokale PDF-Rechnungsausgabe aus dem centgenauen Accounting-Draft.
- Datenbanktabellen für Belegdokumente, Positionen, Steuersätze, Nummerncounter, Integritätsereignisse und Audit.
- Lokale Testnummern mit Prefix `TST-2026` und atomarer Datenbankreservierung.
- Schutz vor wiederholter und paralleler Ausstellung derselben Buchung.
- Private PDF-Ablage, SHA-256-, Größen- und PDF-Strukturprüfung.
- Administrationsansicht für Belegliste, Integritätsprüfung, Wiederanlauf und sicheren Download.
- Keine Integration in VikBooking-Rechnungsgenerator, Channel Manager, Payment oder Versandpfad.
- Nicht bestätigte Steuerfälle werden vor der Festschreibung blockiert.
- Vorbereitung von Korrekturbelegen bleibt als Datenmodell erhalten, ohne aktive DATEV- oder Versandfunktionen.
