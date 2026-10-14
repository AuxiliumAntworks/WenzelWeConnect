import json,re,collections
from pathlib import Path
root=Path(__file__).resolve().parents[2];base=root/'_docs/mandantenfaehigkeit'
inv=json.loads((base/'funktionsinventar.json').read_text());labels=json.loads((base/'funktionsbezeichnungen.json').read_text())
classes='''AddressMap|Adresskarten
Authentication|Anmeldung und Geräte
BackupHistory|Backup-Historie
BackupReport|Backup-Berichte
BackupSettings|Backup-Einstellungen
BrandAsset|Logos und Gestaltungsdateien
CommercialStatusAnalysis|Angebots- und Ausschreibungsauswertungen
CommunicationSettings|Kommunikation und Kundenportal-Einstellungen
CompanyContactSettings|Firmenkontaktdaten
ContactSettings|Mitarbeiter, Abteilungen und Zuständigkeiten
CustomerAddress|Kundenadressen
CustomerContact|Kundenkontakte und Adressbuch
Customer|Kundenstamm und Kundenzugänge
CustomerCreationLog|Kundenanlage-Protokoll
CustomerDocument|Kundendokumente und Freigabeportal
CustomerReconciliation|Kundenabgleich und Datenimporte
CustomerTag|Kunden-Tags
Dashboard|Dashboard
DashboardGreeting|Dashboard-Begrüßung und Textgenerierung
DataMaintenance|Datenpflege und Importschnittstellen
DesignPattern|Designmuster
DesignSettings|Gestaltung und Aktionsfarben
DesignSystem|Designsystem und Abstände
Help|Hilfe
ImprovementSuggestion|Verbesserungsvorschläge
InternalTransportRequest|Interne Transportanfragen
Intermodal|Intermodal-Suche und Karten
IntermodalSettings|Intermodal-Einstellungen
LeadAddressMap|Lead-Adresskarten
LeadCalendarAction|Lead-Kalenderabgleich
LeadCalendarIntegration|Automatische Kalenderintegration
Lead|Leads und Aktivitäten
LeadDocument|Lead-Dokumente
LeadEmailImport|E-Mail-Import in Leads
LeadExternalMail|Externer Lead-Versand
LeadInternalMail|Interner Lead-Versand
LeadLink|Vorgänge mit Leads verknüpfen
LeadLookup|Lead-Kunden- und Kontaktsuche
LeadMailAccount|Postfachverwaltung
LeadMailInbox|Posteingang und WeMail
LeadMicrosoftOAuth|Microsoft-Postfachverbindung
LeadOutlookInbox|Outlook-Eingang
LeadStatus|Lead-Statuskatalog
MailSettings|System-Mail und OAuth
MailTemplateSettings|Mailvorlagen
MonthlyVatCheckAction|UID-Prüfläufe
Newsletter|Newsletter und Kampagnen
OfferAddressMap|Angebots-Adresskarten
OfferBlockTemplate|Angebotsbaustein-Vorlagen
Offer|Angebote
OfferRead|Angebotsübersicht und lesende Detailansicht
OfferRoleDraft|Lokale Angebotsrollen-Entwürfe
TenantLead|Mandantenbezogene Leads
TenantLeadForm|Mandantenbezogene Lead-Anlage und Bearbeitung
OfferSalesPotential|Umsatzpotential von Angeboten
TenantOffer|Lokale mandantenbezogene Angebotsprüfung
TenantOfferStatus|Mandantenbezogene Angebotsstatusänderung
TenantOfferComment|Mandantenbezogene Angebotskommentare
TenantOfferTrash|Mandantenbezogener Angebotspapierkorb
OfferScopeSettings|Lokale Kundenbetreuer-Zugriffseinstellungen
OfferPortal|Öffentliches Angebotsportal
OfferSettings|Angebots-, Tarif- und Kalkulationseinstellungen
OfferTypeStatistics|Angebotsstatistik
PublicAsset|Öffentliche Basisdateien
PublicOfferAsset|Öffentliche Angebotsdateien
PublicRequest|Öffentliches Anfrageformular
ReferenceDataTools|Wechselkurse und Treibstofftabellen
Revenue|Umsätze und Buchungszuordnungen
RouteDistance|Routen und Entfernungen
SalesAssignment|Kundenbetreuer-Zuordnungen und Anträge
SeaFreightSettings|Seefracht-Einstellungen
ShippingnetDecision|Shipping.net-Zuordnungsentscheidungen
ShippingnetAddress|Shipping.net-Adressabgleich
SignatureContact|Öffentliche Signaturkontaktseiten
SignatureSettings|Signaturen und Werbeinhalte
StructureCheck|Strukturprüfung
SystemAdministration|Systemverwaltung
SystemCron|Hintergrundjobs
SystemRuntime|Diagnose und Benutzeransicht
TenantAdministration|Mandanten- und Rechteverwaltung
TenantRegistry|Mandantenpflege
TenantDesign|Mandantendesign
TenantOperationSettings|Mailversand und Nummernkreise je Mandant
TenantWorkspace|Arbeitsmandant und Mandantenwechsel
TenantMembership|Benutzerzuordnung je Mandant
TenantAction|Wirksame Angebotsaktionsrechte
TenantPermission|Lokale Mandantenrechte-Verwaltung
TenderCategorySettings|Ausschreibungskategorien
Tender|Ausschreibungen
TenderPortal|Ausschreibungsportale und Zugangsdaten
TrailerLoading|Laderaumplanung
TransportVehicle|Transportfahrzeuge
UserAdministration|Benutzer und Rollen
UserNotificationSettings|Benachrichtigungsrechte
UserSignature|Eigene Signatur
WeMailAssignmentLookup|WeMail-Vorgangszuordnung'''
names={a+'Controller':b for a,b in (x.split('|') for x in classes.splitlines())}
assert {f['id'].split('.')[0] for f in inv['functions']}<=names.keys()
def snake(s):return re.sub(r'(?<!^)(?=[A-Z])','_',s).lower()
def kind(f):
 paths=[r['path'] for r in f['routes']]
 if all(p.startswith('/cron/') or 'webhook' in p for p in paths):return 'Dienst/Job'
 if all(r['access']==['@public'] for r in f['routes']):return 'Öffentlich/Authentifizierung'
 return 'Benutzeraktion / Funktion'
# Explicit functional action identities independent of current bundled permission names.
keyover={'OfferController.edit':'offers.edit','OfferController.sendLinkMail':'offers.link.send','OfferController.sendMail':'offers.pdf.send','OfferController.pdf':'offers.pdf.open','OfferController.pdfDownload':'offers.pdf.download','OfferController.commentCreate':'offers.comment.create','OfferController.sendInternalMail':'offers.internal.send','OfferController.createVersion':'offers.version.create','OfferController.duplicate':'offers.duplicate','OfferController.hide':'offers.trash.move','OfferController.statusUpdate':'offers.status.change'}
keyover.update({'TenantOfferTrashController.hide':'offers.trash.move','TenantOfferTrashController.restore':'offers.trash.restore','TenantOfferTrashController.index':'offers.trash.view','TenantOfferCommentController.create':'offers.comment.create','TenantOfferStatusController.update':'offers.status.change','OfferController.index': 'offers.view', 'OfferController.show': 'offers.view', 'OfferController.create': 'offers.create', 'OfferController.trash': 'offers.trash.view', 'OfferController.restore': 'offers.trash.restore', 'OfferController.approval': 'offers.approval.view', 'OfferController.approvalRequest': 'offers.approval.request', 'OfferController.approvalApprove': 'offers.approval.approve', 'OfferController.approvalReject': 'offers.approval.reject', 'OfferController.operationalDataUpdate': 'offers.operational_data.edit', 'OfferController.noteCreate': 'offers.notes.create', 'OfferController.customerInternalNote': 'offers.customer_note.view', 'OfferController.documents': 'offers.documents.view', 'OfferController.leadDocumentDownload': 'offers.documents.download', 'OfferController.sourceMailDownload': 'offers.documents.download', 'OfferController.relatedDocumentDelete': 'offers.documents.remove', 'OfferController.sourceMailAttach': 'offers.source_mail.attach', 'OfferController.downloadLog': 'offers.download_log.view', 'OfferController.pdfArchives': 'offers.archives.view', 'OfferController.pdfArchiveDownload': 'offers.archives.download', 'OfferController.reuseLogistics': 'offers.logistics.reuse', 'OfferController.assignDefaultSalesContacts': 'offers.sales_defaults.apply', 'OfferController.cooperationCreate': 'offers.cooperation.create', 'OfferController.cooperationPdf': 'offers.cooperation.open', 'OfferController.cooperationDelete': 'offers.cooperation.delete'})
keyover.update({'TenantLeadController.index':'lead.index','TenantLeadController.show':'lead.show','TenantLeadFormController.create':'lead.create','TenantLeadFormController.edit':'lead.edit','TenantLeadFormController.customers':'lead.customer_search'})
for f in inv['functions']:
 c,m=f['id'].split('.');f['area']=names[c];f['label']=labels[m];f['category']=kind(f);f['proposed_action']='action.'+keyover.get(f['id'],snake(c.removesuffix('Controller'))+'.'+snake(m));f['enforcement']='Nur erfasst; neues Aktionsrecht noch nicht verdrahtet'
inv['ui_only_actions']=[{'proposed_action':'action.offers.customer_link.open','label':'Kundenlink öffnen','source':'app/Views/offers/show.php','line':279,'note':'UI-Verweis auf tokengebundenes Portal; separates internes Recht für Offenlegung/Öffnen des Links vorsehen. Externer Tokenzugriff bleibt eigener Schutzbereich.'},{'proposed_action':'action.offers.sent_edit.unlock','label':'Bearbeitung eines bereits versendeten Angebots entsperren','source':'app/Http/OfferEditAccess.php','note':'Zusätzliche Bestätigung/Sonderfreigabe; nicht durch normales Bearbeiten ersetzen.'}]
(base/'funktionskatalog.json').write_text(json.dumps(inv,ensure_ascii=False,indent=2)+'\n')
lines=['# Funktionskatalog für die Rechtevergabe – vollständiges Routenregister','', 'Stand: 17.09.2026 · [Fachliche Festlegungen und Angebotsbeispiel](funktionsrechte.md) · [Formular-Unteraktionen](funktionsrechte-formularaktionen.md).','',f"**{inv['route_registrations']} Routenregistrierungen, {inv['handler_count']} unterschiedliche Controller-Funktionen.** GET/POST und Aliasse sind je Handler zusammengefasst; dadurch werden Anzeige und Ausführung nicht als zufällige Doppelrechte angelegt. Enthält ein Handler mehrere Fachaktionen, sind diese zusätzlich im Unteraktionsregister aufzuführen und bei der Umsetzung zu trennen.",'','Die Bezeichnungen beschreiben den aus Handler, Routen und Oberfläche erkennbaren Zweck. Bei „verwalten“ oder „Formularaktionen“ ist dies ausdrücklich ein Sammel-Endpunkt und **kein fertiges einzelnes Vergaberecht**. Die Tabellen sind das vollständige technische Gegenprüfregister, keine pauschal zu aktivierenden Rechte. Such-/Vorschau-/Hilfsrouten gehören zu den jeweils berechtigten Vorgängen.','', '**Ist-Zugriff** nennt ausschließlich die Routerregel. Zusätzliche Service-, Objekt-, Token-, Freigabe-, Postfach- und Statusprüfungen bleiben bestehen und sind bei Anschluss jedes Aktionsrechts nachzuweisen. `@public` bedeutet keine zentrale Loginpflicht, nicht ungeschützten Zugriff. **Alle `action.*`-Kennungen sind Vorschläge, keine bereits wirksamen Rechte.**','']
groups=collections.defaultdict(list)
for f in inv['functions']:groups[f['area']].append(f)
for area,fs in sorted(groups.items()):
 lines+=['## '+area,'','| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |','| --- | --- | --- |']
 for f in fs:
  paths=collections.defaultdict(list)
  for r in f['routes']:paths[(r['surface'],r['path'],', '.join(r['access']))].append(r['method'])
  routes='<br>'.join(f"`{'/'.join(sorted(v))} {p}` ({surface}): `{a}`" for (surface,p,a),v in paths.items())
  lines.append(f"| {f['label']}<br>`{f['proposed_action']}` | {routes} | [{f['id']}](../../{f['source']}#L{f['line']})<br>{f['category']} |")
 lines+=['']
lines+=['## Zusätzliche Aktionen ohne eigene Routerregistrierung','','| Funktion | Aktionsrecht | Beleg / Abgrenzung |','| --- | --- | --- |']
for f in inv['ui_only_actions']:lines.append(f"| {f['label']} | `{f['proposed_action']}` | [{f['source']}](../../{f['source']}) – {f['note']} |")
(base/'funktionsrechte-routen.md').write_text('\n'.join(lines).replace('Stand: 17.09.2026', 'Stand: '+inv['captured_date'])+'\n')
print(len(groups),'areas',len(inv['functions']),'functions')
formlabels=json.loads((base/'formularaktionsbezeichnungen.json').read_text())
lines=['# Formular-Unteraktionen für die Rechtevergabe','','Stand: 17.09.2026 · [Fachliche Regeln](funktionsrechte.md) · [Routenregister](funktionsrechte-routen.md).','',f"**{inv['literal_form_actions']} statisch belegte Formular-Aktionswerte.** Diese dürfen nicht unter einem einzigen Seitenrecht verschwinden. Die Fundstellen zeigen vorhandene Aktionsselektoren; sie beweisen für sich allein weder aktuelle Erreichbarkeit noch vollständige Autorisierung.",'','Gleiche Speicherfunktion mit anderer anschließender Navigation (Speichern, Speichern und schließen, Speichern und weiter) erhält grundsätzlich dasselbe Aktionsrecht. Fachliches Abschließen, Freigeben, Senden, Löschen oder Wiederherstellen bleibt separat. Generische Namen wie `save` gelten nur im genannten Formular, nie systemweit.','', '| Formular / Codebeleg | Funktion | Aktionsfeld und Wert |','| --- | --- | --- |']
for a in inv['form_actions']:
 assert a['value'] in formlabels,a
 lines.append(f"| [{a['source']}:{a['line']}](../../{a['source']}#L{a['line']}) | {formlabels[a['value']]} | `{a['field']}={a['value']}` |")
lines+=['','## Zusätzliche Backend-Verzweigungen','',f"**{len(inv['backend_action_branches'])} Fundstellen** für direkte Vergleiche von `$action`. Diese ergänzen unter anderem dynamisch erzeugte Freigabeentscheidungen. Technische Werte sind keine automatisch freizugebenden Rechte; der jeweilige Controller-/Servicekontext ist maßgeblich. Die Prüfung erkennt keine beliebige dynamische PHP-/JavaScript-Auswertung.",'','| Codebeleg | Aktionswert |','| --- | --- |']
for a in inv['backend_action_branches']:lines.append(f"| [{a['source']}:{a['line']}](../../{a['source']}#L{a['line']}) | `{a['value']}` |")
(base/'funktionsrechte-formularaktionen.md').write_text('\n'.join(lines).replace('Stand: 17.09.2026', 'Stand: '+inv['captured_date'])+'\n')
