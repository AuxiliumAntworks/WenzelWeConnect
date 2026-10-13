# Destinationen zwischen Frachtkosten-Tabellen

Stand 13.10.2026: lokal umgesetzt und geprüft; für den Nutzerupload vorbereitet. Produktivangebot 695 wurde lesend aufgenommen, nicht umgereiht. Kein Agenten-Upload. Produktive Abnahme nach Nutzerupload offen.

## Bedienung und Umfang

In einer bestehenden Leistungsgruppe (beim gemeldeten Angebot „Stückgut“, SG1) können Destinationen und Frachtkosten-Tabellen über die vorhandene Zuordnung gemischt gereiht werden. Für die gewünschte Folge Destination 1 → Fracht 1 → Destination 2 → Fracht 2 den zweiten Destinationen-Baustein vor der zweiten Frachtkosten-Tabelle ablegen. Alternativ „Gruppe zuordnen“, dieselbe Gruppe und unter „Einfügen vor“ die zweite Frachtkosten-Tabelle wählen, dann speichern.

Vor der ersten ausdrücklichen Verschiebung bleibt die zentrale Standardsortierung bestehen. Die Entscheidung wird als boolescher Merker `destination_freight_manual_order` in den vorhandenen JSON-Daten der betreffenden Leistungsgruppe gespeichert; Positionen bleiben in `service_group_order`. Nur die Plätze der Destinationen-/Frachtkosten-Bausteine werden untereinander getauscht. Weitere Leistungsarten, Bedingungen am Dokumentende, andere Gruppen und unveränderte Angebote behalten ihre Struktur. Alte Logistikgruppen ohne `service_group_kind` sind nicht Teil dieser Erweiterung. Keine automatische Paarbildung, Änderung von Tarifen oder fachlichen Versandbedingungen.

Übersicht, Nummerierung und PDF-Kindliste verwenden dieselbe Projektion. Der Gruppeneditor erhält den Merker beim Speichern; Kopien benötigen keine Umrechnung zusätzlicher Instanz-IDs. Keine neue Datenbankspalte, Abhängigkeit oder Asset-Datei.

## Upload und Rückweg

Diese drei Dateien gemeinsam an den bestehenden relativen Pfaden hochladen:

- `app/Services/OfferServiceGroupLayout.php`
- `app/Services/OfferServiceGroupService.php`
- `app/Services/OfferBlockEditSaveService.php`

Keine Migration und kein neuer Aktivierungsschalter. Die vorhandene Leistungsgruppenfreigabe bleibt Voraussetzung. Laufzeitdateien vor Übernahme lesend per SFTP mit dem aktuellen Projektstand abgeglichen; alle drei Ausgangsdateien identisch. Vor dem Nutzerupload diese drei Serverdateien sichern, bei atomarem Deployment als gemeinsames Paket übernehmen. Kein Projekt-Gesamtupload erforderlich. Während einer gestaffelten Dateiübertragung keine neue Umreihung auslösen. Bestehende Sitzungen/Formulare bleiben erhalten; Revisionen weisen zwischenzeitlich geänderte Angebote zurück.

Rückweg: kompatiblen Codefix bevorzugen. Ein Dateirückbau ignoriert den zusätzlichen Merker und zeigt wieder die zentrale Standardsortierung; die gespeicherten Positionen/Inhalte bleiben vorhanden. Keine Datenbank zurückspielen und keine zwischenzeitlichen Angebotsänderungen überschreiben. Bestehende signierte/archivierte PDFs bleiben unverändert.

## Nachweise und Grenzen

- Produktionsansicht/PDF 695 lesend bestätigt: zwei Destinationen vor zwei Frachtkosten-Tabellen, alle in SG1; Entwurf und bestehende Zuordnungsaktionen. Rücksprung im gemeinsamen Seitenkopf vorhanden.
- Isolierte native MariaDB ohne Netzwerk: tatsächlicher Speicherweg, Neuladen, gemeinsame PDF-Kindliste, Rückverschieben, unveränderte Inhalte, Editor/globaler Sysadmin, gesperrtes Konto/Rollenentzug, fremdes Angebot, veraltete Revision und atomarer Rollback bei Auditfehler bestanden. `tests/offer_destination_freight_order_mariadb_test.php` nutzt die vorhandene Suite mit eigener synthetischer Instanz; Start über `bash tools/local-test/destination-order-mariadb.sh start`.
- `tests/offer_destination_freight_order_test.php`: Standardbestand unverändert, gemischte Reihenfolge, fortlaufende Nummern, PDF-Kindliste, Wiederholung, Kopie und zweite unabhängige Gruppe bestanden.
- `tests/offer_block_previous_save_test.php`: tatsächliches SQLite-Speichern des Gruppeneditors erhält den Merker. Vorhandene Struktur-/Sortier- und Drag-Abbruch-/Tastaturalternativtests bestanden. PHP-Syntax und Klassenimporte bestanden.
- Mandantenregression einschließlich zusätzlicher Umreihung mit erfassten Strukturregeln bestanden: keine globale DB-Verbindung/Schemawartung im Schreibweg, fremde Zielgruppe abgelehnt, bestehende Rechte-/Audit-/Parallelitätsprüfungen erhalten.
- Browser: vorhandene Angebotsbaustein-View und gemeinsames Header-/Tabellen-/Griffmuster lokal mit synthetischen Daten gerendert. Zuordnung über Originalformular gespeichert, in zweitem Browser erneut geladen; gewünschte Folge sichtbar. Desktop und schmale Ansicht (1280 und 390 px; zusätzlich 320 px) visuell angesehen. Keine View-, CSS- oder JS-Änderung. Der lokale Ausschnitt enthält nicht die gesamte produktive Angebotsseite oder deren vollständiges Mandantendesign. Lange Inhalte und vollständiges gerendertes Angebots-PDF nicht erneut visuell abgenommen; PDF-Reihenfolge über reale Datenaufbereitung geprüft.
- Grafikcheck: 459 Hinweise im kopierten Bestandsumfang, kein Befund aus den drei geänderten Service-Dateien. Kein pauschaler Designumbau. Produktive Desktop-/Mobil-/PDF-Abnahme und tatsächlicher PHP-Ladestand nach Upload bleiben offen; Abschlusskriterium ist die gewünschte Reihenfolge nach normalem Neuladen und in der aktuellen PDF-Ausgabe.

Lokale Evidenz: `/private/tmp/weconnect-destination-order-20261013/` (`checks.json`, `database-tests.log`, `tenant-tests.log` und einzelne Regressionsergebnisse). Test-/Tooldateien nicht in einen öffentlichen Webordner hochladen.

## Sicherheit und NIS2

Relevanter Umfang: sichere Wartung, Integrität der Reihenfolge, Zugriffsschutz, Mandantengrenzen, Konflikterkennung und atomare Protokollierung. Vorhandene Berechtigungen, Anmeldung/MFA/Geräteprüfung, CSRF im Controller, Bearbeitungssperren, Revision und Audit werden beibehalten. Sortierungsmetadaten enthalten keine Geheimnisse oder externen URLs. Keine neue Runtime-Abhängigkeit; kein Versand oder Freigabevorgang im Test.

Offizielle Grundlagen am 13.10.2026 geprüft: [NIS2, Art. 20/21/23](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) und [österreichisches NISG 2026, einschließlich Anwendungsbereich §§ 24–28 und Übergang § 51](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065). Die konkrete Betreiberbetroffenheit und organisatorischen Pflichten bleiben gemäß [Sicherheits- und Notfallhandbuch](07-sicherheit-und-notfall.md#nis2-in-entwicklung-und-betrieb) offen; die technische Korrektur trifft keine rechtliche Einstufung. Betrieb verantwortet Sicherung/Upload/Abnahme und bewertet tatsächliche Sicherheitsvorfälle nach den dortigen Meldeprozessen. Keine NIS2-Konformitätsbehauptung.
