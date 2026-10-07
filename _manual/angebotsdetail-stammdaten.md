# Angebotsdetail: Stammdaten, Kundenkontakte und Vorversionen

Stand 07.10.2026: `TenantOfferShowOverview` isoliert implementiert und nativ geprüft, im normalen Projektordner zum Nutzerupload bereitgestellt. **Noch nicht an eine Route angeschlossen.** Keine Produktivänderung, Nachricht, Migration oder Aktivierung durch den Agenten. Die vollständige Anbindung der Angebotsdetailansicht bleibt offen (OP-008).

## Erhaltener Datenvertrag

Der Dienst liefert die vorhandenen serverinternen Variablen `o`, `offerCustomerContacts`, `offerPreviousVersions` und `offerPreviousVersionsError`. `o` bleibt der vollständige interne Angebotsdatensatz einschließlich der Bestands-Aliase; er ist **keine öffentliche JSON-Antwort**. Kundenlink, interne Fachwerte und weitere Einzelaktionen sind weiterhin über ihre getrennten Rechte und geprüften Wege anzubinden. Dieser Dienst allein gibt solche Aktionen nicht frei.

Die bestehende `OfferShowDataService::offer()` bleibt für Firmen-/Kontaktdarstellung, Niederlassungsauflösung, Inhaber, Kommunikations-Fallbacks und Textdecodierung zuständig. Deren Schema-Guard führt innerhalb der neuen Lesetransaktion keine Reparatur oder Firmen-Nachtragung aus. Unternehmen, Adressen und Kundenkontakte bleiben gemeinsame Stammdaten. Die Mandantenzuordnung kommt ausdrücklich vom Angebot, nicht von der bisherigen Firmenauswahl. Ein tatsächlich referenzierter Firmen-/Nummernkreiseintrag benötigt Eigentum oder ausdrückliche Freigabe; eine fehlende alte Firmenzuordnung wird beim Lesen nicht ergänzt.

Gespeicherte inaktive Niederlassungen bleiben wie bisher lesbar. Fehlende oder nicht zum Angebotsunternehmen gehörende Niederlassungen verwenden denselben bestehenden Hauptadress-Fallback. Der Hauptansprechpartner muss zum Angebotsunternehmen gehören; eine falsche Hauptkontaktzuordnung wird nicht offengelegt. Zusätzliche Kontakte werden wie im Bestand nach Hauptkontakt, Reihenfolge, Nach-/Vorname und ID sortiert und auf dieses Unternehmen beschränkt.

Der alte Kontakt-GET trägt fehlende Hauptkontaktzuordnungen per `INSERT IGNORE` nach. Der neue Leseweg bildet deren Anzeige durch eine rein lesende Abfrage ab: fehlt die gespeicherte Zuordnung, erscheint der Hauptkontakt mit den bisherigen Werten Hauptkontakt=1, Mail=1, Reihenfolge=10. Eine vorhandene Zuordnung gewinnt auch dann, wenn sie nicht als Hauptkontakt markiert oder für Mails deaktiviert ist. Keine gespeicherte Auswahl wird geändert. Fehler beim optionalen Kontaktbereich lassen die übrigen Kopfdaten wie bisher nutzbar.

Vorversionen bleiben nach Versionsnummer und ID absteigend sortiert, ohne Papierkorbeinträge und aktuelle Version. Zusätzlich gilt die aktuelle Mandanten-/Objekt-/Leseberechtigung für **jede** Version. Eine Versionsfamilie mit fremdem/fehlendem Wurzelangebot liefert den bestehenden Fehlerzustand der Versionsanzeige; der übrige Angebotskopf bleibt erhalten. Keine fremde Versions-ID, Nummer oder Bezeichnung wird aus dieser Liste ausgegeben.

## Leseschutz und Nachweis

Eigene `REPEATABLE READ, READ ONLY`-Transaktion, keine fremde Aufrufertransaktion. `TenantOfferAccess` prüft den aktiven Akteur, technischen Mandantenstatus, Angebotsbezug und Leserecht. Aktiver globaler Sysadmin ohne Mitgliedschaft/Einzelgrant bleibt zugelassen; Kontosperre und Rollenentzug bleiben wirksam. Kein Bearbeitungsrecht ist für diesen reinen Datenabruf notwendig.

- Acht Serverdateien vor und nach der Umsetzung ausschließlich per SFTP gelesen; identischer Referenzstand, neue Klasse auf dem Server nicht vorhanden. Zwei Referenzklassen im Test sind bis auf den Klassennamen unveränderte Kopien dieser Serverdateien; gemeinsame Darstellungs-/Adress-/Kontaktdienste stimmen ebenfalls mit dem gelesenen Serverstand überein.
- `tests/tenant_offer_show_overview_mariadb_test.php`: isolierte MariaDB 10.11 ohne Netzwerk und mit ausgeschalteten Ereignisjobs, ausschließlich synthetische Daten. Die bestehende native Angebots-Workflowkette besteht.
- Elf Bestandsvergleiche: Hauptadresse, Niederlassung, historische inaktive Niederlassung, fremde/fehlende Adresse mit Bestands-Fallback, fehlender Inhaber, fehlender Hauptkontakt, fehlende Firma, eigene Angebots-Kommunikationswerte, fehlende Hauptkontakt-Verknüpfung und bestehende abweichende Kontakt-/Maileinstellung. Angebote und Zuordnungen bleiben beim neuen Abruf unverändert.
- Mandanten-/Objekt-/Papierkorbfilter für Vorversionen, falscher Hauptkontakt, Firmenfreigabe/-entzug, Konto-/Aktionssperre, Sysadmin ohne Mitgliedschaft, gesperrter Sysadmin, Rollenentzug, optionaler Kontaktfehler und fremde Aufrufertransaktion geprüft.
- Zwei echte Datenbankverbindungen: eine gleichzeitige Unternehmens-/Kontaktänderung erscheint geschlossen erst im nächsten Leseaufruf. Ein injizierter Schreibversuch scheitert mit MariaDB-Fehler 1792 (schreibgeschützte Transaktion). Daten-/Tabellenbestand vor und nach dem neuen Abruf bleibt gleich; der historische Referenz-Nachtrag wird ausschließlich in der synthetischen Testdatenbank ausgeführt und für den Vergleich wieder entfernt.
- Sechs PHP-Dateien syntaktisch geprüft. Keine View-, CSS-, JS- oder PDF-Änderung; keine neue visuelle oder produktive Abnahme aus diesen Backendtests ableiten.

Dauerhafter Prüfbericht: `_docs/mandantenfaehigkeit/angebotsdetail-stammdaten-2026-10-07.json`. Evidenz: `/private/tmp/weconnect-offer-overview-fobr1nd5/evidence/native-overview-final.log`, Serververgleiche, Syntax- und Übergabeprüfung.

## Upload und offene Anbindung

**Delta: eine neue Laufzeitdatei `app/Tenancy/TenantOfferShowOverview.php`.** Sie liegt am vorgesehenen relativen Pfad im normalen Projektordner. Fünf Testdateien und Dokumentation gehören zum Nachweis. Kumulativer Stand/Abhängigkeiten: `_manual/angebotsversand-backend-upload.json`. Keine neue Migration in diesem Delta; vorhandene Schema-Voraussetzungen müssen erfüllt sein. Der Nutzer startet den Upload; keine Route oder Mandantenfunktion aktivieren.

Die neue Klasse wird noch nicht aufgerufen. Ein Upload allein verändert daher keinen Angebotsdatensatz und keine Oberfläche. Rückweg vor Anbindung: Klasse ungenutzt belassen; nach späterer Integration kompatiblen Codefix statt Datenbank-Rücksicherung verwenden.

Offen bleiben interne Mitarbeiter-/Disponentenanzeige und ihre Bestands-Fallbacks, Kontakt-/Buchungskatalogpflege, Positionen/Bausteine/Fracht und vollständige Prüfhinweise, Kommentare/Notizen, Archive/Dokumente/Zähler sowie sämtliche Aktionen der unveränderten Vollansicht. Bereits geprüfte Einleitungs-/Strukturdienste sind gemeinsam mit dieser Datenaufbereitung erst in den vollständigen Seitenkoordinator einzubinden. Anschließend gesamte Desktop-/Mobilansicht, Browser-/POST-Abläufe, offene Formulare und parallele Bearbeitung prüfen; produktive Endabnahme gesondert ausweisen.
