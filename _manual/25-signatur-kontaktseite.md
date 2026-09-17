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

Die Startseite und das Logo benötigen keine Datenbankverbindung. Ein Datenbankfehler beim Kontaktabruf liefert eine neutrale 503-Seite, ohne Zugangsdaten oder SQL auszugeben. Fehlerklasse wird im PHP-Fehlerprotokoll erfasst. Die Abfragen sind nur lesend; der öffentliche Aufruf führt keine Schema-Reparaturen oder Microsoft-Abfragen aus.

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
