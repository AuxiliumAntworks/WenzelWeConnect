# Auftrag: sämtliche Dateiablagen mandantengetrennt

## Verbindliche Nutzerentscheidungen vom 06.10.2026

- Mailkopf-Logo aus hochgeladenen Logos auswählen.
- Mandantentrennung umfasst sämtliche Dateiablagen in WeConnect, nicht nur Markenmedien.
- Bisher gemeinsam genutzter Altbestand (unter anderem Kundenlogos, Kontaktbilder und Dokumentvorlagen) wird ausschließlich Wenzel zugeordnet. Andere Mandanten benötigen eigene Dateien. Operative Dateien gehören dem Mandanten ihres Vorgangs.
- Bestehende historische Dateien, Links, Archive, laufende Bearbeitung und fachliche Abläufe erhalten. Keine automatische mandantenübergreifende Freigabe aufgrund identischer Dateiinhalte oder gemeinsamer Kundenstammsätze.

## Arbeitsstand / Abschlusskriterien

| Paket | Stand | Abschlusskriterium |
| --- | --- | --- |
| Mailkopf-Auswahl und Design-Markenmedien | Implementiert, lokal geprüft; 19/19 Uploaddateien produktiv identisch und Migration 386 vorhanden; Übernahme/Abnahme offen | Migration 386, Wenzel-Übernahme, vollständiger Nutzerupload und Prüfung der tatsächlichen Zieloberfläche |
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

Der Nutzer hat den zuvor durch automatische Prüfung abgelehnten SSH-Zugriffsweg ausdrücklich für lesende Prüfungen freigegeben. SSH-Bestandsaufnahme wurde daraufhin ausschließlich lesend ausgeführt; kein Serverupload, keine Datenänderung und keine Nachricht durch den Agenten. Der frühere Zugriffsblocker ist damit erledigt. Die Aktivierung der Markenmedien bleibt getrennt: Das produktive Werkzeug weist die im aktuellen Mailformular bestätigte Benutzer-ID 1 mit „Aktiver globaler Sysadmin erforderlich“ bereits in der Vorschau zurück. Keine fremde Benutzer-ID eingesetzt und keine Berechtigungsprüfung umgangen.


## Fortsetzung: zusammenhängende Dateipfade lesend abgeglichen

19 PHP-Dateien der folgenden Wege wurden nach dem Mailkopf-Paket erneut ausschließlich lesend per FTPS geprüft; alle Server-Prüfsummen stimmen mit der lokalen Ausgangsbasis überein. Nachweis: `dateiablagen-quellabgleich-2026-10-06.json`. Damit ist der Codebestand dieser Wege belegt, nicht die gespeicherte Mandantenzuordnung. Keine weitere Laufzeitänderung oder Dateimigration.

| Bereich | Zusammen zu bearbeitende Wege | Konkrete Ausgangslage |
| --- | --- | --- |
| Kundenlogo | `CustomerFormService`, `CustomerContactImageService`, `CustomerController`, `CustomerLogoService`, `StoredAssetService`, `TenantOfferPdfImages` | Upload schreibt gemeinsame `customers.customer_logo_path`; Vorschau und PDF lesen denselben globalen Wert. Mandanteneigene Dateivarianten müssen im bestehenden Formular, direkten Bildabruf und Vorgangssnapshot identisch aufgelöst werden. |
| Interne Kontaktbilder/Unterschriften | `ContactSettingsController`, `CustomerContactImageService`, `StoredAssetService`, `TenantOfferPdfImages`, `SignatureContactService` | Gemeinsame Kontaktspalten und Ablage `storage/contacts`; zusätzlich bestehende öffentliche Signaturprojektion berücksichtigen. Alte veröffentlichte Darstellungen erhalten, keine automatische Veröffentlichung anderer Mandanten. |
| Lead-Dateien | `LeadDocumentStorageService`, `LeadDocumentService`, `LeadDocumentController`, `LeadDataService`, `LeadMailImportService` | Ablage bislang `storage/lead_documents/<lead_id>`; Dateien müssen dem belegten Leadmandanten folgen. Kontext und Rechte beim Upload/Import/Download/Löschen einschließlich bestehender Formulare einheitlich anbinden. |
| Weiterverwendung der Lead-Dateien | `OfferDocumentService`, `LeadInternalMailService`, `LeadExternalMailService`, `LeadPdfService` | Mehrere Leser setzen Pfade direkt zusammen. Ein Umbau ausschließlich des Uploadservices würde diese Wege nicht vollständig trennen. Angebots-/Leadbezug, Mailanhänge und Sammel-PDFs müssen dieselbe Zuordnung prüfen. |
| Kundendokumente/Briefpapier | `CustomerDocumentService` | Gemeinsame Vorlagendateien mit festen Namen und wiederverwendete mPDF-Temporärablage. Mandanteneigene Vorlagen/Temporärpfade und historische Dokumentstände als vollständiges Paket behandeln. |
| Ladungssicherungsbilder | `LoadSecuringService` | Bilddateien werden bisher am gemeinsamen Kunden abgelegt. Der neu bestätigte Dateiumfang verlangt deren Wenzel-Altzuordnung; der gemeinsam vereinbarte fachliche Anforderungstext wird dadurch nicht umgeschrieben. |

Noch vor Umstellung erforderlich: produktive Tabellen-/Spaltenstruktur, vorhandene Vorgangsmandanten, unzugeordnete/verwaiste Dateiverweise und tatsächliche private bzw. öffentliche Ablagewurzeln lesen. Die ausdrückliche Freigabe für lesendes SSH ist inzwischen erteilt und der nachfolgende Produktivabgleich abgeschlossen. Der Wissensgraph war während der Fortsetzung nicht erreichbar (`Transport closed`); gezielte Quellcode- und Literalsuche wurde als Ersatz verwendet.


## Produktiver Nur-Lese-Nachweis nach SSH-Freigabe

- 1.173 Angebotsdokumente gehören über 642 Angebote ausschließlich Wenzel; keine fehlenden Angebotsbezüge. 132 Ausschreibungsdokumente, 17 Notizbilder und zwei Nachrichtenanhänge gehören über ihre Ausschreibungen ebenfalls Wenzel; keine fehlenden Ausschreibungsbezüge.
- `leads` und `newsletter_campaigns` besitzen produktiv noch keine `tenant_id`-Spalte. Die 55 Lead-Dateien lassen sich daher derzeit nicht über einen produktiven Lead-Mandantenschlüssel prüfen. Vor mehrmandantenfähigen Schreibwegen ist eine kompatible Elternzuordnung nötig; die vorhandenen lokalen Reader sind kein Nachweis produktiver Aktivierung.
- 19 Kundendokumente: acht mit Wenzel-Angebotsbezug, elf ohne auflösbaren Angebotsbezug. Letzteres umfasst auch erlaubte Dokumente ohne Angebot und ist nicht automatisch eine verwaiste Datei. Altzuordnung gemäß Nutzerentscheidung Wenzel, historische Versionen/öffentliche Links erhalten.
- 28 Kundenlogo-Verweise, ein Kontaktfoto und drei Kontaktunterschriften. Gemeinsame Stammdatentabellen besitzen dafür keine Dateimandanten. Wenzel-Zuordnung entschieden, gesonderte Mandantenvarianten/Leser/Schreiber noch umzusetzen.
- 32 Tabellen enthalten mögliche Dateifelder; Treffer wie `authenticator_attachment` sind Metadaten und keine Dateiablage. Verzeichniszählung ist kein Inhalts-/Vollständigkeitsnachweis. JSON-Referenzen, externe Microsoft-/OneDrive-Dateien, temporäre Daten und Rücksicherungen bleiben gezielt zu prüfen.
- Mailkopf-Paket: 19/19 Serverdateien entsprechen dem geprüften Paket; Tabellen aus Migration 386 vorhanden, `tenant_brand_media` und `tenant_mail_header_logos` leer, Zuordnungsmarker fehlt. Normales Neuladen zeigt folgerichtig noch keine Logoauswahl. Kein Aktivierungsversuch mit `--apply`.

Nachweise: `dateiablagen-produktiv-inventar-2026-10-06.json`, `dateiablagen-produktiv-zuordnung-2026-10-06.json`, `mailkopf-produktiv-dateiabgleich-2026-10-06.json`. Nächster erforderlicher Nutzerschritt für das Mailkopf-Paket: Anmeldung mit bestehendem aktivem globalem Sysadmin bzw. Ausführung der dokumentierten Vorschau/Übernahme durch diesen Administrator. Der aktuell freigegebene SSH-Auftrag ist ausschließlich lesend. Der Gesamtauftrag bleibt offen.
