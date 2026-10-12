# Basis als eigene Sparte

Stand 08.10.2026. Nachtrag zum Leistungsgruppenpaket, lokal geprüft und für Nutzerupload vorbereitet. Kein Upload und keine produktive Migration durch den Agenten.

## Fachliche Bedeutung und Bedienung

**Basis** kennzeichnet einmalige, angebotsweite Bausteine: Deckblatt, Einleitung, Kontakt sowie dessen Unternehmen-, Ansprechpartner- und Auftragskontaktbausteine. Diese gehören nicht zu Leistungsvorlagen oder Leistungsgruppen.

**Allgemein** bleibt für leistungsbezogene Bausteine gültig, die in mehreren Sparten verwendet werden können, beispielsweise Zusatzleistungen oder Offert- und Übernahmebedingungen. Allgemein wird nicht als Basis interpretiert. Offert- und Übernahmebedingungen bleiben gruppenzugehörig und werden weiterhin gesammelt am Angebotsende ausgegeben.

Die Zuordnung erfolgt im vorhandenen Feld **Bausteinbibliothek → Baustein bearbeiten → Sparten → Basis**. Basis ist auch im Spartenfilter und beim Anlegen auswählbar. Die vorhandenen Checkboxen, Mehrfachauswahl und Speicheraktionen bleiben erhalten. Ist Basis zusammen mit weiteren Sparten gewählt, gilt der Baustein als angebotsweit; die Einspalten-Kompatibilitätszuordnung speichert Basis zuerst.

Die vorhandenen Standardbausteine werden weiterhin einmal bei der Angebotsanlage vorbelegt. Zusätzliche individuell als Basis markierte Bibliotheksbausteine können einmalig in ein Angebot geladen werden; eine Markierung allein führt nicht zum automatischen Einfügen aller eigenen Basisbausteine. Die bisherigen Pflicht-/Standardregeln werden dadurch nicht erweitert.

Basis wird bei der Auswahl für Leistungsvorlagen und beim Vorschlag aus alten Vorlagen ausgeschlossen. Die serverseitige Prüfung verhindert auch die Zuordnung eines Basisbausteins zu einer Leistungsgruppe. Bereits vorhandene Angebotsinstanzen werden nicht nachträglich aus ihrer Struktur entfernt. Wird ein bisheriger Leistungsbaustein später im Katalog als Basis eingestuft, eine betroffene gespeicherte Leistungsvorlage vor dem nächsten Laden in der Vorlagenverwaltung anpassen.

## Dateien und Migration

[Nachtragspaket](angebots-basis-upload.json): fünf PHP-Laufzeitdateien und `399_offer_basis_sector.sql`. Das vollständige [Leistungsgruppenpaket](angebots-leistungsgruppen-upload.json) ist ebenfalls aktualisiert und enthält jetzt 38 PHP-/Asset-Laufzeitdateien sowie Migrationen 398 und 399.

Bei vorhandener, vollständig installierter Leistungsgruppenimplementierung reicht das Nachtragspaket. Ansonsten das vollständige Paket nach dessen Anleitung installieren. Keine Tests/Preview-Dateien auf den Produktivserver laden.

1. Aktuellen Serverstand und Sicherung der betroffenen Dateien sowie der Katalogtabellen prüfen. Die fünf PHP-Dateien wurden unmittelbar vor der Bereitstellung lesend abgeglichen; sie entsprachen der aktuellen Paketbasis.
2. Zuerst die aktualisierte `OfferServiceGroupPolicy.php`, dann die übrigen vier PHP-Dateien bereitstellen. Bestehende Betriebs- und Mandantenschalter beibehalten; der Nachtrag führt keinen neuen Schalter ein.
3. Nach vollständiger Dateiübertragung ausschließlich Migration **399** ausführen; beim vollständigen Erstpaket vorher Migration 398 gemäß Hauptanleitung. Keine pauschale Ausführung aller offenen Migrationen. 399 setzt die bestehenden Spartentabellen aus 035/036 voraus.
4. 399 ist reine, transaktionale Katalog-DML ohne Tabellenumbau. Sie ergänzt die Sparte `basis` und übernimmt die sechs bekannten Standardcodes, soweit deren bisherige primäre Sparte leer oder Allgemein ist. Nur bei diesen übernommenen Basisbausteinen wird die alte Allgemein-Zuordnung entfernt; sonstige individuelle Zuordnungen bleiben erhalten. Vorhandene eigene Spartenbezeichnungen und Aktivierungswerte werden nicht überschrieben. Wiederholte Ausführung ist geprüft.
5. Bestehende Angebote, Angebotsinstanzen, Preise, Vorlageninhalte, Freigaben und PDF-Dateien werden von Migration 399 nicht geschrieben. Für den kurzen Katalogeingriff eine begrenzte Lock-Wartezeit verwenden und bei Sperren später wiederholen, statt allgemein den Betrieb zu sperren.
6. Normal neu laden: Basis in Filter/Spartenauswahl, die sechs Standardzuordnungen und die weiterhin leistungsbezogenen Allgemein-Bausteine prüfen. Keine Assets geändert; keine Cache-Sonderbehandlung erforderlich.

Rückweg: Kein Datenbank-Gesamtrestore. Die neue Katalogsparte und kompatible Klassifizierung beibehalten, wenn bereits eigene Basisbausteine gespeichert wurden. Bei einem Fehler den betroffenen Ablauf mit dem bestehenden Gruppenflag zurückstellen und vorwärtskompatibel korrigieren. Eine Rücknahme von Katalogzuordnungen darf nur die tatsächlich migrierten, inzwischen unveränderten Zeilen betreffen; keine späteren Benutzerentscheidungen überschreiben.

## Nachweise und offene Punkte

- 30 gezielte PHP-Regressionen einschließlich bestehender Sparten-, Katalog-/Vorlagenanzeige-, Gruppen-, Kopier-, Freigabe- und PDF-Prüfungen.
- Native isolierte MariaDB: Migration 399 zweimal ausgeführt, sechs Standardcodes korrekt übernommen; leistungsbezogener Katalogbestand und alle bestehenden Angebotsinstanzen unverändert. Neue Basiszuordnung einschließlich Mehrfachauswahl, einmalige Ladung, abgewiesene Gruppen-Zuordnung sowie Allgemein-Bausteine in Vorlagen geprüft.
- Vollständige echte Bibliotheksview in isolierter In-Memory-Vorschau, bestehende UIkit-Checkboxen und Hilfetext auf Desktop 1440 px und Mobil 390 px geprüft. Auswahlwechsel und Speichern/Wiederladen über den echten Spartenspeicherservice geprüft; die lokale Vorschau speichert ausschließlich Spartenzuordnungen, keinen vollständigen produktiven Bibliotheksdatensatz.
- Tatsächliche Vorlagenansicht mit synthetischer MariaDB geprüft: Deckblatt/Einleitung fehlen in der Leistungsauswahl; Allgemein-Zusatzbausteine und Bedingungen bleiben auswählbar.
- Gemeinsamer Seitenkopf erhalten. Die Bibliotheksansicht hatte und hat keine Rücksprungaktion; „Schließen“ bleibt die bestehende Formularaktion. Keine zusätzliche Navigation und keine Editor-/Textarea-Änderung.
- PHP-Syntax und Design-System-Audit bestanden. Der bestehende mobile Strukturwirkungstext im neutralen Anzeigefeld ist bei langem Inhalt abgeschnitten; das liegt außerhalb der geänderten Spartenauswahl und wurde nicht umgebaut.
- Lokal geprüfte Darstellung und Zielsystemabnahme sind getrennt. **Offen:** Nutzerupload, produktive Migration 399 und Prüfung der ausgelieferten Bibliothek/Vorlagenauswahl auf Desktop/Mobil. Keine produktiven Speicherversuche an Angeboten oder Bibliotheksbausteinen durchgeführt.

