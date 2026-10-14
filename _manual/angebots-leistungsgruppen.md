# Leistungsgruppen in Angeboten

Stand: 08.10.2026. Implementierung und isolierte Prüfungen abgeschlossen; im Projektordner für den Nutzerupload bereitgestellt. **Noch nicht hochgeladen, aktiviert oder produktiv abgenommen.**

## Nachtrag: Basis und Allgemein

Basis ist jetzt die eigene Sparte für Deckblatt, Einleitung und Kontakt. Allgemein bleibt leistungsbezogen und spartenübergreifend verwendbar. Das vollständige Paket enthält zusätzlich Migration 399; sie nach Migration 398 ausführen. Bei bereits installiertem Gruppenpaket genügt der abgegrenzte Basis-Nachtrag. Details, Dateien und Prüfgrenzen: [Basis-Sparte](angebots-basis.md).

## Bedienung

- Angebote können mehrere Gruppen derselben oder unterschiedlicher Leistungen enthalten: Stückgut, Lagerlogistik, Teilladung, Komplettladung, Teil- und Komplettladung, Tagespreis, Intermodal, Seefracht, Luftfracht und weitere Leistungen mit eigener Bezeichnung.
- Unter „Leistungsgruppe hinzufügen“ eine Leistung und optional einen eigenen Titel wählen. Bei Bestandsangeboten kann eine vorhandene Logistikgruppe ausdrücklich übernommen werden; ihre fest zugeordneten Kinder bleiben erhalten. Unpassende Kinder verhindern die Übernahme vollständig. Die Migration ordnet keine bestehenden Bausteine automatisch neu zu.
- Über den Ziehgriff Bausteine einer passenden Gruppe zuordnen und innerhalb der Gruppe reihen; Gruppen lassen sich ebenfalls reihen. Alternativ den Griff mit Enter/Leertaste oder die Zuordnungsaktion öffnen und Zielgruppe/Einfügeposition auswählen. Diese Formularalternative funktioniert auch mobil.
- In der Bausteinbibliothek „Leistungszuordnung und Bedingungen“ öffnen. Zulässige Leistungen werden für neue Einfügungen vorgegeben; LVS ist zunächst Lagerlogistik zugeordnet. Keine Auswahl bedeutet in allen Leistungsgruppen verwendbar. Bestehende Angebotskopien werden durch Katalogänderungen nicht neu klassifiziert.
- Einzelne Bausteine werden bei genau einer passenden Gruppe automatisch zugeordnet; bei mehreren passenden Gruppen ist die Zielgruppe auszuwählen.
- Vorlagen enthalten Leistungsgruppen, ihre Bausteine und die Reihenfolge je Gruppe. Ein Bibliotheksbaustein kann in mehreren Vorlagengruppen vorkommen. Jede Verwendung erzeugt eine eigene Angebotsinstanz.
- Vorlagen werden **zusätzlich** geladen. Bereits vorhandene Gruppen, Texte, Preise, Kontaktentscheidungen und Bausteininstanzen bleiben unverändert. Mehrfaches Laden erzeugt weitere unabhängige Gruppen.
- Eindeutig zuordenbare alte Vorlagen können beim Laden übernommen werden. Mehrdeutige Vorlagen zuerst in der Vorlagenverwaltung um Leistungsgruppen ergänzen. Basisbausteine werden aus dem Leistungsplan ausgeschlossen; die Sparte Allgemein bleibt für Leistungsbausteine verfügbar.
- Deckblatt, Einleitung und allgemeine Kontaktbausteine werden bei neuen Angeboten einmalig aus den vorhandenen aktiven Standardbausteinen bereitgestellt. Sie gehören nicht in Leistungsvorlagen. Ein bestehendes leeres Angebot erhält diese Standards bei seiner ersten Gruppen-/Ladeaktion; vorhandene Angebote werden nicht nachträglich aufgefüllt oder überschrieben.
- Ausdrücklich bestätigte Ausnahme seit 08.10.2026: **Verwaltung → Bausteine leeren** deaktiviert die bisherigen Instanzen und lädt Deckblatt, Einleitung und allgemeine Kontaktbausteine frisch. Das gilt auch für bereits leere Angebote und unabhängig vom Gruppen-Schalter. Keine nachträgliche automatische Änderung beim Öffnen oder Upload. Details und Abnahmestand: `angebotsbausteine-leeren-standard.md`.
- Offert- und Übernahmebedingungen gehören weiterhin ihrer Gruppe. Sie werden gesammelt am Angebotsende, jeweils mit Gruppenbezeichnung, ausgegeben. Bestehende Zahlungsbedingungen und deren PDF-Verhalten werden nicht durch eine neue Zusammenfassung ersetzt.
- „Gruppe löschen“ zeigt vorher die betroffenen Bausteine einschließlich der Bedingungen am Angebotsende. Nach Bestätigung werden nur diese aktiven Instanzen deaktiviert. In der Übersicht kann die Entfernung rückgängig gemacht werden. Individuelle Inhalte bleiben gespeichert; Bibliothek, Vorlagen, allgemeine Bausteine und andere Gruppen bleiben erhalten.
- Kopien/Versionen und die Übernahme einer Gruppe verwenden neue Instanzbezüge. Die Zuordnung verweist nicht auf die ursprünglichen Angebotsinstanzen.

## Technischer Umfang

Neue Controller und Services unter `app/`, deklarative Routen in `app/Http/routes.php`, abgegrenzte Views und vier lokale Assets. Keine neue Fachlogik im Frontcontroller oder Übergangs-Handler.

Die Funktion ist standardmäßig ausgeschaltet: `OFFER_SERVICE_GROUPS=0` bzw. fehlender Schlüssel. Aktivierung setzt `OFFER_SERVICE_GROUPS=1` **und** das vollständige Schema voraus. Dieses Paket erweitert den vorhandenen Wenzel-Angebotsweg; es aktiviert weder den Mandantenpilot noch neue Mandanten-Schreibpfade. Die neuen Angebotsaktionen beachten `LegacyOfferAccess`.

Vorhandene Zugriffs-/Bearbeitungssperren und CSRF bleiben bestehen. Neue Schreibaktionen prüfen Kontoaktivität, aktuelle Rollen und globale Sysadmin-Berechtigung innerhalb einer Transaktion. Angegebene Bausteine müssen zum Angebot gehören. Ein Versionsfingerabdruck schützt vor veralteten Gruppenformularen. Mutation und eigenes Gruppenereignis werden atomar gespeichert.

Vor der Aktivierung geöffnete alte Ladeformulare ersetzen keine Inhalte: Veraltete Ladeaktionen werden mit einem Neuladehinweis abgewiesen. Bereits eingegebene Inhalte in anderen offenen Formularen werden durch Deployment/Migration nicht geändert. Die neue Struktur wird beim weiteren Bearbeiten über die bestehenden Speicherwege erhalten.

## Upload und Aktivierung

Verbindliche Dateiliste einschließlich SHA-256: [angebots-leistungsgruppen-upload.json](angebots-leistungsgruppen-upload.json). Nur die dort aufgeführten Laufzeitdateien und Migration gehören zum Produktivupload. Tests, lokale Preview-Router und das lokale MariaDB-Werkzeug bleiben ausschließlich im Entwicklungsprojekt.

1. Vor dem Upload aktuelle Sicherung der betroffenen Dateien und Datenbank vorsehen. Den aktuellen Serverstand gegen die Paketbasis vergleichen; zwischenzeitliche fremde Änderungen erhalten. Die 19 geänderten Bestandsdateien wurden zum Abschluss der Vorbereitung erneut lesend mit dem Server verglichen und stimmten mit der aufgenommenen Basis überein.
2. `OFFER_SERVICE_GROUPS` zunächst ausgeschaltet lassen. Zuerst alle **neuen** PHP-Dateien und Assets aus Phase 1 bereitstellen, danach die **geänderten** Bestandsdateien aus Phase 2. Das Manifest enthält die konkreten Listen. Neue Klassen müssen vorhanden sein, bevor bestehende Dateien darauf zugreifen.
3. Insbesondere `app/Tenancy/TenantOfferContentSnapshot.php` und `OfferServiceGroupPolicy.php` **vor der Migration** bereitstellen. Die Kompatibilitätsaufbereitung entfernt unbenutzte neue Standardfelder aus alten Inhaltsfingerabdrücken, damit die additive Schemaänderung alte Freigabestände nicht verändert.
4. Zunächst ausschließlich `_database/migrations/398_offer_service_groups.sql` für das Gruppenschema auf der Zieldatenbank ausführen; keine pauschale Ausführung sonstiger offener Migrationen. Vorher die Serverunterstützung für `ADD COLUMN IF NOT EXISTS … ALGORITHM=INSTANT` prüfen. Lokal mit MariaDB 10.11 geprüft. Die Anweisung erzwingt INSTANT und bricht bei fehlender Unterstützung ab, statt unbemerkt große Tabellen zu kopieren. Für die Sitzung eine kurze Metadaten-Sperrwartezeit verwenden, z. B. `SET SESSION lock_wait_timeout=5;`; bei belegten Tabellen später wiederholen.
5. Migration ist wiederholbar und rein additiv: fünf Instanzfelder, zwei Katalogfelder, Vorlagen-JSON und Ereignistabelle. Keine Umgruppierung, Preisänderung oder Inhaltsmigration. Teilweise erfolgte DDL lässt sich durch erneutes Ausführen vervollständigen. Kein allgemeiner Schreibstopp und keine Zwangsabmeldung vorgesehen.
6. Anschließend Migration 399 für die Basis-Katalogzuordnung nach [Nachtragsanleitung](angebots-basis.md) ausführen. Erst bei vollständigem Paket und Schema `OFFER_SERVICE_GROUPS=1` setzen. Bestehende Mandanten-/Versand-/Betriebsflags nicht ändern.
7. Normal neu laden und die neuen CSS-/JS-URLs samt Inhalts-Hash sowie die initialisierten Bedienelemente prüfen. Ein manueller Hard-Reload ist kein vorgesehener Einführungsschritt.
8. Die unten aufgeführte Zielsystemabnahme durchführen. Operative Angebote, insbesondere #658, wurden für diese Umsetzung nicht als Schreibtests verwendet. Fachliche Schreibprüfungen nur mit ausdrücklich bestimmten Testangeboten und Empfängern; keine ungefragten Freigaben, Kundenlink- oder Versandaktionen.

## Rückweg und Datenhaltung

Vor dem ersten Einsatz lässt sich die neue Bedienung mit `OFFER_SERVICE_GROUPS=0` ausschalten. Nach dem ersten Speichern einer Leistungsgruppe müssen die kompatiblen Struktur-/Anzeige-/PDF-/Kopierdateien **weiter installiert bleiben**: Das Flag stoppt neue Gruppenaktionen, entfernt aber keine bereits gespeicherte Struktur.

Keine pauschale Rückkehr auf alte Laufzeitdateien, keine Löschung der neuen Spalten, keine Rücksicherung der gesamten Datenbank über zwischenzeitliche Änderungen. Gruppen können über die Produktfunktion mit Undo entfernt werden. Deaktivierte Instanzen werden nicht endgültig gelöscht. Bereits versendete/archivierte PDF-Dateien werden nicht neu erstellt oder überschrieben. Bei einem Fehler den Gruppenbetrieb deaktivieren und die konkrete Ursache mit einem vorwärtskompatiblen Paket beheben.

## Prüfprotokoll und Grenzen

Lokal, isoliert und ausschließlich mit synthetischen Daten geprüft:

- 26 passende PHP-Regressionen für Struktur, Nummerierung, Blockreihenfolge, Kontakte, Vorlagen, Einleitung, Anlegen, Kopieren, Logistik/PDF, Freigabecontroller und Mandanten-PDF-Struktur bestanden.
- Diese 26 Prüfungen nach Übernahme des inzwischen parallel geänderten Laufzeiten-/Matrixkontexts in die isolierte Arbeitskopie erneut bestanden. Die fremden Laufzeitdateien gehören nicht zum Gruppen-Uploadpaket und werden bei dessen Bereitstellung nicht überschrieben.
- Native MariaDB-Prüfung: zweimalige Migration, additive Vorlagen auch aus einem eindeutigen Altformat, Standardbausteine nur einmal, Zuordnung/Reihung, erlaubte/abgelehnte LVS-Zuordnung, ausdrückliche Altgruppenübernahme und atomare Ablehnung unpassender Kinder, Erhalt individueller Inhalte, Gruppenlöschung einschließlich Bedingungen und vollständiges Undo.
- Rechte ohne Einzelgrant für aktiven Sysadmin, normaler Bearbeiter, fehlendes Recht, gesperrter Sysadmin, Rollenentzug, fremdes Angebot, gesperrtes Angebot und veralteter Formularstand geprüft. Protokollfehler per Datenbanktrigger führt zum vollständigen Rollback. Kopienbezüge bleiben auf das Zielangebot begrenzt.
- Neues zweitseitiges synthetisches PDF gerendert und beide Seiten visuell geprüft: Leistungen/Zusätze jeweils einmal, Bedingungen am Ende mit Gruppentiteln. PDF-HTML eines ungegliederten Bestandsfalls vor/nach Änderung bytegleich.
- PHP-/JS-Syntax und Design-System-Audit, einschließlich strenger Prüfung der neuen Views/Styles, bestanden.
- Tatsächliche geänderte Ansichten mit lokalem HTTP-Testaufbau auf Desktop (1440 px) und Mobilbreite (390 px) geprüft: Angebotsbausteinbereich, Gruppenerstellung, Zuordnung, Löschvorschau/Undo, Bibliotheksvorgabe, Vorlagen mit mehreren Gruppen und langen Bezeichnungen sowie Gruppeneditor mit ausgeklappten Einstellungen.
- Ziehen eines LVS-Bausteins zwischen Lagergruppen, Speichern/Wiederladen, Tastaturöffnung der Zuordnung, Auswahlabhängigkeiten, mehrfach zugeordnete Vorlagenbausteine und separate Reihenfolge geprüft. Mobile Tabellen behalten ihre horizontale Scrollfläche.
- Gemeinsame Muster: bestehende Angebotsliste und UIkit-Formulare, `wc-section`, vorhandene Kopfkomponente mit `page_back_action()`, vorhandene Icon-/Speicherleiste; neue Felder am Desktop kompakt nebeneinander, mobil einspaltig. Neue Assets mit Inhalts-Hash.

Der lokale Testaufbau rendert die echten betroffenen Views/Controller mit synthetischer Datenbank und Authentifizierungsfixture. Der Angebotsbereich und gemeinsame Kopf wurden aus dem vorhandenen Layout eingebunden; die vollständige produktive Navigation und sämtliche fremden Module waren nicht Teil der lokalen Vorschau. Bestehende Texteditoren/Variablenauswahl wurden nicht umgebaut.

**Offene Arbeitsliste:**

| Punkt | Status | Abschlusskriterium |
|---|---|---|
| Nutzerupload | Offen | Alle Manifestdateien in korrekter Reihenfolge ausgeliefert, Hashabgleich erfolgreich |
| Produktive Migration/Aktivierung | Offen | Sicherung, Schema 398 und Basis-Zuordnung 399 vollständig, kontrollierte Aktivierung nach Paketprüfung |
| Ausgelieferte Oberfläche | Offen | Normales Neuladen lädt aktuelle Assets; vollständiger Desktop-/Mobilvergleich im Zielsystem |
| Fachliche Zielsystemabnahme | Offen | Anlage/Bearbeitung, Kalkulation, Kopie/Version, PDF, Freigabe, Versandbedingungen, Kundenlink und Archiv gegen aufgenommenen Bestand geprüft; echte Versand-/Statusaktionen nur mit autorisiertem Testfall |
| Reale Touchgeräte | Offen | Ziehen bzw. Zuordnungsalternative auf einem tatsächlichen Mobilgerät bestätigt |

Die offenen Zielsystemprüfungen verhindern eine Aussage „produktiv fertig“. Der Nutzer ist nicht die erste lokale Qualitätskontrolle; die oben dokumentierten isolierten Speicher-, Browser- und PDF-Prüfungen sind bereits durchgeführt.
