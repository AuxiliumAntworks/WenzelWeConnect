# Angebotsdetail: allgemeine Bausteinentfernung

Stand 13.10.2026. Lokal isoliert geprüft und im Projektordner zum Nutzerupload bereitgestellt. Kein Upload, keine Routenumschaltung, keine Aktivierung und keine produktive Abnahme.

## Umfang und Bestand

`TenantOfferBlockRemoval::remove()` bildet die drei bestehenden Zweige von `/system/offers/remove-block` intern ab:

- Einzelne Bausteine und alte Logistiküberschriften ohne explizit zugeordnete Kinder werden deaktiviert. Gespeicherte Inhalte, Preise, Gruppenzuordnungen einzelner Kinder und historische Daten bleiben erhalten. Bereits deaktivierte normale Bausteine behalten das bisherige Aktualisierungs-/Protokollverhalten.
- Alte Logistiküberschriften mit explizit zugeordneten Kindern gehen an den bereits geprüften Gruppendienst. Dieser löst die Kinder wie bisher und prüft die ursprüngliche Revision und Berechtigung in seiner eigenen Schreibtransaktion erneut.
- Verwaltete Leistungsgruppen liefern ausschließlich den Verweis auf den bestehenden Gruppen-Löschdialog; dieser Einstieg entfernt sie nicht unmittelbar.

Kontakt-Unterdrückungsmarker, automatische Gliederung und das bestehende Entfernungsereignis liegen für normale Bausteine in einer Transaktion. Der bereits geprüfte Altgruppenpfad verwendet dieselben Folgeschritte über `TenantOfferBlockRemovalEffects`; sein bestehender Ablauf einschließlich Gruppenereignis bleibt erhalten. Die Kontakt-/Struktur-/Audit-Implementierung wurde bis auf den qualifizierten Klassennamen unverändert ausgelagert, ergänzt um Transaktions- und Zugriffsprüfungen. Die echte `AuditedPDO`-Aktivitätsprotokollierung läuft auf derselben Verbindung und wird bei Fehlern ebenfalls zurückgerollt.

Der neue Dienst ist intern und verwendet die vorhandene technische Freigabe (`OfferReadMode`, derzeit ausschließlich lokaler Modus). Er prüft Mandant, Angebot, Instanz, aktuelle Bearbeitungsrechte, Konto-/Rollenstatus, bestehende Bearbeitungssperre und ursprüngliche Revision. Aktive globale Sysadmins benötigen keine zusätzliche Mitgliedschaft oder Einzelgrants. Fremde oder nicht vorhandene Instanz-IDs werden abgewiesen. Gruppenfreigabe und allgemeine Entfernung bleiben getrennt: Das Deaktivieren eines normalen Bausteins benötigt keine zusätzliche Leistungsgruppenfreigabe.

Keine Änderung an Oberfläche, PDF, Assets, bestehenden Links oder produktiver Route. Anmeldung/Geräteprüfung, Arbeitsmandant, CSRF beziehungsweise signierter Linkkontext gehören zum noch anzuschließenden HTTP-Aufrufer. Dieser Backenddienst autorisiert keine Umgehung dieser Prüfungen.

## Uploadumfang und Rückweg

Drei Laufzeitdateien in dieser Reihenfolge hochladen; Prüfsummen: `angebotsdetail-bausteine-entfernen-upload.json`:

1. `app/Tenancy/TenantOfferBlockRemovalEffects.php` – neue gemeinsame Folgeschritte, muss vor dem geänderten Gruppendienst vorhanden sein.
2. `app/Services/OfferServiceGroupService.php` – verwendet die gemeinsame Klasse für den bereits vorbereiteten Altgruppenpfad.
3. `app/Tenancy/TenantOfferBlockRemoval.php` – neuer interner Einstieg für alle drei Zweige.

Voraussetzung sind die bisherigen Pakete für Angebotsrechte, Leistungsgruppen-Schreibdienst und automatische Struktur einschließlich `applyInTransaction()`. Die beiden zuletzt bereitgestellten Altgruppendateien waren beim lesenden Serververgleich vorhanden. Insgesamt 14 Bestandsdateien/Abhängigkeiten vor Umsetzung und unmittelbar vor Bereitstellung erneut ausschließlich lesend abgeglichen: identisch zum Projekt-Ausgangsstand. Die parallel vorhandene Vorlagenlogik bleibt erhalten. Dies belegt Dateiverfügbarkeit, keine aktive Verwendung oder Produktivabnahme.

Keine neue Migration, Einstellung, externe Bibliothek oder Cronaufgabe. Bestehende Ereignis-/Audit-Tabellen bleiben Voraussetzung. Keine Änderung von `APP_ENV` oder Aktivierung der Angebotsmandanten durch dieses Paket. Das kumulierte Backendmanifest ist keine Freigabe für einen vollständigen Projektupload. Tests und Prüfnachweise sind Entwicklungsunterlagen.

Vor Upload den bisherigen Gruppendienst sichern und das vorherige Nichtvorhandensein der zwei neuen Klassen festhalten. Rückweg vor Anbindung/Aktivierung: zunächst den gesicherten Gruppendienst zurückspielen, danach die zwei neuen ungenutzten Klassen entfernen. Keine Datenbank zurückspielen. Nach späterer Aktivierung ist ein gemeinsamer Rückweg mit Aufrufern, offenen Seiten und zwischenzeitlichen Daten separat nachzuweisen.

## Prüfungen und Grenzen

15 vollständige native MariaDB-Vergleiche gegen den aktuell vom Server aufgenommenen Entfernen-Rumpf: normaler Baustein, leere/letzte alte Gruppe, alte Gruppe mit Kindern, verwaltete Gruppe, zugeordnetes Kind, Gruppenbedingungen, Personen-/Buchungs-/Firmenkontakt, ungültiges Kontaktgruppen-JSON, fehlende/mehrfache Kontaktgruppe, deaktivierter Baustein und ausgeschaltete Leistungsgruppenfreigabe. Sämtliche Instanzen einschließlich fremder Angebote, Ereignisse und Entfernungsprotokolle stimmen überein; globale Kataloge bleiben unverändert.

Rechte-/Mandanten-/Instanzgrenzen, globaler Sysadmin ohne Mitgliedschaft/Einzelgrant, gesperrtes Konto und Rollenentzug, Bearbeitungssperren, technische Freigabe, veraltete Revision und Wiederholung geprüft. Fünf Fehlerfälle (Deaktivierung, Kontaktmarker, Struktur, Audit, Rechteentzug) rollen vollständig zurück. Echte `AuditedPDO`-Protokollierung einschließlich gemeinsamem Rollback nachgewiesen. Drei zusätzliche Zweitverbindungsfälle speichern zwischen Zweigauswahl und Gruppentransaktion geänderte Inhalte, Rechte oder Kontostatus: Der Schreibversuch scheitert und die parallele Änderung bleibt erhalten.

Die bisherigen sieben Altgruppen-, 14 Gruppen-, sieben Einleitungs- und neun Strukturreferenzen sowie die Angebotsregressionskette bestehen im gemeinsamen Lauf. Acht lokale Desktop-/Mobil-Bildpaare bei 1440/390 px sind pixelgleich. Sie verwenden die tatsächlich gespeicherten Referenz-/Ergebnisdaten und die bestehende Bausteinsektion mit synthetischen Katalogbezeichnungen. Sichtbare Reihenfolge/Nummern, horizontal erreichbare mobile Aktionen und genau ein Rücksprung über das bestehende `page_back_action()`-/Header-Muster geprüft. Zwei repräsentative ganze Flächen zusätzlich visuell gelesen. Keine neue Oberflächengestaltung; bestehende Tabellen-/Gruppenmuster bleiben erhalten.

Die Bilder sind keine vollständige produktive Angebotsseite. PDFs wurden in diesem Paket nicht neu gerendert; gespeicherte Instanzen/Inhalte/Reihenfolge nativ verglichen. Syntaxprüfung für acht PHP-Dateien und den Browsertest bestanden. Nachweise: `../_docs/pruefnachweise/angebots-bausteine-entfernen/`; Auswertung: `../_docs/mandantenfaehigkeit/angebotsdetail-bausteine-entfernen-2026-10-13.json`.

## Sicherheit und Betrieb

Technischer NIS2-Beitrag im abgegrenzten Umfang: aktuelle Zugriffskontrolle/Mandantentrennung, atomare Änderung und Akteursprotokollierung, Schutz vor veralteten Schreibversuchen und parallelem Rechteentzug, isolierte Fehlerprüfung und dateibezogener Rückweg. Keine neuen Secrets oder Lieferkettenabhängigkeiten. Bestehende MFA-/Geräte- und Sitzungsprüfungen bleiben beim HTTP-Anschluss verbindlich. Betriebsverantwortliche sichern Dateien, beobachten Fehler-/Zugriffsprotokolle und behandeln Vorfälle nach `07-sicherheit-und-notfall.md`.

Die bereits für das fortlaufende Paket am selben Tag geprüfte rechtliche Grundlage und Abrufgrenzen sind in `angebotsdetail-leistungsgruppen-uebergang.md` dokumentiert: NIS2 Artikel 20/21/23; NISG 2026, §§ 24–28 und § 51. Dieses Paket trifft keine neue rechtliche Betroffenheitsentscheidung und bestätigt keine NIS2-Konformität. Organisatorische Zuständigkeiten und Meldepflichten bleiben Betreiberaufgaben.

## Nächster Abschluss in OP-008

Die drei fachlichen Entfernen-Zweige sind auf Backendebene lokal nachgewiesen. Offen bleiben der autorisierte HTTP-/Linkaufrufer, der Übergang bereits geöffneter Seiten, die vollständige Angebotsansicht, die gemeinsame deklarative Routenumschaltung und Zielsystem-/Fachabnahme.

Konkret enthalten die bestehenden Entfernen-Links in `app/Views/offers/show.php` nur Angebots-/Instanz-ID und gegebenenfalls den bisherigen Bearbeitungszusatz, keine eingereichte Revision oder Signatur. Die vorhandene Freigabe für alte Gruppenformulare mit eingereichter Revision belegt daher noch keinen Übergang dieser Links. Vor Anschluss den Übergang ohne stillschweigende Änderung des Bestandsablaufs nachweisen beziehungsweise eine erforderliche Abweichung gezielt abstimmen. Keine aktuelle Revision als Ersatz für eine tatsächlich eingereichte veraltete Revision verwenden. Neue Routen bleiben bis zum vollständigen Nachweis ausgeschaltet.
