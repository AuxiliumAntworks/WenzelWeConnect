# Offizielle Angebotsnummer in der Benutzeranzeige – 08.10.2026

Der Bausteinkopf zeigte bisher die technische ID, z. B. „Angebot #658“, obwohl das Angebot die Nummer WEL26-00642 trägt. Der Kopf verwendet jetzt die gespeicherte offizielle Nummer. Die bestehende Kundenzuordnung und Nummer werden gemeinsam über `OfferBlockContextService` geladen, nach den bestehenden Zugriffs- und Bearbeitungsprüfungen. Keine neue Route oder neue Berechtigung.

Gefundene ID-Ersatzanzeigen in Leistungsgruppen, Kunden-/Lead-Verweisen, Auswertung/Excel, Dokument-Livesuche, Logistikübernahme, Reminder-Tabelle und neu erzeugten Kommentar-/Versandbetreffs sind durch „Angebot ohne Angebotsnummer“ ersetzt. Mail-Preisvorbelegung und automatisch benannte neue Matrizen verwenden die offizielle Nummer. Der Lead-Angebotsfilter verwendet die Nummer aus den bereits berechtigt geladenen Zeilen; ohne Treffer bezeichnet er das ausgewählte Angebot ohne ID. Die PDF-Diagnose benennt das ausgewählte Angebot ohne technische Nummer im Kopf.

Technische Verknüpfungen, URL-Parameter, Formulardaten, Auditdaten und interne Archivdateinamen bleiben unverändert. Keine Nummernvergabe, Bestandsmigration oder Änderung gespeicherter Angebotswerte, alter Notizen, historischer Versandtexte oder PDFs. Technische Reparatur-/Wiederherstellungsanzeigen unter den Systemeinstellungen behalten ihre Diagnose-IDs; dies ist keine Änderung ihrer Zugriffsrechte.

## Gestaltung und Prüfungen

Bestehender gemeinsamer Seitenkopf und `page_back_action()` im Baustein erhalten. In „Angebote zur Kennzahl“ ist der bestehende Rücksprung mit denselben Filtern gemäß globalem Rücksprungauftrag vom 07.10.2026 in den gemeinsamen Kopf verlegt; Excel bleibt in der Aktionsleiste. Grundlage: `_docs/grafik-und-designregeln.md`, „Layout / Seitenstruktur“. Sonst keine Struktur- oder CSS-Änderungen. Dokument-Livesuche bekommt eine Inhalts-Hash-Version; Lead-Formular nutzt bereits eine solche Version.

- Produktionsausgang des Bausteins lesend im Browser auf Desktop und Mobil aufgenommen; keine operativen Teständerungen.
- Isolierte SQLite-/Renderprüfungen: offizielle/fehlende Nummer, führende Nullen, Sonderzeichen, lange Nummer, unveränderte technische Formulardaten, fünf Bausteinvarianten und Kopf-Rücksprung.
- Regressionen bestanden: Angebotsverweis in Mail, Besitzerbindung der Mailvorbelegung, Kommentar-Speicherung, Auswertung und Excel, Dokumentstruktur/-Sendeaktion, Lead-Filter/-Struktur und Fracht-Speicherleiste einschließlich Live-Rechten, Sperren und Rollback.
- Bausteinkopf und Auswertungsrücksprung in isolierter Vorschau mit aktuellen gemeinsamen Assets bei 1440 px und 390 px visuell geprüft. Fehlende und lange Nummern geprüft; keine Überlagerung der bearbeiteten Kopfbereiche. Die weiteren reinen Textersetzungen wurden über Quellvergleich/Regressionen geprüft, nicht jede vollständige Kunden-, Lead-, Dokument- oder Diagnoseansicht visuell abgenommen.
- `graphics-guidelines-check.php`: 468 bestehende Hinweise; vor/nach dem Hauptpaket identische Ausgabe. Keine neuen Styles.
- Vorbestehende Testgrenzen, jeweils auch im unveränderten Projekt reproduziert: `monolith_growth_guard_test.php` erwartet einen inzwischen anders eingebundenen Kommentarbereich; `customer_document_tool_test.php` erwartet einen statischen Dokument-Untermenüeintrag. Kommentarfixture protokolliert fehlende synthetische Kundenspalte für Benachrichtigungen; Speicherassertionen bestehen. Diese unbeteiligten Prüfungen wurden nicht umgeschrieben.

## Upload und Rückweg

23 Laufzeitdateien im normalen Projektordner, genaue Reihenfolge und SHA-256 in `offizielle-angebotsnummer-anzeige-upload.json`. Zuerst den neuen Service hochladen, dann die übrigen Dateien zusammengehörig übernehmen. Keine Migration, keine Aktivierungsoption, kein Job nötig. Assetversionen ändern sich automatisch mit dem Inhalt. Tests und Handbuch gehören zur lokalen Übergabe, nicht zum Laufzeitupload.

Unmittelbar vor Bereitstellung wurden alle 22 bestehenden Laufzeitdateien erneut per SFTP ausschließlich lesend mit dem Server verglichen; sie entsprachen dem Ausgangsstand. Lokale/parallele Änderungen werden beim Übernehmen nochmals gegen die abgegrenzte Ausgangskopie geprüft. Die Sicherung liegt in `/private/tmp/weconnect-offer-visible-number-20261008/baseline`; sie ersetzt keine dauerhafte Serversicherung vor dem Nutzerupload. Rückweg: nur diese Quelldateien aus der passenden Sicherung zurücknehmen, keine Datenbank zurückspielen. Neu angelegten Service zunächst liegen lassen, bis alte Aufrufer wiederhergestellt sind.

Status: lokal geprüft und im Projektordner bereitgestellt. Upload durch Nutzer und Zielsystemabnahme offen. Nach Upload liest der Agent Angebot 658 und Baustein 9023 neu, kontrolliert „Angebot WEL26-00642“, Kopf-Rücksprung, Desktop/Mobil und neue Asset-URLs ohne Hard-Reload. Keine produktiven Speicher-, Versand- oder Statuswechseltests ohne konkreten Testfall.
