# Angebote: operative PDF-, Freigabe-, Archiv- und Versandabläufe

Stand 23.09.2026. Durchgängiger **lokaler Standardablauf** implementiert und geprüft. **Keine Gesamtfreigabe aller Angebotsvarianten oder produktive Bereitstellung.**

## Implementierter Ablauf

1. Für offene Entwürfe: PDF öffnen/herunterladen erfasst einen vollständigen geprüften Mandantenstand, rendert ohne Live-Geschäftsdatenabfragen und prüft nach dem Rendern nochmals Rechte und denselben vollständigen Stand (einschließlich Ressourcen, Design und Stammdaten).
   Für angeforderte/freigegebene Angebote öffnen auch die normalen PDF-/Downloadaktionen den festgehaltenen Stand; sie rendern kein abweichendes Dokument. Die jeweiligen Rechte `pdf.open` und `pdf.download` bleiben getrennt.
2. Freigabe anfordern erzeugt zuerst das PDF. Freigaberunde, unveränderliches Dokument, Inhaltsbindung und Audit werden gemeinsam gespeichert. Personen benötigen explizite Benutzer-/Kontaktzuordnung und Entscheidungsrechte am Angebot. All-/Any-Regeln bleiben erhalten.
3. „Freigabe-PDF prüfen“ öffnet das festgehaltene Dokument. Eine Entscheidung prüft den aktuellen fachlichen Inhalt gegen die Anforderung. Eine erfolgreiche Gesamtfreigabe archiviert exakt dieselben Bytes; ein teilweiser Beschluss erzeugt noch keinen Freigabestand.
4. PDF-Kundenversand verwendet ausschließlich den unveränderten freigegebenen Archivstand und den Mailtransport/Absender des Mandanten. Kein globaler Mail- oder Microsoft-Fallback. Empfänger, Betreff und Klartextnachricht werden im geschützten Formular erfasst.
5. Vor dem externen Aufruf wird ein dauerhafter Versandversuch gespeichert. Dieselbe Anfrage sendet nie ein zweites Mal. Nach bestätigter Transportannahme werden Versandstatus, Versandarchiv und Audit gespeichert. Bewusster erneuter Versand ist mit einem frisch geöffneten Formular möglich.
6. Ein unklarer Versuch (`sending` oder `uncertain`) verhindert weitere Versandversuche für dasselbe Angebot. Transportannahme bedeutet nicht Zustellung beim Empfänger. Bei einem Fehler nach Transportannahme wird nicht automatisch wiederholt.

## Implementierung und Betrieb

- `TenantOfferPdfOutput`, `TenantOfferArchiveWriter`, `TenantOfferApprovalWorkflow`, `TenantOfferDelivery`; bestehende Zugriffskontrollen und Renderer weiterverwendet.
- Benannte HTTP-Controller, deklarative Routefreigaben, signierter Mandanten-/Arbeitsbereichs-/Versionsbezug, CSRF und bestehende Aktionsrechte. Keine neuen Rollenprivilegien.
- Endpunkte: `/system/offers/pdf`, `pdf-download`, `approval`, `approval/request`, `approval/approve`, `approval/reject`, `approval/pdf`, `send-mail`; vorhandene Archivendpunkte bleiben erhalten.
- Lokale Migration `036_local_tenant_offer_delivery.sql` aus `tools/local-test/tenant-offer-delivery.sql`: Tabellen `tenant_offer_approval_documents` und `tenant_offer_deliveries`. Die parallele Menü-Migration nutzt für neue Instanzen 037. Bei einer bereits unter 036 ausgeführten Menü-Migration behält der Initialisierer ihren historischen vollständigen Namen bei; der Runner prüft weiterhin die unveränderte Prüfsumme. Migrationen werden am vollständigen Dateinamen identifiziert.
- Neue Archive sind append-only, unter dem bestehenden Angebotsarchivpfad, mit Prüfsumme und geschützten Dateirechten. Fehler rollen die DB-Änderungen zurück und entfernen ausschließlich nachweislich unreferenzierte neu angelegte Dateien. Bei unbekanntem Commit-Ergebnis hat der Erhalt einer möglicherweise referenzierten Datei Vorrang.

## Prüfungen

- `tests/tenant_offer_workflow_mariadb_test.php` mit `support/tenant_offer_delivery_cases.php`: tatsächliche MariaDB-Transaktionen, Freigabe/Archiv-Rollback einschließlich Dateien, fachliche Änderungen nach Anforderung, unveränderte PDF-Bytes, Mandantengrenze, Absender, deaktivierte Maileinstellungen, Replay, bewusster Neuversand, Transportfehler und Auditfehler nach Transportannahme. Mailtransport ausschließlich simuliert.
- `tests/tenant_offer_operation_browser_test.js`: echte HTTP-/Browserkette mit tatsächlicher mPDF-Erzeugung, PDF öffnen/downloaden, Personen-Livesuche, Anforderung, Entscheidung, unverändertes Freigabe-PDF im Archiv, Ablehnung wiederholter Entscheidung, Mandantengrenze und lokaler Versandblock. Desktop und 390px ohne horizontalen Überlauf.
- `tests/tenant_offer_pdf_document_test.php`: mehrseitiges Layout, Briefpapierimport, Hashprüfung und Abbruch bei nicht unterstütztem Inhalt; Seiten mit Poppler gerendert und visuell geprüft. Auch die tatsächlich über HTTP erzeugte PDF visuell geprüft.
- Deklarative Routenrechte, Default-Sperre nicht migrierter Wege und Archivdarstellung geprüft.

## Verbleibend vor Gesamtfreigabe

- Vollständige PDF-Abdeckung: separate Positionen/Abschnitte/Frachtzeilen, sämtliche Spezialbausteine einschließlich noch nicht unterstützter Buchungs-/FTL-Inhalte. Der Renderer bricht bei diesen Inhalten weiterhin vollständig ab; kein unvollständiges PDF wird versendet.
- Interner Versand und Kundenlink-Versand bleiben hinter der bisherigen Mandantensperre. Automatische Freigabebenachrichtigungen, Vertriebskopien/Lead-Folgeereignisse und Mailvorlagen sind nicht Bestandteil dieses neuen PDF-Versandwegs.
- Eigene Microsoft-Graph-Verbindung ist im bestehenden Mandanten-Mailtransport noch nicht angeschlossen. SMTP/PHP verwenden mandanteneigene Einstellungen; lokal bleiben alle echten externen Übermittlungen gesperrt.
- Historisch freigegebene Angebote benötigen eine geprüfte Übernahme ihrer Dokument-/Inhaltsbindung. Es gibt keine automatische Adoption eines Altarchivs oder des Status „Freigegeben“ als neue Dokumentfreigabe.
- Administrative Oberfläche zur beleggestützten Klärung ungewisser Versandversuche; bis dahin keine automatische Rücksetzung/Freigabe oder Wiederholungsroutine.
- Produktivmigration, Echttest mit der vorgesehenen Mailinfrastruktur und Abnahme aller tatsächlich verwendeten Angebotsvarianten stehen aus.
