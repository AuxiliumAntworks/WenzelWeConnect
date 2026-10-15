# Angebotsvorlagen: neue Zuordnungen behalten – 15.10.2026

## Ursache und Korrektur

Auf `/system/settings/block-templates?edit=2` ging ein neues Häkchen unter „Leistungsgruppen / Reihenfolge“ beim Speichern verloren, wenn der Baustein links nicht zusätzlich aktiviert wurde. `OfferServiceTemplateService::fromPost()` berücksichtigt ausschließlich Mitgliedschaften aktiv ausgewählter Bausteine. Der Browser synchronisierte die beiden Felder bisher nicht.

Beim ausdrücklichen Anhaken einer zulässigen Gruppenzuordnung wird nun der zugehörige Baustein unter „Aktiv“ ebenfalls angehakt. Kein automatisches Zuordnen zu anderen Gruppen. Bewusstes späteres Deaktivieren bleibt bestehen; bloße Aktualisierung, Laden, Umbenennen oder Abwählen einer einzelnen Mitgliedschaft aktiviert keinen Baustein. Auswahlbeschränkungen, Reihenfolge und Mehrfachzuordnung bleiben erhalten.

## Bereitstellung und Rückweg

Nur `public/assets/admin/offer-template-service-groups.js` hochladen. Die bestehende PHP-View versioniert dieses Asset bereits mit SHA-256; normal neu laden. Keine Migration, Konfiguration, PDF-Layoutänderung oder zusätzliche Aktivierung. Vor Upload Serverdatei sichern; Rückweg ausschließlich durch Wiederherstellen dieser Datei, ohne Datenbankrücksicherung. Tests und Testrouter nicht hochladen.

Sieben zusammengehörige Serverdateien vor Umsetzung und unmittelbar vor Bereitstellung per SFTP mit geprüftem Hostschlüssel ausschließlich gelesen: alle entsprechen der Ausgangsbasis. Das geprüfte Paket wurde in den normalen Projektordner übernommen; parallele Änderungen wurden durch Hashprüfung geschützt. Den Upload startet der Nutzer.

## Prüfungen und Grenzen

- Ausgangsfehler mit echtem PHP-Zuordnungsservice und synthetischen Daten reproduziert: neue Mitgliedschaft ohne aktive Bausteinauswahl geht verloren.
- Browserregression in Chrome mit echter View, echten Assets, FormData, HTTP-POST und erneut gerenderter Antwort. Unveränderter Servercode: FAIL bei Aktivierung; korrigierter Code: PASS. Neue/dynamisch erzeugte Gruppen, mehrere Mitgliedschaften, unabhängige Reihenfolge, Entfernung, bewusstes Deaktivieren, bestehende und unzulässige Zuordnungen geprüft.
- Fixture speichert synthetische Daten in isolierter PHP-Session und nutzt SQLite im Speicher für den echten Validierungsservice. Keine vollständige MariaDB-/Produktivcontrollerintegration; diese Backendwege wurden nicht verändert.
- Drei PHP-Regressionen bestanden: `offer_template_compact_view_test.php`, `offer_block_template_display_order_test.php`, `offer_block_template_daily_price_selection_test.php`. JavaScript-/PHP-Syntax und gezieltes Design-System-Audit bestanden.
- Bestehende gemeinsame `wc-table`-Darstellung und `page_back_action()` unverändert. Desktop 1440 px / Mobil 390 px lokal visuell kontrolliert, Kopf, mittlere und untere Auswahlbereiche, ausgewählte/abgewählte Felder und lange Bezeichnungen. Mobile neue Gruppenzuordnung direkt bedient, gespeichert und beide Häkchen nach Wiederladen bestätigt. Keine Änderung an CSS, HTML, Navigation oder PDF-Vorlagen. Der bestehende Umbruch der Desktopüberschrift „Aktiv“ in der schmalen Tabellenspalte bleibt unverändert; keine zusätzliche Layoutkorrektur beauftragt.
- Die bestehende Beschreibung ohne Editor bleibt außerhalb dieser Auswahlkorrektur; kein Textarea-Umbau oder Editorwechsel.

Reproduzierbarer Browsertest: isolierte Kopie ohne Produktivkonfiguration; `php -S 127.0.0.1:8862 -t public tests/support/offer_template_compact_router.php`, anschließend `/system/settings/block-templates?fresh=1&long=1&assignment_test=1`. Der Test schreibt ausschließlich in die synthetische Fixture-Session.

## Sicherheit und NIS2

Risiko im Änderungsumfang: stiller Verlust einer ausdrücklich gewählten Zuordnung. Maßnahme: Formularzustand gezielt synchronisieren und Speicherung/Wiederladen prüfen. Keine neue Abhängigkeit, Runtime-URL, Berechtigung, Mandantenfreigabe oder Datenbankänderung. Bestehende serverseitige Berechtigungs-, CSRF-, Revisions- und Zuordnungsprüfungen einschließlich globaler Sysadmin-Regeln werden unverändert durchlaufen. Keine operativen Datensätze verändert und keine Nachricht versendet. Dateisicherung und begrenzter Rückweg erhalten die Verfügbarkeit.

Offizielle Grundlagen am 15.10.2026 geprüft: [Richtlinie (EU) 2022/2555](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de), [österreichisches NISG 2026, § 51](https://ris.bka.gv.at/eli/bgbl/i/2025/94/P51/NOR40273912) zum Inkrafttreten und den besonderen Übergangsbestimmungen. Die allgemeinen Regelungen gelten seit 01.10.2026; Übergänge für CSIRTs/Prüfstellen sind keine allgemeine Aussetzung der Entwicklungsvorgaben. Die konkrete organisatorische Betroffenheit wird durch diese Fehlerkorrektur nicht festgestellt; Zuständigkeiten, Meldeprozesse und organisatorische Pflichten bleiben gemäß `07-sicherheit-und-notfall.md` betriebliche Aufgaben. Keine NIS2-Konformitätsbehauptung.

## Offene Abnahme

Bereitgestellt und lokal geprüft, noch nicht hochgeladen oder produktiv abgenommen. Nach Nutzerupload Asset-URL nach normalem Neuladen sowie Desktop-/Mobilbedienung im Zielsystem kontrollieren. Produktive Speicherung nur mit konkret autorisiertem Testfall; keine operative Vorlage allein zum Test verändern.
