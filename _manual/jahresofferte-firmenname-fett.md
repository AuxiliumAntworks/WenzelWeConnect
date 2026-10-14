# Jahresofferte: Kundenfirmenname auf Deckblatt fett

Stand 14.10.2026: lokal geprüft und an den vorgesehenen Projektpfaden für Nutzerupload bereitgestellt. Kein Upload, keine produktive Migration oder Zielsystemabnahme durch den Agenten.

Der eigentliche Firmenname im Empfängerblock des untereinander angeordneten Deckblatts wird mit 10 pt und Schriftgewicht 700 ausgegeben. Namenszusatz, Ansprechpartner und Anschrift bleiben normal. Die Jahresofferte erhält den gespeicherten Vorlagenwert „Fett“; andere Vorlagen verwenden „Normal“, solange nicht ausdrücklich anders eingestellt. Unter **Einstellungen → Bausteine → Deckblatt → Jahresofferte** ist der Wert „Firmenname des Kunden“ wartbar. Alte Vorlagenstände ohne Schlüssel behalten die bisherige normale Schrift.

## Upload und Aktivierung

[Uploadliste mit Prüfsummen](jahresofferte-firmenname-fett-upload.json): exakt sieben PHP-Dateien und Migration 422. Zuerst diese sieben Dateien vollständig hochladen, danach Migration 422 im vorhandenen Migrationsweg anwenden. Voraussetzung sind das PDF-Vorlagen-/Deckblattpaket (Migrationen 414, 419) sowie Migration 421; falls 421 noch nicht angewendet wurde, diese vor 422 ausführen. Migration 422 ergänzt ausschließlich fehlende Werte der Jahresvorlage, lässt ausdrücklich gespeicherte Werte und andere Vorlagen unverändert und ist wiederholbar. Sie stellt die InnoDB-Sperrwartezeit für das UPDATE auf fünf Sekunden. Vor dem Upload den aktuellen Serverstand prüfen und nur diese abgegrenzten Dateien übertragen; zwei parallel veränderte Einleitungsdateien gehören nicht zu diesem Paket.

Nach normalem Neuladen die Auswahl im Zielsystem und ein neu erzeugtes PDF der Jahresofferte sowie der Tagespreisofferte mit einem konkret autorisierten synthetischen Testfall prüfen. Den Dateistand, Einstellungen und Migration als zusammengehörigen Stand behandeln. Für den Rückweg den kompatiblen PHP-Leser behalten und die Auswahl auf „Normal“ stellen; keinen älteren strengen Leser über bereits gespeicherte JSON-Schlüssel oder eingefrorene Stände zurückspielen. Daten nicht pauschal zurücksichern.

## Lokale Nachweise und Grenzen

- PDF-Erzeugung im bisherigen und eingefrorenen Mandantenrenderer sowie im tatsächlichen Native-Fallback: ausschließlich „Müller & Söhne“ in der Kundenanschrift fett, Namenszusatz und Straße normal; Tagespreisofferte normal. Deckblatt visuell geprüft. Gleichbleibende normale Native-PDF-Ausgabe bytegleich zum Ausgangsstand.
- MariaDB: Migration zweimal, ausdrücklich „Normal“ erhalten, Tagesvorlage unverändert; Speichern, alte Formulare, ungültige Werte, Mandanten-/Rollenrechte, Konflikt und atomarer Audit-Rollback. Keine operative Datenbank verwendet.
- Lokaler HTTP-/Browsercheck: Auswahl auf Desktop 1440 px und Mobil 390/320 px, Speicherung/Neuladen, Konflikt, ein gemeinsamer Kopfrücksprung und kein Seitenüberlauf. Die relevanten PDFs wurden zusätzlich mit dem parallel fortgeschriebenen lokalen Einleitungscode geprüft.
- PHP-Syntax, Klassenimporte und normaler Design-System-Audit bestanden. Der strenge Audit weist den bereits für mPDF verwendeten Inline-Stil in der PDF-View aus. Kein neues CSS-/JavaScript-Asset, keine Route, Berechtigung, Bibliothek, URL oder Secret.

Vorhandene CSRF-/Formularsignatur-, Konto-/Sysadmin-/Mandanten- und Revisionsprüfungen bleiben wirksam; die neue Auswahl ist strikt validiert. Die betroffenen NIS2-Themen sind sichere Änderung, Zugriffsschutz, Verfügbarkeit und datenerhaltender Rückweg. Rechtlicher Quellenstand und organisatorische Pflichten gemäß [Einleitungspaket](jahresofferte-einleitung-layout.md#nis2-im-betroffenen-umfang) und [Sicherheits-/Notfallhandbuch](07-sicherheit-und-notfall.md); keine NIS2-Konformitätsbehauptung. Lokale Prüfung ersetzt die produktive Abnahme nicht.
