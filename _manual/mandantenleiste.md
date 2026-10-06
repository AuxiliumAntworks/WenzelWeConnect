# Andockende Mandantenleiste – 06.10.2026

## Verhalten und Umfang

Die gemeinsame `wc-tenant-switcher`-Navigation bleibt beim Scrollen unmittelbar unter der Hauptnavigation erreichbar. Die Höhe der Hauptnavigation wird gemessen und bei Größenänderungen aktualisiert. Auf schmalen Geräten scrollen nur die Mandantenreiter horizontal; das Speichern-Icon bleibt rechts stehen. Gemeinsame Tab-Markierung, Button-Tokens und 44 × 44 px Klickfläche werden weiterverwendet. Das lokale Lucide-Save-SVG trägt die mitgelieferte ISC-Lizenz; es entsteht keine externe Runtime-Abhängigkeit.

Auf ausdrückliche Präzisierung des Nutzers gilt das Icon ausschließlich für vorhandene direkte Speicheraktionen. Es aktiviert den ursprünglichen Button per `click()`. Dadurch bleiben dessen Formularzuordnung, onclick, Submitterwerte, native Validierung, Editor.js-Synchronisierung, CSRF-/Mandantenbindung und serverseitige Berechtigungsprüfung erhalten. Die vorhandenen Buttons bleiben bestehen. In den Maileinstellungen löst das Icon ausschließlich „Maileinstellungen speichern“ aus, niemals den Mailtester.

Angebunden: Maileinstellungen, Mailvorlagen, Mandanten-Firmendaten, Angebotsnummernkreise, Kundenstandardwerte, Newsletter-Versandarten, SMS, Design/PDF, Design-System-Abstände, Aktionsfarben und Kundenportal. Menüstruktur, Mandantendesign und operative Mandanteneinstellungen erhalten das Icon nur in einem vorhandenen Bestätigungsstand mit direktem Speichern-Button; im vorausgehenden Vorschauformular steht kein Icon. Reine Vorschau-/Musterseiten und Absenderpostfachfreigaben erhalten nur die andockende Leiste. Es gibt keine Sammelfreigabe für Postfächer.

Neue direkte Speicheraktionen werden explizit mit `data-tenant-save` gekennzeichnet. Kein automatisches Erkennen anhand von Buttontexten. Gibt es mehrere unabhängige sichtbare markierte Formulare, bleibt die Zusatzaktion deaktiviert. Deaktivierte Buttons und Fieldsets bleiben gesperrt. Ohne JavaScript bleiben die bisherigen Speicherbuttons nutzbar.

## Bündiger Anschluss – Ergänzung vom 06.10.2026

Auf ausdrücklichen Nutzerauftrag schließt die Mandantenleiste ohne Abstand an die vorherige Fläche an. Die beiden oberen Leistenradien (einschließlich der inneren Tab-Fläche) und die beiden unteren Radien der vorherigen Fläche entfallen. Die übrigen Rundungen bleiben erhalten. Die gemeinsame Komponente erkennt den Vorgänger auch hinter unsichtbaren Asset-/Workspace-Elementen und in einem neutralen Container. Nach dem Schließen einer Meldung wird der Anschluss neu hergestellt. Seiten ohne Mandantenreiter bleiben unverändert.

Isoliert geprüft: Desktop 1440 px und Mobil 390 px, moderner Tab-Stil, lange Mandantennamen, verschachtelter Container, Meldung vor der Leiste und deren Schließen. Abstand jeweils 0 px, betroffene Radien 0 px, äußere Radien unverändert; mobiler Andockpunkt weiterhin 57 px und Speichern 44 × 44 px, kein horizontaler Seitenüberlauf. Clientregressionen, JavaScript-/PHP-Syntax und Design-System-Audit bestanden. Die zwei produktiven Asset-Dateien stimmten vor Bereitstellung lesend mit der gesicherten Ausgangsbasis überein. Lokales Vorschaulogo fehlt bereits in der Testbasis; die produktiven Markenassets werden nicht geändert.

Uploaddelta dieser Ergänzung: ausschließlich `public/assets/admin/tenant-toolbar.css` und `public/assets/admin/tenant-toolbar.js`. Die bereits eingebundene Inhalts-Hash-Versionierung greift automatisch. Keine Migration. Im Projektordner bereitgestellt; Upload durch den Nutzer und produktive Desktop-/Mobilnachprüfung des bündigen Anschlusses noch offen. Die vorherige Sticky-/Speichern-Version wurde auf der produktiven Mailseite lesend gesehen; weitere produktive Einstellungsseiten bleiben visuell unabgenommen.

## Bereitstellung

Dateien laut `mandantenleiste-upload.json` zusammen bereitstellen. `app/Admin/Layout.php` bindet die beiden neuen Assets mit einem SHA-256-Inhaltsstand ein. Keine Datenbankmigration, Betriebsfreigabe oder Änderung von Einstellungen erforderlich. Der Nutzer startet den Upload. Die normale Git-Uploadliste kann weitere, parallel bearbeitete Dateien enthalten; das Paketmanifest filtert diese Liste nicht.

Rückweg: Paketdateien auf den vorher gesicherten Stand zurücknehmen; keine Datenbank zurückspielen. Parallel entstandene Änderungen bei einem Rückweg erhalten. Die neue UI ändert keine Geschäftsdatenschemata.

## Prüfnachweis und offene Abnahme

- Produktive Mailseite vor Umsetzung lesend aufgenommen: bestehende Mandantenleiste und getrennte Aktionen für Speichern/Testmail. Die 15 betroffenen PHP-Basisdateien wurden über SFTP lesend geladen und stimmten mit der isolierten Arbeitsbasis überein.
- Isolierter Browser mit echter Navigation und Mail-View: Desktop und 390-px-Mobilansicht, lange Mandantennamen, Scrollpositionen, Leisten ohne Speicheraktion, Vorschau-/Leseansichten. Navbar-Unterkante und Leistenoberkante jeweils gleich (Desktop 72 px, mobil 57 px); Icon 44 × 44 px; kein horizontaler Seitenüberlauf in den geprüften Ansichten.
- Lokaler Submit über das Icon: unveränderte Speicheraktion und CSRF-Feld; danach Test mit tatsächlich geladenem Editor.js und geändertem Signaturtext. Die lokale POST-Antwort enthielt `save_mail_settings` und den aktuellen Editorinhalt. Kein Produktivformular gespeichert, keine Nachricht versendet.
- `node tests/tenant_toolbar_client_test.js`: direkte Dispatch-Bindung, bestehendes onclick, deaktivierte Buttons/Fieldsets, ausgeblendete und entfernte Ziele, unabhängige Formulare, Vorschau-/Nichtmandantenseiten.
- PHP-Syntax, `mail_settings_permission_test.php`, `mail_settings_smtp_hidden_test.php`, `tenant_mail_settings_controller_test.php`, `tenant_customer_defaults_runtime_test.php` und Design-System-Audit bestanden. Grafikrichtlinienprüfung meldet bestehende globale Risikosignale; keine seitenübergreifende Designbereinigung Teil dieses Auftrags.
- Noch offen: Nutzerupload und anschließende lesende Prüfung des tatsächlich ausgelieferten Stands auf Desktop/Mobil einschließlich normalem Neuladen, neuer Asset-URLs, Icon, Dockposition und Berechtigungszuständen. Weitere produktive Einstellungsseiten wurden nicht vollständig visuell abgenommen. Bereitstellung ist keine produktive Abnahme.

Lokale Browserprüfung: `php -S 127.0.0.1:8767 -t public tests/support/tenant_toolbar_router.php`, dann `/?mode=mail` (mit `&before=1` ohne Zusatzleiste), `/?mode=editor`, `/?mode=preview`, `/?mode=readonly`, `/?mode=nosave`, `/?mode=plain`. Ausschließlich synthetische Daten, ohne Datenbank oder externen Versand.

Zusätzliche lokale Varianten: `&modern=1`, `&nested=1` und `&notice=1`.
