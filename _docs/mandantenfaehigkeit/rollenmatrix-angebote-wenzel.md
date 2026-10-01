# Wenzel: Rollen-Funktions-Matrix Angebote

## Rollenstandards produktiv inaktiv hinterlegt – 01.10.2026

Die bestätigten Standards wurden am 01.10.2026 um 11:08:58 UTC vollständig in die fünf bestehenden Wenzel-Rollen übernommen: **195 Aktionswerte, fünf Datenstufen und fünf Objektumfänge**. Außendienst `all_read`: alle lesen, eigene bearbeiten. Beide Angebotsfreigaben mit `is_enabled=0`, Angebots-Pilot weiterhin aus. Null fehlende Werte und null Konflikte nach Commit; 16 Auditbelege vorhanden. Zwölf produktive Nur-Lese-Prüfungen bestätigen die weiterhin inaktive neue Rechteauswertung für fünf Rollenvertreter und globalen Sysadmin.

Geprüftes Paket privat übertragen, Manifest/Syntax und gemeinsame Produktivklassen abgeglichen, frischen Vorschau-Hash ausdrücklich übernommen. Strenge atomare Protokollierung und private Vorher-/Nachhernachweise unter `../private/offer-role-standards-20261001-110858-c47180150f6b/`; Paket unter `../private/offer-role-package-20261001-1105/`. Nachweismanifest stimmt. Neue geprüfte PHP-/Testdateien anschließend mit dem Projektordner abgeglichen. Keine Änderung operativer Angebotsdaten, bestehender Controller, Oberflächen, Workflows oder Versandpfade. Keine neue aktive Berechtigung durch dieses Paket.

**Nächster Schritt:** Bestätigte Rechte in die bestehenden Angebotswege einbinden und dort fachlich abnehmen; keine Aktivierung der reduzierten Pilotoberfläche. Die inaktive Konfiguration ist abgeschlossen, die operative Angebotsumstellung insgesamt bleibt offen. Befehle, Sicherung und Rückweg im Betriebshandbuch unter „Angebots-Rollenstandards produktiv inaktiv hinterlegt“. Detailnachweis: `rollenuebernahme-angebote-2026-10-01.json` im Mandantenfähigkeitsordner.

## Abgleich 01.10.2026 – bestätigte Standards für bestehende Rollen

Produktiv ausschließlich lesend erhoben, ohne Namen/E-Mail-Adressen auszugeben. Die fünf Wenzel-Mandantenrollen existieren bereits: Administrator 6, Innendienst 4, Außendienst 2, Lesend 1, Disponent 7 Zuordnungen. Insgesamt 20 Benutzer, davon 19 aktiv und 1 deaktiviert. Die deaktivierte Person behält ihre dokumentierte Rolle, erhält dadurch aber keinen aktiven Zugriff. Keine Rollen oder Benutzerzuordnungen erneut anlegen.

Die globalen Mehrfachrollen wurden ebenfalls verglichen: sieben reine Disponenten; ein Disponent/Außendienst/Superadmin und ein Disponent/Superadmin jeweils der Mandantenrolle Administrator zugeordnet; ein Disponent/Innendienst der Rolle Innendienst; zwei reine Außendienst; zwei aktive reine Innendienst; drei reine Superadmins und ein Sysadmin jeweils Administrator; ein Leser; ein deaktivierter Innendienst. Der globale Sysadmin erhält seinen Vollzugriff weiterhin aus `SysadminAccess`, nicht aus einer künstlichen Mitgliedschaft oder einem Hilfsgrant. Superadmin erhält keine neue globale Mandantenautorität; seine bestehenden Wenzel-Rollenzuordnungen bleiben erhalten.

Der Nutzer hat den produktiven Startwert ausdrücklich festgelegt: **Außendienst: alle Wenzel-Angebote lesen, nur eigene bearbeiten (`all_read`)**. Eigen bleibt Ersteller ODER ausdrückliche Außendienstzuordnung. Diese Auswahl ist ein bestätigter Vorbereitungswert, noch keine Aktivierung; später über die bestehende Einstellung änderbar.

| Bestehende Mandantenrolle | Erlaubte Standardaktionen von 39 | Datenstufe | Objektumfang |
| --- | ---: | ---: | --- |
| Administrator | 39 | 3 | Alle lesen/bearbeiten |
| Innendienst | 34 | 3 | Alle lesen/bearbeiten |
| Außendienst | 29 | 3 | Alle lesen, nur eigene bearbeiten |
| Lesender Zugriff | 5 | 2 | Alle lesen; Aktionsmatrix bleibt maßgeblich |
| Disponent | 6 | 3 | Alle lesen/bearbeiten; Aktionsmatrix bleibt maßgeblich |

**Unterschiede zum bestehenden Sammelrecht:** Der Disponent besitzt produktiv weiterhin `offers.mail`, erhält im bestätigten Standard aber nur internen Versand. Innendienst behält reguläre Bearbeitung und Versand, verliert im Standard insbesondere Wiederherstellen, Entsperren, Sammelzuordnung, Kooperationslöschung und Auswertungsexport. Für Außendienst sind zusätzlich Papierkorb, Dokumententfernung, Auswertungen und Kooperationserstellung gesperrt. Lesend darf PDF öffnen, aber nicht die gesonderten Download-, Linkoffenlegungs- oder Änderungsaktionen verwenden. PDF-Öffnen ist technisch kein Kopierschutz. Bestehende Prüferzuständigkeit und fachliche Freigabe-/Versandbedingungen bleiben gesondert wirksam. Diese Unterschiede sind die bereits bestätigten Standards, keine neu erfundenen Einschränkungen.

**Ausgangsstand vor der oben dokumentierten Übernahme:** Produktiv fehlten der Angebots-Scope, die Angebots-Aktionsrichtlinie, fünf Datenstufen, 195 Aktionswerte und fünf Objektumfangsregeln vollständig. Keine persönlichen Angebots-Daten-/Aktionsausnahmen vorhanden. Die Vorbereitung darf diese Werte später nur mit ausgeschaltetem Scope und ausgeschalteter Aktionsrichtlinie anlegen; sie darf weder Benutzer/Rollen kopieren noch bestehende abweichende Werte überschreiben. Ausschreibungsrechte und sonstige Bereiche bleiben unberührt. Der aktive Arbeitsbereich für Ausschreibungen ist keine Angebotsaktivierung.

Neues wiederholbares Nur-Lese-Werkzeug: `php tools/preview-tenant-offer-role-standards.php --external-scope=all_read --json`. Es zeigt die vollständige 195er-Matrix mit Ist-/Sollwerten, bestehende Rollenkombinationen ohne personenbezogene Kontaktdaten, persönliche Ausnahmen, Konflikte und fehlende Werte. Es hat keinen Schreibmodus; `--apply` wird abgewiesen. Seine globale Permission-Liste zeigt gespeicherte Werte, keine vollständige effektive Objektberechtigung. Sonderrechte außerhalb der 39 Aktionen – beispielsweise Vertriebspotential-Felder – bleiben gesondert und dürfen nicht aus der Matrix entfernt oder automatisch umverteilt werden.

Lokal isoliert bestanden: neue Vorschau-Regression (Nur-Lese-/Datenbestandserhalt, 195 Standards, fehlende/bestehende Werte, Konflikte, persönliche Ausnahmen, Mehrfachrollen und deaktivierte Gates), bestehende Umfangsregression (drei Modi, beide Eigen-Kriterien, persönliche Sperren, Mandantengrenzen und Entzug) sowie globale Sysadmin-Regression (fehlende Mitgliedschaft/Grants, alle Aktionen, technische Gates, Kontosperre, Rollenentzug und gewählte Rollenansicht). Das Werkzeug ist im Projekt hinterlegt; sein produktiver CLI-Lauf ist hier noch nicht erfolgt. Der Produktivbefund beruht auf separaten lesenden Abfragen.

**Fortschritt:** Die inaktive, auditierte Übernahme ist inzwischen wie oben dokumentiert erledigt. Nächster Schritt ist der Anschluss an die bestehenden operativen Wege; keine Aktivierung der reduzierten Pilotoberfläche. Vollständige Benutzer-/Objekt-/Fachpfadabnahme bleibt vor einer tatsächlichen Umschaltung erforderlich.



> **Übergeordnete Festlegung vom 30.09.2026:** Aktive globale Sysadmins besitzen generell Vollzugriff ohne Mandantenmitgliedschaft, Einzelrechte oder Objektzuordnung. Frühere Aussagen dieses historischen Erhebungsstands über einen fehlenden Sysadmin-Bypass oder gesonderte Sysadmin-Delegation sind damit ersetzt. Technische Betriebsfreigaben und fachliche Bedingungen bleiben bestehen; Superadmin erhält keine zusätzliche Mandantenautorität. Siehe [globale Sysadmin-Regel](../../_manual/07-sicherheit-und-notfall.md#globale-sysadmin-regel).

Stand: 17.09.2026 · **Aktionsstandards aller fünf Fachrollen bestätigt; lokale Auswertung implementiert, operative Durchsetzung noch offen.**

## Zweck und Belegstand

Diese Matrix konkretisiert die 39 Angebotsaktionen aus dem [Funktionskatalog](funktionsrechte.md). Sie trennt heutige Codeprüfungen von bestätigten Rollenstandards. Sie ist noch keine Aussage über effektive Rechte einzelner produktiver Benutzer.

Der lesende Live-Abgleich wurde nach erneuter Anmeldung am **17.09.2026 abgeschlossen**: sieben Rollen und 80 zugewiesene Rechte im abgefragten Ausschnitt. phpMyAdmin zeigte alle Zeilen **0–79 von 80**. Belege: [SELECT-Abfrage](rollenabgleich-angebote.sql), [gesicherter Rollenbestand](rollenbestand-2026-09-17.json). Keine Benutzerzuweisungen oder Zugangsdaten erhoben; keine Datenbankänderung.

Die Rollen sind derzeit global gespeichert. „Wenzel“ bezeichnet hier den geplanten ersten Mandanten, keine bereits nachgewiesene Mandantenbindung der bestehenden Rollen. Die vier bisherigen Fachrollen wurden live bestätigt; zusätzlich existiert `disponent` (Disponent). Sein Rollenstandard wurde im Dialog festgelegt: ansehen, bearbeiten, Kommentare lesen/schreiben, PDF öffnen und intern senden; alle übrigen Aktionen verweigern.

| Rollencode | Bezeichnung (live bestätigt) | Bestätigter Datenumfang für Wenzel |
| --- | --- | --- |
| `admin` | Administrator | Alle Wenzel-Angebote; konkrete Aktionen gemäß Matrix |
| `sales_internal` | Innendienst | Alle Wenzel-Angebote; konkrete Aktionen gemäß Matrix |
| `sales_external` | Außendienst | Je Mandant einstellbar: nur eigene; alle lesen und eigene bearbeiten; alle lesen/bearbeiten |
| `viewer` | Lesender Zugriff | Alle Wenzel-Angebote lesen; konkrete Aktionen gemäß Matrix |
| `disponent` | Disponent | Alle Wenzel-Angebote; sechs erlaubte Aktionen gemäß Matrix |

Historische Ergänzung: [Migration 094](../../_database/migrations/094_roles_permissions_system.sql). Ihre Texte und Startzuweisungen sind **kein aktueller Produktionsnachweis**. Insbesondere beweist „Eigene Angebote“ in einer Rollenbeschreibung keinen Objektfilter.

`superadmin` und `sysadmin` werden nicht als pauschal freigegebene Wenzel-Fachrollen übernommen: [Auth::can / isSuperadmin](../../app/Auth/Auth.php) gewährt diesen Rollen heute einen globalen Permission-Bypass; auch Rollennamen werden für die Erkennung berücksichtigt. In „Ansicht als Rolle“ wertet `can` dagegen die Rechte der ausgewählten Rolle aus. Das Zielmodell benötigt eine ausdrückliche Mandantenzugehörigkeit und getrennte, protokollierte administrative Delegation. Ein gegebenenfalls erforderlicher Notfallzugang ist separat zu definieren.

## Gespeicherte Ist-Rechte (Live-Abgleich)

**J = dieser Rolle zugewiesen, – = dieser Rolle im abgefragten Ausschnitt nicht zugewiesen.** Das ist keine ausdrückliche Benutzersperre: weitere Rollen können Rechte hinzufügen, und Superadmin/Sysadmin besitzen im geprüften Code einen zusätzlichen Bypass. Benutzerzuweisungen, Ansichtswechsel und aktive Konten wurden nicht erhoben.

| Permission | Admin | Innen | Außen | Lesend | Disponent | Superadmin | Sysadmin |
| --- | --- | --- | --- | --- | --- | --- | --- |
| `backend.access` | J | J | J | J | – | J | J |
| `customers.notes` | J | J | J | – | – | J | J |
| `customers.view` | J | J | J | J | J | J | J |
| `offers.analytics` | J | J | – | – | – | J | J |
| `offers.blocks` | J | – | – | – | – | J | J |
| `offers.calculate` | J | J | – | – | J | J | J |
| `offers.delete` | J | J | – | – | J | J | J |
| `offers.edit` | J | J | J | – | J | J | J |
| `offers.mail` | J | J | J | – | J | J | J |
| `offers.mail_settings` | – | – | – | – | – | J | J |
| `offers.portal` | J | – | J | – | J | J | J |
| `offers.price_adjustments` | – | – | – | – | J | J | J |
| `offers.send` | J | J | J | – | J | J | J |
| `offers.services` | J | – | – | – | – | J | J |
| `offers.tariffs` | J | – | – | – | J | J | J |
| `offers.templates` | J | – | – | – | – | J | J |
| `offers.view` | J | J | J | J | J | J | J |

Rollen-IDs/Systemkennzeichen: Superadmin 1/1, Administrator 2/0, Innendienst 3/0, Außendienst 4/0, Lesender Zugriff 5/0, Disponent 11/0, Sysadmin 12/1. Die Rechtezahlen sind **nur der erhobene Ausschnitt**, keine Gesamtzahl aller Systemrechte.

**Ergebnis:** Alle vier bearbeitenden Fachrollen besitzen `offers.mail` und `offers.send`. R01 ist daher kein Nachweis eines derzeitigen Versandverbots für diese Rollen, bleibt aber eine Inkonsistenz der Kennungen. Innendienst besitzt `offers.analytics` und `offers.delete`, aber weder `offers.portal` noch `offers.templates`. Disponent besitzt kein zugewiesenes `backend.access` im Ergebnis; daraus allein folgt kein nachgewiesenes Anmeldeverbot. Sein tatsächlicher Einstieg und mögliche weitere Benutzerrollen sind gesondert zu prüfen. Viewer besitzt `customers.view`, aber kein `customers.notes` – der in R05 beschriebene Endpunkt prüft trotzdem nur das allgemeine Kundenleserecht.

Ergänzung 28.09.2026: Die beleggestützte Klärung eines ungewissen PDF-Versands ist eine administrative Ausnahmefunktion außerhalb dieser 39 Fachaktionen. Sie wird über den getrennten Mandanten-Scope `offers.delivery.reconcile` auf Stufe 3 vergeben und setzt zusätzlich `offers.mail`, `action.offers.pdf.send` und den konkreten Angebotszugriff voraus. Migration 053 vergibt diesen Scope keiner Rolle automatisch; die fachlich zuständigen Rollen beziehungsweise Benutzer sind vor Aktivierung ausdrücklich festzulegen.

## Ist-Zuordnung der 39 Aktionen zu den Rollen

Diese Ableitung verbindet **live gespeicherte Rechte mit lokal geprüftem Code**. **P = bekannte Permission-Eintrittsbedingung erfüllt, – = mindestens eine erforderliche Kennung fehlt.** P ist keine vollständige Ausführungserlaubnis. Modulbereitschaft, Objektzugriff, Status, Dateiverfügbarkeit, Portalzustand und Integration bleiben zusätzlich zu prüfen. Prüferzuständigkeit gilt bei Freigabeentscheidungen; Sammelzuordnung verlangt zusätzlich `SalesAssignmentPolicy::canManage`. Superadmin/Sysadmin sind in einer Spalte zusammengefasst, weil ihre erhobenen Rechte identisch sind; die beiden Rollen bleiben im Beleg getrennt.

| Funktion | Eintrittsrecht | Admin | Innen | Außen | Lesend | Disponent | Super-/Sysadmin |
| --- | --- | --- | --- | --- | --- | --- | --- |
| Angebotsliste / Angebot ansehen | `offers.view` | P | P | P | P | P | P |
| Angebot neu anlegen | `offers.edit` | P | P | P | – | P | P |
| Angebot bearbeiten | `offers.edit` | P | P | P | – | P | P |
| Link an Kunden senden | `offers.mail` | P | P | P | – | P | P |
| PDF an Kunden senden | `offers.mail` | P | P | P | – | P | P |
| Kundenlink öffnen / offenlegen | `offers.view` | P | P | P | P | P | P |
| PDF öffnen | `offers.view` | P | P | P | P | P | P |
| PDF herunterladen | `offers.view` | P | P | P | P | P | P |
| Kommentare lesen | `offers.view` | P | P | P | P | P | P |
| Kommentar schreiben | `offers.edit` | P | P | P | – | P | P |
| Intern senden | `offers.mail` | P | P | P | – | P | P |
| Neue Version anlegen | `offers.edit` | P | P | P | – | P | P |
| Duplizieren | `offers.edit` | P | P | P | – | P | P |
| In den Papierkorb legen | `offers.view` | P | P | P | P | P | P |
| Papierkorb ansehen | `offers.view` | P | P | P | P | P | P |
| Aus Papierkorb wiederherstellen | `offers.view` | P | P | P | P | P | P |
| Status ändern | `offers.edit` | P | P | P | – | P | P |
| Freigabeübersicht öffnen | `offers.edit` | P | P | P | – | P | P |
| Freigabe anfordern | `offers.edit` | P | P | P | – | P | P |
| Freigeben | `offers.edit` | P | P | P | – | P | P |
| Freigabe ablehnen | `offers.edit` | P | P | P | – | P | P |
| Versendetes Angebot entsperren | `offers.view` | P | P | P | P | P | P |
| Operative Daten / Auftragsnummer ändern | `offers.edit` | P | P | P | – | P | P |
| Interne Notiz schreiben | `offers.edit` | P | P | P | – | P | P |
| Interne Kundennotiz öffnen | `customers.view` | P | P | P | P | P | P |
| Dokumente anzeigen | `offers.view` | P | P | P | P | P | P |
| Verknüpfte Dokumente herunterladen | `offers.view` | P | P | P | P | P | P |
| Verknüpftes Dokument entfernen | `offers.edit` | P | P | P | – | P | P |
| Ursprungsmail zuordnen | `offers.edit` | P | P | P | – | P | P |
| Download-Protokoll ansehen | `offers.view` | P | P | P | P | P | P |
| PDF-Originalstände anzeigen | `offers.view` | P | P | P | P | P | P |
| PDF-Originalstand herunterladen | `offers.view` | P | P | P | P | P | P |
| Logistik aus anderem Angebot übernehmen | `offers.edit` | P | P | P | – | P | P |
| Standard-Außendienst gesammelt zuordnen | `offers.edit` | P | P | P | – | P | P |
| Kooperationsvereinbarung erstellen | `offers.edit` | P | P | P | – | P | P |
| Kooperationsvereinbarung öffnen | `offers.view` | P | P | P | P | P | P |
| Kooperationsvereinbarung löschen | `offers.edit` | P | P | P | – | P | P |
| Auswertungen ansehen | `offers.view` + `offers.analytics` | P | P | – | – | – | P |
| Auswertungen exportieren | `offers.view` + `offers.analytics` | P | P | – | – | – | P |

Für die kundenseitige Angebotsanalyse existiert zusätzlich der Einstieg über `offers.analytics` allein; die Tabelle verwendet den Angebotsstatistik-Pfad mit beiden Kennungen. Für die erhobenen Rollen ändert diese Unterscheidung das Ergebnis nicht. Entsperren ist anhand des Ansichtspfades mit `offers.view` bewertet, nicht nur anhand der Bearbeitungsseite. Öffentliche Tokenzugriffe werden nicht aus diesen Rollenwerten abgeleitet.

## Bestätigte Rollenstandards

**E = erlauben, V = verweigern, B = erlauben nur zusätzlich zur benannten Prüferzuständigkeit. Alle fünf Rollenstandards wurden im Dialog am 17.09.2026 bestätigt.** Die Aktionswerte sind lokal gespeichert und auswertbar; kein operativer Angebotspfad ist bereits angeschlossen. Eine Ablehnung gilt hier für den Standard dieser Rolle; die Kombination mehrerer Rollen und persönliche Ausnahmen folgt den Regeln im Funktionskatalog.

Für jede Erlaubnis bleiben Mandant, aktiver Benutzer/Mitgliedschaft, Datenumfang, Objektzuordnung, Modulstatus und fachliche Bedingungen Voraussetzung. Für Außendienst gilt zusätzlich der eingestellte Datenumfang. Eigen bedeutet: selbst erstellt ODER ausdrücklich als zuständiger Außendienst zugeordnet. Siehe [Datenumfang](angebots-datenumfang.md). „Administrator“ erhält im Vorschlag keine Ausnahme von fachlichen Freigaberegeln.

| Funktion | Zielrecht (`action.offers.` +) | Admin | Innendienst | Außendienst | Lesend | Disponent |
| --- | --- | --- | --- | --- | --- | --- |
| Angebotsliste / Angebot ansehen | `view` | E | E | E | E | E |
| Angebot neu anlegen | `create` | E | E | E | V | V |
| Angebot bearbeiten | `edit` | E | E | E | V | E |
| Link an Kunden senden | `link.send` | E | E | E | V | V |
| PDF an Kunden senden | `pdf.send` | E | E | E | V | V |
| Kundenlink öffnen / offenlegen | `customer_link.open` | E | E | E | V | V |
| PDF öffnen | `pdf.open` | E | E | E | E | E |
| PDF herunterladen | `pdf.download` | E | E | E | V | V |
| Kommentare lesen | `comments.view` | E | E | E | E | E |
| Kommentar schreiben | `comment.create` | E | E | E | V | E |
| Intern senden | `internal.send` | E | E | E | V | E |
| Neue Version anlegen | `version.create` | E | E | E | V | V |
| Duplizieren | `duplicate` | E | E | E | V | V |
| In den Papierkorb legen | `trash.move` | E | E | V | V | V |
| Papierkorb ansehen | `trash.view` | E | E | V | V | V |
| Aus Papierkorb wiederherstellen | `trash.restore` | E | V | V | V | V |
| Status ändern | `status.change` | E | E | E | V | V |
| Freigabeübersicht öffnen | `approval.view` | E | E | E | V | V |
| Freigabe anfordern | `approval.request` | E | E | E | V | V |
| Freigeben | `approval.approve` | B | B | B | V | V |
| Freigabe ablehnen | `approval.reject` | B | B | B | V | V |
| Versendetes Angebot entsperren | `sent_edit.unlock` | E | V | V | V | V |
| Operative Daten / Auftragsnummer ändern | `operational_data.edit` | E | E | E | V | V |
| Interne Notiz schreiben | `notes.create` | E | E | E | V | V |
| Interne Kundennotiz öffnen | `customer_note.view` | E | E | E | V | V |
| Dokumente anzeigen | `documents.view` | E | E | E | E | V |
| Verknüpfte Dokumente herunterladen | `documents.download` | E | E | E | V | V |
| Verknüpftes Dokument entfernen | `documents.remove` | E | E | V | V | V |
| Ursprungsmail zuordnen | `source_mail.attach` | E | E | E | V | V |
| Download-Protokoll ansehen | `download_log.view` | E | E | E | V | V |
| PDF-Originalstände anzeigen | `archives.view` | E | E | E | V | V |
| PDF-Originalstand herunterladen | `archives.download` | E | E | E | V | V |
| Logistik aus anderem Angebot übernehmen | `logistics.reuse` | E | E | E | V | V |
| Standard-Außendienst gesammelt zuordnen | `sales_defaults.apply` | E | V | V | V | V |
| Kooperationsvereinbarung erstellen | `cooperation.create` | E | E | V | V | V |
| Kooperationsvereinbarung öffnen | `cooperation.open` | E | E | E | E | V |
| Kooperationsvereinbarung löschen | `cooperation.delete` | E | V | V | V | V |
| Auswertungen ansehen | `analytics.view` | E | E | V | V | V |
| Auswertungen exportieren | `analytics.export` | E | V | V | V | V |

**Begründung der festgelegten Standards:** Lesender Zugriff bekommt keine Versand-, Download-, Linkoffenlegungs- oder Änderungsaktionen. Ein geöffnetes PDF kann dennoch gespeichert werden; die Trennung ist kein Kopierschutz. Innendienst und Außendienst erhalten reguläre Bearbeitungs- und Versandaktionen; Wiederherstellen, Entsperren, Sammelzuordnung und Auswertungsexport sind zunächst auf Administrator beschränkt. Freigeben und Ablehnen setzen bei allen Fachrollen zusätzlich die konkrete Prüferzuordnung voraus. Diese Aktionsstandards sind bestätigt; Objektzuordnung und zusätzliche fachliche Prüfungen bleiben Voraussetzungen der operativen Aktivierung.

## Heutige Prüfungen je Funktion

Die folgende Spalte zeigt die heutige Bündelung, **nicht** bereits durchgesetzte neue Aktionsrechte. Routerregeln sind notwendige Eintrittsbedingungen; zusätzliche Objekt-, Status-, Integrations- und Dateiprüfungen können die Ausführung weiter einschränken. Für die kritischen Abweichungen folgt unten eine Prüfung der nachgelagerten Dienste. Die restlichen Pfade benötigen beim Anschluss ihre vollständige Prüfung und Regression.

| Funktion | Heutige Eintrittsregel / Beleg |
| --- | --- |
| Angebotsliste / Angebot ansehen | `offers.view`; OfferController::index/show |
| Angebot neu anlegen | `offers.edit`; create |
| Angebot bearbeiten | `offers.edit`; edit |
| Link an Kunden senden | `offers.mail`; sendLinkMail |
| PDF an Kunden senden | `offers.mail`; sendMail |
| Kundenlink öffnen / offenlegen | Link in [show.php](../../app/Views/offers/show.php); Ziel ist tokengebundenes Portal, keine eigene interne Aktionsroute |
| PDF öffnen | `offers.view`; pdf |
| PDF herunterladen | `offers.view`; pdfDownload |
| Kommentare lesen | Teil der Angebotsansicht |
| Kommentar schreiben | `offers.edit`; commentCreate |
| Intern senden | `offers.mail`; sendInternalMail |
| Neue Version anlegen | `offers.edit`; createVersion |
| Duplizieren | `offers.edit`; duplicate |
| In den Papierkorb legen | Router: `offers.view`; hide; nachgelagerte Prüfungen separat beachten |
| Papierkorb ansehen | `offers.view`; trash |
| Aus Papierkorb wiederherstellen | Router: `offers.view`; restore |
| Status ändern | `offers.edit`; statusUpdate; zulässige Übergänge bleiben zusätzlich eingeschränkt |
| Freigabeübersicht öffnen | `offers.edit`; approval |
| Freigabe anfordern | `offers.edit`; approvalRequest |
| Freigeben | `offers.edit`; approvalApprove; Prüferzuständigkeit bleibt erforderlich |
| Freigabe ablehnen | `offers.edit`; approvalReject |
| Versendetes Angebot entsperren | Unter anderem `offers.view` über OfferController::offerShow → OfferEditAccess::handleUnlock; siehe Befund R03 |
| Operative Daten / Auftragsnummer ändern | `offers.edit`; operationalDataUpdate |
| Interne Notiz schreiben | `offers.edit`; noteCreate; getrennt vom Kommentar |
| Interne Kundennotiz öffnen | `customers.view`; customerInternalNote |
| Dokumente anzeigen | `offers.view`; documents |
| Verknüpfte Dokumente herunterladen | `offers.view`; leadDocumentDownload/sourceMailDownload |
| Verknüpftes Dokument entfernen | `offers.edit`; relatedDocumentDelete |
| Ursprungsmail zuordnen | `offers.edit`; sourceMailAttach |
| Download-Protokoll ansehen | `offers.view`; downloadLog |
| PDF-Originalstände anzeigen | `offers.view`; pdfArchives |
| PDF-Originalstand herunterladen | `offers.view`; pdfArchiveDownload |
| Logistik aus anderem Angebot übernehmen | `offers.edit`; reuseLogistics; Quell- und Zielangebot prüfen |
| Standard-Außendienst gesammelt zuordnen | `offers.edit`; assignDefaultSalesContacts |
| Kooperationsvereinbarung erstellen | `offers.edit`; cooperationCreate |
| Kooperationsvereinbarung öffnen | `offers.view`; cooperationPdf |
| Kooperationsvereinbarung löschen | `offers.edit`; cooperationDelete |
| Auswertungen ansehen | `offers.analytics` und teilweise `offers.view` |
| Auswertungen exportieren | exportCustomers/exportOffers; künftig getrennt vom Anzeigen |

## Abweichungen und Umsetzungsfolgen

| ID | Feststellung im geprüften Quellstand | Folge und erforderliche Prüfung |
| --- | --- | --- |
| R01 | Migration 094 vergibt `offers.send`; Versandrouten und OfferMailController verlangen `offers.mail`. Auth prüft die exakte Kennung. | Live bestätigt: beide Codes bei Admin, Innen-/Außendienst und Disponent vorhanden. Aus `offers.send` allein weiterhin keine Versandberechtigung ableiten. Link-, PDF- und internen Versand einzeln abbilden. |
| R02 | Hide/Restore verlangen im Router und OfferLifecycleActionService nur `offers.view`. OfferTrashService prüft Existenz/Schema, aber kein zusätzliches Edit-/Delete-Recht und keine Mandantenzuordnung. | Lesen kann im geprüften Pfad Papierkorb-Schreibaktionen erreichen. Eigenständige Rechte serverseitig durchsetzen; Direkt-POST mit Leserecht muss künftig ohne Änderung abgewiesen werden. |
| R03 | Angebotsansicht verlangt `offers.view`, ruft aber `handleUnlock` auf. Dieser akzeptiert Bestätigung aus GET/POST und schreibt über OfferEditLockService; dort keine eigene Permission-/CSRF-Prüfung. | Entsperren als eigene POST-Aktion mit CSRF, Mandanten-/Objektprüfung und Aktionsrecht auslagern. Aufruf der Ansicht darf keine Entsperrung auslösen. Keine produktive Ausführung zum Nachweis. |
| R04 | Kundenlink wird bei verfügbarem Portal in der Angebotsansicht ausgegeben, ohne separates Aktionsrecht im Linkblock. PDF öffnen/download teilen `offers.view`. | Offenlegung des Tokens und Dateiauslieferungen getrennt prüfen; bereits ausgegebene öffentliche Links brauchen eigene Gültigkeits-/Widerrufsregeln. |
| R05 | Interne Kundennotiz verlangt in der Route `customers.view`; Controller liest `internal_note`, ohne dort `customers.notes` zu prüfen. | Notizrecht sowie Angebot-/Kundenbezug prüfen; allgemeines Kundenlesen darf künftig keine interne Notiz freigeben. |
| R06 | Freigeben/Ablehnen teilen `offers.edit`; OfferApprovalActionService prüft zugewiesene offene Prüferzeile. Bei **Freigeben** besteht zusätzlich Superadmin-Override; bei Ablehnen nicht. | Getrennte Aktionsrechte UND Prüferzuständigkeit. Bestehenden Override nicht stillschweigend auf Mandantenadministratoren übertragen. |
| R07 | Angebotsstatistik und Exporte verlangen `offers.view` UND `offers.analytics`; Router prüft jede Kennung einer Liste. | Export eigenständig sperrbar machen, auch wenn die Auswertung sichtbar ist. |
| R08 | Standard-Außendienst-Sammelzuordnung verlangt neben `offers.edit` zusätzlich `SalesAssignmentPolicy::canManage`. | Zusätzliche Zuständigkeitsprüfung bei Einführung des Aktionsrechts erhalten; Admin-Vorschlag ersetzt sie nicht. |

Codebelege: [Routen](../../app/Http/routes.php), [OfferController](../../app/Http/Controller/OfferController.php), [Mailcontroller](../../app/Http/Controller/OfferMailController.php), [Lifecycle-Aktionen](../../app/Services/OfferLifecycleActionService.php), [Papierkorbdienst](../../app/Services/OfferTrashService.php), [Entsperrkoordination](../../app/Http/OfferEditAccess.php), [Entsperrdienst](../../app/Services/OfferEditLockService.php), [Freigabeentscheid](../../app/Services/OfferApprovalActionService.php), [Angebotsansicht](../../app/Views/offers/show.php), [Router](../../app/Http/Router.php).

Diese Befunde beruhen auf dem lokalen Quellstand. Die Identität aller hier genannten Dateien mit der Produktion und die Erreichbarkeit durch konkrete produktive Benutzer wurden nicht vollständig nachgewiesen. Es wurden keine produktiven Schreibaktionen oder Mails ausgelöst.

## Noch festzulegen und nächster Umsetzungsschnitt

1. **Erledigt:** Tatsächliche Rollen und Angebotsrechte lesend erhoben, Disponent ergänzt. Beim anschließenden Benutzerabgleich Mehrfachrollen, Kontostatus und Sonderrollen berücksichtigen; dieser ist noch offen.
2. **Erledigt:** Aktionsstandards aller fünf Fachrollen bestätigt. Datenumfang ebenfalls festgelegt: Lesend und Disponent sehen alle Wenzel-Angebote; Außendienst erhält drei einstellbare Modi. Historische Ersteller und Zuordnungen sind vor Migration zu belegen.
3. **Grundlage erledigt:** Aktionsrechte im lokalen Mandantenmodell ergänzt. Der lokale Entwurfseditor unter `/admin/tenant-role-actions` kann alle 39 Aktionsentscheidungen je Rolle speichern. Diese separaten Entwürfe sind noch keine wirksamen Aktionsrechte. Separater Resolver wertet gespeicherte Aktionsrechte und Datenstufen aus. Operative Durchsetzung, administrativer Änderungsdienst für wirksame Aktionswerte und Benutzerzuordnung folgen.
4. Angebote vollständig an zentralen Resolver und Objekt-/Mandantenprüfung anschließen; R01–R08 berücksichtigen. Neue Routen deklarativ, Logik in benannte Controller/Services, Darstellung im bestehenden Designsystem.
5. Lokal mit synthetischen Rollen prüfen: jede Aktion einzeln erlauben/verweigern, fehlende Mitgliedschaft, anderer Mandant, fremdes Objekt, mehrere Rollen, persönliche Verweigerung, direkte URL/POST, PDF/Token, Prüferzuständigkeit und Entzug vor Versand/Jobausführung. Bestehende Status-/Freigaberegeln dürfen nicht verloren gehen.

**Abschluss dieses Dokumentationsschritts:** 39 Aktionen erfasst; sieben produktive Rollen mit 80 relevanten Rechtezuweisungen abgeglichen, fünf Fachrollen gegenübergestellt und acht Codebefunde dokumentiert. Live-Ist-Matrix ergänzt. Datenumfang ist festgelegt und lokal geprüft; historische Zuordnungen und effektiver Benutzerabgleich bleiben offen. Produktive Rollenzuordnungen und operative Berechtigungsprüfungen unverändert; lokale Entwurfstabellen und Editor separat ergänzt.

## Lokaler Rollenentwurfseditor

Unter `http://127.0.0.1:8088/admin/tenant-role-actions?tenant=1` stehen alle 39 Funktionen je Rolle mit Erlauben/Verweigern/Noch offen bereit. Der bestätigte Disponentenstandard erlaubt genau Ansicht, Bearbeitung, Kommentare lesen/schreiben, PDF öffnen und internen Versand; die übrigen 33 Aktionen sind verweigert. Insbesondere sind Statuswechsel, operative Auftragsdaten, neue Angebote/Versionen und Download nicht stillschweigend in „Bearbeiten“ eingeschlossen. Der Datenumfang folgt der [bestätigten Regel](angebots-datenumfang.md).

Auch die übrigen vier Rollen verwenden die im Dialog bestätigten Standards. Gespeicherte Entwürfe sind versioniert und auditiert, aber an keinen operativen Resolver angebunden. Das lokale Setup legt ausschließlich unzugewiesene Mandantenrollen an; es übernimmt weder produktive Benutzer noch deren Rechte. Eigene zugewiesene Rollen sind im Editor gesperrt. Anleitung und Testumfang: [Betriebshandbuch 29](../../_manual/29-lokaler-testserver.md).

## Lokale Aktionsauswertung und bestätigte Ausgangsstandards

`OfferActionCatalog` enthält die 39 eindeutigen `action.offers.*`-Kennungen. Anzeige, PDF öffnen/herunterladen, Linkoffenlegung, Lesen von Kommentaren/Notizen/Dokumenten/Archiven, Papierkorb-/Freigabeübersicht und Auswertung einschließlich Export benötigen mindestens **Lesen**. Übrige Aktionen benötigen mindestens **Schreiben**, insbesondere Versand, Kommentarerstellung, Status-/Freigabeentscheidungen und Papierkorbänderungen. Die Datenstufe allein erteilt keine Aktion. Datenstufe bezeichnet hier die technische Mindeststufe, nicht die Menge zugänglicher Objekte.

`OfferActionPermissionResolver` liest Mitgliedschaft, aktiven Benutzer/Mandanten/Bereich, zusätzliche Aktionsfreischaltung, Datenstufen, Rollenaktionswerte und persönliche Aktionsausnahmen gemeinsam in einer Abfrage. Höchste Rollen-Datenstufe und mindestens eine erlaubende Rolle bilden die Standards; persönliche Daten- und Aktionsausnahmen ersetzen jeweils ihren Standard. Persönlich verweigerte Aktion bleibt gesperrt; persönlich erlaubte Aktion umgeht keine Datenstufe oder Zugangssperre. Fehlende Aktionswerte sperren. Unbekannte oder falsch geschriebene Kennungen werden abgewiesen. Es gibt keinen globalen Rollen-, Sysadmin-, Entwurfs- oder Firmenauswahl-Fallback.

Das Ergebnis `permissionGranted` bestätigt **nur die Berechtigungsvoraussetzung**. Es prüft kein konkretes Angebot, keine Kunden-/Dateizuordnung, keinen Prüfer und keinen Status. Es darf daher nicht allein eine operative Route freigeben. Auch öffentliche Token und Hintergrundjobs sind gesondert anzuschließen.

`prepare-offer-action-standards.php` hinterlegt ausschließlich lokal 195 bestätigte Rollenaktionswerte und die zugehörigen technischen Datenstufen (Lesend: Lesen, übrige Fachrollen: Schreiben). Keine Benutzerzuweisungen. Persönliche Aktionsausnahmen bleiben leer. Der zusätzliche Aktionsschalter wird nur für lokale Wenzel-Angebote initialisiert; bestehende Sperren und abweichende Werte werden nicht überschrieben. Ein zweiter Lauf fügte null Werte ein. Die laufenden Angebotsrouten verwenden weiterhin ihren alten Schutz. Die Entwurfsoberfläche ändert ausschließlich Entwürfe, auch nach Hinterlegung der Ausgangsstandards.

Prüfstand: alle 195 Rollen-/Aktionskombinationen, persönliche Sperre/Erlaubnis, Datenstufen 0–3, getrennte Mandanten, Entzug aller Aktivierungsvoraussetzungen, Rollenentzug, unbekannte Kennungen, fehlende Freigaben, fehlender Sysadmin-Bypass und Schema-Constraints erfolgreich mit synthetischen Daten getestet. Details und Wiederholung in [Kapitel 29](../../_manual/29-lokaler-testserver.md).

Aktueller Anschluss: Bestehende Übersicht und lesende Grunddatenansicht nutzen die Regeln mit lokalem `TENANT_OFFER_READS=1`. Vollständige Detailansicht und operative Aktionen noch offen. Siehe [Datenumfang](angebots-datenumfang.md#anschluss-der-bestehenden-lesewege-17092026).
