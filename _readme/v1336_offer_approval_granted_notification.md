# v1336 – Installation

1. Paket vollständig über den bestehenden Stand kopieren.
2. Migration `_database/migrations/158_offer_approval_granted_notification.sql` ausführen.
3. Unter **Einstellungen → Mailvorlagen → Freigabeprozess** die neue Vorlage **Freigabe erteilt** prüfen und bei Bedarf anpassen.
4. Kontrollieren, dass der anfordernde Benutzer eine gültige E-Mail-Adresse besitzt.
5. Kontrollieren, dass beim Angebot ein Außendienst-Ansprechpartner mit gültiger E-Mail-Adresse zugeordnet ist, sofern dieser zusätzlich informiert werden soll.

Die Funktion arbeitet auch ohne ausgeführte Migration mit den eingebauten Standardtexten. Die Migration legt die Vorlagen jedoch zentral in den Einstellungen an.
