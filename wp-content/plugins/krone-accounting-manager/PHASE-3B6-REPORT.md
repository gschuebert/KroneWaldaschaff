# Phase 3b.6 – Lokale Stornorechnungen

## Sicherung und Ausgangsstand

Basis ist Accounting Manager 0.3.7, VikBooking 1.8.23 und Commit 7846886a. Plugin und lokale MariaDB wurden vor Änderungen unter **%TEMP%/krone-phase3b6-20261212-102031** gesichert.

| Datei | Bytes | SHA-256 |
| --- | ---: | --- |
| plugin-0.3.7.zip | 280.527 | 4fc683e9f7e1a7446f797b6e63b250056cc0d485412436bf2268126a9c00c540 |
| local.sql | 74.297.349 | 938d0d6d2ec3c9cd76fd1de57cd72e04b657f66890fb3afab5fad0a945657bf3 |

## VikBooking und Accounting Manager

| Prozess | Beobachtetes Verhalten im installierten Quellcode | Auswirkung auf Belege |
| --- | --- | --- |
| Vollständige Buchungsstornierung | Admin- und Gastpfade können den Buchungsstatus auf cancelled setzen. Der Gastpfad enthält bedingte Zahlungsgateway-Aufrufe. | Die Statusänderung allein bestimmt keinen Rechnungs- oder Zahlungsstatus. |
| Teilstornierung, Aufenthalt und Personenzahl | Der Adminpfad für Buchungsänderungen verarbeitet entfernte und hinzugefügte Zimmer, Check-in und Checkout sowie Belegungsdaten. Der Buchungsentwurf liest Zimmer, Erwachsene und Kinder aus den Buchungspositionen. | Die Folge für Preise, Leistungszeiträume und historisch eingefrorene Positionen braucht eine freigegebene Zuordnung. |
| Preise, Rabatte und Zusatzleistungen | Die Quellfelder umfassen total, room_cost, cust_cost, coupon, optionals und extracosts. Der bestehende Entwurf blockiert unaufgelöste Zusatzleistungen und steuerlich ungeklärte Anpassungen. | Es gibt keine automatische Ableitung von Korrekturpositionen aus Live-Preisen oder einem Gutscheinwert. |
| Rückerstattung | VikBooking besitzt einen Gateway-Pfad refundtn und eine separate manuelle Buchungsänderung für erfasste Rückerstattungsbeträge. Der Entwurf liest totpaid und refund. | Erfasste Beträge sind Zahlungsinformationen. Eine Korrektur benötigt einen eigenen Belegprozess. |
| Kundendaten | Buchungsänderungen können custdata setzen. Es gibt außerdem die eigenständige Kundenaktion updatecustomer. Der Issuer friert Empfängerdaten bei der Ausstellung ein. | Eine formelle Korrektur braucht eine freigegebene Feldliste und darf die eingefrorenen Daten des Originals nicht aktualisieren. |

Quellen im lokalen Pluginbestand sind VikBooking admin/controller.php, site/controller.php und der Accounting-Manager-Buchungsentwurf class-booking-draft.php. Bei der Analyse wurden keine VikBooking-Aktionen ausgelöst.

## Freigegebener lokaler Ablauf

Freigegeben ist die Regel **local-unpaid-full-reversal-v1**. Sie erlaubt ausschließlich ein vollständiges Storno unbezahlter synthetischer Testrechnungen ohne Anzahlungen, Rückerstattungen oder Folgebelege. Der Originalbeleg benötigt den finalen Krone-Snapshot. Die Anwendung verlangt auch im aktuellen lokalen VikBooking-Datensatz den synthetischen Kanal und je null für Zahlung und Rückerstattung. Unvollständige Quellen und eingefrorene Anpassungen werden abgewiesen.

Die Vorschau kehrt gespeicherte Netto-, Steuer- und Bruttocents je Position und Steuergruppe exakt um. Sie bewahrt historische Leistungsdaten, Sätze, Regelversion und Rundungsverteilung. Die Gegenbuchung erhält das aktuelle lokale Ausstellungsdatum und eine separate TST-STORNO-Nummer. Der Pflichtgrund, die ursprüngliche Nummer und das ursprüngliche Datum erscheinen im Krone-PDF.

Der zentrale Issuer verwendet denselben Buchungslock wie die reguläre Ausstellung. Die Stornonummer, das neue Dokument, Positionen, Steuergruppen und die gerichtete Referenz werden gemeinsam transaktional gespeichert. Ein erneuter identischer Antrag erreicht denselben Beleg. Eine andere Anforderung scheitert bei vorhandenen Folgebelegen. Nach einem Renderfehler verwendet der Wiederanlauf die reservierte Nummer und den eingefrorenen Stornosnapshot. Das Original bleibt ausgestellt.

Das Archiv speichert und summiert Beträge mit Vorzeichen. In der Belegkette zeigt es den Saldo der ausgestellten Belege. Einzel- und ZIP-Download verwenden die bestehende Integritätsprüfung. Ein Administrator kann über die vorhandene lokale Versandoberfläche ausdrücklich einen Einzelversand an example.test anfordern. Die Ausstellung selbst legt keinen Versandauftrag an und löst keine Zahlung aus.

## Fachliche Blocker für weitere Fälle

- **Weiterer Vollstorno** setzt eine Festlegung für bereits bezahlte Rechnungen, Anzahlungen, Erstattungen, Gebühren, Folgebelege oder fehlende historische Zahlungsdaten voraus.

- **Teil- und Betragskorrekturen** brauchen eine Festlegung zu erlaubten Minderungen und Erhöhungen, Darstellung als Delta oder Ersatzposition, Rundung und Restcentverteilung, Rabattzuordnung und Verhalten nach früheren Korrekturen.
- **Formelle Korrektur** braucht eine Feldliste, die zulässige Datenquelle für Korrekturwerte und eine Festlegung zur Darstellung unveränderter Beträge.
- **Storno und Neuausstellung** brauchen Voraussetzungen für die Freigabe und eine verbindliche Auswahl von Buchungsrevision, Leistungsdaten, Regelversion und Nummernkreis.
- **Zuständigkeiten** für Antrag, fachliche Freigabe und Ausstellung sind im vorhandenen Administratormodell festzulegen. Für den lokalen Versand bleibt die vorhandene Empfängerbestätigung mit example.test maßgeblich.

Version 0.3.8 enthält den freigegebenen lokalen Vollstorno. Die manuelle Abnahme steht aus. Phase 3b.7, 3b.8 sowie Phase 4 und 5 bleiben gesperrt.
