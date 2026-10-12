# Frachtbaustein ohne zusätzlichen Matrix-Ladebereich

Nutzerauftrag 08.10.2026: Die Karte „Frachtkosten-Matrix laden“ aus der Bausteinbearbeitung entfernen, da die Frachtmatrix als nächster Arbeitsschritt folgt.

## Umfang und Upload

Einzige Laufzeitdatei: `app/Views/offers/block-edit.php`.

Entfernt werden nur die zusätzliche Stammmatrix-Auswahl, Vorschau, Prüfung und Übernahme innerhalb dieser Karte. Direkter Link „Matrix laden“, Bausteinnavigation, Einleit-/Ausleittext, Tabellenfelder, PDF-Einstellungen, Status und sämtliche Speicheraktionen bleiben erhalten. Der nachfolgende Frachtmatrix-Schritt und alle Daten-/Speicher-/Berechtigungsdienste bleiben unverändert. Bestehende `wc-section`-Bereiche und `page_back_action()` im gemeinsamen Kopf werden weiterverwendet.

Die Datei liegt am vorgesehenen Pfad im normalen Projektordner bereit. Nur diese Laufzeitdatei hochladen; andere parallele Änderungen sind kein Bestandteil dieses Auftrags. Keine Migration, keine Aktivierung und keine CSS-/JavaScript-Änderung erforderlich. Nach Upload normal neu laden.

Serverdatei vor Upload sichern und vollständig ersetzen. Rückweg: nur diese View zurückspielen; kein Datenbank-Restore. Lokaler Ausgangsstand und lesend gelesener Serverstand liegen unter `/private/tmp/weconnect-remove-matrix-94xaoq89/baseline/` bzw. `server/`. Prüfsummen: `frachtbaustein-ladebereich-entfernt-upload.json`.

## Prüfung und Grenzen

- Produktiven Ausgangsstand von Angebot 658 / Baustein 9021 lesend auf Desktop/Mobil aufgenommen; keine operativen Daten geändert. View vor Umsetzung und unmittelbar vor Bereitstellung per SFTP mit Hostschlüsselprüfung gelesen: identisch zum lokalen Ausgangsstand.
- Isolierte Arbeitskopie; synthetische Renderdaten mit SQLite im Speicher. PHP-Syntax sowie bestehende Header-/Navigations-/Seitenumbruch-/Strukturregressionen bestanden. Header-Test um Erhalt des Formulars und Abwesenheit des Ladebereichs ergänzt.
- Exakter HTML-Vorher-/Nachhervergleich in fünf Editorvarianten: ausschließlich die beauftragte Karte entfällt; sonst identische Ausgabe (CSRF normalisiert).
- Gesamte isolierte Formularfläche auf Desktop (tatsächliche Browserbreite 1800 px) und Mobil (390 px) visuell geprüft; keine horizontale Überbreite, Rücksprung genau einmal im Kopf. Desktop-Feldpaar Struktur/Seitenumbruch: identische Oberkante und 44 px Höhe. Leere/befüllte Textfelder, langer Titel und geöffnete Einstellungen geprüft.
- Grafikcheck: 468 bereits vorhandene Hinweise, bis auf verschobene Zeilennummern identisch zum Ausgangsstand. Keine neuen Grafiksignale.
- Bestehenden Browserregressionstest an den entfallenen Picker angepasst und JavaScript-Syntax geprüft. Gesamte automatisierte Browser-Suite nicht ausgeführt; die gezielte visuelle Prüfung erfolgte über den Browser. Lokale Renderfixture initialisiert die produktiven Texteditoren nicht. Kein neuer Speicher-Roundtrip oder PDF-End-to-End-Test: Speicher-/PDF-Code und Formularausgabe sind unverändert.

## Offene Abnahme

Status: lokal geprüft und zum Nutzerupload bereitgestellt; noch nicht hochgeladen oder produktiv abgenommen.

Abschlusskriterium nach Nutzerupload: Bei normalem Neuladen ist die Karte auf Desktop und Mobil verschwunden; Texteditoren initialisieren vollständig, Kopf-Rücksprung und nächste Frachtmatrix bleiben erreichbar, Texte/PDF-Einstellungen und Speicherleiste bleiben erhalten. Diese Zielsystemprüfung ist noch offen.
