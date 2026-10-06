# Firmenlogo mit Breitenangabe in der allgemeinen Mail-Signatur

Stand 06.10.2026: isoliert umgesetzt und lokal geprüft; Dateien im normalen Projektordner zum Nutzerupload bereitgestellt. Noch kein Upload und keine produktive Abnahme.

## Verwendung

In **Maileinstellungen → Allgemeine E-Mail-Signatur → Signatur-Text**:

- `{company.logo_url:100}` zeigt das Firmenlogo mit 100 px Breite. Die Höhe bleibt proportional. Andere ganze Breiten von 1 bis 2000 px und doppelte Klammern werden unterstützt.
- Auf schmalen Bildschirmen wird die Breite auf den verfügbaren Platz begrenzt.
- `{company.logo_url}` ohne Breite bleibt eine URL. Bestehende Vorlagen werden nicht automatisch umgeschrieben.
- Die Variablenauswahl dieses Signaturfelds enthält „Firmenlogo (Breite in px)“. Die Bildvariante wird hier als Textplatzhalter eingefügt, nicht als `src`-Attribut. Andere Vorlagenfelder erhalten mit diesem Paket keine neue Bildsyntax.

Das ausdrücklich zugeordnete anbietende Unternehmen behält sein eigenes Logo. Fehlt es, verwendet die Variable das „Logo für Mail“ aus dem wirksamen Designprofil des Nachrichtenmandanten. Ein Angebotsmandant hat Vorrang vor einem Mailkontext; der Browser-Arbeitsmandant wird nicht verwendet. Eine allgemeine Signatur ohne Angebot berücksichtigt den ausdrücklichen Mailkontext. Die Vorschau mit `tenant=1` ist damit eindeutig dem Mandanten 1 zugeordnet.

Bei aktivem `TENANT_DESIGN_PARAMETERS` gelten bestehende Grundwertvererbung und eigene Werte einschließlich ausdrücklich leerer Logos. Ohne aktivierte Designprofile verwendet nur der durch die vorhandene Bindung ermittelte Wenzel-Eigentümer den bisherigen öffentlichen Mail-Logo-Endpunkt. Es gibt keine fest codierte Mandanten-ID und keinen Wenzel-Ersatz für fremde Mandanten. Fehlende Logos ergeben kein defektes Bild. Ein bereits automatisch eingefügtes identisches Firmenlogo wird bei Verwendung der Bildvariable nicht verdoppelt.

## Technischer Umfang und Upload

Die elf Laufzeitdateien aus `mail-signatur-logobreite-upload.json` gemeinsam hochladen. Zuerst die beiden neuen Klassen und die erweiterten Hilfsdienste, danach deren Aufrufer und die View übertragen. Vorher die neun bisherigen Serverdateien sichern. Die Ausgangsdateien wurden vor Bereitstellung per SFTP ausschließlich lesend mit dem Server verglichen; sie stimmten mit der lokalen Basis überein. Bei späterem Upload zwischenzeitliche Serveränderungen abgleichen.

Keine Migration, zusätzliche Aktivierung oder CSS-/JavaScript-Datei erforderlich. Vorhandene Betriebsflags bleiben unverändert. Testdateien und lokale Vorschauhilfen gehören nicht auf den Produktivserver.

Der bestehende öffentliche Pfad `/asset/mail-logo` unterstützt zusätzlich einen expliziten `tenant`-Parameter. Er liefert ausschließlich das effektive PNG-/JPEG-Mail-Logo, niemals andere Designmedien, frei gewählte Dateipfade oder beliebige Asset-Hashes. Ein unbekannter/ungültiger Mandant, Grundwertprofil oder fehlendes Logo liefert 404. Das Asset wird mit SHA-256 geprüft; die generierte Bild-URL enthält seinen Inhalts-Hash als Version. Die übrigen Designmedien bleiben in den bestehenden geschützten Abrufwegen.

Bildmarkup entsteht erst nach der bestehenden Editor.js-Bereinigung und ausschließlich aus Textknoten. Attribute, Skripte und Styles werden nicht durch Bildmarkup ersetzt. Als Quelle sind HTTP-/HTTPS-Adressen ohne eingebettete Zugangsdaten erlaubt. Der bestehende Signaturrahmen, Editor.js, Formularaufbau und alle Speicher-/Berechtigungsprüfungen bleiben erhalten. Die notwendige Größenangabe verwendet die bestehende Inline-Ausgabeform für HTML-E-Mails.

## Nachweise und offene Abnahme

- Synthetische SQLite-Regression: Breiten, Alias, proportionaler Stil, Editorbereinigung, deaktivierte Signatur, Firmenlogo-Vorrang, keine doppelte Ausgabe, Grundwertvererbung, explizit leerer Wert, fremder Arbeitsmandant, ausdrücklicher Mailkontext, Angebotszuordnung und ungültige Quellen.
- Bestehende Mail-Logo-, Unternehmensvariablen-, Controller- und Hintergrundregression bestanden. Der alte Mail-Logo-Test initialisiert den Newsletter-Dienst nun mit seiner Testdatenbank statt mit einem uninitialisierten PDO-Feld.
- Lokaler HTTP-Test: PNG-Inhalt und MIME-Typ für gültigen Mandanten; 404 für fehlendes Logo, unbekannten Mandanten, Grundwertprofil und Array-Parameter.
- Echte Mail-View lokal mit synthetischen Daten bei 1440 und 390 px visuell geprüft. 100 px ergibt gemessen 100 × 21,26 px bei einem Bild von 842 × 179 px. Eine gewünschte Breite von 320 px reduziert sich mobil proportional auf die verfügbaren 256 px. Editor und Vorschau initialisiert; leeres Logo ohne defektes Bild geprüft. Bestehende Formularanordnung erhalten.
- PHP-Syntax und Design-System-Audit bestanden. Der Grafikrichtlinien-Scan enthält ausschließlich bereits im Projekt vorhandene Warnungen, keine neuen Treffer durch dieses Paket. Unbeteiligte Bestandsabweichungen wurden nicht umgestaltet.

**Offen:** Nutzerupload, normales Neuladen im Zielsystem, Einfügen/Speichern von `{company.logo_url:100}` in der gewünschten Signatur und anschließende produktive Sichtprüfung. Der bisher gespeicherte einfache URL-Platzhalter wird nicht automatisch ersetzt. Es wurde keine operative Signatur gespeichert und keine E-Mail versendet. Darstellung in echten Mailclients einschließlich Outlook noch nicht geprüft.

**Rückweg:** Die gesicherten neun Bestandsdateien gemeinsam zurückspielen; die beiden neuen Klassen dürfen unbenutzt liegen bleiben. Keine Datenbank zurücksetzen. Falls inzwischen die neue Bildsyntax gespeichert wurde, bleibt ihr Text erhalten; beim Rückweg würde die alte Version ihn wörtlich anzeigen und die Signatur müsste gezielt angepasst werden.
