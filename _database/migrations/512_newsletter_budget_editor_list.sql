-- 512_newsletter_budget_editor_list.sql
-- Nutzerauftrag 18.11.2026: Einladung der Budget-Benutzer zur Budgetplanung über das Newsletter-System.
-- Zweck: neue dynamische Empfängerliste „Budget-Bearbeiter“. Sie wird beim Einreihen einer Kampagne aus den
-- aktuellen Budget-Zuordnungen des Mandanten aufgebaut: zugeordnete aktive Benutzer aktiver Budget-Abteilungen,
-- Benutzer mit dem Rollenrecht budget.manage und die Budget-Benachrichtigungsadresse.
-- Auswirkung auf Bestandsdaten: keine. Es werden nur zwei ENUM-Werte am Ende ergänzt
-- (Listenquelle „budget_editors“, Empfängerquelle „budget_user“). Bestehende Listen, Empfänger,
-- Kampagnen und Zustellungen bleiben unverändert. Das Anhängen von ENUM-Werten ist in MariaDB 10.11
-- eine reine Metadatenänderung (ALGORITHM=INSTANT), es entsteht keine Tabellenkopie.
-- Wiederholbar: MODIFY setzt bei erneuter Ausführung dieselbe Definition.
ALTER TABLE newsletter_recipient_lists
    MODIFY COLUMN source_type ENUM('customers','excel','budget_editors') NOT NULL;
ALTER TABLE newsletter_recipients
    MODIFY COLUMN source ENUM('customer_contact','customer','excel','budget_user') NOT NULL;
