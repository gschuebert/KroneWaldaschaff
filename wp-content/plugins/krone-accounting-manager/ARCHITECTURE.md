# Architecture – Krone Accounting Manager

## Ausgabepfad

`Krone_Accounting_Draft` bleibt die einzige fachliche Centberechnung. Der Draft liefert Positionen, Steuergruppen und Blockerstatus. Der `Krone_Invoice_Issuer` akzeptiert nur einen status `calculated`-Draft.

Der Ausstellungspfad ist:

1. Draft validieren.
2. bestehendes issued-Dokument prüfen.
3. benannten MySQL-Lock für die Buchungs-ID holen.
4. Nummer im Prefix-Counter transaktional reservieren.
5. Dokument, Positionen und Steuergruppen speichern.
6. PDF ausschließlich aus dem gespeicherten Snapshot rendern.
7. temporäre PDF final archivieren.
8. SHA-256 und Größe speichern.
9. Integrität prüfen und status `issued` setzen.

## VikBooking-Grenze

Der Pfad liest VikBooking-Buchungsdaten nur über die bestehenden Draft-Klassen. Er verwendet keine Methoden `generateBookingInvoice()` oder `generateCustomInvoice()` für die eigene Ausgabe. Er ruft keine E-Rechnungstreiber, Channel Manager oder Zahlungsservices auf.

TCPDF wird ausschließlich als lokale Rendering-Bibliothek aus dem VikBooking-Paket geladen. Der Core wird nicht verändert.

## Datenmodell

Neue Tabellen:

- `krone_invoice_documents`
- `krone_invoice_positions`
- `krone_invoice_tax_groups`
- `krone_invoice_integrity_events`
- `krone_invoice_number_counter`
- `krone_invoice_audit`

Ausgestellte Dokumente enthalten einen unveränderlichen JSON-Snapshot. Nachträgliche Buchungsänderungen erzeugen eine neue Revision oder einen späteren Korrekturbeleg. Das Original-PDF wird nie überschrieben.

## Sicherheit

Ausstellung und Download benötigen `manage_options` und WordPress-Nonces. Der PDF-Pfad liegt unter `WP_CONTENT_DIR/krone-private-invoices` mit Webschutzdateien. Downloads werden erst nach erneutem SHA-256-, Größen- und PDF-Headercheck ausgeliefert.

Phase 3a ist durch `WP_ENVIRONMENT_TYPE=local`, `KRONE_ACCOUNTING_ISOLATED_TEST=true`, einen festen Testprefix und deaktivierte externe Plugins begrenzt. Produktexport ist gesperrt.
