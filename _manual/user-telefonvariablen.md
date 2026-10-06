# Benutzer-Telefonvariablen – 06.10.2026

Status: isoliert lokal geprüft; Paket im normalen Projektordner bereitgestellt. Nutzerupload und produktive Abnahme stehen aus.

## Verhalten und Umfang

- Einheitliche Einfügenamen: `{user.phone}` und `{user.mobile}`. Persönliche Signatur, zentrale Mail-Signatur, Angebots-/Kooperationstexte, Angebotsmails einschließlich Erinnerungen/Freigabemeldungen, Leadmails, Kontaktvorstellung, Benutzereinladung, Preisanfragen, Ausschreibungs-Ergebnis-/Einreichungsmails und Newslettertexte/-signatur.
- In persönlichen und Newsletter-Signaturen bleiben `{phone}` und `{mobile}` kompatible Aliase. Gespeicherte Vorlagen werden nicht migriert. Übrige Variablennamen bleiben erhalten.
- Angebotstexte behalten auf ausdrücklichen Nutzerentscheid den bisherigen Mobil-Ersatz für `{user.phone}` bei leerer Festnetznummer. `{user.mobile}` liefert separat Mobil. Persönliche Signaturen und neue Mailvariablen trennen die beiden Felder und lassen fehlende Werte leer.
- Angebots-/PDF-Texte verwenden weiterhin den zum Angebot gehörenden internen Kontakt. Mailtexte beziehen sich auf denselben Benutzer wie die bestehenden Benutzer-Variablen; bei Einladungen ist das der eingeladene Benutzer. Newsletter verwenden die bereits bestimmte Absenderidentität.
- Gemeinsamer `UserPhoneVariableService`: ausschließlich lesender Zugriff auf die persönlichen Signaturfelder, kein Schemaaufbau, keine Microsoft-Abfrage, kein Ersatz durch den aktuellen Sitzungsbenutzer. Mandanten-Angebotsmails verwenden ausschließlich die bereits autorisiert erfassten `user_values` ihres schreibgeschützten Snapshots.
- Keine Änderung an gespeicherten Telefonnummern, Microsoft-Feldzuordnungen, Empfängern, Rechten, Freigaben, Versandbedingungen oder historischen PDFs. Keine Migration, Aktivierung oder Echtmail.

## Bereitstellung

Die 19 Laufzeitdateien stehen mit SHA-256 und Reihenfolge in `user-telefonvariablen-upload.json`. Zuerst neue gemeinsame Klasse und `SignatureFieldService`, danach Renderer/Services und zuletzt Katalog/Views bereitstellen. Newsletter-JavaScript verwendet einen aktualisierten Inhalts-Hash in der Asset-URL.

18 vorhandene Laufzeitdateien wurden lesend mit dem Server verglichen. Eine während der Arbeit hinzugekommene parallele Erweiterung von `TenantOfferMailPreparation::within()` wurde erhalten und der zusammengeführte Stand erneut mit der vollständigen MariaDB-Regressionskette geprüft. Das Paket ersetzt keine anderen laufenden Auftragspakete. Beim üblichen „Upload Changed Files“ werden auch andere Änderungen aus der Git-Liste berücksichtigt; dieses Manifest filtert den Upload nicht.

Vor Upload vorhandene Dateien sichern. Rückweg über die zusammengehörigen gesicherten Dateiversionen unter Erhaltung paralleler Pakete; keine Datenbank oder Archive zurückspielen. Alte Platzhalter bleiben beim Vorwärtsbetrieb gültig; nach Einführung neuer Vorlagen würde ein Rückweg auf alten Code deren neue Platzhalter nicht mehr vollständig auflösen.

## Lokale Nachweise

- Speichern/erneutes Laden einer Vorlage, getrennte Werte und leere Felder, HTML-Escaping, alte Aliase, Benutzerauswahl ohne Sitzungs-Fallback und Trennung zweier Benutzer.
- Echte Datenaufbereitung für Lead, Kontaktvorstellung, Einladung, Preisanfrage und Ausschreibung; Newsletter-HTML-/Textausgabe und JavaScript-Vorschau.
- Angebotstext-/PDF-Ersetzung mit ein-/doppelten Klammern, Festnetz/Mobil-Ersatz, erfassten Kontakten und ohne zusätzliche Live-Abfragen.
- Vollständige lokale MariaDB-Angebotsworkflow-/Mailvorbereitungsregression: unterschiedliche gespeicherte Telefonnummern, PDF/Link/intern, Erhalt aller bisherigen Map-/Textwerte, Mandantengrenzen, Sysadmin, Kontosperre, Rollenentzug und schreibgeschützter Snapshot.
- Bestehende Signatur-, Mailtemplate-, Firmenvariablen-, Newsletter- und Katalogregressionen; PHP-Syntax und JavaScript-Syntax. Klassenimportprüfung bestanden.
- Jodit und gemeinsame `EditorVariableCatalogService`-/Variablenauswahl weiterverwendet. Lokaler Browser bei 1280 und 390 px: Einfügen, Mobil-Suche, Livevorschau, leere Werte, lange Namen und Feldrechte-Beschriftungen. Vorhandenes Markup/CSS bleibt unverändert. Keine CSS-Datei geändert.
- Grafikrichtlinien-Prüflauf: 468 bestehende Risikosignale im Gesamtrepository. Keine pauschale Designkonformitätsbehauptung. Vollseitenaufnahmen der Signatur-Einstellungen zeigen bereits im Bestandsvergleich eine breite Feldrechtetabelle und große Leerfläche; kein nebenläufiger Layoutumbau. Newsletter-Formular und Variablenhinweise zusätzlich bei 1280/390 px lokal aufgenommen; beide Nummern in der echten iframe-Livevorschau geprüft, neue Asset-URL ohne Hard-Reload geladen. Produktive Formularabnahme bleibt offen.

## Offen bis nach Nutzerupload

Zielsystem nach normalem Neuladen kontrollieren: neue Einfügenamen, beide Telefonnummern in persönlicher und zentraler Mail-Signatur, korrekt initialisierte Vorschau sowie neue Newsletter-Asset-URL. Produktive Angebots-/Mail-/Newsletter-Gesamtabnahme bleibt ausstehend; keine Testmails oder Änderungen operativer Datensätze ohne konkret autorisierten Testfall. Bereitstellung ist kein Uploadnachweis.
