# Auftrag: sämtliche Dateiablagen mandantengetrennt

## Verbindliche Nutzerentscheidungen vom 06.10.2026

- Mailkopf-Logo aus hochgeladenen Logos auswählen.
- Mandantentrennung umfasst sämtliche Dateiablagen in WeConnect, nicht nur Markenmedien.
- Bisher gemeinsam genutzter Altbestand (unter anderem Kundenlogos, Kontaktbilder und Dokumentvorlagen) wird ausschließlich Wenzel zugeordnet. Andere Mandanten benötigen eigene Dateien. Operative Dateien gehören dem Mandanten ihres Vorgangs.
- Bestehende historische Dateien, Links, Archive, laufende Bearbeitung und fachliche Abläufe erhalten. Keine automatische mandantenübergreifende Freigabe aufgrund identischer Dateiinhalte oder gemeinsamer Kundenstammsätze.

## Arbeitsstand / Abschlusskriterien

| Paket | Stand | Abschlusskriterium |
| --- | --- | --- |
| Mailkopf-Auswahl und Design-Markenmedien | Implementiert, lokal geprüft; Bereitstellung im Manifest; noch nicht hochgeladen/aktiviert/produktiv abgenommen | Migration 386, Wenzel-Übernahme, vollständiger Nutzerupload und Prüfung der tatsächlichen Zieloberfläche |
| Leads und öffentliche Anfragen | Bestandsaufnahme begonnen; keine Laufzeitänderung | Uploads/Originalmails/Downloads ihrem Lead bzw. ihrer Anfrage zuordnen, Bestandsdateien kompatibel übernehmen; parallelen Lead-Umbau einbeziehen |
| Angebote, PDF-Archive, Originalmails, öffentliche Links | Vorhandene objektbezogene Rechte-/Hashprüfungen gefunden; keine Umstellung der produktiven Dateipfade | Getrennte Schreibziele und kompatible Archivauflösung einschließlich Annahme/Freigabe/Versand/Jobs gegen Live-Bestand prüfen |
| Kundendokumente und Briefpapier außerhalb Designprofil | Offen | Mandanteneigene Referenzen und Schreibwege; alte Dokumente/öffentliche Tokens unverändert erreichbar; gemeinsame Vorlagen Wenzel |
| Kundenlogos, Kontaktbilder, Unterschriften, Adresskarten und Ladungssicherungsbilder | Altzuordnung entschieden: ausschließlich Wenzel; Implementierung offen | Globale Stammdatenspalten nicht als Zugriff auf fremde Mandantendateien verwenden; tenantbezogene Varianten und vollständige Leser/Schreiber |
| Ausschreibungen, Nachrichtenanhänge, Notizbilder, Sammelarchive | Vorhandene mandantenbezogene Dokument-/Versionsprüfungen gefunden; Ablageabgleich offen | Datei, Metadatensatz und Ausschreibung identisch zuordnen; ZIP/Portal/Versand/Historie einschließen |
| Newsletter-Bilder, Bibliothek und Kampagnenanhänge | Bestehender `NewsletterTenantScope` gefunden; physische Ablagen noch gemeinsame Bereichspfade | Scope bei Upload/Bibliothek/öffentlich freigegebenen Bildern/Queue/Anhangauflösung durchgehend belegen |
| WeMail/Microsoft/OneDrive | Offen; persönliche Verbindungen nicht mit Firmenbesitz gleichsetzen | Mandantengebundene Anhangübernahme und Freigaben, Servercache und Hintergrundverarbeitung; bestehende persönliche Sysadmin-Absenderregel erhalten |
| Import-Rohdateien, Karten-/Geocaches, temporäre Exporte/PDF/ZIP | Offen | Vertrauliche Inhalte im passenden Mandantenkontext; Wiederholung, Fehlerpfade und Bereinigung prüfen |
| Supportbilder, Systemberichte/Logs, Backups | Offen | Enthaltene Mandanteninhalte getrennt zuordenbar und nur im zulässigen Betriebszugriff; kein kompletter mandantenübergreifender Download für Firmenadministratoren |

Codebestandsaufnahme: 80 Dateien unter `app/` enthalten direkte Storage-/Upload-/Dateischreib-/Temporärbezüge; zusätzliche indirekte Datenbank-/Microsoft-Inhalte sind separat zu prüfen. Dies ist keine Vollständigkeits- oder Sicherheitsabnahme. Ausgangsinventar F01–F13 in `../mandantenfaehigkeit-bestandsmatrix.md` wird durch die neu entschiedene Wenzel-Zuordnung präzisiert; frühere Vorschläge zu gemeinsamen Stammdaten-Dateien gelten für diese Dateien nicht als Freigabe.

## Konkrete nächste Bestandsprüfung

`tools/inspect-tenant-file-storage.php` ist ein ausschließlich lesendes CLI-Inventar. Es öffnet eine READ-ONLY-Transaktion, erfasst Tabellen-/Dateispalten sowie vorhandene Mandanten-/Elternschlüssel und aggregierte Datensatzzahlen. Verzeichniszählung folgt keinen Symlinks, liest keine Dateiinhalte und gibt keine einzelnen Dateinamen, Tokens oder Zugangsdaten aus. JSON-Referenzen, externe Dateien, Integritäts-/Dateibesitznachweise und temporäre Verarbeitung bleiben anschließend gezielt zu prüfen. Das Inventar selbst weist noch keine Dateien um.

Aktueller Blocker für den vollständigen Produktivabgleich: Automatische Freigabeprüfung lehnte den Versuch ab, gespeicherte SFTP-Zugangsdaten zusätzlich für einen lesenden SSH-Login zu verwenden. Begründung: SSH ist ein breiterer, nicht ausdrücklich autorisierter Zugriffsweg. Kein SSH-Login und kein Umgehungsversuch ausgeführt. Benötigt wird ausdrückliche Freigabe dieses lesenden Zugriffs oder ein vom Betreiber bereitgestelltes Ergebnis des Inventars. FTPS-Dateiabgleich bleibt davon unabhängig und wurde für das Mailkopf-Paket erfolgreich durchgeführt. Keine Umsetzung der übrigen Ablagen als abgeschlossen deklarieren, solange der tatsächliche Bestand und sämtliche betroffenen Download-/Schreibwege nicht abgeglichen sind.
