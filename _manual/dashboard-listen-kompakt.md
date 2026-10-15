> Nachtrag 15.10.2026 – Auf Nutzerauftrag die Unterzeilen „Nach letzter Änderung sortiert“ und „Verantwortung, Anlage oder Angebotsbezug“ entfernt. Das gemeinsame Überschriftenmuster und beide Überschriften bleiben erhalten; Seitenkopf/Rücksprung unverändert. Die vorherige kompakte CSS und View wurden mittlerweile lesend auf dem Server bestätigt. **Für diesen Nachtrag nur `app/Views/dashboard/index.php` hochladen.** Keine Assetänderung/Migration. PHP-Syntax und vorhandene 36 Browserkombinationen bestanden; vollständige Listen bei 1440/390 px visuell geprüft. Screenshots unter `_docs/pruefnachweise/dashboard-listen-kompakt/ohne-unterzeilen/`. Neuer Viewstand bereitgestellt, dessen Upload und produktive Sichtprüfung noch offen. Der reine Textdiff ändert keine sicherheitsrelevanten Abläufe; Sicherheitseinordnung unten bleibt bestehen. Rückweg: die beiden entfernten Textcontainer aus der gesicherten Server-View wieder einsetzen, keine Datenbankaktion.

# Kompakte Dashboard-Einträge

Stand 15.10.2026. Folgeauftrag: einzelne Einträge kompakter darstellen und „Meine Kunden“ im Listenbereich in „Meine aktuellen Kunden“ umbenennen. Lokal geprüft und zum Nutzerupload bereitgestellt; neue Darstellung noch nicht produktiv abgenommen. Ersetzt das Paket `dashboard-listen-layout-upload.json`.

## Darstellung

Vorhandenes gemeinsames Listen-/Kartenmuster weiterverwendet. Kleinere globale Abstände (12 px innen, 8 px zwischen zusammengehörigen Teilen). In schmalen Listenspalten stehen Text und Kontaktdaten oben, Status links und Aktionen rechts in einer gemeinsamen unteren Zeile. Anheften steht oben rechts im reservierten Bereich. Buttons bleiben bei Platzmangel umbrechbar; mobil stehen die eigentlichen Aktionen weiterhin untereinander. Alle Aktionen besitzen mindestens 44 × 44 px. Breite Listenspalten behalten die bisherige Zeilenanordnung.

Keine erzwungene gleiche Kartenhöhe mehr: eine kurze Angebotsliste endet nach ihrem letzten Eintrag. Vollständige Namen, Angebotstitel, Kontaktangaben und Status bleiben erhalten. Keine Kürzung, kein neuer Tooltip, keine neue Bedienfunktion. Ziele, Datenabfragen, Berechtigungen, CSRF und Anheften-JavaScript unverändert. Die KPI-Bezeichnung „Meine Kunden“ bleibt unverändert; nur die ausdrücklich genannte Listenüberschrift wird „Meine aktuellen Kunden“.

Gemeinsame UIkit-/w-card-Buttons, Badges, Hilfsicons und Abstandstokens; Referenz `_docs/grafik-und-designregeln.md`, Abschnitte „Abstände“, „Karten“, „Lange Namen“, „Responsive Regeln“ und „Implementierungsregeln“. Der Größencontainer wird auf beide Dashboard-Listenspalten begrenzt. Keine Änderung anderer Karten, PDF-Vorlagen oder Formulare. Rücksprungprüfung: Dashboard-Einstiegsseite weiterhin ohne Rücksprungaktion; Seitenkopf und Navigation unverändert.

## Upload

Nur diese beiden Dateien an ihren gleichnamigen relativen Pfaden unter `httpdocs` hochladen:

1. `public/assets/admin/admin-pro.css`
2. `app/Views/dashboard/index.php`

Vorher beide Serverdateien sichern. Keine Migration, Aktivierung, Abmeldung oder Wartungsphase. Tests, Prüfbilder und Dokumentation nicht hochladen. Manifest: `dashboard-listen-kompakt-upload.json`. Der vorherige Fehlerkorrekturstand der CSS-Datei ist im Serverabgleich bereits vorhanden; dessen Schutz gegen zusammengedrückte Namen bleibt im neuen Paket enthalten.

Server-CSS, View und `App/Admin/Layout.php` unmittelbar vor Bereitstellung lesend per SFTP mit lokalem Ausgangsstand identisch verglichen; Hostschlüssel gegen bekannte SSH-Schlüssel geprüft. Die CSS-Inhaltsversionierung ist damit auch im Serverstand bestätigt. Erwartete Asset-URL nach Upload: `/assets/admin/admin-pro.css?v=7e66baa88f9c`. Normales Neuladen genügt; die tatsächliche Auslieferung ist nach Upload noch zu kontrollieren.

Rückweg: gesicherte CSS-Datei und Dashboard-View wiederherstellen, sofern keine zwischenzeitlichen Änderungen hinzukamen; andernfalls nur diesen abgegrenzten Diff zurücknehmen. Kein Datenbank-Restore.

## Nachweise

- Isolierte Arbeitskopie; echte Dashboard-View und bestehendes Anheften-JavaScript mit synthetischen Daten. Sämtliche Browseranfragen lokal abgefangen, kein produktiver Schreib- oder Versandtest.
- `dashboard_lists_browser_test.cjs`: 36 Kombinationen bei 320, 390, 640, 768, 1100, 1200, 1440, 1800 und 2560 px; mit/ohne News, mit/ohne Anheften, leere Listen, lange Namen und Kontaktdaten. Lesbare Textbreite, kein Überlauf/Überlappen, natürliche Kartenhöhen, 44-px-Aktionen, unveränderte Links, neue Überschrift, synthetisches Anheften mit CSRF/Mandantenkontext, Tastaturfokus und Drag-Markierung bestanden.
- Vollständige betroffene Listenflächen bei 1200/1440 px Desktop und 390 px Mobil visuell geprüft. Beide Listenüberschriften bei den geprüften schmalen Desktop-Karten zweizeilig. Der konkrete Umbruch bleibt von verfügbarer Breite, Schrift und Zoom abhängig; keine künstlichen Zeilenumbrüche ergänzt.
- Kurzer synthetischer Kundeneintrag bei 1200/1440 px: 178,5 → 134,5 px Höhe (rund 25 % weniger), bei 390 px: 221 → 185 px. Leerer Höhenausgleich zwischen den Listen entfällt vollständig.
- Bestehender Dashboard-KPI-Browsertest und `dashboard_new_structure_test.php` bestanden. PHP-Syntax der View und JavaScript-Syntax bestanden.
- Grafikcheck weiterhin 468 Bestandswarnungen; nach Bereinigung verschobener Zeilennummern keine neue Warnung. Bekannter unabhängiger Länderanzeige-Testfehler aus dem Vorgängerpaket unverändert dokumentiert; kein neuer Auftrag zu dessen Korrektur.
- Screenshots und Messwerte unter `_docs/pruefnachweise/dashboard-listen-kompakt/`. Keine vollständige Testsuite und noch keine Prüfung des korrigierten produktiven Stands.

## Sicherheit und offene Abnahme

NIS2-bezogener Umfang wie im Vorgängerpaket: sichere Wartung mit isolierter Prüfung, begrenztem Upload, Konfliktprüfung und dateibasiertem Rückweg. Keine neue Abhängigkeit, externe Runtimequelle, Datenänderung oder Änderung an Zugriffs-/Mandanten-/MFA-/Kryptografie-/Auditregeln. Quellen und organisatorische Zuständigkeiten siehe `dashboard-listen-layout.md` sowie `07-sicherheit-und-notfall.md`; keine Konformitätsbehauptung.

Offen: Nutzerupload beider Dateien, danach tatsächliche CSS-URL und neue Überschrift nach normalem Neuladen kontrollieren sowie vollständige Listen auf Desktop/Mobil mit News und Schreibtisch produktiv visuell abnehmen. Keine operativen Datensätze zur Prüfung ändern. Bis dahin **bereitgestellt, produktive Abnahme offen**.
