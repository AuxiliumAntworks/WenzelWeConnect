# Unternehmensadressen verwalten

## Unternehmensliste nach Adresse filtern

Unter **Unternehmen → Suche & Filter** stehen PLZ, Ort, Land und Bundesland zur Verfügung. PLZ und Ort suchen nach Teilbegriffen in der Hauptadresse des Unternehmens; führende Nullen bleiben erhalten. Land wird über die gemeinsame Länder-Livesuche gewählt. Bundesländer/Regionen können auch ohne Land ausgewählt werden; nach einer Länderauswahl stehen nur passende Regionen zur Verfügung. Ein Länderwechsel entfernt eine nicht mehr passende Bundeslandauswahl. Unternehmen ohne zugeordnetes Bundesland erscheinen nur bei ungefilterter Bundeslandauswahl.

Die vier Filter werden miteinander und mit den bisherigen Filtern kombiniert. Livesuche, Sortierung, Alphabet, Seitenwechsel, gespeicherte Filter und **Ergebnis als Excel** übernehmen sie. **Suche zurücksetzen** entfernt sie wieder. Die Suche bezieht sich auf Unternehmensstammdaten, nicht auf zusätzliche Lade-/Lieferadressen.

Bereitstellung: `CustomerListService`, `AdminFilterRouteService`, `app/Views/customers/index.php` und `public/assets/admin/customer-list.js` (Version 3) sowie `public/assets/admin/mobile-entity-lists.css` (Version 15) gemeinsam ausliefern. Die Unternehmensebene der Filter liegt über den folgenden Aktionsbuttons, damit Auswahllisten anklickbar bleiben. Die vorhandenen Länder-/Bundeslandkataloge und `customers.region_id` werden genutzt; keine neue Migration oder Route.

## Routen im Register Adressen

Gespeicherte Unternehmensrouten stehen unter **Adressen**, unmittelbar nach der Adressliste. Der separate Reiter „Routen“ entfällt. Die Routen-Kachel in der Übersicht und bisherige Links mit `#customer-routes` oder `#customer-tab-routes` öffnen weiterhin diesen Bereich. Bei schmalen Fenstern bricht die Unternehmensregisterleiste um; horizontales Scrollen ist nicht erforderlich. Routenfunktionen und Berechtigungen bleiben unverändert.

## Einmalige Bereinigung inaktiver Unternehmen am 16.09.2026

Auf ausdrücklichen Auftrag wurden 15.019 inaktive Unternehmen ohne fachliche Nutzung samt zugehörigen UID-Prüfeinträgen, Umsatzdatensätzen und technischen Importbezügen entfernt. 420 inaktive Unternehmen mit Verknüpfungen blieben erhalten; aktive und gesperrte Unternehmen sowie fachliche Vorgänge wurden nicht verändert. Diese freigegebene Datenbereinigung erweitert nicht die reguläre Löschfunktion für Zusatzadressen.

Sicherungstabellen in `wenzel_db` mit Präfix `zz_cleanup_20260916_` enthalten die entfernten Zeilen und den vorherigen Stand der betroffenen UID-Prüfläufe. Nicht automatisch löschen oder als operative Importquelle verwenden. Schutzregeln, genaue Mengen, Validierung, SQL und Rücknahme sind im [Bereinigungsprotokoll](../_docs/bereinigung-inaktive-unternehmen-2026-09-16.md) dokumentiert. Erneute Quellimporte können gelöschte Unternehmen wieder anlegen; die Bereinigung ist keine dauerhafte Importsperre.

## Kundenanlage: UID oder Ausnahmegrund

Bei manueller Neuanlage über `/admin/customers/create` ist eine UID erforderlich. Liegt keine UID vor, muss unter **UID / Ausnahmegrund** genau eine der Kategorien **Kleinunternehmer**, **Verwaltungsorganisation** oder **Verein** gewählt werden. Die Wahl deaktiviert UID-Eingabe und Registerprüfung. Der Grund wird in `customers.uid_absence_reason` gespeichert und in den Kundenstammdaten angezeigt. Dies ist eine vom Benutzer angegebene Kategorie, keine automatische steuerliche Einstufung.

Das Backend prüft dieselbe Regel vor Upload und Kundenspeicherung; ein direkter POST umgeht sie nicht. Eingaben bleiben bei Ablehnung erhalten. Wird später eine UID ergänzt, wird der bisherige Ausnahmegrund gelöscht. Soll eine vorhandene UID entfernt werden, ist ein Grund erforderlich. Historische Kunden ohne UID und ohne dokumentierten Grund bleiben bearbeitbar, damit das Update die Stammdatenpflege nicht blockiert. Die Regeln betreffen den manuellen Formularablauf einschließlich Anlage aus dem Newsletter; Importabläufe werden nicht nachträglich umklassifiziert.

Voraussetzung ist Migration `326_customer_uid_absence_reason.sql`. Ohne die Spalte darf ein gewählter Ausnahmegrund nicht stillschweigend verloren gehen; die Speicherung meldet die fehlende Migration.

## Adressdubletten bei Neuanlage

Während der Eingabe von Straße, PLZ, Ort und Land erfolgt eine Suche in den Hauptadressen sowie sämtlichen vorhandenen Zusatzadressen (unter anderem Niederlassungen, Lade- und Lieferadressen). Eindeutige Treffer sperren die Neuanlage zusätzlich serverseitig vor dem Speichern. Die vorhandene Sperre für eine bereits verwendete UID bleibt bestehen.

Als eindeutig gilt eine übereinstimmende vollständige Adresse einschließlich Land und gleicher Kunden-/rechtlicher Firmenname beziehungsweise Name der Zusatzadresse. Firmen- und Straßenzusätze müssen ebenfalls übereinstimmen. Groß-/Kleinschreibung, Umlaute/Umschreibung, übliche Straßenabkürzungen und Länderaliase werden normalisiert. Unterschiedliche Hausnummern und numerische Einheiten wie `8/1`, `8-1` und `81` werden nicht gleichgesetzt. Bei gleicher Anschrift, aber abweichendem Firmennamen oder Zusatz erscheint lediglich ein Hinweis. Unvollständige Adressen liefern keine vermeintlich eindeutige Dublette.

Treffer verlinken zum bestehenden Unternehmen, bei Zusatzadressen zum Adressreiter, jeweils in einem neuen Fenster/Tab. Das aktuelle Formular und Eingaben bei abgelehntem Speichern bleiben erhalten. Die Suche berücksichtigt auch vorhandene inaktive Unternehmen; sie legt keine neuen Daten an und führt keine automatische Zusammenführung durch. Der POST-Endpunkt `/admin/customers/address-duplicates` benötigt `customers.edit` und CSRF. Die serverseitige Prüfung bleibt wirksam, wenn JavaScript oder die Livesuche ausfallen.

## Zusatzadresse löschen

Die Aktion **Adresse löschen** steht mit der Berechtigung `customers.edit` an drei Stellen zur Verfügung:

- Unternehmen → Adressen → jeweilige Zusatzadresse
- Zentrale Adressverwaltung unter `/admin/customer-addresses`
- Bearbeitung einer bestehenden Adresse

Nach Bestätigung wird eine nicht verwendete Zusatzadresse dauerhaft entfernt. Die Hauptadresse aus dem Unternehmensstamm wird darüber nicht gelöscht. Ein abgebrochener Bestätigungsdialog führt keine Aktion aus. Die Löschung erfolgt ausschließlich per POST mit CSRF-Prüfung und kontrolliert die Zugehörigkeit der Adresse zum angegebenen Unternehmen serverseitig.

## Verknüpfte Adressen

Verweise aus Angeboten, Ansprechpartnern, Leads, Routen, Kundenzugängen, externen Systemzuordnungen oder Import-/Buchungshistorie verhindern die Löschung. Die Rückmeldung nennt den betroffenen Bereich. Auch inaktive Zuordnungen werden geschützt. Fremdschlüssel mit `ON DELETE SET NULL` oder `CASCADE` dürfen keine historischen Bezüge unbemerkt entfernen. Zusätzlich werden ältere Adressverweise ohne Fremdschlüssel erkannt, insbesondere die Abhol-/Lieferadressen in `customer_request_access_tokens` und Adressen in `customer_routes`.

Vor einer erneuten Löschung die genannten Verknüpfungen fachlich prüfen und gegebenenfalls über ihre jeweilige Verwaltung korrigieren. Historische Adressen mit weiterhin benötigten Verweisen bleiben erhalten. Die Löschfunktion verschiebt keine Zuordnung auf die Unternehmenshauptadresse und verändert keine Umsatzdaten.

## Betrieb und Nachvollziehbarkeit

Die Funktion verwendet die bestehende Datenbankstruktur; es ist keine Migration erforderlich. Die Referenzprüfung liest Metadaten aus `information_schema.COLUMNS` und `information_schema.KEY_COLUMN_USAGE`. Fehler während der Prüfung führen zum Abbruch, nicht zu einer ungeprüften Löschung. Änderungen laufen in einer Transaktion; technische Fehler gehen an den bestehenden globalen Fehlermonitor.

Erfolgreiche Löschungen werden als `customer.address_deleted` mit dem vorherigen Adressstand im bestehenden Änderungsprotokoll erfasst. Es gibt für diese Funktion keinen Papierkorb. Auf Produktionsdaten wurden bei der Entwicklung keine Löschungen ausgeführt.
