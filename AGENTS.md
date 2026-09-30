# Repository-Anweisungen

## Globale Sysadmin-Berechtigung

- Ein aktiver globaler Sysadmin hat generell Vollzugriff auf alle Bereiche, Funktionen und Datensätze aller Mandanten. Zusätzliche Einzelrechte, Mandantenmitgliedschaften, Verwaltungsdelegationen, Objektzuordnungen oder persönliche Verweigerungen dürfen diesen Zugriff nicht einschränken. Das gilt auch für neue Funktionen.
- Die gemeinsame Live-Prüfung `App\Auth\SysadminAccess` verwenden; `Auth::isSysadmin()` und `TenantAdministrationAuthority` bauen darauf auf. Bei SQL-basierten Datenfiltern die globale Berechtigung im selben Abfragestand berücksichtigen. Keine fest hinterlegten Benutzer-IDs, dauerhaften Hilfsgrants oder automatisch angelegten Mitgliedschaften.
- Kontoaktivität und Rollenentzug bei jedem Zugriff prüfen, beim Schreiben innerhalb der Transaktion erneut. Superadmin und andere Rollen erhalten durch diese Regel keine zusätzlichen Rechte.
- Vollzugriff betrifft Berechtigungen. Anmeldung/Geräteprüfung, bewusst gewählte Rollenansicht/Impersonation, CSRF, signierte Formulare, gültige Mandanten-/Datensatzbezüge, technische Betriebsfreigaben sowie fachliche Zustands-, Freigabe- und Integritätsprüfungen bleiben wirksam. Der Sysadmin darf jeden freigegebenen Bereich im passenden Kontext verwenden und alle Mandanten administrieren; technisch abgeschaltete Abläufe werden dadurch nicht automatisch aktiviert.
- Neue oder geänderte Zugriffspfade mit Sysadmin ohne Einzelgrant/Mitgliedschaft, normalem Benutzer, gesperrtem Konto und Rollenentzug absichern. Anzeige, direkter Aufruf und Speichern müssen dieselbe Regel verwenden.

## Änderungsumfang und Bestandsschutz

- Bei jeder Umstellung – einschließlich Mandantenfähigkeit, Migrationen, Refactorings, Sicherheits- und Backendänderungen – bleibt das bestehende Design unverändert. Eine Designänderung ist dabei nur zulässig, wenn sie notwendig ist und der Nutzer sie vor der Umsetzung ausdrücklich genehmigt hat. Technische Notwendigkeit allein ist keine Genehmigung.
- Vor einer solchen Ausnahme Ursache, betroffene Ansichten, konkreten Änderungsumfang und vorgeschlagene Lösung erläutern; bis zur ausdrücklichen Genehmigung keine Designänderung umsetzen. Dies gilt auch für Angleichungen an das Designsystem. Bestehendes Layout, Navigation, Beschriftungen, sichtbare Informationen und Bedienabläufe erhalten.
- Bestehende Funktionen, Navigation, Einstellungen und Abläufe erhalten. Nur die vom Nutzer ausdrücklich beauftragten Änderungen durchführen.
- Keine beiläufigen Umbauten, Umbenennungen, Verschiebungen oder Entfernungen bestehender Funktionen oder Menüpunkte.
- Für Änderungen außerhalb des beauftragten Umfangs vorher nachfragen. Architekturregeln sind kein Auftrag für zusätzliche fachliche oder visuelle Umbauten.

## Verbindliche Layoutprüfung bei jeder Oberflächenbearbeitung

Diese Regel gilt projektweit für neue und bestehende Seiten, Formulare, Komponenten und Ausgaben, sobald eine Änderung Darstellung, Anordnung oder Bedienung berührt – auch bei kleinen Korrekturen und fachlichen Erweiterungen.

- **Vor der Umsetzung** die einschlägigen Abschnitte von `_docs/grafik-und-designregeln.md` lesen und die betroffenen Bereiche mit den dort genannten Referenzmustern sowie vorhandenen globalen Komponenten vergleichen. Nicht erst auf einen Hinweis des Nutzers warten. Bestehende lokale Darstellung allein ist kein Nachweis der Richtlinienkonformität.
- Insbesondere Position und Reihenfolge von Navigation und Buttons, Seitenkopf, Formularaktionen, Abstände, Größen, Farbsemantik und Verhalten auf Desktop und Mobilgeräten prüfen. Rücksprünge im gemeinsamen Seitenkopf über `page_back_action()` und die bestehende Header-Komponente umsetzen; keine frei gewählte Ersatzposition oder zusätzliche doppelte Rücksprungaktion ergänzen.
- **Abweichungen aktiv ansprechen:** Vor einer betroffenen Umsetzung die konkrete Stelle, die einschlägige Richtlinie mit Dateipfad/Abschnitt und die vorgeschlagene konforme Lösung nennen. Nicht stillschweigend eine Ausnahme einführen oder eine Abweichung übernehmen.
- Eindeutig richtlinienkonforme Anpassungen innerhalb des beauftragten Umfangs selbstständig ausführen. Widerspricht der gewünschte Aufbau einer Richtlinie, sind Vorgaben mehrdeutig oder widersprüchlich, fehlt ein passendes gemeinsames Muster oder erfordert die Korrektur zusätzliche Änderungen außerhalb des Auftrags, **vor diesem Teil der Umsetzung gezielt rückfragen**. Die Rückfrage benennt Konflikt, empfohlene Lösung und relevante Alternative. Unabhängige beauftragte Arbeit fortsetzen.
- Bereits ausdrücklich vereinbarte Abweichungen beachten; nicht erneut um dieselbe Entscheidung bitten. Neue ausdrücklich gewählte Ausnahmen mit Umfang und Begründung im selben Arbeitspaket dokumentieren. Die Richtlinie nicht eigenmächtig ändern, um eine Implementierung nachträglich zu rechtfertigen.
- Bestandsschutz gilt weiterhin: Die Prüfung des betroffenen Bereichs ist kein Auftrag zum Umbau unbeteiligter Seiten oder Funktionen. Dort bemerkte Abweichungen melden und vor zusätzlichen Änderungen klären.
- **Nach der Umsetzung** die betroffene Darstellung auf Desktop und Mobilgeräten visuell prüfen und die einschlägigen technischen Prüfungen aus der Richtlinie durchführen. Relevante Zustände, lange Inhalte, Berechtigungen und vorhandene Abläufe berücksichtigen. Nicht durchgeführte Prüfungen und offene Abweichungen ausdrücklich nennen; keine ungeprüfte Richtlinienkonformität behaupten.
- Im Abschluss knapp berichten, welches gemeinsame Muster verwendet und wie die Darstellung geprüft wurde; erforderliche Dokumentation und `_manual/CHANGELOG.md` aktualisieren.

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
