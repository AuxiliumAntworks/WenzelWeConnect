# Fehlende Maut-Geodaten – Diagnose vom 28.10.2026

Die auf dem Screenshot gezeigte Route hat im Cache 168.016,5 m und 7.785,6 s. Die vollständige Geometrie mit 1.812 Punkten ist vorhanden. Die vier geprüften PHP-Dateien entsprechen dem bereitgestellten Stand. Beim Vergleich aller 2.038 Paketdateien waren 1.832 identisch und 206 nicht vorhanden, keine abweichend. Unter anderem fehlen `data/route-areas/boundaries/index.json` und `manifest.json`. Der direkte lesende Versionsaufruf auf dem Server ergibt deshalb `RuntimeException: Geodaten fehlen.`

Dies belegt einen unvollständigen Geodatenbestand als Ursache dieser Fehlermeldung. Warum diese Dateien nicht übertragen wurden, wurde nicht festgestellt; kein Ausschluss durch die gelesenen SFTP-ignore-Regeln. Ein eventuell noch laufender Upload wurde nicht als Ursache behauptet.

Die unverändert heruntergeladene betroffene Cachegeometrie lokal mit vollständigen Daten ausgewertet: Belgien/Flandern 52.245 m, Niederlande 115.772 m, Summe 168.017 m nach Meterrundung; keine unzugeordneten Anteile. Keine neue externe Routenberechnung und keine Änderungen an operativen Daten. Die rohe Cachegeometrie liegt ausschließlich im privaten Diagnoseverzeichnis und ist nicht Teil dieses Pakets.

## Konkrete Reparatur

`fehlende-geodaten.zip` enthält ausschließlich die 206 beim Abgleich fehlenden Dateien an ihren vorgesehenen relativen Pfaden. Alle Originaldateien liegen bereits im normalen Projektordner. ZIP-Inhalt und Quelldateien gegen das bestehende Uploadmanifest geprüft; Einzelhashes in `pruefung.json`. Keine PHP-/JS-/Einstellungsänderung, keine Migration, kein Löschen des Routencaches.

ZIP lokal entpacken und den Inhalt unter Erhaltung der Pfade in das WeConnect-Projektverzeichnis auf dem Server hochladen. Datenkacheln und Index vor dem Grenzmanifest übertragen. Bei parallelem Upload vorhandene Dateien vorher erneut prüfen; identische Dateien überspringen, abweichende nicht überschreiben. Anschließend Vollständigkeit/Hashes prüfen und die Route erneut berechnen. Der bestehende Code wertet die gespeicherte Geometrie bei zuvor fehlender Aufteilung neu aus; ein Löschen gespeicherter Kundenrouten ist nicht erforderlich.

## Ausgeführte Reparatur nach ausdrücklicher Freigabe

Der Nutzer hat ausdrücklich zugestimmt: „Ja, fehlende Geodatendateien ergänzen“. Danach ausschließlich die 206 freigegebenen fehlenden Dateien per exklusiver Neuanlage ergänzt; vorhandene Dateien nicht überschrieben. Alle Quelldateien waren zuvor lokal vorhanden und geprüft. Kein PHP-/JS-/Konfigurations- oder Datenbank-Schreibzugriff.

Abschließender Serververgleich: alle 2.038 Paketdateien stimmen per SHA-256 mit dem geprüften lokalen Stand überein, keine fehlend oder abweichend. Direkte serverseitige Auswertung der vorhandenen Cachegeometrie erfolgreich: Belgien/Flandern 52.245 m, Niederlande 115.772 m, keine Reststrecke. Die Cacheantwort ist vor/nach identisch; keine gespeicherte Route verändert. Nachweise: `upload-protokoll.json` und `server-nachpruefung.json`.

Die bereits geöffnete Browseransicht aktualisiert sich dadurch nicht von selbst. Im Streckenwerkzeug erneut „Straßenentfernung berechnen“ auslösen; der bestehende Ablauf wertet die gespeicherte Geometrie neu aus. Produktive Browserabnahme nach dieser Benutzeraktion bleibt offen. Eine serverseitig erfolgreiche Analyse wurde nicht als bereits geprüfte Browserdarstellung ausgegeben.
