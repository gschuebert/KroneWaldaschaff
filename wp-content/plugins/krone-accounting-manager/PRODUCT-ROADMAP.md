# Produktperspektive für VikBooking in Deutschland

Stand 13.12.2026 · Optionen nach stabilem Krone-Betrieb · keine Entwicklungsfreigabe

## C · Betriebserfahrung vor Generalisierung

1. Zwei abgeschlossene Monatsabgleiche als vorgeschlagenen Beobachtungszeitraum nutzen. Manuelle Nacharbeiten, ungeklärte Refunds, fehlende Leistungsdaten und Herstelleränderungen auswerten. Nur anonymisierte Fallmuster verwenden.
2. Booking.com erst nach Kontoübernahme anhand der [Checkliste](PHASE-3C1-SPEC.md) bewerten. Vollständigkeit von Abrechnungen, Sammelzahlungen und Korrekturen belegen. Bestehende Channel-Manager-Funktionen bevorzugen.
3. Vorhandene Teilzahlungs-, Anzahlungs- und Schlusslogik erhalten. Erst bei Bedarf je Modul Rechte, Übergänge, Altketten und Regressionen freigeben. Teil- und Differenzkorrekturen bleiben ein eigener Fachentscheid.

## D · Gemeinsame Erweiterung oder Herstellerkooperation

**Produktgrenze.** VikBooking bleibt das PMS. Reservierung, Optionen, Zahlungsannahme, Refund-Ausführung und Kanalverwaltung verbleiben dort. Die Erweiterung konzentriert sich auf Leistungsaufteilung, geprüfte Belege, Abgleich und Übergabe an die Buchhaltung. Eine Codebasis, keine kundenspezifischen Abzweigungen.

| Reihenfolge | Möglichkeit | Voraussetzung für den nächsten Schritt |
|---|---|---|
| D1 Herstellerabstimmung | Stabile Zugriffe auf historische Extras, Zahlungsobjekte, Refund-IDs, Stornoereignisse und Cron-Schnittstellen klären. Eigenständige Erweiterung und Kooperation nach Wartung, Support und Schnittstellenstabilität vergleichen. | Dokumentierte Zuständigkeiten und Kompatibilitätstests für unterstützte Versionen. Keine Core-Patches. |
| D2 Allgemeine Hotelkonfiguration | Firmen- und Steueridentität, Kontakt, Logo, Sprachen, Währung, Zeitzone, Rechnungskreise, Rollen, Pfade, Transport und Module pro Installation. Frühstück inklusive, optional oder ohne Aufteilung. Native VBO-Stammdaten als Vorgabe. | Zwei unterschiedliche Hotelprofile auf unverändertem Code. Keine Krone-Vorgaben im fremden Profil. Profilwechsel verändert keine historischen Dokumente. |
| D3 DATEV | Mit Pilotkanzlei Übergabeformat, Buchungsschlüssel, Konten, Kostenstellen, Leistungsdatum, Belegverweise, Zahlung, Storno und Ersatz festlegen. Export aus eingefrorenen Daten, versionierte Zuordnung, wiederholbare Stapel. | Testimport bei Kanzlei, Summen je Steuergruppe und Periode abgestimmt, erneuter Export eindeutig identifizierbar. |
| D4 ZUGFeRD | Freigegebenes Profil und Version wählen. Sichtbeleg und eingebettete strukturierte Rechnung aus derselben Quelle, PDF-Eignung der Bibliothek prüfen. | Dateivalidierung und Gleichheit von Positionen, Steuer, Rundung, Zahlbetrag und Korrekturreferenz. |
| D5 XRechnung | Unterstützte Syntax und Version, Empfängerkennung, Bestellbezug, Pflichtfelder und Übertragungsweg mit Pilotkunden klären. | Positive und negative Validierungsfälle sowie Empfängerabnahme für Rechnung und Korrektur. Keine Vermischung von Formatprüfung und Zustellnachweis. |
| D6 Vertrieb | Erst nach Produktentscheidung Installationsassistent, Aktualisierungen, Lizenzverwaltung, White-Label, Preis- und Supportmodell untersuchen. | Pilotinstallation, Upgrade und Rückfall auf separater Umgebung reproduzierbar. Rechte und Support geklärt. |

Die Reihenfolge ist ein Vorschlag. Ob einzelne Rechnungsformate bereits für konkrete Krone-Kunden erforderlich sind, muss vor deren Abrechnung fachlich geklärt werden. Diese Planung trifft keine Aussage über gesetzliche Fristen oder Konformität.

## Rechte und Lieferumfang vor einer Weitergabe

Der [lokale Bestandsbefund](PHASE-3C1-SPEC.md) erfasst Plugin-Header und Bibliothekshinweise. Er ist keine Vertriebsfreigabe.

- Eigenen und übernommenen Code einschließlich Vorlagen, Breakfast Manager und Cron-Beispielen nach Herkunft, Änderungen und Nutzungsrechten inventarisieren. Eigene Lizenzentscheidung dokumentieren.
- Für VBO, Vik Stripe, VikChannelManager, WordPress, PHPMailer, TCPDF, Schriften und ggf. SDK je Version unterscheiden, was nur beim Kunden installiert ist und was tatsächlich ausgeliefert wird. Lizenztexte und mögliche Pflichten zu Hinweisen, Quelltext und Änderungen je Lieferform prüfen lassen.
- Herstellerabos, API-Zugang, Marken- und Logorechte, Updatevertrieb und Support getrennt klären. Keine Kundendaten, Geheimnisse, Hotelbilder oder lokalen Testartefakte im Paket.
- Erst nach Rechteprüfung und erfolgreichem Pilotbetrieb über Vertrieb oder Kooperation entscheiden.
