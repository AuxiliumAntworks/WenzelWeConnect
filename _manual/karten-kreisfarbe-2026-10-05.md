# Kreisfarbe der Kennzahlenkarten je Mandant

Stand: 05.10.2026. Lokal geprüft und zum Nutzerupload vorbereitet; Upload und produktive Abnahme offen.

## Bedienung und Wirkung

Unter **Einstellungen → Design & PDF → Farben → Kennzahlenkarten** steht **Kreise in Kennzahlenkarten**. Im Reiter **Grundwert** wird die gemeinsame Vorgabe gepflegt. In jedem Mandantenreiter lässt sich mit **Eigene Werte** eine eigene Farbe speichern; **Grundwert verwenden** stellt die laufende Vererbung wieder her. Die Einstellung gilt für die gemeinsame Kartenkomponente `w-kpi`, einschließlich der fünf Angebots-/Kundenkarten und der Kennzahlen des Datendashboards.

Der Nutzer hat ausdrücklich bestätigt, dass die Farbe auch im normalen Dashboard für den aktiven Arbeitsmandanten wirken soll. Ausschließlich dieser neue Parameter wird dafür aus dem vorbereiteten Designprofil gelesen. Andere vorbereitete Designwerte werden dadurch nicht aktiviert. Die autorisierte Dashboard-Designvorschau verwendet wie bisher ihr ausgewähltes Profil. Ohne gespeicherten Wert bleibt der bisherige Kreis erhalten: Grün `#82BC21`, 13 % Deckkraft, unveränderte Größe und Position. Die gewählte Farbe ist der Farbton vor Anwendung der unveränderten Deckkraft.

## Uploadpaket

Die sieben Laufzeitdateien liegen im normalen Projektordner an diesen relativen Pfaden. Nur dieses Paket gemeinsam an die entsprechenden Pfade unter `httpdocs` hochladen; Manifest: `karten-kreisfarbe-upload.json`.

1. `app/Tenancy/TenantCardCircleColor.php` – neu
2. `app/Tenancy/TenantDesignParameterCatalog.php`
3. `app/Http/Controller/DesignSettingsController.php`
4. `public/assets/admin/admin-pro.css`
5. `public/assets/admin/design-settings.js`
6. `app/Admin/Layout.php`
7. `app/Views/settings/design.php`

Keine neue Migration, kein Datenimport und kein neuer Aktivierungsbefehl. Voraussetzung für die mandantenbezogene Laufzeitwirkung sind die vorhandenen Migrationen/Designprofile und die bestehenden Flags `TENANT_DESIGN_PARAMETERS=1` sowie `TENANT_WORKSPACE_UI=1`. Keine Mandantenfreigaben oder Rollen ändern. Der Nutzer übernimmt den Upload. Tests und lokale Vorschau-Router nicht hochladen.

Vor Upload die sechs bisherigen Serverdateien sichern und zwischenzeitliche Änderungen vergleichen. Der lesende FTPS-Abgleich wurde zweimal versucht: Anmeldung erfolgreich, Datenkanal mit Zeitüberschreitung; ein vollständiger aktueller Serverquellvergleich liegt deshalb nicht vor. Der Produktivbrowser bestätigte lesend den Ausgangszustand der Kreisfarbe und das vorhandene Grundwert-/Mandantenformular. Fremde Änderungen im lokalen Projektordner wurden bei der Übernahme erhalten.

CSS und JavaScript erhalten Inhalts-Hashes in ihren Asset-URLs. Nach Upload genügt normales Neuladen; ein Hard-Reload ist kein Bestandteil der Einführung.

## Nachweise

- Isolierte MariaDB: Farbe speichern/neu laden, Mandantentrennung, Grundwertwechsel, eigene Werte einschließlich eines zunächst identischen Grundwerts, Rückkehr zur Vererbung und ungültige Eingaben bestanden.
- Aktiver globaler Sysadmin ohne Mitgliedschaft/Einzelgrant, normaler Benutzer, gesperrtes Konto, Mitgliedschaftsentzug, Sysadmin-Rollenentzug, ungültige Domain und technische Arbeitsbereichsfreigabe geprüft. Darstellung benötigt keine Designverwaltungsrechte, wohl aber den durch `TenantWorkspace` bestätigten Arbeitskontext. Speichern nutzt unverändert die transaktionalen Rechte-, Signatur-, CSRF-, Versions- und Auditprüfungen.
- Im lokalen Browser die vollständige bestehende Dashboard-View mit synthetischen Daten gerendert. Gespeichertes `#53b89b` ergibt auf den fünf Karten `rgba(83,184,155,0.13)` bei unverändert 112 px Kreisdurchmesser. Formularspeicherung und Reload im Browser bestätigt.
- Bestehendes Farbfeldmuster `wc-color-input`/`wc-design-field`, kompakte Zweispalten-Gruppe `wc-design-grid--two` und vorhandene Vererbungssteuerung verwendet; mobil eine Spalte. Desktop und 390 px Mobil visuell geprüft, mobiles Eingabefeld 342 × 44 px ohne Dokumentüberbreite. Übrige Formulargruppen und Akkordeons nicht umgestaltet.
- Beim Vererbungswechsel erkannte veraltete HEX-Anzeige im gemeinsamen Farbfeld-Skript korrigiert: sowohl `input` als auch `change` aktualisieren den Wert. Produktionseventbindung im isolierten Node-Test auf manuelle Eingabe, Vererbung und wiederhergestellten Eigenwert geprüft. Die abschließende erneute Browserprüfung dieses letzten JavaScript-Deltas blieb nach einem Timeout der automatischen Freigabeprüfung und anschließendem Browser-Verbindungsfehler offen. Die vorangehende visuelle Desktop-/Mobilprüfung fand statt.
- PHP-/JavaScript-Syntax, Klassenimporte, Button-/Designmusterregressionen und Design-System-Audit bestanden. Grafikrichtliniencheck: 468 bestehende Risikosignale, keine pauschale Richtlinienkonformität unbeteiligter Bestandsbereiche behauptet.

## Offene Abnahme und Rückweg

Offen: Serverquellvergleich/Sicherung, Nutzerupload und Prüfung des tatsächlich ausgelieferten Pakets. Danach per normalem Reload die neuen CSS-/JavaScript-Hashes und initialisierte Farbfelder prüfen; Grundwert-/Eigenwertumschaltung einschließlich HEX-Anzeige sowie Desktop/Mobil kontrollieren. Eine produktive Einstellungsänderung nur mit gewünschtem Farbwert vornehmen, keine operativen Angebote als Tests verändern. Die Kreisfarbe im normalen Dashboard und in der vorhandenen Designvorschau vergleichen. Bis dahin keine produktive Fertigmeldung.

Rückweg: sechs gesicherte Bestandsdateien als zusammengehörigen Stand zurücknehmen; den unreferenzierten neuen Service zunächst liegen lassen. Gespeicherte Farbparameter und parallel entstandene Daten erhalten, keine Datenbank zurückspielen. Bei Rücknahme des Katalogs vorhandene neue Profilwerte berücksichtigen: vorübergehend keine Designprofile mit dem alten Katalog speichern, solange `color_card_circle` dort nicht bekannt ist. Für einen reinen optischen Rückweg vorzugsweise nur Layout/CSS auf den gesicherten Stand zurücknehmen und den erweiterten Katalog/Formularstand beibehalten.
