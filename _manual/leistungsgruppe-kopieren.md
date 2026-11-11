# Leistungsgruppe über den Schreibtisch in ein anderes Angebot kopieren

Stand: 10.11.2026 · Status: lokal geprüft, im Projektordner bereitgestellt, **nicht hochgeladen**, nicht produktiv abgenommen.

## Bedienung

1. Im Quellangebot steht im Kopf jeder Leistungsgruppe (Zeile der Gruppe in „Angebotsbausteine“) das Schreibtisch-Plus mit dem Tooltip „Leistungsgruppe anheften“. Das funktioniert auch bei freigegebenen, versendeten oder anderweitig gesperrten Angeboten. Das Plus legt die Gruppe als Karte „Leistungsgruppe“ auf „Mein Schreibtisch“: Titel, Kundennummer, Kunde, Angebotsnummer. Ein Klick auf die Karte öffnet das Quellangebot an der Gruppe.
2. Im Zielangebot zeigt die Karte „In dieses Angebot einfügen“. Nach der Bestätigung „Leistungsgruppe „…“ als neue Gruppe am Ende dieses Angebots einfügen?“ wird die Gruppe als **neue Leistungsgruppe am Ende** eingefügt. „Abbrechen“ sendet nichts.
3. Die Karte bleibt danach auf dem Schreibtisch. Dieselbe Gruppe kann in weitere Angebote eingefügt werden. Entfernen wie bisher über das ×.

Das Einfügen wird nur angeboten, wenn ein bearbeitbares Angebot geöffnet ist. Gemeint ist die eigene Seite oder ein Angebot im rechten Detailbereich. Bei gesperrten Angeboten (Status In Prüfung, Warte auf Freigabe, Gesendet usw., Zustellung/Download) gibt es keine Einfügen-Schaltfläche. Der Server lehnt das Einfügen dort ebenfalls ab.

Im Gruppenkopf entfällt das Verschieben-Symbol („Leistungsgruppe verschieben“). Gruppen werden weiter über den Griff am Zeilenanfang verschoben: ziehen oder Enter, wobei Enter den bisherigen Verschieben-Dialog öffnet. Das Symbol „Gruppe zuordnen“ an einzelnen Bausteinen bleibt unverändert.

## Was kopiert wird (Nutzerentscheidungen 10.11.2026)

- **Aktueller Stand beim Einfügen**, nicht der Stand beim Anheften. Der Schreibtisch speichert nur den Verweis (Typ `service_group`, ID der Gruppe).
- Die Gruppe selbst (Titel, Leistungsart, Inhalt, Daten, Bearbeitungsstatus) und alle aktiven Bausteine der Gruppe samt Inhalt, Werten (`data_json`), Status und Bedingungskennzeichen.
- Frachtdaten der Gruppenbausteine: Tarifzeilen, Frachtmatrizen samt Zeilen und Zellen sowie Preisanpassungen. Alle Verweise werden auf die neuen IDs umgeschrieben. Die Produktivdaten wurden am 10.11.2026 lesend geprüft: Alle 11.201 Tarifzeilen sowie alle Matrixzellen und Preisanpassungen hängen am eigenen Baustein. Es gibt keine angebotsweiten Frachtzeilen.
- **Nicht** kopiert werden angebotsweite Zuordnungen: Ansprechpartner, Orte, Kundenkontakte, Disponenten, Preisanfragen.
- Interne Bausteinverweise in den Daten (`logistics_child_ids`, `contact_child_ids`, `block_instance_id`, `structure_parent_id`) werden auf die kopierten Bausteine umgeschrieben. Verweise auf Bausteine außerhalb der Gruppe entfallen, weil es sie im Zielangebot nicht gibt. Eine übernommene manuelle Gruppenposition (`offer_manual_order`) wird an der neuen Gruppe entfernt, damit sie am Ende steht. Die Reihenfolge innerhalb der Gruppe bleibt erhalten.
- Das Quellangebot bleibt unverändert.

## Prüfungen beim Einfügen

Alle Prüfungen laufen serverseitig in der Transaktion der bestehenden Gruppenmutation (`OfferServiceGroupService`, Aktion `copy_group`) mit Revisionsprüfung und Ereignis in `offer_service_group_events`.

- Zielangebot: dasselbe Bearbeitungsrecht und dieselbe Sperrregel wie jede andere Gruppenänderung. Im Mandantenpfad gelten signierter Formularbezug, CSRF und eine erneute Rechteprüfung am Ende.
- Quelle: Das Quellangebot muss für den Benutzer lesbar sein (Mandantenpfad: Angebots-Objektrechte „Ansehen“; Wenzel-Pfad: `offers.view`, Sysadmin über `SysadminAccess`). Es darf nicht im Papierkorb liegen und muss **zum selben Mandanten** gehören. Die Quelle muss eine aktive Leistungsgruppe sein.
- Bausteine (Nutzerentscheidung: nichts einfügen und eine Meldung mit den Bausteinen): Baustein in der Bibliothek inaktiv, passt nicht mehr zur Leistungsart, ist für die anbietende Firma des Zielangebots nicht zulässig (einschließlich der Intermodal-Kombinationsregel mit den vorhandenen Bausteinen) oder Tarif/Zonenmodell/Vorlage ist für den Mandanten nicht freigegeben. Die Meldung erscheint auf der bestehenden Fehlerseite der Leistungsgruppen mit „Zurück zum Angebot“.

## Technik

- Neu: `app/Services/OfferServiceGroupCopy.php`.
- Geändert: `OfferServiceGroupService` (Aktion `copy_group`), `TenantOfferServiceGroupController` (Aktion zugelassen), `WorkspaceEntityService` und `WorkspaceController` (Eintragsart „Leistungsgruppe“: nur als Verweis aufgelöst, nicht in Suche oder „Heute dran“; Angebotslesefilter und Papierkorbausschluss wie bei Angeboten), `workspace.js`/`.css` (Plus im Gruppenkopf, Karte, Einfügen, Detailbereich), `offers/show.php` und `offers/service-groups/row-actions.php` (Plus statt Verschieben-Symbol im Gruppenkopf).
- Keine neue Route, keine Migration, keine `.env`-Änderung. Asset-Versionen kommen automatisch über die Dateizeit (`WorkspaceRenderer`).
- Performance: je Einfügen eine Abfrage für die Quellgruppe, eine für ihre Bausteine, eine je Frachttabelle (`IN`-Liste der Gruppenbausteine), ein Bibliotheks-Batch und ein Firmen-Batch, dazu je kopierter Zeile ein Insert. Der Aufwand wächst nur mit der Gruppengröße, Schleifen ohne Bezug zur Gesamtmenge gibt es nicht. Der Schreibtisch löst einen Gruppenverweis mit einer Abfrage auf (`LIMIT 1`).
- NIS2/Zugriff: keine neuen Rechte. Quelle und Ziel werden je Vorgang frisch gegen die bestehenden Objekt-/Mandantenfilter geprüft. Die Mandantentrennung bleibt erhalten (kein mandantenübergreifendes Kopieren, Tariffreigaben werden geprüft). Protokolliert wird über das bestehende Gruppenereignis mit Quellangebot, Quellgruppe und neuen IDs.

## Tests (lokal, synthetisch)

- `php tests/tenant_offer_service_group_copy_mariadb_test.php`: isolierte MariaDB, alle bestehenden Mandanten-Gruppenfälle und zusätzlich die Kopie mit Inhalten, Werten und Frachtdaten. Geprüft werden: Position am Ende, wiederholtes Einfügen, Sperre, fremder Mandant, Papierkorb, Baustein statt Gruppe, inaktiver Baustein, nicht freigegebener Tarif, fehlendes Bearbeitungsrecht (jeweils ohne Teiländerung), Schreibtischeintrag (Auflösung, nicht in Suche/Tagesübersicht, Papierkorb) und der Wenzel-Pfad. Gegenprobe: Mit ausgebauter Tarifprüfung schlägt der Test fehl.
- `node tests/offer_service_group_copy_browser_test.js` (mit `PLAYWRIGHT_CHROMIUM_EXECUTABLE`, optional `GROUP_COPY_BASE_ROOT` und `GROUP_COPY_VISUAL_DIR`): echter Ausschnitt aus `show.php` und echter `workspace.js` bei 1440 und 390 px. Geprüft werden: Plus im Gruppenkopf (bearbeitbar und gesperrt), kein Verschieben-Symbol im Gruppenkopf, „Gruppe zuordnen“ an Bausteinen vorhanden, Karte mit Einfügen (Klickfläche ≥ 44 px, innerhalb des Schreibtischs), Abbruch sendet nichts, POST `copy_group` mit Formularbezug, gesperrt ohne Einfügen, Einfügen in ein Angebot im rechten Detailbereich, kein horizontaler Überlauf, keine Skriptfehler.
- Regression unverändert gegenüber dem Ausgangsstand: Workspace- und Leistungsgruppen-Tests. Die bereits vorher roten Tests (`monolith_growth_guard_test.php` wegen `styles.php`, Router-Tests ohne lokalen DB-Socket, `tenant_offer_show_service_groups_mariadb_test.php` „overview contract differs“) sind im Ausgangsstand genauso rot.
- Nachweise: `_manual/nachweise/leistungsgruppe-kopieren-20261110/` (vorher/nachher Desktop/Mobil, gesperrt, Schreibtisch-Karte, Testausgaben).

## Offen / nicht geprüft

- Nicht im Zielsystem geprüft; Upload und produktive Abnahme stehen aus.
- Keine Prüfung mit einer vollständigen lokalen Webinstanz samt echter Anmeldung. Die Oberfläche ist mit der synthetischen Bausteinübersicht und simulierten Schreibtisch-Antworten geprüft, der Server mit der MariaDB.
- Rückweg: siehe Sicherung. Nach einer Rücksicherung kennen die alten Dateien den Eintragstyp `service_group` nicht. Bereits angeheftete Leistungsgruppen führen dann beim Laden des Schreibtischs zu einem Fehler, bis die Einträge aus `user_preferences` (`workspace.pins.<Mandant>`) entfernt sind. Das wäre eine Datenänderung und nur als Migration zulässig.
