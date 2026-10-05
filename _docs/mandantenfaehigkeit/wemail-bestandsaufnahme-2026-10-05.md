# WeMail: Mandantendesign – 05.10.2026

## Geklärter Auftrag

Der Nutzer hat „WeMail mandantenfähig machen“ konkretisiert: Ist der Benutzer im Arbeitsmandanten Global Mind, soll auch WeMail im Design von Global Mind öffnen. Eine Postfach- oder Nachrichtendatenmigration ist damit nicht beauftragt. Die zunächst gestellte Frage zur mandantenübergreifenden Postfachmehrfachnutzung ist für dieses Arbeitspaket gegenstandslos.

## Umsetzung und Bestand

Die WeMail-Eingangsseite verwendet den vorhandenen Designkontext des aktiven, aktuell berechtigten Arbeitsmandanten. Gemeinsame Grundwerte und eigene Mandantenwerte bleiben maßgeblich. Vorhandene gemeinsame Buttonstile und Design-Tokens werden verwendet; Markengrafiken können nur aus dem aktuell zulässigen Designkontext geladen werden. Die Stylesheet-URLs erhalten Inhalts-Hashes.

Designverwaltung und WeMail-Oberfläche wurden produktiv ausschließlich lesend aufgenommen. Bestehende Aufteilung, Navigation, Filter, Aktionen und Mailabläufe bleiben erhalten. Keine Microsoft-Verbindung, Postfachfreigabe, Signatur, Betriebsfreigabe oder Nachricht wurde verändert. Die separate Sysadmin-Dashboard-Designvorschau wechselt den Arbeitsmandanten nicht; ihre Weitergabe an WeMail ist kein Bestandteil dieses Pakets.

## Nachweis und Übergabe

Isolierte Entwicklung und synthetische Integrationstests abgeschlossen; Desktop/Mobil einschließlich langer Inhalte, leerem Zustand und Fehlerzustand lokal verglichen. Bestandsgeometrie identisch. Die bereits vorhandene mobile Kopfüberlappung und überbreite Desktop-Aktionsleiste sind unverändert. Keine ungeprüfte globale Layoutkonformität behauptet.

Sechs bestehende Zieldateien lesend vom Server verglichen. Fünf entsprechen der Arbeitsbasis; der bereits lokal vorhandene zusätzliche Stil `.wemail-flash__action` bleibt erhalten. Vor Übernahme alle betroffenen Projektdateien erneut gegen ihre Ausgangshashes geprüft; parallele Änderungen erhalten.

Acht Laufzeitdateien, ein Integrationstest und Übergabedokumentation liegen im normalen Projektordner. Keine neue Migration erforderlich. Umfang, Uploadreihenfolge, Voraussetzungen, Testergebnisse, bekannte Alt-Testfehler und Rückweg stehen in `_manual/wemail-mandantendesign.md` und `_manual/wemail-mandantendesign-upload.json`.

## Offene Arbeitsliste

- **Bereitgestellt, noch nicht hochgeladen:** Der Nutzer führt den Upload der acht Manifestdateien aus.
- **Produktive Abnahme offen:** Nach Upload im tatsächlich aktiven Arbeitsmandanten bei normalem Neuladen die Farben, Buttonzustände, vorhandenen Logos und geladenen CSS-Versionen auf Desktop/Mobil prüfen. Keine operativen Mailaktionen als Test auslösen.
- **Nicht beauftragt:** Korrektur der vorbestehenden mobilen Kopfüberlappung und Desktop-Aktionsleistenbreite. Keine eigenmächtige Layoutänderung.
