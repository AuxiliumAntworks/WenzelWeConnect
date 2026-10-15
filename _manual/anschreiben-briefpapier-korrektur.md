# Anschreiben: eigenes PDF-Briefpapier verwenden

Stand 14.10.2026. Nutzerbefund: Das PDF des Wenzel-Kundendokuments 24 zeigt das falsche Briefpapier. Die gewünschte eigene Vorlage liegt unter Design → Dokumente. Der Nutzer hat die Korrektur ausdrücklich auf Anschreiben begrenzt; andere PDF-Vorlagen bleiben außerhalb dieses Pakets.

## Befund und Änderung

Der Anschreiben-Renderer ruft `CustomerDocumentService::documentLetterheadTemplatePath()` auf. Bei der Standardfirma lieferte die bisherige Auswahl ohne firmenspezifisch hochgeladenes Systembriefpapier bereits das Angebotsbriefpapier zurück. Das getrennt unter Design → Dokumente hinterlegte Anschreiben-Briefpapier wurde dadurch nicht erreicht. Zusätzlich verwendete die Kombination aus erster und folgender Briefpapierseite einen Cachevergleich anhand des Dateizeitstempels. Ein ausgetauschtes PDF mit älterem oder gleichem Zeitstempel konnte deshalb eine veraltete Kombination zurückliefern.

Für die Standardfirma gilt jetzt: firmenspezifisches Systembriefpapier, danach das eigene Anschreiben-Briefpapier aus den Dokumenteinstellungen. Für andere Firmen bleibt die bisherige Angebotsbriefpapier-Ausweichwahl bestehen, sofern kein eigenes Systembriefpapier vorliegt. Die passende Folgeseite folgt derselben Auswahl. Kombinierte Vorlagen erhalten einen Inhaltsfingerabdruck beider Quellen im Cache-Namen; geänderte PDF-Bytes verwenden sofort eine neue Kombination. Gespeicherte Anhänge und archivierte PDF-Bytes werden nicht umgeschrieben; bei erneutem Abruf generierte Anschreiben verwenden die korrigierte Auswahl.

## Lokale Prüfung und Grenzen

- Synthetischer SQLite-Test: Standardfirma mit Angebots- und eigenem Anschreiben-Briefpapier, getrennte Folgeseite, firmeneigene Vorlage und andere Firma mit bisherigem Fallback. Austausch einer Quelldatei bei gleichem Zeitstempel erzeugt eine neue Kombination.
- Reales mPDF-Prüfmuster mit zwei Anschreibenseiten gerendert, Text beider Briefpapierseiten mit Poppler geprüft und beide Seiten als PNG visuell kontrolliert. Keine Überlagerung im synthetischen Prüfmuster.
- PHP-Syntax, Klassenimporte, `offer_company_service_scope_test.php` und `customer_document_send_action_test.php` bestanden. Im vorhandenen Arbeitsstand scheitert `customer_document_tool_test.php` an einer Erwartung zum Leads-Untermenü; `offer_company_signature_test.php` an einer Erwartung zur Website-Variablen. Beide Befunde betreffen die geänderte Briefpapierauswahl nicht.
- Das konkrete produktive Dokument 24, die tatsächlich hinterlegte Anschreiben-Vorlage und die PDF-Musterseite konnten aus der lokalen Umgebung nicht abgerufen werden. Produktive Bild- und Funktionsabnahme bleibt nach dem Nutzerupload offen. Es wurden keine operativen Dokumente geändert oder Testversand ausgelöst.

## Bereitstellung und Rückweg

Laufzeitumfang: `app/Services/OfferCompanyService.php` und `app/Services/CustomerDocumentService.php` gemeinsam hochladen. Keine Migration, neue Einstellung, externe Runtime-URL, Frontend-Asset-Änderung oder Aktivierung nötig. Test und Handbuch liegen im Projektordner. Vor dem Upload die beiden Serverdateien mit dem lokalen Ausgangsstand auf zwischenzeitliche Änderungen abgleichen und sichern. Danach Dokument 24 mit normalem Neuladen sowie ein mehrseitiges Anschreiben der Standardfirma prüfen; eine andere Firma mit Angebotsbriefpapier-Ausweichwahl kontrollieren. Für den Rückweg nur die beiden gesicherten PHP-Dateien wiederherstellen; Datenbank und historische PDFs nicht zurückspielen. Bereits generierte Cachedateien müssen nicht entfernt werden.

## NIS2-Bezug

[Art. 21 der Richtlinie (EU) 2022/2555](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) und [§ 32 NISG 2026](https://ris.bka.gv.at/eli/bgbl/i/2025/94/P32/NOR40273893) verlangen für betroffene Einrichtungen risikogerechte sichere Entwicklung, Wartung und Wirksamkeitsprüfung; die österreichischen Bestimmungen sind gemäß [§ 51 NISG 2026](https://ris.bka.gv.at/Dokumente/Bundesnormen/NOR40273912/NOR40273912.html) seit 01.10.2026 in Kraft. Dieses Paket ändert ausschließlich die serverseitige Vorlagenauswahl und Cache-Identität. Authentifizierung, MFA, Mandantenzugriff, Secrets, Kryptografie, Protokollierung, Versandbedingungen, Abhängigkeiten und Datenhaltung bleiben unverändert. Der synthetische Mehrfirmentest prüft die relevante Vorlagengrenze; die Zielsystemprüfung bleibt offen. Backup und Rückweg sind oben festgelegt. Rechtliche Betroffenheit, Verantwortlichkeiten und Meldeprozesse sind betriebliche Aufgaben gemäß `_manual/07-sicherheit-und-notfall.md`; aus dem Patch folgt keine NIS2-Konformitätsaussage.
