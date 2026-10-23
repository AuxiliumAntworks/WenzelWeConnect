# Bundtarif für komplett Österreich

Stand 20.10.2026: Import und Speicherung isoliert geprüft, abgegrenztes Paket im Projektordner zum Nutzerupload bereitgestellt. Kein Agenten-Upload, keine produktive Abnahme. Nutzerentscheidung vom 20.10.2026: „Bestehendes Layout beibehalten, Abweichung dokumentieren“. Die bekannte mobile Überdeckung bleibt unverändert.

## Auftrag und Eingabe

Bestätigt: 10,34 EUR je Bund, Menge × Stückpreis; keine automatische Abhängigkeit vom Palettenversand. „Preis nur gültig in Kombination mit Palettenversand“ wird vom Benutzer separat manuell ergänzt. Der Parser speichert diesen Satz nicht automatisch und führt daraus keine Versandprüfung ab.

Im bestehenden Import das Lademittel **Bund**, Land **Österreich** und die vorhandene Stückpreisbasis **Palettenpreise (FP)** verwenden. Deren bestehende Bezeichnung bleibt erhalten; kein neuer Menüpunkt und keine Umbenennung anderer Preisarten. Paketpreise, Sendungspreise und Gewichtsabhängige Frachtmatrix sind für diese Quelle nicht zulässig.

```text
Anzahl	komplett Österreich
pro Bund	€ 10,34
```

Die optionale Titelzeile „Tarif für Bunde Inland“ wird nicht als Tarifwert gespeichert. TSV, Semikolon, Markdown und die flache Chat-Zellfolge werden erkannt. Der Preis ist importierter und bearbeitbarer Inhalt, kein fest programmierter Betrag. Ein angehängtes einzelnes Wort „Preis“ ist zulässig; Bedingungen müssen aus der Preiszelle entfernt und separat eingegeben werden. Auch beim Screenshotimport muss die Preiszelle ausschließlich den Betrag enthalten, optional mit „Preis“.

Gespeichert werden eine Einheit, eine Textzone „komplett Österreich“, die Zeilenbezeichnung „pro Bund“ und der unveränderte Stückpreis. Es werden keine PLZ-Bereiche erfunden. Die bestehende Textzonenverwaltung ordnet das Modell dem angegebenen Absenderstandort zu. Der zentrale Import prüft zusätzlich Österreich und das ausgewählte Lademittel Bund.

## Umsetzung und Prüfungen

- Neue abgegrenzte `FreightMatrixBundleParser`-Klasse; vorhandener Parser, Auswahlservice, Textzonenimport und KI-Validierung angebunden. Keine neue Route, Fachlogik im Frontcontroller oder Erweiterung eines Übergangs-Handlers.
- Klassischer Import nimmt die Angebotskopie innerhalb derselben Transaktion auf. Ein fehlgeschlagener Snapshot rollt den neuen Import zurück. Bisherige Matrixtypen behalten ihre bestehenden Wege.
- KI: `single_unit_price`, eine Staffel `single` mit Quellzelle „pro Bund“, eine belegte Regions-/Länderzelle „komplett Österreich“. Zellidentität, Geometrie, Preisbasis, unveränderte Beträge und vollständige Zuordnung bleiben serverseitig verbindlich. Die technische Ergänzung gilt auch bei individuellen KI-Anweisungen; gespeicherte Anweisungen werden nicht überschrieben.
- Parsertests: Originalbetrag, TSV/CSV/Markdown/Chat, BOM/CRLF, Windows-1252, geschützte Leerzeichen, Wiederholung; falsche Länder, Lademittel, Preisbasen, Zusatzspalten, Doppelzeilen, ungültige/übergroße Preise und angehängte Bedingungen abgewiesen.
- Echte isolierte MariaDB mit Unix-Socket, Netzwerk aus und Event-Scheduler aus: Import/erneutes Laden, Angebotszeile, Snapshot, PDF-Daten, zweimaliger Import, Aktualisieren/Ersetzen, Preisbearbeitung, unangetastete fremde Angebote/Bausteine, Rollback bei künstlichem Snapshotfehler. Bestehender Mengen-Speicherweg: 3 × 10,34 = 31,02 bestätigt. Je Test zufällige synthetische Datenbank, anschließend entfernt.
- Zehn Parser-/KI-/Import-/PDF-/Zeilenbeschriftungsregressionen bestanden, darunter bestehende Einzelpreis-, Paket-, Palettenstaffel- und freie KI-Formate; PHP-Syntax des Pakets geprüft.
- Bestehende Fracht-View und Importvorschau mit synthetischen Daten auf 1440 und 390 px angesehen. Desktop zeigt „pro Bund“, „komplett Österreich“, 10,34. Gemeinsamer Kopf-Rücksprung bleibt erhalten. Kein Umbau der Fracht-View; in der Vorschau nur Bundpreis-/Textzonenbezeichnung ergänzt.
- Bestehende mPDF-Matrix und SimplePdf-Tabellenprobe gerendert und angesehen; Daten und rechtsbündige Preisüberschrift/-spalte erhalten. Keine PDF-Layoutänderung. Die Probe ist keine vollständige Jahres-/Tagesofferte. Bestehende PHP-8.5-Deprecation in SimplePdf unverändert.
- Grafikprüfung: Exit 0, 468 projektweite Risikohinweise. Keine neue CSS-Regel in diesem Paket; keine pauschale Richtlinienkonformität behauptet.
- Live-Seite ausschließlich gelesen: zuvor „Unbekanntes Land in der Paketmatrix“. Neun relevante Serverdateien vor Umsetzung und erneut vor Bereitstellung per SFTP GET mit strikter Hostschlüsselprüfung verglichen, ohne Abweichung zur Ausgangsbasis. Keine produktiven Angebote geändert, keine Freigabe, kein Versand und kein externer KI-Test.

Isolierte Arbeitskopie und lokale Nachweise: `/private/tmp/weconnect-bundle-matrix-20261020`. Reproduzierbare Tests: `tests/freight_matrix_bundle_test.php`, `tests/offer_freight_bundle_test.php`, `tests/freight_matrix_bundle_pdf_test.php`; synthetische View-Fixtures unter `tests/support/`.

## Offene Punkte und Abschlusskriterien

1. **Mobile Matrixbearbeitung: Bestand ausdrücklich beibehalten.** Bei 390 px ist die erste Spalte im bestehenden Tabellenstil zu breit und bleibt beim horizontalen Scrollen feststehend; dadurch überdeckt sie das Preisfeld. Der DOM zeigt das fokussierte Preisfeld innerhalb des Viewports, visuell liegt die erste Spalte darüber. Nutzerentscheidung vom 20.10.2026: „Bestehendes Layout beibehalten, Abweichung dokumentieren“. Deshalb keine Layoutkorrektur für die neue Bundmatrix; Desktop und übrige Matrixarten bleiben ebenfalls unverändert. Die Entscheidung ist geklärt, die bekannte Einschränkung bleibt bestehen und gilt nicht als fehlerfreie mobile Abnahme.
2. **Nutzerupload und Zielsystemabnahme offen.** Nach Upload normal neu laden, saubere Beispielquelle und die gewählte Preisbasis prüfen. Produktiver Schreibtest nur mit ausdrücklich autorisierter Testmatrix/Testangebot. Aktuellen angemeldeten Ablauf, Desktop/Mobil, Speichern/Neuladen und tatsächliche PDF-Ausgabe prüfen; keine operativen Angebote als Wegwerftest verwenden.
3. **KI-Bildlesen nicht extern geprüft.** Die deterministische Zellzuordnung/Validierung wurde geprüft; keine Aussage zur tatsächlichen Abschriftqualität eines externen Modells. Die Vorlage mit angehängtem Bedingungssatz ist absichtlich nicht als reine Preiszelle importierbar.

## Bereitstellung und Rückweg

Neun Laufzeitdateien gemäß `frachtmatrix-bund-upload.json` im normalen Projektordner. **Zuerst die neue `app/Services/FreightMatrixBundleParser.php`, danach die übrigen Dateien zusammengehörig hochladen.** Die neue Klasse muss vorhanden sein, bevor die aufrufenden Parserdateien ankommen. Keine neue Migration, Einstellung, Abhängigkeit, CSS-/JS-Version oder externe URL.

Tests, Vorlage, Handbuch und Changelog gehören zum Arbeitspaket, benötigen keinen Runtime-Upload. Den Upload startet der Nutzer. Ein allgemeiner Ordnerupload würde auch parallele, nicht zu diesem Auftrag gehörende Arbeiten übertragen; das Manifest filtert ihn nicht.

Rückweg: die acht geänderten Bestandsdateien aus der vorigen Sicherung wiederherstellen. Die zusätzliche Parserklasse kann liegen bleiben, solange ältere Dateien nicht mehr darauf zugreifen. Gespeicherte Bundtarife nutzen das bestehende Datenformat und bleiben erhalten; kein Datenbank-Restore. Vor erneutem Hochladen nach längerer Wartezeit Server- und Projektstand erneut abgleichen.

## Performance und Sicherheit / NIS2

Neuer Formatdetektor begrenzt auf 30 Quellzeilen; neue Tabelle auf 1 MiB und eine Preiszelle begrenzt. Parser/KI-Validierung erzeugen keine zusätzlichen Datenbank-, Datei- oder Netzwerkzugriffe. Speicherung verwendet den bestehenden mengenbegrenzten Textzonenablauf mit einer Zone und einer Zeile. Kein neuer Cache und keine neue Schemaprüfung. Keine gemessene allgemeine Performanceverbesserung behauptet.

Relevante Maßnahmen: strikte Quell-/Preis-/Einheitenprüfung, Erhalt der bestehenden Zugriffs-, Sysadmin-, Mandanten-, CSRF- und Geräteprüfungen, gebundene SQL-Werte, vorhandenes Escaping, atomare Speicherung und begrenzte externe KI-Anfragen. Keine Änderung an Rollen, MFA, Kryptografie, Secrets, Vorfall- oder Backupabläufen. Tests prüfen ungültige Eingaben, unveränderte Fremddaten und Fehler-Rollback; keine neue vollständige Rollen-/Mandantenabnahme.

Offizielle Grundlagen am 20.10.2026: [NISG 2026 § 24 – Anwendungsbereich](https://www.ris.bka.gv.at/Dokumente/Bundesnormen/NOR40273885/NOR40273885.html), [§ 51 – Inkrafttreten/Übergang](https://ris.bka.gv.at/Dokumente/Bundesnormen/NOR40273912/NOR40273912.html) sowie [Bundesamt für Cybersicherheit, Inkrafttreten/Übergang](https://www.bundesamt-cybersicherheit.gv.at/faq/gesetzgebung.html) bestätigt volle Anwendbarkeit seit 01.10.2026. [NIS2-Richtlinie (EU) 2022/2555](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de), insbesondere sichere Wartung und Risikomanagement nach Art. 21; Direktabruf diesmal durch Browserprüfung begrenzt. Konkrete Betreiberbetroffenheit, organisatorische Zuständigkeiten und Meldepflichten bleiben gemäß `07-sicherheit-und-notfall.md` separat einzuordnen. Keine NIS2-Konformitätsbehauptung.
