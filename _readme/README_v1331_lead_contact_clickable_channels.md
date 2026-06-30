# Deployment v1331

Paket vollständig über den bestehenden Stand kopieren. Es ist keine Datenbankmigration erforderlich.

Nach dem Deployment prüfen:

1. Einen Lead mit verknüpftem Unternehmen und Ansprechpartner öffnen, zum Beispiel `/admin/leads/show?id=49`.
2. In der rechten Seitenleiste werden unter dem Unternehmen Telefonnummer und E-Mail-Adresse angezeigt, sofern in den Kundendaten gepflegt.
3. Unter dem Ansprechpartner werden Telefon, Mobilnummer und E-Mail-Adresse angezeigt, sofern gepflegt.
4. Ein Klick auf eine Telefonnummer öffnet die Telefonfunktion des Endgeräts.
5. Ein Klick auf eine E-Mail-Adresse öffnet das konfigurierte E-Mail-Programm.
6. Leads ohne gepflegte Kontaktwege bleiben ohne leere Zusatzzeilen fehlerfrei darstellbar.
