# Frachtkosten Teil- und Komplettladung in Stückgut

Stand 28.10.2026: lokal vorbereitete Konfigurationsänderung; online noch nicht gespeichert.

Im aktuellen produktiven Katalog ist Baustein 57, `freight.tl`, „Frachtkosten Teil- & Komplettladungen“, aktiv und wiederholbar. Die vorhandene Einstellung `/system/settings/block-service-group?id=57` zeigt Teilladung, Komplettladung und Teil- und Komplettladung ausgewählt. Stückgut und alle anderen Leistungen sind abgewählt; Bedingungskennzeichnung aus.

Vorbereitet: ausschließlich Stückgut (`piece_goods`) zusätzlich auswählen. Zielwert `service_group_kinds`: `["piece_goods","ltl","ftl","ltl_ftl"]`. `service_group_terms` bleibt 0. Gilt zentral für den Bausteintyp; keine Angebotsinstanz wird automatisch hinzugefügt oder verschoben.

Lokaler Abgleich: gespeicherte Konfigurationskopie und JSON-Nachweis unter `nachweise/fracht-tl-stueckgut-20261028/`. Die synthetische SQLite-Kopie enthält ausschließlich diesen Konfigurationsdatensatz; sie ist keine vollständige lokale Betriebsdatenbank. Die Anwendung lädt diese Nachweisdateien nicht automatisch.

Prüfung: bisherige Ablehnung von Stückgut mit bestehender `OfferServiceGroupPolicy` reproduziert, Zielkonfiguration lokal gespeichert und erneut gelesen, alle zehn Leistungsarten gegen `assertAssignment()` und `assertTargetAssignment()` geprüft. Stückgut und die bisherigen drei Arten zugelassen; die sechs übrigen Arten weiterhin gesperrt. Kein neuer Laufzeitcode, zusätzliche Datenbankabfrage, Schema-, Layout-, Asset- oder Berechtigungsänderung.

Verarbeitung lokal nachvollzogen: `OfferServiceCatalogController` speichert die Katalogvorgabe unter Login-, Berechtigungs-, Betriebs-, CSRF-, aktiver Benutzer-/Sysadmin- und Revisionsprüfung innerhalb einer Transaktion. `OfferServiceGroupViewData` liest die Vorgaben; `OfferServiceGroupService::loadBlock()` und `assign()` verwenden die gemeinsame Policy. Bestehende Betriebs- und Mandantenprüfungen bleiben unverändert. Online nur sichtbare Katalogeinstellungen geprüft, kein vollständiger Serverquellabgleich.

Offen: konkrete Onlinefreigabe gemäß AGENTS.md. Danach ausschließlich Stückgut über den bestehenden Einstellungsweg aktivieren, speichern, neu laden und Werte mit der lokalen Konfigurationskopie vergleichen. Produktives Hinzufügen in ein Angebot wurde nicht getestet. Kein PDF-/Versand-/Statuswechsel. Kein umfassender MariaDB- oder Browserintegrationstest; keine Aussage über NIS2-Konformität.

Kein Laufzeitdatei-Upload erforderlich. Die Nachweisdateien nicht auf den Webserver laden. Rückweg: ausschließlich Stückgut in derselben Einstellung wieder abwählen; eventuell zwischenzeitlich vorgenommene Zuordnungen vorher berücksichtigen, keine Angebotsdaten zurücksetzen.
