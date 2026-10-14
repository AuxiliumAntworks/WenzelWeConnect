# Paketfrachtmatrix: variable Länder und PLZ-Hinweis

Stand: 13.10.2026. Lokal geprüft; Ergänzung für den Nutzerupload. Kein Upload und keine produktive Datenänderung durch den Agenten. Zielsystemabnahme nach Upload offen.

## Import

Im bestehenden Frachtkosten-Baustein den Excel-Import öffnen, **Paketpreise** wählen und die Tabelle einschließlich der oberen Rückholer-Zeile einfügen. Länderanzahl, Teilmenge und Reihenfolge kommen aus der jeweiligen Quelle. Auch eine einzige Länderzeile ist zulässig. Die ursprünglichen 34 Länder sind keine feste Vorlage mehr: Der Parser verwendet die gemeinsamen Länderbezeichnungen aus `ShippingnetAddressFormatService::COUNTRY_NAMES` und die exakten Aliasse aus `CountryNormalizer::definitions()`, beispielsweise Japan, Kanada, Neuseeland, USA oder Türkei. Namen und unterstützte ISO-Codes sind möglich. Unbekannte Länder und doppelte Länder einschließlich Name/ISO-Alias führen weiterhin zu einem Fehler, nicht zu stiller Zuordnung oder Teilimport. Es werden keine Länder-Stammdaten neu angelegt.

`**` am jeweiligen Ländernamen bedeutet **Inselzuschlag (PLZ-Liste auf Anfrage)**. Die Kennzeichnung wird nur aus der Importquelle übernommen; sie ist nicht an die ursprünglichen neun markierten Länder gebunden. Eine entsprechende einzelne Fußnotenzeile (`** > Inselzuschlag (PLZ-Liste auf Anfrage)`) kann mit eingefügt werden. Enthält sie Tarifwerte, wird sie nicht übersprungen. Keine PLZ-Bereiche oder Zuschlagsbeträge werden erfunden. Die vorher separat angelegte Zusatzleistung wird durch diesen Import weder geändert noch automatisch ergänzt.

Gewichtsspalten, Rückholer, Preise, Nichtverfügbarkeit und bestehende Import-/Ersetzen-Regeln bleiben erhalten. Die Quellreihenfolge gilt bei neuen bzw. ersetzenden Importen; der vorhandene ergänzende Import behält die Reihenfolge vorhandener Länder und hängt neue an. Anzeige und neu erzeugte PDFs verwenden den präzisierten PLZ-Hinweis. Bereits archivierte PDFs und gespeicherte historische Preise werden nicht verändert.

## Bereitstellung

Uploadumfang: **vier PHP-Dateien** gemäß `matrix-paketpreise-variable-laender-upload.json`. Parser und drei bestehende Ausgaben sichern und vollständig hochladen. Keine neue Migration, kein CSS-/JavaScript-Upload und keine Aktivierung. Voraussetzung ist der bereits vorhandene Länderimport einschließlich Schema 405; diese Ergänzung ersetzt nicht dessen Ersteinrichtung. Die bisherige Migration 406 ist kein Bestandteil dieses Auftrags.

Der lesende Serververgleich vor Umsetzung ergab Übereinstimmung bei allen 22 Laufzeitdateien des vorhandenen Länderimports. Die vier bearbeiteten Dateien sowie die beiden unveränderten Länderhelfer werden vor Übernahme erneut gelesen. Parallele lokale Änderungen bleiben erhalten; die neue Uploadliste grenzt nur diese Ergänzung ab.

Rückweg: bei Bedarf die vier gesicherten PHP-Dateien gemeinsam wiederherstellen. Das Speicherformat ist unverändert; **nach Import neuer Länder außerhalb der früheren Liste den Parser nicht unbesehen zurücksetzen**, da er diese beim erneuten Import nicht kennt. Vorwärtskorrektur bevorzugen. Keine Datenbank-Rücksicherung und keine Änderung bestehender Datensätze für den Rollback.

## Prüfung und Grenzen

- Originalquelle: 34 Länder, 263 Preise, neun fehlende Rückholtarife unverändert; TSV, Semikolon, Markdown, Währungsschreibweisen und Kodierungen weiterhin geprüft.
- Zusätzliche Länder/ISO-Codes aus dem gemeinsamen Namenskatalog, Einzelzeile, Teilmenge, Reihenfolge, Aliasse, wechselnde Inselmarkierung, Fußnote sowie unbekannte/doppelte Länder und als Fußnote getarnte Tarifdaten geprüft.
- Isolierte MariaDB ohne Netzwerk/Events, nur synthetische Testdaten: tatsächlicher Angebotsspeicherweg, erneutes Laden, Kopieren, Alias-Aktualisierung, Entfernen der Markierung, Preise, PDF-Daten, Angebots-/Bausteingrenzen und bestehender Rollbacktest erfolgreich. Die alte Testhülle besitzt keine Audit-Tabelle und meldet dies bei zwei Aktionen; eine neue Prüfung der Betriebsprotokollierung ist damit nicht belegt.
- Bestehende Paket-/Einzelzonenimporte und FP/VP-Importauswahl geprüft. PHP-Syntax für vier Laufzeitdateien und vier PHP-Testdateien geprüft.
- Bestehende echte Fracht-View in synthetischer Hülle vor/nach Änderung bei 1440 und 390 px verglichen: 34 Länder, 263 Preise, Tabellenende, unveränderter Import-Payload, Fußnote und einmaliger Rücksprung über `page_back_action()` im gemeinsamen Kopf. Keine Layout-/Assetänderung; vorhandene `.w-small.w-muted`-Hinweisfläche und gemeinsame PDF-Ausgabe beibehalten. Maßgeblich: `_docs/grafik-und-designregeln.md`, „Seitenstruktur“, „Tabellen und Listen“, „Responsive Regeln“, „PDF- und Grafikregeln“.
- mPDF- und SimplePdf-Testausgaben als A4 gerendert und vollständig angesehen: PLZ-Hinweis lesbar, vollständige Tabelle, Preise einschließlich letzter Überschrift weiterhin rechtsbündig. Die synthetische Seitenhülle ist keine angemeldete Produktivabnahme.
- Grafikcheck: 468 bestehende Warnsignale im Projekt; kein Treffer in den drei bearbeiteten Ausgaben. Kein Umbau unbeteiligter Bereiche und keine pauschale Richtlinienkonformität behauptet.

**Offen:** Nach Nutzerupload im Zielsystem normal neu laden, Import einer konkret autorisierten Testmatrix mit anderer Länderkombination, Speichern/Neuladen und PDF prüfen. Keine operativen Angebote allein zu Testzwecken ändern. Anmeldung, Rollenwechsel, Freigabe, Versand, Kundenlink und Archiv wurden in dieser Ergänzung nicht verändert oder erneut produktiv geprüft.

## Sicherheitsumfang / NIS2

Strikte Zuordnung über gemeinsame Namen/Aliasse, Dublettenprüfung nach Länderkennung und bisherige Größen-/Preisprüfungen verhindern stilles Verfälschen von Tarifen. Nur eine exakt erkannte Fußnotenzeile ohne Werte wird übersprungen. Unveränderte gebundene SQL-Abfragen, Transaktionen, CSRF und live geprüfte Zugriffswege bleiben maßgeblich; keine neuen Routen, Rechte, Abhängigkeiten, Secrets, Runtime-URLs oder Jobs. Zuständigkeiten für Sicherung, Vorfälle und Meldungen bleiben in `_manual/07-sicherheit-und-notfall.md`.

Am 13.10.2026 anhand der [behördlichen Gesetzgebungs-FAQ](https://www.bundesamt-cybersicherheit.gv.at/faq/gesetzgebung.html) geprüft: NISG 2026 seit 01.10.2026 vollständig in Kraft; Maßnahmenpflichten für betroffene Einrichtungen ab diesem Zeitpunkt. Grundlage: [NIS2-Richtlinie, Artikel 20, 21 und 23](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de). Organisatorische Betroffenheit und Meldepflichten bleiben gesondert zu klären; diese Importkorrektur trifft keine Konformitätsaussage.
