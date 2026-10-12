# Angebotsprüfung mit ausdrücklich übergebenem Datenstand

Stand 07.10.2026: Die bestehende vollständige Checkliste akzeptiert einen optionalen `OfferValidationSnapshot`. Vier Laufzeitdateien sind isoliert geprüft und im normalen Projektordner zum Nutzerupload bereitgestellt. **Noch keine Anbindung an den Mandanten-Leseweg, keine Aktivierung und keine produktive Abnahme.**

## Umfang und unverändertes Verhalten

Der vorhandene Prüfdienst bleibt die einzige fachliche Auswertung. Meldungen, Reihenfolge, Links, Schweregrade, Modulwahl, Pflichtkategorien sowie Freigabe-/Versandbedingungen werden nicht neu definiert. Aufrufe ohne Snapshot behalten ihren bisherigen Weg. Vorhandene Bausteinauswahl-Ergänzungen im kumulativen Paket bleiben erhalten.

Der neue interne Kontext erhält die Datenbankverbindung, Angebots-ID, ausdrücklich vorbereitete Struktur, sichtbare Kontaktanzahl und das bereits ermittelte Ergebnis zur Treibstoffstaffel. Globale Grundprüfungen sowie Länderbezeichnungen und aktive Tour-Länder werden innerhalb der Aufrufertransaktion frisch gelesen. Prozessweite Einstellungen-/Ländercaches liefern dabei keine Werte aus einem anderen Datenstand. Tagespreispositionen und Touren werden mit den vorhandenen Normalisierern und derselben Reihenfolge für Instanz-/Bibliotheksrückfälle vorbereitet, ohne die fachfremde Lagerlogistik-Aufbereitung aufzurufen. `CountryCatalogService::options()` hat dazu einen optionalen frischen Abruf; bestehende Aufrufer behalten ihren Cache. `OfferStructureService::detectProfiles()` akzeptiert optional dieselbe explizite Struktur.

**Der Snapshot ist keine Zugriffsprüfung.** Der spätere Koordinator muss Angebot, Akteur, Mandant, Bibliotheks-/Strukturbezüge und Kontakte vor seiner Erstellung im selben konsistenten Lesestand prüfen. Er muss einen neuen Snapshot je Transaktion erzeugen und ihn unmittelbar verwenden. Die Klasse kontrolliert die Angebots-ID und eine aktive Transaktion, identifiziert aber keinen Transaktionswechsel. Ein konkreter Mandantenadapter wird mit diesem Paket nicht als fertig behauptet.

## Nachweise

- Zwölf Serverdateien ausschließlich per SFTP abgeglichen. Während der Arbeit kamen die drei zuvor vorbereiteten Katalogdateien auf den Server; alle drei entsprachen exakt dem zu Beginn gesicherten Projektstand. Die Prüfdienstreferenz wurde auf diesen belegten Vorgängerstand aktualisiert. Der abschließende Abgleich blieb unverändert. Die vollständige eingefrorene Prüfdienstkopie unterscheidet sich ausschließlich im Klassennamen vom Server. Kein Upload durch diesen Arbeitsschritt ausgeführt.
- 23 vollständige Ergebnisvergleiche gegen diese Referenz und zusätzlich jeweils gegen den bisherigen Aufruf ohne Snapshot: Basisangaben, fehlende/abgelaufene Gültigkeit, Kontaktstruktur, Intermodal-Aussteller, reguläre Fracht, übersprungene/leere Pflichtbausteine, Tagespreispositionen, gültige/ungültige Tour, Tagespreisbedingungen, Nicht-EU/Zoll, Bibliotheks-/gespeicherte Treibstoffstaffel und geänderte globale Prüfregeln.
- Eine gespeicherte Frachtposition wird weiterhin ohne Matrix-Schnappschuss als Inhalt anerkannt. Keine Preise, Historien, Freigaben, Archive oder bewusst zurückgestellten Entwürfe geändert.
- Zwölf zusätzliche Tagespreisprojektionen gegen den Bestandsloader: leere/ungültige/gespeicherte Daten, Bibliotheksrückfall und unterschiedliche Editortypen.
- Vollständige Auswertung ohne globale PDO-Aufrufe, explizit null sichtbare Kontakte ohne Rückfall, falsche Angebots-ID/geschlossene Transaktion abgewiesen. Native READ-ONLY-Transaktion und Vorher-/Nachher-Datenvergleich.
- Zwei echte Verbindungen ändern Grundregeln und Ländernamen: laufender Snapshot bleibt konsistent, nächster Snapshot sieht beides einschließlich neuer Tour-Länderbeschriftung. Wiederverwendung derselben PDO-Verbindung eingeschlossen.
- Bestehende native Angebots-Workflowkette samt Kopf-/Kontakt-/Zähler-/Positions-/Baustein-/Katalogvergleichen, sechs zusätzliche Struktur-/Sortier-/Tagespreis-/Tourtests und neun PHP-Syntaxprüfungen bestanden. Nur synthetische Daten in einer eigenen socketgebundenen MariaDB 10.11 mit deaktivierten Ereignisjobs. Frühere Fehlversuche betrafen unvollständig kopierte Testmigrationen bzw. unvollständige historische Testspalten; im endgültigen Testbestand behoben.
- Wissensgraph: `Transport closed`; abgegrenzte Quelltextanalyse. Keine View/CSS/JavaScript-/PDF-Änderung; Datenvergleiche sind keine visuelle oder produktive Endabnahme.

Evidenz: `/private/tmp/weconnect-offer-validation-8c92ns59/evidence/`. Bericht: `_docs/mandantenfaehigkeit/angebotspruefung-datenstand-2026-10-07.json`.

## Nutzerupload und Rückweg

Zusammengehörige Dateien in dieser Reihenfolge:

1. `app/Services/OfferValidationSnapshot.php` (neu)
2. `app/Services/CountryCatalogService.php`
3. `app/Services/OfferStructureService.php`
4. `app/Services/OfferValidationService.php`

Fünf Testdateien und Dokumentation liegen ebenfalls im Projekt. Kumulative Abhängigkeiten/Hashes: `_manual/angebotsversand-backend-upload.json`. Keine Migration, Konfiguration oder Aktivierung. Upload durch den Nutzer; Bereitstellung ist kein Uploadnachweis. Bestehende Dateien vor Upload sichern. Vor Anbindung des neuen Kontextes kann der zusammengehörige vorherige Dateistand zurückgespielt werden; keine Datenbank-Rücksicherung.

## Offen und Abschlusskriterien

- Verwendung globaler Kataloge: Nutzerentscheidung 07.10.2026 ausdrücklich **für alle Mandanten unmittelbar verwendbar, ohne zusätzliche Mandantenfreigabe**. Dies präzisiert `_manual/einstellungen-geltungsbereich.md`. Tarifmatrizen und gespeicherte Angebotsdaten bleiben mandantenbezogen. Die vorbereiteten Mandantendienste verlangen derzeit noch Eigentum/Einzelfreigabe für globale Kataloge; diesen überholten Schutz in den betroffenen Lese-, Übernahme- und PDF-Pfaden konsistent ersetzen und prüfen, bevor die Gesamtanbindung aktiviert wird. Dieses Paket ändert deren Zugriffspolitik noch nicht.
- Vollständigen Mandantenadapter ergänzen: Kontakte, Bibliotheks-/Strukturbezüge und Treibstoffdefaults im autorisierten Lesestand prüfen; Ergebnis `check` und Kandidaten in die bestehende Seitenkoordination einbinden. Keine automatisch strengeren fachlichen Regeln einführen.
- Historische Disponentenanzeige, Kommentare/Notizen, restliche Seitenaktionen und abschließender Desktop-/Mobil-/Produktivvergleich bleiben in OP-008 offen.

## Grenze des kumulativen Manifests

Beim abschließenden Hashabgleich waren die bereits zu Arbeitsbeginn vorhandenen Projektdateien `app/Services/OfferContactRoleService.php` und `app/Tenancy/TenantOfferMailSignatures.php` neuer als ihre bisherigen Manifestangaben. Beide Dateien blieben unverändert und waren identisch in der isolierten Testkopie. Alte und aktuelle Hashes sind unter `preexisting_unrelated_manifest_corrections` erhalten; das Manifest wurde an den tatsächlichen vorhandenen Stand angepasst. Diese Dateien gehören **nicht** zum vierteiligen Uploaddelta. Herkunft/Freigabe ihrer vorherigen Änderungen ist separat vor einem kumulativen Komplettupload abzugleichen (`cumulative_upload_allowed=false`); dieses Paket erteilt dafür keine zusätzliche Abnahme.

## Fortschreibung 07.10.2026 – Autorisierter Aufrufer vorbereitet

`TenantOfferChecklist` verbindet diesen Snapshot mit Angebotsleserecht, Ausstellerfreigabe und mandantenbezogenen sichtbaren aktiven internen Kontakten. `TenantOfferShowOverview` ruft ihn innerhalb seiner konsistenten schreibgeschützten Transaktion auf und übernimmt vollständige Prüfliste sowie Kandidaten; bei Fehlern bleibt `check=null`. Keine Tarifpreise werden nachgeladen und keine Matrixpflicht eingeführt. Native vollständige Referenz- und Grenzprüfungen bestanden. Die öffentliche Gesamtansicht wird dadurch noch nicht aktiviert. Siehe `angebotspruefung-mandantenzugriff.md`.
