# Angebote ohne Kunden-Ansprechpartner (Mandanteneinstellung)

Stand 09.11.2026: lokal geprüft, im Projektordner bereitgestellt, **nicht hochgeladen, nicht produktiv abgenommen**.

## Auftrag und Entscheidungen (Nutzer, 09.11.2026)

- Nur WeCombi soll Angebote ohne Ansprechpartner ausstellen dürfen. Umsetzung als je Mandant wartbare Einstellung, kein fest hinterlegter Mandant.
- Formular: Checkbox „Kein Ansprechpartner“. Ist sie angehakt, wird das Suchfeld gesperrt (grau), der Stern entfällt und die Pflichtprüfung ebenfalls. Ohne Haken bleibt der Ansprechpartner Pflicht, ein vergessener Kontakt fällt also weiterhin auf.
- Rechte: die bestehenden Rechte von „Nummernkreise & Angebots-Grundwerte“ (`offers.templates` plus Mandantenbereich `numbering`; aktive globale Sysadmins immer).
- Versand/PDF: Firmen-E-Mail als Empfängervorschlag und neutrale Anrede „Sehr geehrte Damen und Herren“. Beides gibt es schon als Rückfall (`TenantOfferMailParties`, `OfferTextVariableService`/`CustomerContactNameService`).
- Gilt für Anlegen und Bearbeiten.

## Umsetzung

- Einstellung: `/system/settings/offer-numbering` → Abschnitt „Angebots-Grundwerte“ → „Kunden-Ansprechpartner: Angebote ohne Ansprechpartner erlauben“. Speicherung als Schlüssel `offer_contact_optional` (`'0'`/`'1'`) im vorhandenen JSON `tenant_offer_numbering_defaults.values_json`; im Wenzel-Altpfad zusätzlich in `offer_settings`, wie die übrigen Grundwerte. Grundwert `'0'` = bisheriges Verhalten. Änderungen laufen über das vorhandene Audit `tenant_operation_audit`.
- Lesen: `TenantOfferNumberingSettings::contactOptional($pdo, ?int $tenant)`. Mandantenpfad über `defaults($tenant)`, Altpfad (`$tenant === null`) über `offer_settings`.
- Server: `OfferFormSaveService::save()` akzeptiert `customer_contact_none=1` nur bei aktiver Einstellung des Angebotsmandanten, sonst wie bisher `contact_required`. Mit Haken werden Hauptkontakt und Zusatzkontakte (`customer_contact_ids`, `customer_contact_email_ids`) verworfen; gespeichert wird `customer_contact_id = NULL`. Ein leeres Feld ohne Haken bleibt ein Fehler.
- Formular: `app/Views/offers/form.php` zeigt die Checkbox nur bei aktiver Einstellung (Wert aus `OfferFormDataService::load()`). Beim Bearbeiten eines gespeicherten Angebots ohne Kontakt ist sie vorbelegt; bei einem Fehler-Postback bleibt die Auswahl erhalten. `offer-create-livesearch.js` sperrt das Feld, setzt `aria-required` und überspringt die Pflichtprüfung nur bei gesetztem Haken.
- Asset-Version: `offer-create-livesearch.js` wird jetzt über einen Inhalts-Hash (`?v=` aus SHA-256) eingebunden statt über die fest eingetragene Version `20260928-schedules-empty`.
- Gestaltung: vorhandenes Checkbox-Muster (`uk-checkbox` mit Label) und Disabled-Stil des Designsystems (`.wc-design-system .uk-input:disabled`). Keine neuen CSS-Regeln, keine Änderung an Rücksprung oder Seitenkopf.
- Keine Migration, keine Datenänderung, keine `.env`-Änderung.

## Prüfungen (lokal)

- `php tests/offer_contact_optional_test.php` (neu): Einstellung aus → Checkbox oder leerer Kontakt werden abgelehnt, nichts wird geschrieben. Einstellung an → nur mit Haken wird gespeichert, Kontakte werden verworfen. Fremder Kontakt bleibt ungültig, der Normalweg ist unverändert, die Mandantenwerte sind getrennt.
- `php tests/tenant_offer_numbering_settings_mariadb_test.php` (erweitert, isolierte MariaDB): Speichern je Mandant ohne Übergreifen, Wenzel-Altpfad in `offer_settings`, Abhaken speichert `'0'`.
- `node tests/offer_contact_optional_browser_test.js` (neu, Playwright, echter Formularausschnitt): ohne Einstellung keine Checkbox. Mit Einstellung: Pflicht ohne Haken, Haken verwirft den gewählten Kontakt, sperrt das Feld grau und blendet den Stern aus; Abwählen stellt die Pflicht wieder her. Bearbeiten ist vorbelegt. Mobil 375 px ohne horizontales Scrollen. Keine Seitenfehler.
- Regression: `offer_required_customer_contact_test`, `offer_customer_contact_browser_test.js`, `offer_form_save_service_test`, `offer_form_data_service_test`, `offer_numbering_settings_new_structure_test`, `annual_number_sequence_mariadb_test`, `mail_offer_draft_mariadb_test`, `offer_creation_template_writer_mariadb_test` und weitere Angebotstests grün.
- Im unveränderten Ausgangsstand ebenso rot (gegen eine Arbeitskopie aus der Sicherung verglichen): `sales_assignment_views_structure_test`, `offer_multiple_dispatchers_test`, `monolith_growth_guard_test` (styles.php), `offer_service_sections_creation_mariadb_test`, `offer_validity_start_mariadb_test`, `legacy_offer_resource_filter_web_test`.
- Nicht ausgeführt: `router_declarative_permissions_test` und `tenant_route_policy_test`. Sie brauchen eine Datenbankverbindung, die lokal fehlt; Routen und Rechte sind nicht geändert.
- Sichtprüfung: Screenshots unter `nachweise/angebot-ohne-ansprechpartner-20261109/` (Formular Desktop/Mobil, Einstellung Desktop/Mobil; die Beschriftungen der drei Grundwerte fluchten).

## Performance

Die Formularansicht braucht zusätzlich höchstens zwei kleine Primärschlüsselabfragen (Mandant, Grundwerte-JSON), im Altpfad eine `offer_settings`-Abfrage. Beim Speichern kommen diese Abfragen nur hinzu, wenn „Kein Ansprechpartner“ angehakt ist. Nicht gemessen.

## Offene Punkte / Grenzen

- Produktiv nicht geprüft: Upload, Aktivierung für WeCombi, Sichtprüfung im ausgelieferten Stand, PDF und Versand eines realen Angebots ohne Ansprechpartner. Der Rückfall für Mailempfänger und Anrede ist im Code belegt, aber nicht an einem echten Angebot durchgespielt. Dafür ist ein autorisierter Testfall nötig.
- Im Mandantenpfad meldet der Server eine verletzte Pflicht weiterhin nur als Text „Angebot nicht gespeichert: contact_required“ (bestehendes Verhalten). Das Formular verhindert diesen Fall vorher im Browser.

## Upload und Rückweg

Uploadliste und Reihenfolge: `angebot-ohne-ansprechpartner-upload.json`. Danach WeCombi in den Einstellungen aktivieren. Sicherung des Ausgangsstands: `../WeConnect-Sicherungen/20261109-angebot-ohne-ansprechpartner/` (laut Hashabgleich identisch mit dem Serverstand). Rückweg: Dateien aus der Sicherung zurückspielen. Bereits ohne Ansprechpartner gespeicherte Angebote bleiben gültig, verlangen beim nächsten Bearbeiten aber wieder einen Kontakt.
