# Angebotsbaustein: Rücksprung im Kopfbereich

Stand: 07.10.2026 – lokal geprüft und für Nutzerupload bereitgestellt; Upload und produktive Abnahme offen.

## Änderung

„Zurück zur Übersicht“ steht über `page_back_action()` in der gemeinsamen `wc-page-header`-Komponente. Der bisherige Link in der dunklen Baustein-Aktionsfläche entfällt. Linkziel, Hinweis zum Verwerfen ungespeicherter Änderungen und `data-offer-overview-back` für die Übersichts-/Detailnavigation bleiben erhalten. PDF und Speicher-/Schließen-Aktionen bleiben bestehen. Vorheriger/Nächster stehen als reine Pfeile in einer rechtsbündigen Gruppe; ihre Ziele und Verfügbarkeit bleiben erhalten.

Der gemeinsame Helper akzeptiert optional HTML-Attribute; bestehende Aufrufe bleiben kompatibel. Keine Änderung an Rechten, Speicherlogik oder Schema. Die kleine CSS-Ergänzung verwendet bestehende Klickflächen- und Abstandstokens; `admin-pro.css` erhält automatisch einen Inhalts-Hash in der Asset-URL. Die globale Prüfpflicht steht in `AGENTS.md` und `_docs/grafik-und-designregeln.md`.

## Upload und Rückweg

Nur diese Laufzeitdateien in dieser Reihenfolge hochladen:

1. `app/Helpers/admin.php`
2. `public/assets/admin/admin-pro.css`
3. `app/Views/offers/block-edit.php`

Manifest: `angebotsbaustein-ruecksprung-upload.json`. Alle drei Dateien vor Upload sichern und jeweils vollständig/atomar ersetzen. Keine Migration oder Aktivierung nötig. Das CSS wird über den bestehenden Inhalts-Hash geladen; nach normalem Neuladen die neue Asset-URL prüfen. Rückweg: zuerst die gesicherte View, dann das CSS und bei Bedarf den Helper wiederherstellen; keine Datenbankwiederherstellung. Der Projektordner enthält weitere parallele Arbeitspakete: kein pauschaler Upload aller Änderungen für diesen Auftrag.

## Nachweise und offene Abnahme

- Produktive Ausgangsansicht des gemeldeten Bausteins ausschließlich lesend auf Desktop und Mobil geprüft: Rücksprung außerhalb des Kopfbereichs bestätigt.
- Alle drei Laufzeitdateien unmittelbar vor Übergabe per SFTP mit Hostschlüsselprüfung gelesen; der Server hält noch den Ausgangsstand ohne die vorherige Rücksprungänderung. Keine parallele Änderung der betroffenen Dateien.
- PHP-Syntax, Struktur-/Prioritätslayout, gemeinsamer Header sowie DOM-Regression für fünf Bausteinvarianten bestanden. Beide Pfeile sind ohne sichtbaren Text, mit Tooltip und zugänglichem Namen; normale und Fracht-Linkziele bleiben erhalten. Rücksprung jeweils genau einmal im Header; Ziel, Beschriftung, Tooltip und Formularaktionen erhalten. Bestehende Aufrufe des Helpers geprüft.
- Lokale Browserprüfung bei 1440, 1024, 768, 390 und 320 px mit synthetischen Daten, gemeinsamem Helper und bestehender Headerstruktur/CSS: Rücksprung innerhalb des 160/220 px hohen Kopfbereichs, 44 px Buttonhöhe, kein horizontaler Überlauf. Schritt-Pfeile rechtsbündig, jeweils 44 × 44 px; kein horizontaler Überlauf. Mobile Gesamtfläche einschließlich langer Bausteinbezeichnung und Speicherleiste geprüft. Vorschau nutzt einen Test-Header entsprechend der gemeinsamen Struktur; keine vollständige produktive Editorinitialisierung.
- Design-System-Audit erfolgreich. Grafikprüfung meldet 468 projektweite Risikosignale; neue Regel ist ausschließlich auf die Bausteinpfeile begrenzt und verwendet vorhandene Tokens. Keine pauschale Konformitätsaussage für unbeteiligte Seiten.
- Bestehende Übersichts-Rücksprung-Browserfixture auf die Headerposition und Baustein-Designfixture auf den zugänglichen Namen angepasst; JavaScript-Syntax geprüft; deren automatischer Browserlauf wurde nicht ausgeführt. Das zuständige Navigationsskript bleibt unverändert.
- Offen nach Nutzerupload: gemeldete URL normal neu laden, Header und Rücksprung, rechtsbündige Pfeile samt Tooltip und Ziele auf Desktop/Mobil, Rückkehr zur Übersicht sowie vorhandenen Split-Detailmodus prüfen. Nach normalem Neuladen den neuen CSS-Inhalts-Hash und die initialisierten UIkit-Pfeile kontrollieren. Keine operativen Speicher-/Versandtests vorgenommen; keine fachliche Speicherlogik geändert. Erst diese Zielsystemprüfung schließt die Oberflächenabnahme ab.
