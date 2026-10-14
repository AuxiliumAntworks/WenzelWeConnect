# Angebotsversand: lesende Signaturaufbereitung

Stand 06.10.2026: isoliert umgesetzt und geprüft; für den Nutzerupload im Projektordner bereitgestellt. Keine HTTP-Umschaltung, produktive Aktivierung oder Echtmail. Bestehende Signaturdienste, Formulare und Schreibabläufe bleiben unverändert.

## Umfang

`TenantOfferMailSignatures::capture(actor, tenant, offerId, action)` liest persönliche Signaturwerte, Innendienst und Kundenbetreuer sowie verknüpfte Benutzersignaturen. Zulässige Aktionen: `pdf.send`, `link.send`, `internal.send`. Rückgabe enthält ausdrücklich Akteur, Mandant und Angebot, die erfassten Werte/Kontakte sowie `user_signature`, `processor_signature` und `sales_signature` als bisherigen Klartext.

- Gemeinsamer `TenantOfferAccess` innerhalb eines frischen, nur lesenden Datenbankstands; keine ältere Aufrufertransaktion. Kontosperren, Rollenentzug, technischer Angebotsstatus und globale Sysadmin-Regel bleiben wirksam. Interne Kontaktbezüge müssen zum Angebotsmandanten passen.
- Persönliche Werte des tatsächlichen Akteurs: dieselben vorhandenen Standardwerte und nicht leeren Überschreibungen; keine Übernahme vom Browserbenutzer oder Empfänger. Aus `user_signature_values` werden nur vorhandene Textwerte gelesen. Fehlende Tabelle oder fehlende AD-Metadatenspalte löst keine Schemaanlage aus.
- Firmensignatur weiterhin über die bestehende Firmenauflösung. Andere Mandanten benötigen die vorhandene mandantenbezogene Firmenkonfiguration und bekommen keinen globalen Wenzel-Rückfall. Dieser Baustein installiert oder aktiviert die Konfiguration nicht.
- Innendienst/Kundenbetreuer verwenden dieselbe explizite Kontaktwahl, einschließlich im PDF ausgeblendeter Signaturkontakte. Ohne Innendienst bleibt der bestehende Ersteller-Rückfall lesend erhalten, auch als virtueller Kontakt ohne Stammdatensatz. Kundenbetreuer fällt wie bisher auf Innendienst zurück. Keine Innendienstzuordnung, kein Audit-Schreibereignis und keine Ersteller-Nachtragung durch die Vorschau.
- Verknüpfte Signaturtexte behalten die bestehende Auswahlpriorität. Die neue Aufbereitung liest frisch und verwendet keinen statischen Signatur-/Ersteller-Cache. Der Status historisch verknüpfter Signaturbenutzer wird dadurch nicht neu interpretiert; der tatsächlich handelnde Benutzer wird unabhängig davon live autorisiert.
- Gleiche Grußformel-, Zeilen- und Kontakttextaufbereitung über die vorhandenen reinen Formatierer; keine Gestaltung oder Beschriftung geändert. Leere, Text-, HTML- und Editor-Signaturen einschließlich virtueller Ersteller gegen den bisherigen Renderer verglichen.

Die Ergebnisse sind für die serverseitige Mailvorbereitung bestimmt, keine allgemeine Kontaktschnittstelle und keine Versandfreigabe. Der produktive Mandantenmodus bleibt über `OfferReadMode` unverändert gesperrt.

## Bestandsvergleich und Tests

Neun produktive Dateien vollständig und ausschließlich lesend aus Plesk gesichert und identisch zur Ausgangsbasis verglichen: `OfferSignatureService`, `UserSignatureService`, `UserSignatureSchemaService`, `OfferContactAssignmentService`, `OfferContactDefaultService`, `OfferCompanySignatureService`, `OfferSignatureRenderer`, `OfferContactRenderer`, `UserSignatureRenderer`. Kein Speichern im Servereditor.

`tests/tenant_offer_mail_signatures_mariadb_test.php` verwendet ausschließlich die markergeschützte synthetische MariaDB 10.11 mit lokalem Socket und ausgeschalteten Events. Enthält bestehende Angebotsworkflow-, Portalvariablen- und Vorlagentests. Neue Nachweise:

- Vergleich persönlicher Werte und Klartextausgabe mit dem bisherigen Dienst;
- explizite und ausgeblendete Signaturkontakte, Ersteller- und Kundenbetreuerrückfall;
- echte automatische Zuordnung und Audit des Bestandsdienstes ausschließlich an einem frischen synthetischen Referenzangebot nachgewiesen; neuer Pfad erzeugt beides nicht;
- vier Ausgabevarianten für virtuelle Ersteller mit dem echten bisherigen Rollenrenderer verglichen;
- fehlende Signaturtabelle sowie älteres Schema ohne `ad_error_text` ohne Änderung gelesen;
- aktuelle Änderungen an Signatur und persönlicher Funktion ohne alte Cachewerte;
- fremde Kontakte/Angebote, Aktionsentzug, Kontosperre, Sysadmin ohne Mitgliedschaft und Rollenentzug;
- zweiter Mandant mit eigener Firmensignatur ohne globale Wenzel-Werte;
- vollständiger Tabellen-/Datenvergleich vor/nach Erfassung sowie globaler PDO-Wächter: keine unbemerkten Schreibvorgänge oder Ausweichverbindung.

Bestehender Mailvorlagentest und vier PHP-Syntaxprüfungen bestanden. Keine neue visuelle Abnahme: Dieser Schritt ändert weder Views/Assets noch einen erreichbaren Formularpfad. Nachweise unter `/private/tmp/weconnect-mail-signatures-zxqrbabk/evidence/`.

## Parallelpaket und Übergabe

Einzige Laufzeitdatei dieses Deltas: `app/Tenancy/TenantOfferMailSignatures.php`. Der Nutzer startet den Upload; keine Migration, Einstellung oder Aktivierung.

Parallel wurde die Mail-Logo-Korrektur unter `_manual/mail-signatur-logobreite-upload.json` bereitgestellt. Ihre Dateien wurden erhalten und für den abschließenden gemeinsamen Regressionstest in die isolierte Kopie übernommen. Das kumulative Angebotsmanifest führt den aktuellen gemeinsamen Hash von `OfferMailTemplateDataService.php` und diese externe Paketabhängigkeit; die Logo-Dateien werden hier nicht als eigene Änderung ausgegeben. Beim kumulativen Upload beide Manifeste beachten, keine ältere Variablenservice-Datei über den neuen gemeinsamen Stand kopieren.

Rückweg dieses Deltas: den bisher unbenutzten neuen Signaturbaustein nicht ausliefern beziehungsweise entfernen. Keine bestehenden Dienste, Datenbanken, gespeicherten PDFs oder aktuellen Betriebsdaten zurücksetzen.

## Noch offen – OP-008/OP-009

Fortschreibung 06.10.2026: Die vollständigen serverseitigen Klartextvorgaben sind inzwischen auf diesen Baustein umgestellt und gemeinsam mit Vorlagen, Firmenvariablen und Portalrechten in einem lesenden Datenbankstand geprüft. Bestandsvergleich und Uploadpaket siehe `_manual/angebotsversand-mailvorbereitung.md`. Der HTTP-Pfad bleibt unverändert. Danach Signatur-HTML, Standardfußzeile, Linkbuttons und endgültige Mailaufbereitung bis zum Testtransport vergleichen. Bestehendes HTTP-Formular erst nach vollständigem Nachweis anschließen; bearbeitete Nachricht, aktuelle Rechte/Links, Empfänger und Absender beim Versand erneut prüfen. Kein Versand- oder Formularabschluss aus diesem Teilnachweis ableiten.
