# Kundenbetreuer-Zuordnung aus AD_Zuordnung2.csv

## Weitere Liste: Klaus Kurzmann

`outputs/ad_zuordnung_klaus_kurzmann.sql` übernimmt 20 Firmenzeilen aus `Kurzmann.csv`, alle mit unterschiedlicher, nicht leerer UID. Ziel ist **Klaus Kurzmann, Kontakt-ID 14**. In der Kontaktverwaltung am 08.09.2026 bestätigt: Kontakt aktiv, Bereichsleitung, Kundenbetreuer-Häkchen bislang nicht gesetzt.

Die Datei setzt deshalb innerhalb der Transaktion zuerst ausschließlich `wenzel_contacts.is_sales=1` für den aktiven und namentlich geprüften Kontakt 14; Benutzerrechte und Bereichsleitungsrolle bleiben unverändert. Anschließend erhalten alle Unternehmensdatensätze mit passender CSV-Registernummer/UID Kontakt 14 als Standardaußendienst. Bestehende Zuordnungen werden überschrieben. Die UID-Normalisierung entspricht der neuen Bernhard-Sardelic-Datei einschließlich HTML-codierter Leerzeichen. Die Kontaktfreigabe gilt anschließend allgemein für die Kundenbetreuerauswahl, nicht nur für diese 20 Firmen.

`python3 tests/ad_zuordnung_sql_test.py ad_zuordnung_klaus_kurzmann.sql` prüft zusätzlich die anfänglich fehlende Kundenbetreuer-Freigabe, deren gezielte Aktivierung und Wiederholbarkeit. SQL vorbereitet und getestet, bislang nicht durch den Assistenten auf der Zieldatenbank ausgeführt.

## Weitere Liste: Michael Pink

`outputs/ad_zuordnung_michael_pink.sql` übernimmt 53 Firmenzeilen aus `Pink.csv` und ordnet alle Datensätze mit einer der 52 nicht leeren Registernummern/UIDs **Michael Pink, Kontakt-ID 4**, zu. Die aktive Kontakt-ID und die angehakte Kundenbetreuer-Freigabe wurden am 08.09.2026 in der Kontaktverwaltung geprüft. Seine Benutzerrolle (Superadmin) ersetzt weder Kontakt-ID noch Kundenbetreuer-Freigabe. Die vorhandene Rolle Bereichsleitung bleibt unverändert.

Das Amt der steiermärkischen Landesregierung besitzt in der Quelle keine UID und wird nicht automatisch zugeordnet. Ausführungsregeln, UID-Normalisierung und Mehrfachtrefferbehandlung entsprechen der unten beschriebenen neuen Zuordnungsdatei. `python3 tests/ad_zuordnung_sql_test.py ad_zuordnung_michael_pink.sql` erfolgreich; Pink-SQL vom Assistenten bislang nicht auf der Zieldatenbank ausgeführt.

## Bestätigte Identität und Fehlerursache

Am 08.09.2026 in der angemeldeten Oberfläche geprüft: Benutzer-ID **14** gehört Bernhard Sardelic; seine Auswahl „Verknüpfter Ansprechpartner“ verweist auf **wenzel_contacts.id = 11**. Kontakt-ID 14 gehört Klaus Kurzmann und ist kein Kundenbetreuer. `customers.default_sales_contact_id` benötigt die Kontakt-ID, nicht die Benutzer-ID.

Das vom Benutzer ausgeführte, in phpMyAdmin sichtbare SQL fand bereits **146 Unternehmen**, änderte aber **0**, weil die Prüfung von Kontakt-ID 14 auf Bernhard Sardelic fehlschlug. Alle 156 CSV-Zeilen mit UID wurden gefunden; doppelte Quell-UIDs ergeben insgesamt 146 unterschiedliche UIDs. Nur die drei Quellzeilen ohne UID blieben ausgenommen.

## Aktuelle SQL-Datei

`outputs/ad_zuordnung2_bernhard_sardelic.sql` enthält alle 159 Firmenzeilen der neuen Quelle und verwendet jetzt **Kontakt-ID 11**. Auch die ältere Datei `outputs/ad_zuordnung_bernhard_sardelic.sql` wurde auf Kontakt-ID 11 berichtigt; für die Ausführung ist die neue Datei zu verwenden. Keine automatische Migration.

Abgleich ausschließlich über die CSV-Registernummer und `customers.uid_number`. Alle Unternehmensdatensätze mit passender UID erhalten Bernhard Sardelic, auch bei mehrfach vorhandener UID. HTML-codierte Leerzeichen wie `&#x20;`, `&#32;`, `&nbsp;` und entsprechende Tab-/Zeilenumbruch-/NBSP-Varianten werden vor der Entfernung von Trennzeichen auf beiden Seiten normalisiert. Stammdaten-UIDs, andere Unternehmensfelder und Angebote bleiben unverändert. Benötigt `REGEXP_REPLACE` (MariaDB 10.x oder MySQL 8.x).

Die vollständige Datei in einer Verbindung zur vorgesehenen Datenbank ausführen. Sie enthält eine Transaktion mit abschließendem `COMMIT` und überschreibt vorhandene Kundenbetreuer-Zuordnungen. Kontakt 11 muss unter dem Namen Bernhard Sardelic vorhanden, aktiv und als Kundenbetreuer markiert sein. Bei SQL-Fehlern Transaktion mit `ROLLBACK` abbrechen und Fehler prüfen. Vorschau und Abschlusskontrolle unterscheiden gefundene, geänderte und zugeordnete Unternehmen. Ausgaben für die Übergabe sichern.

Eurowater Ltd, IKEA SUPPLY AG und Vipa Lausanne S.A. besitzen in der Quelle keine UID und bleiben offen.

## Prüfungen und Ausführungsstand

`python3 tests/ad_zuordnung_sql_test.py` prüft mit SQL-Auswahlabfragen auf SQLite-Testdaten die korrekte Kontakt-ID, alle UID-Treffer, Mehrfachtreffer, HTML-Leerzeichen, abweichende UIDs und Wiederholung. Dies ersetzt keinen MariaDB-Ausführungstest. Die korrigierte Datei mit Kontakt-ID 11 wurde durch den Assistenten nicht auf der Zieldatenbank ausgeführt.

`outputs/ad_zuordnung2_pruefung.sql` ist eine zusätzliche Diagnose ohne dauerhafte Datenänderungen; sie zeigt Original-UIDs einschließlich Hex-Darstellung. Die Diagnose prüft zusätzlich fehlende Länderpräfixe gemäß Anwendungslogik. Diese Präfixergänzung ist keine automatische Änderungsregel der Zuordnungsdatei.
