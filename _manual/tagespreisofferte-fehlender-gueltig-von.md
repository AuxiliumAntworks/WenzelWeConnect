# Tagespreisofferte: fehlendes „gültig von“ im PDF

Stand 14.10.2026: lokal umgesetzt und im normalen Projektordner für den Nutzerupload bereitgestellt. Nicht hochgeladen oder produktiv abgenommen.

Der Nutzer hat für Deckblatt und Einleitungsseite der Tagespreisofferte bestätigt: Fehlt `valid_from`, wird weder das Datum noch sein Platzhalter „-“ ausgegeben. Auf dem Deckblatt steht bei vorhandenem Enddatum „Gültig bis: [Enddatum]“ statt „Gültigkeit: - bis [Enddatum]“. Fehlen beide Daten, entfällt die Gültigkeitszeile. Die Metadaten-Einleitung lässt die leere „Gültig von“-Zeile weg und zeigt die vorhandene „Gültig bis“-Zeile. Sind beide Daten der Einleitung leer, bleibt deren bisherige Enddatum-Ausgabe erhalten. Bei vorhandenem Startdatum und für Jahresofferten bleibt die bisherige Darstellung bestehen. Historische PDFs werden nicht geändert.

Die Vorlagenart wird aus `offer_templates.pdf_layout_key` beziehungsweise dem erfassten Vorlagenstand gelesen. Weder Vorlagenname noch feste ID steuern die Ausgabe. Reguläre mPDF-Erzeugung, eingefrorene Mandantenstände und der SimplePdf-Rückfall verwenden die gleiche Startdatum-Regel. Keine Migration, Änderung von Angebotsdaten, Rechten, Einstellungen, CSS, JavaScript, Versand oder externen Diensten.

## Übergabe und Rückweg

Der aktuelle Uploadumfang steht im [Manifest](tagespreisofferte-fehlender-gueltig-von-upload.json). Nur diese Laufzeitdateien gezielt übertragen; parallele Änderungen in denselben Dateien vor dem Upload gegen den tatsächlichen Serverstand abgleichen. Falls Migration 434 aus dem vorherigen Gültigkeitspaket noch fehlt, dieses vollständige Paket und die Migration in der dort dokumentierten Reihenfolge berücksichtigen. Keine Gesamtordnersynchronisierung. Der Nutzer führt den Upload selbst aus. Als Rückweg die betroffenen Laufzeitdateien aus der vorher gesicherten, zum Serverstand passenden Version gezielt wiederherstellen; Datenbank und historische PDF-Stände nicht zurückspielen.

## Prüfung und Grenzen

Synthetische mPDF-Ausgaben für vollständigen Zeitraum, fehlenden Start, fehlendes Ende, beide fehlende Daten, Schaltjahr und lange Inhalte sowie regulären und eingefrorenen Mandantenstand bestanden. Poppler-Vergleich: bei fehlendem Start bleibt die Deckblattzeile an derselben Position, übriger Inhalt und Folgeseiten unverändert; bei zwei fehlenden Daten fehlt die Zeile. Die Tagespreis-Einleitung mit fehlendem Start wurde in beiden mPDF-Pfaden und direkt mit SimplePdf geprüft; die Jahresofferte zeigt unverändert den bisherigen Platzhalter. PHP-Syntax und relevante bestehende PDF-Regressionen bestanden. Deckblatt und Einleitungsseite wurden als PNG visuell betrachtet. Die bereits vorhandene PHP-8.5-Deprecation in `SimplePdf::text()` bleibt außerhalb dieses Umfangs.

NIS2 im betroffenen Umfang: vorhandene Datumsvalidierung bleibt wirksam; die Vorlagenart kommt aus dem gespeicherten beziehungsweise erfassten Stand, es gibt keine zusätzlichen Datenbank-Schreib- oder Zugriffspfade. Die risikogerechte Entwicklungs- und Prüfpflicht beruht auf [NIS-2, Art. 21](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) und dem seit 01.10.2026 geltenden [NISG 2026, § 32](https://ris.bka.gv.at/Dokumente/Bundesnormen/NOR40273893/NOR40273893.html). Die konkrete rechtliche Betroffenheit des Betreibers ist hier nicht festgestellt; aus diesem Codepaket folgt keine NIS2-Konformität. Zuständigkeiten, Meldung und Wiederherstellung bleiben im allgemeinen Betriebshandbuch.

Offen: Nach Nutzerupload das tatsächlich ausgelieferte Tagespreis-PDF mit fehlendem Startdatum auf Deckblatt und Einleitungsseite sowie ein Jahres-PDF nach normalem Aufruf vergleichen. Bereitstellung im Projektordner ist keine produktive Aktivierung oder Abnahme.
