# Angebotsdetail: alte Leistungsgruppen entfernen

Stand 13.10.2026. Lokal isoliert geprüft und im normalen Projektordner zum Nutzerupload bereitgestellt. Kein Upload, keine Routenumschaltung, keine Aktivierung und keine produktive Abnahme.

## Abgegrenzter Umfang

Der neue interne Einstieg `OfferServiceGroupService::removeLegacyForTenant()` bildet den bestehenden Zweig von `/system/offers/remove-block` für eine aktive alte Logistiküberschrift mit zugeordneten Bausteinen ab. Kinder einschließlich deaktivierter Instanzen werden aus der Gruppe gelöst, die Überschrift deaktiviert; gespeicherte Inhalte und Preise bleiben erhalten. Der gegebenenfalls vorhandene Kontakt-Unterdrückungsmarker, die automatische Gliederung/Nummerierung und beide bestehenden Ereignisse gehören jetzt zu derselben Transaktion. Ein Fehler verwirft den gesamten Vorgang. Die echte `AuditedPDO`-Protokollierung bleibt auf derselben Verbindung erhalten.

`TenantOfferAutomaticStructure::applyInTransaction()` übernimmt den vorhandenen Algorithmus unverändert ohne eigenen Commit. Der bisherige Einstieg `apply()` besitzt weiterhin seine eigene Transaktion. Die Kontaktquelle nutzt die bereits vorhandene reine Kontaktprojektion; dadurch entsteht kein unbeabsichtigter Zugriff auf einen globalen Lagerkatalog. Bestehende Legacy-Aufrufer verwenden weiterhin ihren bisherigen Weg. Keine neue fachliche Bestätigung, kein neues Formular, keine Oberflächen-/PDF-/Assetänderung.

Der interne Einstieg verlangt den eingeschalteten technischen Mandantenbetrieb, passende Angebots-/Mandantenbezüge, aktuelle Bearbeitungsrechte, gültige Revision und vorhandene Bearbeitungsfreigabe. Konto, Rolle und Berechtigung werden innerhalb der Transaktion erneut geprüft. Aktive globale Sysadmins benötigen keine zusätzliche Mitgliedschaft oder Einzelgrants. HTTP-Anmeldung, Arbeitsbereich, CSRF und Formular-/Linkübergang bleiben Aufgabe des noch anzuschließenden Controllers; dieser Dienst allein ersetzt diese Prüfungen nicht.

## Upload und Rückweg

Genau zwei Laufzeitdateien in dieser Reihenfolge hochladen; Prüfsummen stehen in `angebotsdetail-altgruppen-entfernen-upload.json`:

1. `app/Tenancy/TenantOfferAutomaticStructure.php`
2. `app/Services/OfferServiceGroupService.php`

Voraussetzung sind die vorherigen Pakete für Angebotsrechte, automatische Struktur und Leistungsgruppen-Schreibdienst samt bestehendem Ereignis-/Audit-Schema. Zwölf betroffene Bestandsdateien und Abhängigkeiten wurden unmittelbar vor Bereitstellung erneut ausschließlich lesend vom Server abgerufen und waren mit dem Projekt-Ausgangsstand identisch. Die parallel ergänzte Vorlagenlogik im Gruppendienst bleibt erhalten. Dieser Abgleich belegt Dateiverfügbarkeit, keine aktive Verwendung des neuen Einstiegs.

Keine neue Migration, Einstellung, externe Abhängigkeit oder Cronaufgabe in diesem Paket. Keine Aktivierung von `TENANT_OFFER_READS`; kein vollständiger Projektupload aus dem kumulierten Backendmanifest. Tests und Nachweise müssen nicht auf den Webserver. Die separate einmalige Kontaktkatalogpflege behält ihre eigene zweistufige Anleitung.

Vor Upload beide bisherigen Dateien sichern. Rückweg vor Anbindung/Aktivierung: diese beiden Dateiversionen wiederherstellen, keine Datenbank zurückspielen. Nach späterer Aktivierung ist der Rückweg zusammen mit den dann angeschlossenen Aufrufern und zwischenzeitlichen Daten erneut zu prüfen. Laufende Sitzungen werden durch dieses Paket weder gesperrt noch abgemeldet.

## Prüfnachweise

- Sieben vollständige native MariaDB-Vergleiche gegen den aufgenommenen Bestandszweig: normale/letzte Überschrift, verbleibende verwaltete Gruppe, deaktivierte Kinder, fremder Parent, manuelle Reihenfolge und Kontaktmarker. Alle Instanzen einschließlich fremder Angebote sowie Gruppenereignis und Entfernungsprotokoll stimmen überein; globale Kataloge bleiben unverändert.
- Mandantengrenzen, fremde IDs, fehlendes Recht, gesperrtes Konto, Rollenentzug, globaler Sysadmin ohne Mitgliedschaft/Einzelgrant, Bestandssperre und veraltete Revision geprüft. Der Einstieg weist Überschriften ohne zugeordnete Kinder ausdrücklich ab, weil deren allgemeiner Entfernungszweig noch nicht angebunden ist.
- Vier Fehlerfälle (Struktur, Gruppenereignis, Audit und Rechteentzug innerhalb der Transaktion) rollen vollständig zurück. Zusätzlicher Test mit der echten `AuditedPDO`-Klasse weist kompakte Aktivitätseinträge und deren gemeinsamen Rollback nach. Der Aufrufer behält die Transaktionshoheit über die komponierte Strukturpflege.
- Bestehende 14 Gruppenreferenzen, sieben Einleitungs- und neun Strukturreferenzen sowie die Angebotsregressionskette bestanden; kombinierte automatische Pflege einschließlich Zwei-Verbindungs-Rechte-/Sperrprüfungen ebenfalls bestanden.
- Sechs lokale Desktop-/Mobil-Bildpaare bei 1440/390 px aus den tatsächlich gespeicherten Referenz- und Ergebnisdaten sind pixelgleich. Unveränderte Bausteintabelle, Nummern/Reihenfolge, erreichbare mobile Aktionen und genau ein Rücksprung im gemeinsamen Kopf geprüft. Das vorhandene `page_back_action()`-/Header-Muster bleibt erhalten. Die Bilder zeigen die betroffene Bausteinsektion mit synthetischen Katalogbezeichnungen, keine vollständige produktive Angebotsseite. Zwei repräsentative ganze Flächen zusätzlich visuell gelesen. PDFs wurden in diesem Paket nicht neu gerendert; Instanzinhalte/-reihenfolge wurden nativ verglichen.

Nachweise: `../_docs/pruefnachweise/angebots-altgruppen-entfernen/`; maschinenlesbare Auswertung: `../_docs/mandantenfaehigkeit/angebotsdetail-altgruppen-entfernen-2026-10-13.json`.

## Sicherheits- und Betriebsbezug

Technischer NIS2-Beitrag im betroffenen Umfang: aktuelle Zugriffskontrolle und Mandantentrennung, transaktionale Integrität und Akteursprotokollierung, Versions-/Konkurrenzschutz, isolierte Fehlerprüfungen und dateibezogener Rückweg. Keine neuen Secrets oder Lieferkettenabhängigkeiten. Die bestehende Anmelde-/Geräteprüfung bleibt Voraussetzung für den späteren HTTP-Anschluss. Betriebsverantwortliche sichern Dateien und beobachten Fehler-/Zugriffsprotokolle; Vorfälle behandeln sie nach `07-sicherheit-und-notfall.md`.

Rechtliche Grundlage und bereits geprüfte Einordnung des fortlaufenden Pakets: NIS2-Richtlinie, Artikel 20/21/23, sowie NISG 2026 im RIS, Fassung 13.10.2026, Anwendungsbereich §§ 24–28 und Übergang § 51; Quellen und Abrufgrenzen in `angebotsdetail-leistungsgruppen-uebergang.md`. Keine neue rechtliche Betroffenheitsentscheidung und keine Behauptung einer NIS2-Konformität. Organisatorische Pflichten bleiben beim Betreiber.

## Offener Abschluss in OP-008

Der Bestandsweg `/system/offers/remove-block` ist noch nicht insgesamt mandantenbezogen angeschlossen. Offen bleiben die allgemeine Bausteinentfernung einschließlich alter Überschriften ohne zugeordnete Kinder, der autorisierte HTTP-/Linkaufrufer mit geprüftem Übergang offener Seiten, die vollständige Angebotsansicht und die gemeinsame deklarative Routenumschaltung. Erst nach vollständiger Bestandsparität und Zielsystem-/Fachabnahme aktivieren; dieses Backendpaket schließt nur den oben bezeichneten Zweig.
