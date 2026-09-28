# Repository-Anweisungen

## Änderungsumfang und Bestandsschutz

- Bestehende Funktionen, Navigation, Einstellungen und Abläufe erhalten. Nur die vom Nutzer ausdrücklich beauftragten Änderungen durchführen.
- Keine beiläufigen Umbauten, Umbenennungen, Verschiebungen oder Entfernungen bestehender Funktionen oder Menüpunkte.
- Für Änderungen außerhalb des beauftragten Umfangs vorher nachfragen. Architekturregeln sind kein Auftrag für zusätzliche fachliche oder visuelle Umbauten.

## Einheitliche Einstellungsnavigation

- Die Einstellungsübersicht `/system/settings/offers` ist die verbindliche Referenz für das Einstellungsmenü auf Desktop und Mobilgeräten.
- Menü und Übersicht müssen für denselben Benutzer und Mandanten dieselben Einträge, Ziele, Bezeichnungen, Gruppen und Reihenfolgen enthalten. Keine separaten Auslassungen oder Zusatzfilter im Menü.
- Den gemeinsamen `SettingsNavigationCatalog` und dieselbe Mandantenaufbereitung verwenden. Änderungen durch einen Vergleich von Übersicht und beiden Menüvarianten absichern.

## Globale Firmenauswahl

- Die Livesuche gilt ebenso für Kunden-Ansprechpartner und interne Wenzel-Ansprechpartner/Verantwortliche. Namen und verfügbare Kontaktangaben müssen durchsuchbar sein; Kundenkontakte bleiben auf den gewählten Kunden und interne Empfänger auf die jeweils zulässigen Personen beschränkt.

- Jede Auswahl eines Kunden oder Unternehmens erfolgt als Livesuche im Stil der Lead-Erfassung: Suchfeld, Livesuche-Kennzeichnung, Treffer mit Firmenkürzel und Metadaten sowie markierte Auswahl mit Entfernen-Funktion.
- Für neue oder überarbeitete Auswahlen die gemeinsame Komponente `public/assets/admin/company-picker.js` und `.css` verwenden. Keine separaten Suchbuttons oder einfachen Firmendropdowns ergänzen.
- Fachliche Suchendpunkte, Berechtigungen, zulässige Kandidaten und abhängige Ansprechpartner-/Adressauswahlen beibehalten; eine visuelle Vereinheitlichung darf den auswählbaren Datenumfang nicht erweitern.

## Verbindliche Architekturregel: Monolith nicht erweitern

Diese Regel gilt repositoryweit und für jede neue Funktion, Weiterentwicklung sowie fachliche Fehlerbehebung:

- Keine neue Route, Geschäftslogik, Datenbankabfrage, Formularverarbeitung oder fachliche HTML-/JavaScript-Ausgabe in `public/index.php` ergänzen.
- Die unter `app/Services/RouteHandlers/` liegenden Übergangs-Handler dürfen nicht um neue Fachlogik erweitert werden. Muss ein dort vorhandener Ablauf weiterentwickelt werden, ist der betroffene Teil zuerst in einen benannten Controller, Service und gegebenenfalls eine View unter `app/` auszulagern.
- Neue HTTP-Pfade ausschließlich deklarativ in `app/Http/routes.php` mit expliziter Zugriffsregel registrieren.
- Controller koordinieren Request und Response; Geschäfts- und Integrationslogik gehört in Services; Darstellung gehört in Views beziehungsweise klar abgegrenzte Frontend-Assets.
- Gemeinsam verwendete Logik nicht in neue globale Funktionen des Frontcontrollers schreiben, sondern in wiederverwendbare Klassen unter `app/` verschieben.
- Jede Weiterentwicklung benötigt zur neuen Struktur passende Regressionstests. Bestehende Tests dürfen nicht wieder auf fachliche Route-Blöcke in `public/index.php` ausgerichtet werden.

Ausnahmen sind ausschließlich technisch notwendige Änderungen am frühen Bootstrap, an Sicherheitsheadern oder an der Router-Initialisierung. Eine solche Ausnahme darf keine Fachlogik enthalten und muss im selben Arbeitspaket in `_manual/CHANGELOG.md` begründet werden.

## Betriebshandbuch pflegen

Bei jeder Änderung mit Auswirkungen auf Betrieb, Administration oder Übergabe muss im selben Arbeitspaket die Dokumentation unter `_manual/` aktualisiert werden.

Das gilt insbesondere für:

- Servertools, PHP-Erweiterungen, Webserver, Pfade und Dateirechte
- `.env`-Schlüssel, Secrets, Verschlüsselung und Authentifizierung
- Microsoft Entra/Graph/Exchange, Shared Mailboxes, Kalender und OneDrive
- Cronjobs, Webhooks, Backups, Restore und Monitoring
- Deployment, Migrationen, externe Dienste und Datenimporte
- neue Adminbereiche, Rollen oder Notfallabläufe

Immer auch `_manual/CHANGELOG.md` ergänzen. Keine echten Secrets, Tokens, Kennwörter oder personenbezogenen Zugangsdaten dokumentieren. Bei neuen externen Runtime-URLs zusätzlich `_docs/externe-quellen.md` aktualisieren.

## Globaler Accordion-Stil

- Aufklappbare Inhaltsbereiche verwenden verbindlich die globale Komponente `wc-accordion` aus `public/assets/design-system/wc-design-system.css`: hinterlegter Kopf, fachliches Icon, Titel und Chevron sowie ein abgesetzter Inhaltsbereich.
- Referenz sind `/system/settings/design-system#akkordeon` und die Ansprechpartnerseite `/system/settings/contacts`. Die vollständigen Vorgaben stehen in `_docs/grafik-und-designregeln.md` unter „Akkordeons“.
- Für neue und im Auftrag überarbeitete Akkordeons die gemeinsame Struktur `wc-accordion__summary`, `wc-accordion__icon`, `wc-accordion__title`, `wc-accordion__chevron` und `wc-accordion__body` verwenden. Keine seitenlokalen Ersatzstile oder pauschale Umformatierung aller `details`-Elemente; Auswahlelemente wie Tag-Picker bleiben eigenständige Komponenten.
- Bestehende Öffnungszustände, Sprungziele, Formularvalidierung und Bedienabläufe erhalten. Die Designvorgabe ist kein Auftrag, unbeteiligte Bestandsseiten oder fachliche Accordion-Logik umzubauen.

## Globale Länderauswahl

Länderauswahlen als Livesuche mit `country-select.js` umsetzen. Fachlich erlaubte Länderoptionen beibehalten; abweichende Feldnamen mit `data-country-select="1"` markieren. Programmatische Änderungen am Länderwert müssen ein `change`-Ereignis auslösen.

## Globale Länderanzeige in Adressen

- Länder in Adressausgaben ausschreiben, z. B. „Österreich“ statt „AT“; keine zusätzlichen ISO-Kürzel in der Ausgabe. Für PHP-Ausgaben `App\Services\CountryDisplayService::name()` bzw. die darauf aufbauende Kataloganzeige verwenden.
- Gespeicherte Werte, Formularwerte, Filter und Schnittstellen behalten ISO-Codes. Freie Straßen- und Adresstexte nicht pauschal ersetzen.
