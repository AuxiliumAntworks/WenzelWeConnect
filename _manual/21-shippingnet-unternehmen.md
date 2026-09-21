# 21 – Shipping.net-Unternehmensabgleich

Stand: 09.09.2026. Ersetzt den OrgUnits-Firmenimport vollständig. Keine Kopplung an Umsatzimport, Importprofile oder Translogica.

**Planungsergänzung 16.09.2026, noch nicht umgesetzt:** Der [Projektauftrag Mandantenfähigkeit, Abschnitt 3.9](../_docs/projektauftrag-mandantenfaehigkeit.md#39-datenherkunft-adressqualität-und-externe-systemnummern) legt Translogica als führendes System sowie gemeinsame/mandantenspezifische externe Zuordnungen fest. `BusinessPartnerNumber` heißt fachlich „Geschäftspartnernummer“. Die geplante Regel „kleinste Geschäftspartnernummer = Hauptadresse, weitere = Lieferadressen“ gilt nur innerhalb einer eindeutig bestimmten Kundengruppe; die UID ist laut Auftraggeber dafür das vorrangige und zuverlässigste Merkmal. Fehlende oder widersprüchliche UIDs bleiben gesondert zu prüfen. Daraus folgt keine Änderung des unten dokumentierten aktiven Abgleichs und keine automatische Umklassifizierung bestehender Adressen.

## Einrichtung und Ablauf

**Geplante Mandantenfreigabe:** Wenzel Logistics und WeCombi nutzen aktuell Shipping.net und Translogica; Global Mind derzeit nur Translogica. Shipping.net muss später ohne Programmänderung auch für Global Mind konfiguriert werden können. Die künftige Import-/Nummernzuordnung muss diese konfigurierbare Quellenfreigabe beachten. Dies ändert nicht die bisherige Zuordnung vorhandener WeConnect-Daten zu Wenzel und schaltet noch keine Mehrmandantenverarbeitung frei.

1. Migration `311_shippingnet_address_reconciliation.sql` ausführen. Sie legt `shippingnet_address_runs` an und ergänzt `customer_external_ids` um `is_customer_flag`, `shippingnet_seen_at`, `shippingnet_missing_since` und `shippingnet_missing_ack_at`. Bestehende Zuordnungen bleiben erhalten.
2. Neue Services, Controller, View, Frontend-Asset, Routes und Cron-Wrapper gemeinsam ausliefern. Die entfernten Dateien `RevenueService.php`, `ShippingnetCompanyImportService.php` und `public/cron/revenue-import/index.php` müssen auch auf dem Server entfernt werden. Alte Umsatzimport-Cronaufgaben deaktivieren; deren Routen und die bisherigen Profil-/Firmenimport-Aktionen entfallen.
3. Importeingang: `httpdocs/import/import_sn/adresses` (Schreibweise **adresses**). Bei abweichendem Installationslayout `SHIPPINGNET_COMPANIES_DIR` als absoluten Pfad setzen. Der Web-/Cron-Benutzer benötigt Lese-, Schreib- und Verschieberechte. Das Verzeichnis darf nicht öffentlich ausgeliefert werden: mitgelieferte `.htaccess` für Apache; bei direkter nginx-Auslieferung entsprechend sperren. CSV-Dateien nicht einchecken.
4. Unter `/admin/settings/shippingnet-companies` eine Datei auswählen und **Testlauf** starten. Superadmins und Sysadmins dürfen Ergebnisse, Zuordnungen und Einstellungen verwalten. Die Seite ist im Einstellungsmenü verlinkt.
5. Offene Zeilen prüfen, gegebenenfalls Unternehmen über die Freitextsuche beziehungsweise einen Ähnlichkeitsvorschlag auswählen. Möglich sind bestehendes Unternehmen/Adresse, neue Niederlassung oder neuer Kunde. **Auswahl im Testlauf prüfen** berechnet die Entscheidungen erneut. Die Anzeige ist auf 50 Zeilen je Seite begrenzt; vorbereitete Entscheidungen bleiben beim Blättern erhalten.
6. **Echten Lauf ausführen** schreibt die Zuordnungen und die freigegebenen Anlagen. Eine seit der Vorschau geänderte Datei wird abgelehnt. Zwischenzeitlich bekannte Kundennummern werden erneut geprüft. Bereits gespeicherte offene Zeilen können aus dem neuesten abgeschlossenen Bericht heraus zugeordnet werden; alte Berichte dienen der Nachvollziehbarkeit.
7. Berichtsempfänger als E-Mail-Liste pflegen und erst nach Prüfung den automatischen Abgleich aktivieren. Der Schalter ist initial aus. Fehlende Empfänger werden als `not_configured`, Versandfehler als `failed` im Lauf angezeigt; der fachliche Import bleibt gespeichert. Der Absender kommt aus den bestehenden Maileinstellungen.

## Dateien und Cron

Alle regulären CSV-Dateien im direkten Importeingang werden unabhängig vom Dateinamen erkannt, einschließlich `.CSV`. Unterordner und symbolische Links werden nicht verarbeitet. Reihenfolge: Änderungszeit, bei Gleichstand natürlicher Dateiname. Der Eingang muss vollständige Adressbestände enthalten, keine Teilauszüge. Bei der Übertragung Änderungszeiten erhalten und Dateien erst nach abgeschlossener Übertragung bereitstellen.

Das Mindestdateialter beträgt 60 Sekunden, separat über `SHIPPINGNET_COMPANIES_MIN_AGE_SECONDS` einstellbar (mindestens 1 Sekunde). Der produktive Lauf verwendet `.companies.lock` mit `flock`; gleichzeitige manuelle/Cron-Läufe und manuelle Zuordnungen schließen sich aus. Eine Datei älter als der letzte abgeschlossene Abgleich ist nur im Testlauf zulässig.

Plesk-Aufgabe „PHP-Skript ausführen“, einmal pro Stunde (`0 * * * *`):

```text
httpdocs/public/cron/shippingnet-companies/index.php --key=<SYSTEM_CRON_KEY>
```

Zusätzlich `--dry-run` reiht Simulationen für alle ausreichend alten Eingangsdateien ein unabhängig vom Aktivierungsschalter. HTTP-Pfad: `/cron/shippingnet-companies`, für Simulation `dry_run=1`; Authentifizierung über den bestehenden System-Cron-Schlüssel. Simulation schreibt auch keinen Cronstatus. Es gibt keine gemeinsam verwendete Umsatz-Cronkonfiguration.

Verarbeitete Dateien gehen nach `success/`, grundsätzlich unlesbare/formatfremde Dateien nach `error/`. Einzelne Zeilenfehler führen zu einem abgeschlossenen Bericht und `success/`. Datenbank- oder Sperrfehler lassen die Quelldatei für eine Wiederholung liegen. Die Datenbanktransaktion endet vor der Archivierung. Dateiname plus SHA-256 verhindert doppelte Schreibvorgänge bei Wiederholung; erneut angelieferte identische Dateien werden ohne Überschreiben des ersten Archivs separat abgelegt. Bei unterbrochener Archivierung den unveränderten Eingang erneut abarbeiten. Gleicher Inhalt unter neuem Dateinamen kann ein neuer vollständiger Abgleich sein.

## Hintergrund-Queue und Fehlerdiagnose

Testlauf und echter Lauf werden nur eingereiht. `ShippingnetAddressQueue` speichert Auftrags-ID, Dateiname, SHA-256, Akteur und explizite Entscheidungen in `storage/shippingnet-companies-queue/`; alternativ absoluter Pfad `SHIPPINGNET_COMPANIES_QUEUE_DIR`. Die Simulation schreibt ausschließlich Queue-Metadaten und gecachte Vorschauseiten, keine Datenbankänderungen, Mails oder Änderungen an Quelldateien. Ergebnisaufrufe laden höchstens 50 Zeilen aus dem Cache beziehungsweise seitenweise aus dem gespeicherten DB-Bericht. Seitenwechsel lösen keine neue Verarbeitung aus; noch ungeprüfte Entscheidungen werden in der Sitzung gehalten und beim tatsächlichen Lauf erneut gegen den aktuellen DB-Stand geprüft.

**Zusätzliche** Plesk-Aufgabe „PHP-Skript ausführen“, minütlich (`* * * * *`):

```text
httpdocs/public/cron/shippingnet-companies-worker/index.php --key=<SYSTEM_CRON_KEY>
```

Der stündliche Cron reiht Dateien nach Änderungszeit ein; der minütliche CLI-Worker verarbeitet einen Auftrag pro Aufruf ohne PHP-Zeitlimit. Er muss auch bei deaktivierter Automatik laufen, damit manuelle Testläufe bearbeitet werden. HTTP führt keine langen Workeraufträge aus. Die Oberfläche zeigt `queued`, `running`, `completed` oder `failed`, fragt Status automatisch ab und lädt nach Abschluss das Ergebnis. Fehlgeschlagene Aufträge bieten „Erneut einreihen“; bei verändertem Dateiinhalt ist ein neuer Testlauf erforderlich. Gleiche wartende Aufträge werden dedupliziert. `flock` verhindert parallele Worker. Nach Prozessabbruch wird ein laufender Auftrag wieder aufgenommen; nach drei unterbrochenen Versuchen stoppt die Automatik dieses Auftrags zur manuellen Prüfung. Bereits verbuchte und archivierte Importe werden über Dateiname/Hash dem vorhandenen Bericht zugeordnet.

Queue-Verzeichnis für Web- und Cronbenutzer beschreibbar halten (gleicher Benutzer, Verzeichnis 0700, Dateien 0600). `.htaccess` sperrt den Direktzugriff; Nginx bei Bedarf separat konfigurieren. Der Vorschaucache enthält CSV-Rohdaten und gehört in die geschützte Ablage/Backup- und Speicherüberwachung. Empfohlene Aufbewahrung abgeschlossener/fehlgeschlagener Aufträge: 30 Tage; bei gestopptem Worker und gesperrten Queue-Aktionen nur terminale alte Auftrags-JSON und zugehörigen Vorschauordner entfernen, niemals `queued`/`running` oder aktive Locks. DB-Berichte bleiben davon unberührt.

Die Einstellungsseite verarbeitet beim GET keine CSV-Datei. Verzeichniszugriffe liegen innerhalb der Fehlerbehandlung; ältere skalare Empfänger-/Ausschlusskonfigurationen werden normalisiert. Datenbank-/PHP-Fehler zeigen einen Hinweis mit Referenz und werden als 500 an die globale Diagnose übergeben; gewöhnliche Validierungsfehler bleiben direkt korrigierbar. Bei fehlender Tabelle `shippingnet_address_runs` zuerst Migration 311 prüfen. Die konkrete Ursache des gemeldeten produktiven 500ers wurde mangels Serverlog nicht nachgewiesen. Globale Benachrichtigungen und deren eigener Worker: [Kapitel 23](23-globale-fehlerberichte.md).

## Kategorien und Adressvergleich

Die Ergebniszahlen sind direkt anwählbar: **Alle**, **Zugeordnet**, **Niederlassungsvorschlag**, **Manuelle Zuordnung erforderlich**, **Ausgeschlossen** und **Zeile fehlerhaft**. Die Auswahl gilt für den gesamten Testlauf beziehungsweise Importbericht, mit jeweils 50 passenden Einträgen pro Seite. Ein Kategorienwechsel beginnt auf Seite 1; innerhalb einer Kategorie bleiben Filter und vorgemerkte Entscheidungen beim Blättern erhalten. Leere Kategorien werden ausdrücklich angezeigt. Ein echter Lauf verarbeitet weiterhin die gesamte Datei und die Entscheidungen aus allen Kategorien; die Anzeigeauswahl schränkt den Import nicht ein.

Jede Zeile stellt Importadresse und aktuelle WeConnect-Adresse feldweise gegenüber: Firma/Adressname, Straße, PLZ, Ort, Land und UID des Unternehmens. Abweichungen werden textlich und farblich markiert. Bei Niederlassungen zeigt die rechte Spalte die gewählte Niederlassungsadresse; die separat beschriftete UID stammt vom zugehörigen Unternehmen. Die Gegenüberstellung ist eine aktuelle Stammdatenansicht, kein historischer Vorher-Snapshot eines bereits ausgeführten Imports.

Bei offenen Vorschlägen wird zunächst der erste Vorschlag mit ausdrücklichem Hinweis verglichen. „Vergleichen“ beziehungsweise die Unternehmensauswahl lädt ein anderes Unternehmen samt dessen Adressen; die Adressauswahl wechselt zur entsprechenden Niederlassung. Dies allein führt keine Zuordnung aus: Die Aktion muss weiterhin ausdrücklich ausgewählt und gespeichert beziehungsweise im echten Lauf verarbeitet werden. Ein Link öffnet das Unternehmen in einem neuen Tab. Fehlgeschlagene oder überholte Suchantworten dürfen keine veralteten Vergleichswerte unter einem neu ausgewählten Unternehmen anzeigen.

Bestehende abgeschlossene Testläufe benötigen keinen erneuten CSV-Lauf. Ein fehlender `category-index.json` wird einmalig aus den vorhandenen Vorschauseiten erzeugt; Quelldatei und Datenbank werden dafür nicht verändert. Neue Worker schreiben diesen Index beim Abschluss. Gespeicherte Importberichte werden anhand der Zeilenstatus in ihrem JSON gefiltert; nur die gewählten Ergebniszeilen werden übertragen. Die Vergleichsdaten werden pro Seite gebündelt gelesen; Views führen keine Datenbankabfragen aus. Alle Vergleichs-/Suchpfade bleiben Superadmins und Sysadmins vorbehalten.

Auslieferung: `ShippingnetAddressResultService`, `ShippingnetAddressComparisonService`, Queue, Repository, Controller, Routes, beide Views unter `app/Views/shippingnet-addresses/` und die CSS-/JS-Dateien gemeinsam aktualisieren. Keine neue Migration und kein neuer Cron erforderlich. Bestehende Queue- und Berichtsdaten erhalten.

## Fachregeln und Daten

- Pflichtformat: die 27 Spalten der gelieferten `addresses.20260827233153.csv`, Semikolon, physische Einzelzeilen. Keine UID-, Änderungszeit- oder Aktiv-Spalte erforderlich. `IsCustomer` und `IsSubCarrier` müssen `true` oder `false` enthalten. `AddressCountryID` ist ein zweistelliger Ländercode.
- Primärschlüssel ist die **exakte** `BusinessPartnerNumber`: aktive Shipping.net-Zuordnung, ersatzweise `customers.external_customer_id`. Führende Nullen und Groß-/Kleinschreibung bleiben bedeutsam. `ID` wird als `external_address_id` gespeichert. Doppelte Nummern in der Datei oder widersprüchliche bestehende Zuordnungen werden als Fehler gemeldet, nicht zusammengeführt.
- Wenn keine exakte Nummernzuordnung und kein eindeutiger Treffer über UID/Name/vollständige Adresse vorliegen, dienen `AddressName1` und PLZ/Ort/Land der Ähnlichkeitssuche für Vorschläge. `InternalName` wird angezeigt und für konfigurierbare interne Ausschlüsse geprüft, nie zum automatischen Kundenmatching benutzt. Standard: Name mindestens 82 %, Gesamtscore mindestens 80 %; Gewichtung Name 85 %, PLZ 5 %, Ort 7 %, Land 3 %. Damit erzeugt ein identischer Firmenname auch bei einer Niederlassung in einem anderen Ort einen Vorschlag. Schwellen sind in den Einstellungen wartbar. Kein Vorschlag erzeugt automatisch einen Kunden oder eine Niederlassung.
- `IsCustomer=false` wird genauso verarbeitet wie `true`. Der Status steht in jeder gültigen Ergebniszeile und nach Zuordnung in `customer_external_ids.is_customer_flag` sowie in der Kundenansicht. Nicht zugeordnete Quelldatensätze einschließlich aller weiteren CSV-Spalten bleiben im Laufbericht gespeichert.
- Ausschlussstandard ist ausschließlich das Präfix `WENZEL ILV` in Firmenname oder internem Namen. Weitere Präfixe sind konfigurierbar. Keine pauschale KST-Sperre. Erkennbare Platzhalter (Ort, PLZ 0000, rein numerischer Firmenname gleich Kundennummer) werden als Zeilenfehler gemeldet.
- Automatisch bekannte Adressen aktualisieren Name, Anschrift und bei Hauptadressen Telefon/E-Mail/Namenszusatz. Neue Niederlassungen verwenden die tatsächliche CSV-Anschrift. Eine manuelle Zuordnung zu einer bestehenden Adresse verknüpft zunächst nur; der nächste Abgleich aktualisiert deren Stammdaten. Mehrere externe Zeilen auf derselben internen Adresse werden nicht nacheinander überschrieben, sondern zur Korrektur gemeldet.
- Künftig optionale UID-Spalte: `UID`, `VATID`, `UIDNumber` oder `UIDNummer` (Groß-/Kleinschreibung und Unterstriche unerheblich). Leerwerte lassen eine bestehende UID unverändert; nichtleere Werte benötigen ein Länderpräfix und werden am Hauptkunden gespeichert. Widersprüchliche UID-Spalten sind Zeilenfehler. Keine automatische Zusammenführung allein nach UID, keine VIES-Abfrage; Niederlassungs-UIDs bleiben im Quelldatensatz und überschreiben nicht die UID des Hauptunternehmens.

## Fehler, fehlende Adressen und Simulation

### Einzelne Importwerte übernehmen

Bei einem abweichenden, nichtleeren Importwert erscheint direkt in der Tabellenzeile ein Button: **Shipping.net-Nummer übernehmen**, **UID des Unternehmens übernehmen** oder **Wert übernehmen**. Ziel ist die aktuell rechts verglichene Haupt-/Zusatzadresse, auch wenn diese zunächst aus einem Vorschlag stammt. Der Bestätigungsdialog nennt Wert und Ziel. Die bewusste Einzelübernahme speichert **sofort** in WeConnect, auch aus der Testlaufansicht. Die Simulation selbst bleibt ohne Datenbankänderungen; die Einzelübernahme ist eine getrennte Schreibaktion.

Beispiel: Die Importnummer übernehmen, während WeConnect die bessere Straße enthält. Es wird nur die Shipping.net-Zuordnung ergänzt; die Straße bleibt bei dieser Aktion erhalten. Vorhandene andere Nummern an der Zieladresse und Nummern, die bereits einer anderen Adresse gehören, müssen zuerst in der Nummernverwaltung geklärt werden. Bei einer UID-Übernahme wird die UID des Unternehmens geändert, auch wenn eine Niederlassung verglichen wird. Ein Länderwechsel setzt eine bisherige Regionszuordnung zurück.

Die Aktion verwendet serverseitig gespeicherte Zeilendaten aus dem abgeschlossenen Testlauf beziehungsweise neuesten Importbericht. Veränderte Quelldateien, leere Importwerte und fehlerhafte/ausgeschlossene Zeilen sind nicht übernehmbar. Wenn sich der angezeigte WeConnect-Wert inzwischen geändert hat, muss der Vergleich neu geladen werden. Parallel zu einem laufenden Import wird die Einzelübernahme zurückgewiesen. Die Berechtigung entspricht der Superadmin-/Sysadmin-Verwaltung des Abgleichs; die POST-Route prüft zusätzlich CSRF.

Nach Erfolg aktualisiert sich die rechte Tabellenspalte. Die ursprünglichen Kategorie-Zahlen des Testlaufs sind ein gespeicherter Stand: Für eine neue Zuordnungseinstufung einen neuen Testlauf starten. **Ein späterer Import ergänzt leere Hauptdaten; widersprüchliche befüllte Hauptdaten benötigen eine explizite Entscheidung. Niederlassungen behalten ihren SN-Abgleich.** Änderungen werden mit `shippingnet.field_adopted` protokolliert. Kein Schema- oder Cronwechsel erforderlich.

### Automatische Erstzuordnung über UID und vollständige Adresse

Seit 10.09.2026 wird bei noch nicht hinterlegter Shipping.net-Kundennummer zusätzlich nach einer exakt passenden bestehenden Adresse gesucht. Dazu müssen **UID, Firmen-/Adressname, Straße, PLZ, Ort und Land** übereinstimmen und vollständig vorhanden sein. Groß-/Kleinschreibung und zusätzliche Leerzeichen werden ignoriert, die UID wird mit der bestehenden UID-Normalisierung verglichen. Ähnliche Namen, abweichende Hausnummern oder bloße UID-Übereinstimmung reichen nicht aus. Prozentwerte einer früheren UID-Prüfung ersetzen diese Prüfung nicht und lösen keine externe UID-Abfrage aus.

Geprüft werden Unternehmenshauptadressen und bestehende Zusatzadressen; bei Zusatzadressen stammt die UID vom Unternehmen. Es muss genau **ein** passender Adressdatensatz vorliegen. Doppelte Unternehmen oder identische Haupt-/Zusatzadressen bleiben manuell zu klären. Eine andere aktive Shipping.net-Nummer an der Zieladresse, mehrere aktive Zuordnungen oder eine widersprüchliche alte externe Hauptkundennummer verhindern die automatische Erstzuordnung. Eine einzelne aktive Zuordnung ohne Kundennummer kann ergänzt werden. Eine andere Nummer an der Unternehmenshauptadresse verhindert nicht die eindeutige Zuordnung einer eigenen Niederlassungsadresse.

Der Testlauf zeigt solche Treffer als **Zugeordnet** mit der Begründung „identische UID, Firmenname und vollständige Adresse“. Gespeichert wird die Nummer erst im echten Lauf. Diese erste Verknüpfung legt weder Unternehmen noch Niederlassung an und überschreibt keine vorhandenen Adress-/Kontaktdaten. Folgeläufe verwenden die etablierte exakte BusinessPartnerNumber-Zuordnung und deren normale Stammdatenaktualisierung. Beanspruchen mehrere Importzeilen dieselbe Adresse, bleiben die betroffenen automatischen Zuordnungen fehlerhaft und werden nicht gespeichert.

Nach Veröffentlichung einen neuen Testlauf starten, um bisherige Vorschläge neu berechnen zu lassen; gespeicherte alte Berichte werden nicht umgeschrieben. Widerspricht eine vorgemerkte manuelle Entscheidung einem jetzt eindeutigen Treffer, fordert die Vorschau zum Entfernen dieser Entscheidung und zur erneuten Prüfung auf. Es ist keine Migration erforderlich.

### Livestatus des Workers

Der Statusbereich aktualisiert sich während wartender und laufender Aufträge alle drei Sekunden. Er zeigt die aktuelle Phase und beim Einlesen die bereits gelesenen Zeilen. Sobald die Gesamtzahl bekannt ist, zeigt die Zuordnungsprüfung geprüfte/gesamte Zeilen, phasenbezogenen Prozentfortschritt, Laufzeit und einen Zwischenstand der Kategorien. Diese Zähler sind bis zum Abschluss vorläufig: Die abschließende Konfliktprüfung kann Zuordnungen noch als Fehler einstufen. Andere Phasen haben einen unbestimmten Fortschrittsbalken statt eines geschätzten Prozentsatzes.

„Letzte Fortschrittsmeldung vor … Sekunden“ bezeichnet den letzten vom Worker gespeicherten Verarbeitungsschritt, nicht den Zeitpunkt der Browserabfrage. Ab 30 Sekunden ohne neue Meldung weist die Anzeige darauf hin; längere Datenbank-/Speicherschritte gelten dadurch nicht automatisch als Fehler. Nach Abschluss oder Fehlschlag wird die Seite neu geladen. Netzwerkfehler lassen den letzten bekannten Stand sichtbar; nach zehn Sekunden ohne Antwort bricht die einzelne Browserabfrage ab und wird wiederholt.

Technisch liegen die aggregierten Fortschrittswerte in der bestehenden Queue-JSON-Datei, atomar und auf höchstens zwei Schreibvorgänge je Sekunde innerhalb derselben Phase begrenzt. Phasenwechsel werden sofort veröffentlicht. Die Vorschau bleibt ohne Datenbankänderungen. Bestehende Aufträge ohne Fortschrittsdaten funktionieren weiter, liefern aber erst nach Start eines Workers mit aktualisiertem Code detaillierte Meldungen. Bei Wiederaufnahme wird der Fortschritt für den neuen Versuch zurückgesetzt. Keine neue Migration oder Cron-Konfiguration erforderlich.

### UID-Prüfstatus als Entscheidungshilfe

Unter jeder Vergleichstabelle steht die letzte gespeicherte UID-Prüfung des aktuell verglichenen Unternehmens: Prüfzeit, geprüfte UID, Status sowie Firmenname- und Adressübereinstimmung in Prozent. Die Rückmeldung mit Firmenname und Adresse ist direkt sichtbar; die damals geprüften WeConnect-Daten lassen sich aufklappen. Grundlage ist `customer_vat_checks`, das manuelle und monatliche Prüfungen enthält. Sortierung: neueste Prüfzeit, bei gleicher Zeit höchste ID. Ein neuer fehlgeschlagener Versuch bleibt als solcher sichtbar; fehlende/nicht prüfbare Prozentwerte werden nicht als 0 % ausgegeben.

Die Prozentwerte vergleichen die damaligen Unternehmensdaten mit der Prüfrückmeldung. Sie bewerten weder automatisch die jetzige CSV-Adresse noch eine ausgewählte Niederlassung. Die Anzeige benennt diesen Bezug und weist auf eine abweichende UID im Import oder aktuellen Unternehmen hin. Beim Unternehmenswechsel wird der Status mitgeladen, bei Ladefehlern werden alte Ergebnisse geleert. Ohne Historie erscheint ein ausdrücklicher Hinweis. Die Anzeige löst keine neue externe UID-Prüfung und keine Datenänderung aus.

Die Vergleichstabelle zeigt zusätzlich die Shipping.net-Kundennummer aus der CSV und die aktiven Nummern der jeweiligen WeConnect-Adresse. Hauptadressen ohne aktive Zuordnung verwenden ersatzweise die bisherige externe Kundennummer; Niederlassungen übernehmen diese nicht. Mehrere aktive Nummern bleiben sichtbar. Unterschiede allein durch Groß-/Kleinschreibung und Leerraum werden nicht markiert. Die exakte Schlüsselzuordnung im Import bleibt unverändert. Der redundante Infoblock vor der Tabelle entfällt; Unternehmenslink, Vorschlags- und Fehlhinweise stehen unterhalb der Tabelle.

„In der Importdatei nicht enthaltene Kundennummern“ listet aktive Shipping.net-Zuordnungen aus WeConnect, deren exakte `source_customer_number` nicht als `BusinessPartnerNumber` in der geprüften CSV vorkommt. Das zugeordnete Unternehmen kann und soll dabei bereits in WeConnect vorhanden sein. „Fehlen erstmals festgestellt“ bezeichnet einen neuen Fehlhinweis, keinen neu erkannten Kunden. Der Bericht nennt die Datei und bietet einen Link zum zugeordneten Unternehmen. Die Kundenansicht zeigt das Datum der erstmaligen Feststellung, nicht ein vermeintlich aktuelles Laufdatum.

Bei unerwarteten Hinweisen zuerst **dieselbe Datei wie im Laufbericht** auf die hinterlegte Kundennummer prüfen und klären, ob der Shipping.net-Export vollständig oder gefiltert ist. Dann die aktive Kundennummer-Zuordnung kontrollieren. Name, UID, lokale Kundennummer und externe Adress-ID ersetzen die BusinessPartnerNumber nicht. Die Schwellen für Ähnlichkeitsvorschläge beeinflussen die Fehlend-Erkennung nicht; eine Senkung behebt fehlende Quellzeilen nicht. Ein anderer Schlüssel bei gleichem Namen benötigt eine geprüfte manuelle Zuordnung. Keine automatische Kundenneuanlage allein aufgrund eines Fehlhinweises.

Der Parser prüft Anführungszeichen und genaue Spaltenzahl pro physischer Zeile mit `str_getcsv`. Eine beschädigte Zeile nimmt keine Folgezeilen mit. Rohtext und unveränderte Rohbytes (Base64) stehen im Bericht zur Diagnose. Solche Exportfehler sind bei Shipping.net zu melden. Windows-1252 und reversibel falsch dekodiertes UTF-8 werden normalisiert; unwiederbringlich verlorene Zeichen werden nicht geraten.

In der bereitgestellten Beispieldatei wurden 4.402 Adresszeilen gelesen, davon 269 mit abweichender Spaltenzahl. Einschließlich weiterer Inhaltsfehler werden insgesamt 278 Zeilen als fehlerhaft und 92 WENZEL-ILV-Zeilen als ausgeschlossen eingestuft (Dateiprüfung ohne produktive Kundendatenbank). Die Datei enthält keine Umsatzspalten. Diese Qualitätsprüfung wurde nur lesend durchgeführt; keine Kundendaten wurden damit importiert.

### Neuer Export vom 09.09.2026

`addresses.20260909120949.csv` enthält 4.413 Adresszeilen mit durchgehend 28 Spalten. `VATID` steht an dritter Stelle; die Zuordnung nach Spaltennamen unterstützt diese Position bereits. 4.044 VATID-Felder sind befüllt. Alle bisherigen Strukturfehler sind in dieser Datei behoben; eingebettete Semikolons und Anführungszeichen werden korrekt eingelesen. SHA-256 der unveränderten Quelle: `696276a52ce74e50212ae536ee7d5615fb5359b27cc3cad0e9ad5427308de4dc`.

Schweizer UIDs im Format `CHE-123.456.789` werden jetzt gezielt zu `CHE123456789` normalisiert, einschließlich optionalem MWST-/TVA-/IVA-Zusatz. Der Originalwert bleibt unter `VATID` im Quelldatensatz erhalten. Gleichwertige UID-Aliase werden nach Normalisierung verglichen; beschädigte Werte werden nicht pauschal durch Entfernen beliebiger Zeichen repariert. Grundlage für die Schreibweise: [Eidgenössische Steuerverwaltung](https://www.estv.admin.ch/de/unternehmens-identifikationsnummer-uid). Dies ist keine Register- oder Gültigkeitsprüfung.

Nach dieser Ergänzung ergibt die reine Dateiprüfung mit Standardausschluss:

- 4.288 Zeilen bestehen die vorhandene Inhaltsprüfung und sind nicht ausgeschlossen. Ob sie bestehenden Unternehmen zugeordnet werden, zeigt erst der Testlauf gegen die jeweilige WeConnect-Datenbank.
- 111 Zeilen sind über `WENZEL ILV` ausgeschlossen.
- 14 Zeilen bleiben fehlerhaft: doppelte BusinessPartnerNumber in Zeilen 120, 233, 276, 318, 412, 548, 675 und 3480; auffällige UID-Werte in Zeilen 268, 841, 1318, 1898 und 3673; fehlender Ländercode in Zeile 3004. Zeilennummern zählen die Kopfzeile mit.

Die Datei wurde lokal nur gelesen, nicht in die Eingangsqueue gelegt oder produktiv importiert. Tests enthalten ausschließlich synthetische Adressen. Für die Schweizer Formatunterstützung `app/Services/ShippingnetAddressCsv.php` ausliefern; keine neue Migration nötig.

Fehlt eine bekannte Nummer im vollständigen Export, wird am Kunden ein Hinweis mit Datum gesetzt. Der Bericht zeigt alle fehlenden Nummern; die Benachrichtigung nennt nur erstmals fehlende Fälle. Wiederholte Abwesenheit erzeugt keinen neuen Fall. Quittieren verbirgt den Kundenhinweis, ohne die Abwesenheit zu löschen. Wiederauftauchen entfernt Abwesenheit und Quittierung; ein späteres erneutes Fehlen ist ein neuer Fall. Bei fehlerhafter Zeile mit eindeutig lesbaren ersten beiden Feldern zählt die Nummer ausschließlich als anwesend; es erfolgen keine Adressänderungen. Ist eine Nummer gar nicht lesbar, wird die Erkennung fehlender Adressen für diesen Lauf zurückgestellt, um keine falschen Warnungen zu erzeugen.

`ShippingnetAddressMatcher` berechnet ausschließlich Arrays aus Dateiinhalt und gelesenem DB-Stand. Simulation ruft keine Persistenz, Nummernvergabe, Mailfunktion, Schemaänderung oder Dateiarchivierung auf. Regressionen prüfen eine SQLite-Datenbank mit aktivierter Schreibsperre und vergleichen sämtliche beteiligten Tabellen vor/nach dem Testlauf. Produktive Schreibvorgänge und manuelle Entscheidungen laufen in Transaktionen; bei Fehlern werden auch Kunden-/Niederlassungsanlage und Nummernvergabe zurückgerollt.

## Abgrenzung zum bisherigen Umsatzmodul

`RevenueService` und `ShippingnetCompanyImportService` sind entfernt. Bestehende lesende Auswertungen verwenden `RevenueReportingService`. Bereits anderweitig benötigte Kunden-/Adressformulare verwenden `CustomerExternalMappingService`; dessen Änderungen schreiben keine `revenue_facts`. Der neue Unternehmensabgleich verwendet eine eigene Repository-Persistenz.

Alte Tabellen werden in dieser Migration nicht gelöscht. Die Buchungsdetailansicht liest historische Importdatei-/Profilinformationen noch; daher ist `revenue_import_profiles` derzeit keine isoliert löschbare Tabelle. Die neue Umsatzfunktion ist separat in [Kapitel 22](22-shippingnet-umsaetze.md) beschrieben und benötigt noch die reale Umsatzdatei.

### Aktuelle VIES-Prüfung bei manueller Zuordnung

Bei zuordenbaren Ergebnissen (Zugeordnet, Niederlassungsvorschlag, manuelle Zuordnung) startet für sichtbare Vergleichsbereiche automatisch eine VIES-Prüfung der UID aus der serverseitigen Importzeile. Shipping.net-Importdaten, aktuell ausgewählte WeConnect-Adresse und VIES werden in einer gemeinsamen Tabelle gegenübergestellt. Weitere Zeilen werden beim Scrollen geprüft; die Abfragen laufen nacheinander. „UID erneut prüfen“ wiederholt die Abfrage. Technische Fehler, ungültige UID, fehlende UID, nicht unterstützte Länder und nicht bereitgestellte Registerdaten werden getrennt angezeigt.

Die Abfrage verwendet den bestehenden VIES-Dienst; keine neue Konfiguration oder Migration. Der neue POST-Endpunkt `/admin/settings/shippingnet-companies/vies` ist auf Superadmins/Sysadmins beschränkt und CSRF-geschützt. Die Prüfung ändert weder Zuordnung noch Stammdaten oder Kunden-Prüfhistorie. Sie bleibt im geöffneten Seitenvergleich sichtbar und wird nach Neuladen erneut ausgeführt. Gespeicherte Kundenprüfungen bleiben separat erkennbar. VIES bestätigt die Unternehmens-UID, nicht die Identität einer Niederlassung. Ein VIES-Ausfall verhindert die manuelle Bearbeitung nicht.

Die Auswahl „CSV-Datei aus dem Importeingang“ zeigt die Dateien nach Änderungszeit absteigend (neueste zuerst), bei gleicher Zeit nach Dateiname natürlich absteigend. Automatische Importläufe verarbeiten Dateien weiterhin chronologisch.

### Gemeinsamer Vergleich Shipping.net / WeConnect / VIES

Der aktuelle Importvergleich verwendet genau eine Tabelle pro Adresse mit den Spalten **Shipping.net | WeConnect | VIES**. Die separate Importdaten-Spalte und zweite VIES-Adresstabelle entfallen. Shipping.net zeigt aufbereitete CSV-Werte; abweichende Originalfelder sind direkt in derselben Zelle unter „CSV-Original“ abrufbar. Kundennummer, Firma, Straße, PLZ, Ort, Land, UID und vollständige Adresse stehen gemeinsam gegenüber. VIES hat weder eine Shipping.net-Kundennummer noch einen ergänzenden Firmennamen. Beide Felder stehen in der VIES-Spalte dauerhaft auf „Nicht zutreffend“, auch während einer Abfrage und bei Prüfungsfehlern; sie werden nicht als VIES-Abweichung bewertet. Fehlende Werte tatsächlich vorhandener VIES-Felder bleiben davon unterscheidbar. Gespeicherte Prüfzeit und Prozentwerte bleiben als aufklappbare historische Zusatzinformationen unter derselben Tabelle erhalten.

Aktuelle VIES-Abfragen sind für zugeordnete Zeilen, Niederlassungsvorschläge und manuelle Fälle verfügbar; fehlerhafte/ausgeschlossene Zeilen werden nicht abgefragt. Sichtbare Vergleiche werden nacheinander geprüft. Die Datenquelle bleibt die serverseitige Import-UID. Keine automatische Zuordnung durch VIES.

Die Adressdarstellung erfolgt mehrzeilig mit ausgeschriebenem Land (siehe unten). Ländernamen und bekannte Kürzel werden mit dem zentralen Länder-Aliaskatalog erkannt; explizite zweistellige Codes bleiben unterstützt. Präfixe wie `AT-8055` werden in Land und PLZ getrennt. Rein großgeschriebene Orte erhalten für Import/Darstellung normale Wortschreibung. Widersprüche zwischen Länderfeld und PLZ-Präfix bleiben Fehler, CSV-Originale bleiben gespeichert. Aus PLZ oder Ort allein wird kein Land abgeleitet.

Freie VIES-Adressen mit eindeutigem numerischem PLZ-/Ort-Format werden ebenfalls aufbereitet; nicht eindeutig zerlegbare Formate bleiben vollständig sichtbar und erhalten einen Hinweis. Bestehende WeConnect-Stammdaten werden beim Anzeigen nicht geändert. Keine Migration, keine zusätzliche externe Quelle.

### Explizite Entscheidungen mit Änderungsvorschau

Alle zuordenbaren Ergebniszeilen bieten folgende Entscheidungen: neuen Kunden aus VIES anlegen und aus Shipping.net ergänzen; bestehenden Kunden mit VIES korrigieren; zusätzlich die bisherige WeConnect-Hauptadresse als Niederlassung erhalten; WeConnect beibehalten und Shipping.net als Niederlassung übernehmen; einer vorhandenen Adresse zuordnen; offen lassen.

„Änderungen prüfen“ berechnet eine reine Vorschau aus der serverseitigen Importzeile, dem aktuellen Datenbankstand und bei VIES-Varianten einer gültigen Prüfung der Import-UID. Browserwerte liefern keine Firmen-/Adressdaten. „Geprüfte Entscheidung jetzt speichern“ speichert sofort, auch bei einem Testlauf. Diese Einzelentscheidungen werden nicht mehr als versteckte Entscheidungen in den gesamten Import eingereiht. Nach dem Speichern den Testlauf aktualisieren, um Kategorien neu zu berechnen.

VIES bestimmt die Hauptadresse. Abweichende SN-Adressen werden Niederlassungen; die frühere WeConnect-Adresse wird nur bei Wahl der Erhalt-Variante zusätzlich gesichert. Identische vorhandene Niederlassungen werden wiederverwendet. Entsprechen alte WeConnect-Adresse und SN-Adresse einander, entsteht nur eine Niederlassung. Bei drei verschiedenen Adressen bleiben beide abweichenden Standorte erhalten. Mehrdeutige Dubletten und widersprüchliche Kunden-UIDs/Nummern blockieren die Übernahme. Bei neuer Kundenanlage wird eine schon vorhandene UID zurückgewiesen. Nicht auswertbare VIES-Adressen bleiben manuell zu prüfen.

Beim Erhalt der bisherigen Hauptadresse ziehen ihre aktiven Shipping.net-Zuordnungen mit zur Niederlassung. Die bisherige externe Hauptkundennummer wird als Adresszuordnung erhalten und von der neuen Hauptadresse entfernt, wenn sie zur Niederlassung gehört. Weitere bestehende Hauptadress-Zuordnungen verhindern eine Korrektur ohne Erhalt. Neue Kunden-/Niederlassungsanlage, Korrektur und Nummernzuordnung laufen in einer Transaktion unter derselben Importsperre wie der Worker; Fehler rollen alle Änderungen zurück. Region und Adresszusatz werden bei veränderter Hauptadresse zurückgesetzt; alte Adresszusätze bleiben bei der erhaltenen Niederlassung als Notiz.

Vorschauen liegen höchstens 15 Minuten in der angemeldeten Sitzung und sind einmalig verwendbar. Geänderte Importquellen oder Stammdaten erfordern eine neue Vorschau; die aktuelle Prüfung erfasst den Kunden-/Adress-/Zuordnungsbestand insgesamt, sodass auch Änderungen anderer Kunden eine erneute Vorschau verlangen können. Der neue POST-Endpunkt `/admin/settings/shippingnet-companies/decision` ist Superadmin-/Sysadmin- und CSRF-geschützt. Audit-Ereignis: `shippingnet.decision_applied`. Keine Migration erforderlich.

Folgeimporte überschreiben befüllte Unternehmenshauptdaten nicht mehr automatisch: Abweichungen bei Name, Hauptadresse oder UID bleiben manuell zu entscheiden. Übereinstimmende bzw. fehlende Hauptdaten erlauben den Abgleich; hierbei werden nur leere Hauptdaten-/Kontaktfelder ergänzt. Niederlassungen behalten den bisherigen SN-Abgleich.

### Schreibweisen, Ländernamen und Namensfelder

Vergleichsschlüssel erkennen `Str.`/`Straße`/`Strasse`, `G.`/`Gasse`, `St.`/`Sankt` sowie `Gesellschaft m.b.H.`, `G.m.b.H.`, `GesmbH` und `Gesellschaft mit beschränkter Haftung` als GmbH; AG/Aktiengesellschaft und KG/Kommanditgesellschaft ebenfalls. Hausnummern, Zusätze und Rechtsformunterschiede bleiben unterscheidbar. Diese Schlüssel dienen Vergleich, Kandidatensuche und Niederlassungs-Dublettenprüfung; Originalnamen bleiben erhalten. `St.` bedeutet hier Sankt, nicht Straße.

Adressen werden mehrzeilig dargestellt:

```text
Grazer Vorstadt 110
8570 Voitsberg,
Österreich
```

Intern bleiben Ländercodes gespeichert. In den sichtbaren Vergleichen und Änderungsvorschauen stehen deutsche Ländernamen. CSV-Originalfelder bleiben aufklappbar.

Die Namensfelder sind ausdrücklich getrennt: **AddressName1 → Rechtlicher Name (`legal_name`)**, **VIES-Name → Rechtlicher Name mit Vorrang bei VIES-Korrektur**, **AddressName2–4 → Ergänzender Firmenname (`name_addition`)**. Ein vorhandener interner Kundenname wird bei VIES-Korrektur beibehalten. Vorhandene Ergänzungen sowie Telefon/E-Mail werden nicht überschrieben; leere Werte werden aus SN ergänzt. SN AddressName1 dient zusätzlich als initialer Kunden-/Adressname. Der rechtliche Name kann einzeln aus SN übernommen werden, auch bei einer Niederlassung wird dabei das Unternehmen aktualisiert. Fehlt der VIES-Name, bleibt ein vorhandener rechtlicher Name erhalten; andernfalls wird aus SN aufgefüllt. Niederlassungen haben kein eigenes Zusatznamensfeld; zusätzliche Namenszeilen werden beim Anlegen als Adressnotiz erhalten. UID, rechtlicher Name und Firmenzusatz bleiben in der Vergleichstabelle als Unternehmensdaten sichtbar, auch bei einer ausgewählten Niederlassung.

Die Unternehmensauswahl zeigt auch bei bereits zugeordneten Zeilen den tatsächlichen WeConnect-Firmennamen. Suchtreffer, Vergleichswechsel und gespeicherte Übernahmen aktualisieren Suchfeld und Auswahlkarte gemeinsam; technische Platzhalter wie „Ausgewähltes Unternehmen #…“ entfallen.

Rumänische VIES-Adressen werden auch im Format `MUN. CRAIOVA 200010 Straße MIHAIL STRAJAN Nr. 5 Bl. A5 Sc. 2 Et. 2 Ap. 8` erkannt: Ort `Craiova`, PLZ `200010`, Straße `MIHAIL STRAJAN Nr. 5 Bl. A5 Sc. 2 Et. 2 Ap. 8`. Das einleitende `MUN.` und die Straßenkennzeichnung (`Straße`, `Strasse`, `Strada`, `Str.`) werden entfernt, alle weiteren Adresszusätze bleiben erhalten. Voraussetzung ist RO als Land aus der geprüften UID oder eine ausdrückliche Länderangabe in der Adresse. Die Ausgabe verwendet „Rumänien“. Widersprüchliche Länder und unklare Formate bleiben zur manuellen Prüfung offen; die originale VIES-Antwort bleibt erhalten. Dies gilt für Live-Prüfungen und die Anzeige gespeicherter VIES-Prüfungen.
