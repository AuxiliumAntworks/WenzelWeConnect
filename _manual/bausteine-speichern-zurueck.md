# Speichern und zurück in allen Angebotsbausteinen

Stand 08.10.2026: Auf Nutzerpräzisierung gilt die bisherige Frachtaktion für alle Bausteine. Lokal geprüft und im Projektordner bereitgestellt; Nutzerupload und produktive Abnahme offen.

## Verhalten

Alle Editorarten der gemeinsamen Bausteinbearbeitung erhalten „Speichern und zurück“ direkt vor „Speichern und weiter“. Linker UIkit-Pfeil, gemeinsames `wc-button--icon`, dunkelblaue Navigationsfarbe und Tooltip „Speichert mit aktuellem Status und öffnet den vorigen Baustein“. Sechs Icons bleiben auf Desktop/Mobil in einer Zeile mit 44 × 44 px. Die separate Frachtmatrix besitzt die bereits ergänzte Aktion; der ungespeicherte Rücksprung bleibt im gemeinsamen Kopf.

Die neue Aktion durchläuft die bestehende fachliche Speicherverarbeitung einschließlich Validierungen und behält den gewählten Status offen/fertig/übersprungen. Danach öffnet sie über die gemeinsame Vorgängersuche den vorigen aktiven Angebotsbaustein, ohne Vorgänger die Übersicht. Sichtbarer Submit-Button hat Vorrang vor Hidden-Fallback; Bedienung ohne JavaScript funktioniert. Keine neue Route, Rechteänderung oder Betriebsfreigabe. Vorlagenübernahme und andere Spezialaktionen bleiben unverändert.

## Upload und Rückweg

Zwei zusätzliche Laufzeitdateien: `app/Services/OfferBlockEditSaveService.php` und `app/Views/offers/block-edit.php`. Keine Migration und keine CSS-/JS-Änderung. Voraussetzung sind die bereits ergänzten Navigationsmethoden `previousBlockId()` und `previousUrl()`. Die Gesamtdateiliste `bausteine-speichern-zurueck-upload.json` enthält auch die vier Dateien des Frachtauftrags; diese waren beim lesenden Serverabgleich bereits bytegleich zum erweiterten Projektstand.

Tests, Designregel und Changelog gehören zur Übergabe. Die Paketliste filtert keine weiteren Dateien aus dem Git-gesteuerten Upload. Zwei Dateisicherungen unter `/private/tmp/weconnect-all-blocks-prev-2x91ob2d/before/`; gemeinsam zurückspielbar, ohne Datenbank-Restore oder Rücksetzen gespeicherter Inhalte/Status. Parallel entfernte alte Matrixauswahl und zugehörige Tests wurden ausdrücklich erhalten.

## Prüfungen und Grenzen

- Gemeinsame produktive Zusatzleistungsansicht lesend aufgenommen. Sechs Paketdateien vor Entwicklung und vor Bereitstellung per SFTP verglichen; parallele View-/Teständerung übernommen und erneut geprüft.
- Tatsächliche gemeinsame Speicherverarbeitung mit isolierter SQLite: Inhalt/Titel und drei Status gespeichert/wiedergelesen; Submit-Button, Hidden-Fallback, benannte Aktion, korrekter Vorgänger, erster Baustein und Schreibfehler ohne Navigation bestanden. Unternehmensrichtlinie ist im gezielten Test eine unabhängige Testgrenze; kein produktiver Berechtigungsnachweis.
- Fünf Editor-Renderfälle (Intermodal, Freitext, leerer Editor, Spot-Fracht, Frachtmatrix): sechs Aktionen, Reihenfolge, zugängliche Namen, Tooltip, Formbindung, Hidden-Fallback und Kopf-Rücksprung bestanden. Aktion steht außerhalb editorabhängiger Bedingungen und gilt damit auch für die übrigen Editorarten.
- PHP-Syntax sowie vorhandene Navigations-/Strukturregressionen bestanden. Desktop und 320-px-Mobilansicht visuell geprüft: sechs sichtbare Icons mit jeweils 44 × 44 px, Statusauswahl und Fokus erhalten.
- Ursprünglicher View-Designaudit: dieselben 30 Bestandsabweichungen vor/nach Aktionsergänzung; keine neue Inline-/Designabweichung durch den Button. Parallele Entfernung der alten Matrixauswahl reduziert unabhängig davon Altstellen. Kein Umbau unbeteiligter Bereiche.

Offen: Nutzerupload der beiden neuen Dateien und Zielsystemabnahme nach normalem Neuladen auf Desktop/Mobil. Keine produktive Speicherabnahme und keine vollständigen fachlichen Schreibtests jedes Spezialeditors behauptet. Operative Testschreibvorgänge nur mit konkret autorisiertem Testfall.
