# Öffentliche Kontaktseite für E-Mail-Signaturen

## Domain und Webverzeichnis

`signatur.wenzel-logistics.com` erhält als eigenen Document Root **`<weconnect-projekt>/public/signatur`**. Das Verzeichnis bleibt innerhalb derselben WeConnect-Installation; es darf nicht isoliert kopiert werden. Der Einstieg lädt `../../app/bootstrap.php` und die vorhandene `.env` im Projektroot. Keine zweite Datenbank, keine neue Umgebungsvariable und keine Migration erforderlich. PHP-Anforderungen entsprechen WeConnect.

In Plesk/DNS:

1. Subdomain anlegen beziehungsweise ihren DNS-Eintrag auf den WeConnect-Webserver setzen.
2. Document Root auf das genannte Unterverzeichnis setzen; PHP-FPM mit den WeConnect-Erweiterungen und Leserechten für die gemeinsame Installation verwenden. Bei abweichendem PHP-Pool muss `open_basedir` auch `app/`, `vendor/`, `.env` und `storage/` dieser Installation zulassen.
3. TLS-Zertifikat für die Subdomain ausstellen und HTTP auf HTTPS umleiten.
4. Apache: `mod_rewrite` und `AllowOverride` für die beiliegende `.htaccess` einschließlich `Options`/`DirectoryIndex` zulassen. `MultiViews` und Verzeichnisauflistung sind abgeschaltet. Die eigene Domain zeigt direkt auf `public/signatur`. Zusätzlich funktioniert derselbe Einstieg unter `/signatur/` der Hauptdomain, deren Document Root auf `public` zeigt. Die relative Rewrite-Regel benötigt keine feste `RewriteBase`.
5. Bei Nginx ohne Apache die folgende separate Server-Konfiguration verwenden; Hostpfad, TLS und PHP-Socket anpassen.

```nginx
server {
    listen 443 ssl;
    server_name signatur.wenzel-logistics.com;
    root /pfad/zu/weconnect/public/signatur;
    index index.php;
    # ssl_certificate /...;
    # ssl_certificate_key /...;

    location = /contact.css { try_files $uri =404; }
    location = /logo.svg { try_files $uri =404; }
    location / { rewrite ^ /index.php last; }
    location = /index.php {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root/index.php;
        fastcgi_pass unix:/run/php/php-fpm.sock;
    }
    location ~ /\. { deny all; }
    location ~ \.php$ { return 404; }
}
```

Der Controller erhält über `REQUEST_URI` weiterhin den ursprünglichen Kontaktpfad, auch nach dem internen Rewrite. Die PHP-Ausgabe setzt Sicherheitsheader; Kontaktdaten werden mit `Cache-Control: no-store` und `X-Robots-Tag: noindex, nofollow, noarchive, nosnippet` ausgeliefert. Die öffentliche Kontaktseite startet keine Adminsession. Die eigene Routenauswahl in `app/Http/routes.php` registriert ausschließlich Logo, robots.txt und Kontaktansicht; Adminrouten werden für diesen Einstieg nicht geladen.

## Zusätzlicher Aufruf unter der WeConnect-Hauptdomain

Auch `https://weconnect.wenzel-logistics.com/signatur/` und `/signatur/<email>` verwenden denselben Einstieg. Der Basispfad wird aus dem serverseitigen `SCRIPT_NAME` abgeleitet. Logo, CSS, Startseitenlink und Downloadlink bleiben automatisch unter `/signatur/`; Portraits sind in die Seite eingebettet. Unter Apache ergänzt der Webserver beim Aufruf des realen Verzeichnisses `/signatur` normalerweise den abschließenden Slash.

Für Nginx ohne Apache im bestehenden Serverblock der Hauptdomain ergänzen (PHP-Socket anpassen):

```nginx
location = /signatur { return 308 /signatur/$is_args$args; }
location = /signatur/contact.css { try_files $uri =404; }
location = /signatur/logo.svg { try_files $uri =404; }
location /signatur/ { rewrite ^ /signatur/index.php last; }
location = /signatur/index.php {
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME $document_root/signatur/index.php;
    fastcgi_pass unix:/run/php/php-fpm.sock;
}
```

`SCRIPT_NAME` muss durch die üblichen FastCGI-Parameter auf `/signatur/index.php` beziehungsweise `/index.php` gesetzt werden, `REQUEST_URI` bleibt die ursprüngliche Anfrage. HTTP-Regressionen prüfen beide Varianten mit isolierten Testdaten; die tatsächlichen Rewrite-Regeln müssen nach Deployment auf Apache/Plesk beziehungsweise Nginx geprüft werden.

## Links und Anzeige

- `https://signatur.wenzel-logistics.com/`: Logo und „Der Pfad ist nicht vollständig.“
- `https://signatur.wenzel-logistics.com/vorname.nachname@wenzel-logistics.com`: digitale Visitenkarte.
- Derselbe Link mit `?download=1`: Kontaktdatei `NachnameVorname.vcf` (z. B. `MoritzWerner.vcf`). Umlaute bleiben über den UTF-8-Dateinamen erhalten; für ältere Clients wird ein ASCII-Ersatzname mitgeliefert. Bei fehlenden Namensfeldern wird der Anzeigename verwendet, ohne Namen `Kontakt.vcf`.
- Die E-Mail-Adresse steht als einzelnes Pfadsegment hinter `/`, **ohne Backslashes**. URL-kodierte Adressen funktionieren ebenfalls; Pluszeichen bleiben erhalten.

Die responsive Seite zeigt Name, Vorname/Nachname, Anrede, Position, Funktion, E-Mail, Telefon und Mobilnummer, soweit vorhanden. Firmenname, zentrale Firmenadresse und Website stammen aus `wenzel_company_contact_central_json` (Administration → Firmenkontakt). Die Adresse ist ausdrücklich als Zentrale bezeichnet; es wird keine persönliche Niederlassenzuordnung angenommen. Das Logo wird als statische Datei `public/signatur/logo.svg` ausgeliefert (zugeschnittene Kopie von `storage/branding/logos/wenzel-logo.svg`). Dadurch benötigt die Logoanzeige keine Rewrite-Regel. Bei Änderungen am Markenlogo auch diese Kopie aktualisieren. Die Datei beim Deployment mit hochladen; bei Nginx die explizite statische Location beachten.

## Datenquelle und Freigabeumfang

Öffentlich abrufbar sind **aktive, nicht gelöschte Wenzel-Ansprechpartner** aus `wenzel_contacts` bei Kenntnis ihrer vollständigen E-Mail-Adresse. Pflege unter `/admin/settings/contacts`. Es handelt sich nicht um Kundenkontakte oder Benutzerprofile. Eine E-Mail-Adresse ist kein Geheimnis und der Link keine Zugriffssperre. Es gibt keine öffentliche Suche oder Gesamtliste. Deaktivierung oder Löschung des Ansprechpartners sperrt auch seinen Kontakt- und Downloadlink. Mehrdeutige E-Mail-Adressen ergeben denselben neutralen 404-Hinweis wie unbekannte Kontakte.

Nicht ausgegeben werden Benutzer-/Zugangsdaten, interne IDs, Dateipfade, Administrationsflags, handschriftliche Unterschriften oder Freitext-Signaturen. Die Feldauswahl ist explizit. Jeder Download liest den aktuellen Datenstand; bereits importierte Kontakte synchronisieren sich dadurch nicht automatisch.

Portraits kommen ausschließlich aus `photo_path` innerhalb `storage/contacts/`. JPEG, PNG, GIF und WebP werden anhand ihres tatsächlichen Bildformats geprüft. SVG wird erneut bereinigt. Ungültige/fehlende Bilder und Dateien außerhalb des erlaubten Verzeichnisses werden durch Initialen ersetzt; externe Bild-URLs werden nicht abgerufen. Maximal 5 MiB Eingabedatei. JPEG/PNG/GIF werden auch in der vCard eingebettet. WebP wird mit GD-Unterstützung (bis 16 Megapixel) in PNG umgewandelt und dann eingebettet; ohne diese Unterstützung sowie bei SVG bleibt das Portrait auf die Webseite beschränkt. Für eine überall importierbare Kontaktdatei Portraits als JPEG oder PNG hinterlegen.

## Import und Betrieb

Die vCard verwendet Version 3.0, UTF-8, CRLF, sichere Zeichenmaskierung und UTF-8-verträgliche Zeilenfaltung. Sie enthält Kontaktdaten, Firmenadresse und gegebenenfalls ein kompatibles Portrait. Datei in Apple Kontakte oder einer Outlook-Version mit vCard-Unterstützung öffnen und speichern. Die konkrete Bedienung und Bildübernahme hängen vom Client ab; es wurde kein echter Apple-/Outlook-Import automatisiert getestet.

Herstellerhinweise: [Apple Kontakte](https://support.apple.com/en-euro/guide/contacts/adrbk1457/mac), [Outlook vCard-Import](https://support.microsoft.com/de-de/outlook/import-vcards-to-outlook-contacts), [vCard 3.0](https://www.rfc-editor.org/rfc/rfc2426).

Das Logo benötigt keine Datenbankverbindung. Die Startseite versucht für den Website-Link im Footer die Firmeneinstellungen zu lesen, bleibt aber bei fehlender Datenbank verfügbar. Ein Datenbankfehler beim Kontaktabruf liefert eine neutrale 503-Seite, ohne Zugangsdaten oder SQL auszugeben. Fehlerklasse wird im PHP-Fehlerprotokoll erfasst. Die Abfragen sind nur lesend; der öffentliche Aufruf führt keine Schema-Reparaturen oder Microsoft-Abfragen aus.

Nach Deployment Startseite, echten aktiven Kontakt, Portrait und Download über HTTPS prüfen, zusätzlich einen unbekannten Kontakt (404) und POST (405). Lokal:

```sh
php tests/signature_contact_test.php
python3 tests/signature_contact_http_test.py
php tests/router_declarative_permissions_test.php
php tools/check-class-imports.php
```

Rollback: Domain deaktivieren oder Document Root zurücksetzen und die neue Routenauswahl/Dateien gemeinsam zurücknehmen. Keine Datenbankänderungen rückgängig zu machen.

### Fallback über den Hauptrouter

Falls Apache/Plesk oder Nginx `/signatur/<email>` an den Haupt-Frontcontroller weiterleitet, greifen die ebenfalls öffentlich registrierten `/signatur`-Routen in `app/Http/routes.php`. Sie verwenden denselben Kontaktcontroller mit festem Basispfad `/signatur`. Bei einer WeConnect-Fehlerseite „Seite nicht gefunden“ diese Routendatei zusammen mit `SignatureContactController.php` und `SignatureContactRequest.php` aktualisieren. Der direkte Subdomain-Einstieg bleibt unverändert nutzbar. Die HTTP-Tests prüfen alle drei Routingvarianten mit Testdaten.

Abteilung, Bereich und organisatorische Rolle werden weder auf der öffentlichen Kontaktseite noch in der vCard ausgegeben. Die Zuordnungen in WeConnect bleiben erhalten; Position und Funktion werden weiterhin angezeigt.

### Direkter Download ohne Rewrite (17.09.2026)

Die Buttons rufen `<Basispfad>/index.php?contact=<URL-kodierte E-Mail>&download=1` auf. Derselbe PHP-Link ohne `download=1` zeigt den Kontakt an. Damit benötigen diese Aufrufe keine Umschreibung sprechender Kontaktpfade. Dies gilt auch für `https://signatur.wenzel-logistics.eu` mit Document Root `public/signatur`. Wenn Kontaktpfade HTTP 403 mit Kontakt-HTML liefern, muss zusätzlich die Fehlerseiten-/Rewrite-Konfiguration im Hosting geprüft werden; der direkte Einstieg behebt nicht diese Serverkonfiguration.

### SVG-QR-Code

In der ersten Spalte wird der Kontaktlink `https://signatur.wenzel-logistics.eu/<email>` als SVG-QR-Code angezeigt. Er wird lokal mit dem bestehenden `QrCodeRenderer` erzeugt und als SVG-Daten-URI eingebettet; keine weitere Route oder externe QR-API. Das Ziel bleibt auch bei Aufruf über die Hauptdomain die Signatur-Domain `.eu`. Voraussetzung sind die vorhandene Composer-Abhängigkeit `endroid/qr-code` und PHP-SimpleXML. Fehlt die QR-Unterstützung, bleiben Kontaktanzeige und Download nutzbar.

### Fußzeile und Version

Die Mandantenwebseite stammt aus `wenzel_company_contact_central_json.website` (Firmenkontakt-Einstellungen). Der Footer zeigt sie auch ohne ausgewählten Kontakt; fehlt eine gültige Website oder ist die Datenbank nicht verfügbar, entfällt der Link. Die separate Kontakttool-Version steht zentral in `SignatureContactService::TOOL_VERSION` (aktuell `1.2.1`) und wird als `Kontakttool v1.2.1` ausgegeben. Bei zukünftigen Kontakttool-Releases diese Konstante aktualisieren.

### Mandantenbranding ab 1.1.0

Das aktive Standardlogo (`branding_assets`, Schlüssel `main_logo`) wird aus `storage/branding/` gelesen und direkt eingebettet, ohne eigene Bildroute. Erlaubt: bereinigtes SVG sowie PNG/JPEG/WebP/GIF bis 5 MiB; außerhalb dieses Verzeichnisses liegende Dateien bleiben gesperrt. Fehlt ein gültiges Logo, greift `/logo.svg` im jeweiligen Basispfad. Einstellungen unter Administration → Design/Branding pflegen.

Übernommen werden `color_primary`, `color_background_dark`, `color_background_light`, `color_text`, `color_surface`, `font_family`, `button_primary_*` (Hintergrund, Text, Rahmen, Hover) und `button_focus_color`. Farben müssen sechsstellige Hexwerte sein; ungültige Werte erhalten Standardwerte. Die Schriftfamilie wird als CSS-Schriftliste übernommen, ohne externe Fonts nachzuladen. Firmenname aus zentralen Firmenkontaktdaten erscheint in Titel, Logo-Alternativtext und Footer. Tests: `php tests/signature_branding_test.php`.


### Zweite E-Mail-Adresse ab 1.2.1

Die Ansprechpartnerseite verwendet für Bearbeitung, „PDF, Foto & Signatur“, persönliche Verantwortlichkeiten und Ansprechpartnerliste den gemeinsamen Accordion-Stil. Kopfzeile und Chevron öffnen bzw. schließen den jeweiligen Bereich; per Tastatur sind Enter und Leertaste nutzbar. Beim Bearbeiten ist der Editor geöffnet, in der Listenansicht die Ansprechpartnerliste. Sprunglinks öffnen den Zielbereich automatisch, ebenso Formularfehler den betroffenen Eingabebereich. Mehrere Bereiche können gleichzeitig geöffnet bleiben.

Der Hinweis zur optionalen persönlichen Adresse steht als Tooltip am Info-Icon oberhalb des rechten Feldrands. Er erscheint bei Mausberührung, Tastaturfokus oder Antippen des Icons.

Im Personenformular stehen die beiden E-Mail-Felder in einer Zeile; Telefon und Mobil folgen gemeinsam in der nächsten Zeile. Auf schmalen Bildschirmen werden die Felder untereinander angezeigt.

Unter Administration → Ansprechpartner (`/admin/settings/contacts`) steht das optionale Feld **Zweite E-Mail-Adresse** zur Verfügung. Bei einer gemeinsam genutzten ersten Adresse hier die persönliche Adresse pflegen. Beide Felder werden beim Anlegen/Ändern validiert und in der Liste angezeigt sowie durch die Listensuche berücksichtigt. Migration `331_wenzel_contact_secondary_email.sql` ergänzt `wenzel_contacts.email_secondary` (VARCHAR(180), NULL erlaubt). Zusätzlich ergänzt die Ansprechpartnerverwaltung die Spalte bei Bedarf; öffentliche Seiten führen keine Schemaänderung aus. Vor Deployment Migration ausführen, wenn der Web-Datenbankbenutzer keine ALTER-Rechte hat.

Kontaktlinks bleiben `https://signatur.wenzel-logistics.eu/<email>` **ohne ID**. Die Adresse wird gegen `email` **oder** `email_secondary` geprüft, unabhängig von Groß-/Kleinschreibung. Ein einzelner aktiver, nicht gelöschter Treffer wird angezeigt. Bei mehreren Treffern (auch über beide Felder hinweg) bleibt die neutrale Nicht-verfügbar-Seite bestehen. Zwei gleiche Felder beim selben Ansprechpartner zählen nur als ein Treffer.

Beispiel: Anja und Justyna haben beide `sales@example.test` als erste Adresse; zweite Adressen sind `anja@example.test` bzw. `justyna@example.test`. Die persönlichen Links zeigen jeweils die richtige Person; `sales@example.test` bleibt mehrdeutig. QR-Code und Downloadlink bevorzugen die zweite Adresse, sonst die erste. Beide Adressen stehen auf der Kontaktseite und in der vCard (identische Adressen werden beim Export nur einmal ausgegeben). Der Download bleibt `index.php?contact=<email>&download=1` ohne `contact_id`. Die bisherige erste Adresse bleibt für bestehende Versand- und Angebotsabläufe unverändert.

Die kurzzeitig vorgeschlagene ID-Ergänzung ist zurückgenommen; entsprechende ID-Pfade werden nicht mehr ausgewertet. Bestehende eindeutige E-Mail-Links bleiben nutzbar. Tests: `php tests/contact_secondary_email_test.php`, `php tests/signature_contact_test.php`, `python3 tests/signature_contact_http_test.py`.

## Logo für Mail in den Markenmedien

Unter **Einstellungen → Design & PDF → Markenmedien** (`/system/settings/design#medien`) gibt es neben **Logo Standard** die weitere Version **Logo für Mail**. PNG und JPEG bis 5 MB sind erlaubt; Dateiendung und erkannter Bildtyp müssen zusammenpassen. Für helle und dunkle Mailansichten ein transparentes PNG mit heller Kontur um dunkle Schrift verwenden. Die beiden Vorschauen zeigen dasselbe Bild auf weißem und dunkelblauem Grund; sie simulieren keine automatische Farbumwandlung einzelner Mailprogramme. Der Upload erstellt keine Kontur und wandelt das Bild nicht um.

Nach dem Speichern in der Signaturverwaltung **Design: Logo für Mail** auswählen. Alternativ die im Markenmedien-Bereich angezeigte vollständige öffentliche URL in **Maileinstellungen → Allgemeine E-Mail-Signatur → Logo-URL** eintragen. Ist für die Angebotsfirma bzw. den Mandanten eine eigene Signatur-Logo-URL hinterlegt, hat diese weiterhin Vorrang; dort bei Bedarf dieselbe URL einstellen. Beim Rendern von Mail-Signaturen werden die bisherigen Standard-Logo-Adressen (`main_logo`, `main_logo_dark`, Public-/Portal-Logo und die bisherigen Mail-PNGs) automatisch auf die neue Mail-Variante aufgelöst. Gespeicherte Einstellungen und Standard-/Navbar-Logos der Oberfläche bleiben unverändert. Eigene Firmen-/Mandantenadressen und leere Logoangaben bleiben erhalten.

Der öffentliche Endpunkt `/asset/mail-logo` liefert ausschließlich die aktive Variante `main_logo_mail` aus `branding_assets` oder, solange keine Variante hinterlegt ist, das bisherige Mail-PNG. Dafür ist keine Anmeldung nötig. Die Datei liegt unter `storage/branding/logos/` und gehört in die bestehenden Branding-Backups. Kein neues Secret, kein externer Dienst und keine Migration erforderlich. Bearbeitung bleibt durch `settings.design` und CSRF geschützt. Der Endpunkt liefert einen Browsercache von fünf Minuten; Mailprogramme können Bilder länger zwischenspeichern. Bereits versendete Mails mit dieser Bildadresse können nach erneutem Laden das aktualisierte Logo anzeigen.

Die Erweiterung betrifft den bestehenden Bereich **Markenmedien**. Ist die alternative Mandanten-Designverwaltung aktiviert und leitet `/system/settings/design` weiter, bleibt der Bereich über `/system/settings/design?legacy=1#medien` erreichbar; mandanteneigene Designprofile werden nicht verändert.

Beim Deployment Controller/Service für Markenmedien und Bildabruf, `app/Http/routes.php`, `SignatureFieldService`, die Design-Views einschließlich `design-branding.php` und `design-mail-logo.php`, die Mail-Einstellungsview sowie `design-settings.css` (Version 3) und `design-settings.js` (Version 5) gemeinsam bereitstellen. Regressionen: `php tests/mail_logo_asset_test.php` und `node tests/design_mail_logo_browser_test.js` (isolierte SQLite-Datenbank, echter lokaler Multipart-Upload und Bildabruf, 1440/390 px). Noch nicht produktiv bereitgestellt.

Die automatische Auflösung gilt für die allgemeine Mail-Signatur, persönliche HTML-Signaturen (auch in Leadmails, Newslettern und WeMail) und den Mail-Platzhalter `{company.logo_url}`. Dafür `MailLogoService`, `MailSignatureService`, `SignatureTemplateService` und `OfferMailTemplateDataService` gemeinsam bereitstellen. Eine absolute Logo-Adresse eines anderen Hosts wird nicht anhand ihres Pfadnamens durch Wenzel-Branding ersetzt. Der Mailkopf bleibt separat konfigurierbar. Für die sichtbare Darkmode-Verbesserung muss die passende Grafik unter **Logo für Mail** hochgeladen sein; der Fallback ist weiterhin das bisherige Mail-PNG.
