# Rollenmatrix Ausschreibungen · Wenzel

Stand: 30.09.2026

Diese Matrix definiert die fünf bekannten Wenzel-Rollen für die elf mandantenbezogenen Ausschreibungsbereiche. Sie ist als änderbarer Rollenstandard im bestehenden Rechtssystem umgesetzt. Benutzerzuordnungen, persönliche Ausnahmen, globale Bestandsrechte, Arbeitsbereichsfreigabe und operative Aktivierung bleiben getrennt.

Die Zugriffsstufen bedeuten:

- **0 · Kein Zugriff:** Der Rollenstandard erteilt in diesem Bereich kein Recht.
- **2 · Leserecht:** Der Bereich darf nur gelesen werden. Fachlich geschützte Dateien und Objekte benötigen zusätzlich die jeweiligen globalen und objektbezogenen Rechte.
- **3 · Schreibrecht:** Der zugehörige Fachablauf darf ausgeführt werden, sofern alle globalen Rechte, Zuständigkeiten, Status-, Dokument-, Mandanten- und Objektprüfungen ebenfalls erfüllt sind.

Stufe 1 „Nur Info“ wird in diesen Fachabläufen nicht als Rollenstandard verwendet. Ein höherer Rollenwert umgeht keine Prüferzuordnung, keinen Freigabestand und keine Integritätsprüfung.

| Ausschreibungsbereich | Administrator | Innendienst | Außendienst | Lesender Zugriff | Disponent |
| --- | ---: | ---: | ---: | ---: | ---: |
| Ausschreibungen | 3 | 3 | 3 | 2 | 3 |
| Ausschreibungsdokumente | 3 | 3 | 2 | 2 | 2 |
| Ausschreibungsfreigaben | 3 | 3 | 3 | 0 | 0 |
| Ausschreibungsabgabe | 3 | 3 | 3 | 0 | 0 |
| Ausschreibungsergebnis | 3 | 3 | 3 | 0 | 0 |
| Ausschreibungsabgabe korrigieren | 3 | 0 | 0 | 0 | 0 |
| Ausschreibungsergebnis korrigieren | 3 | 0 | 0 | 0 | 0 |
| Ausschreibungs-Abschlussarchiv | 3 | 3 | 0 | 0 | 0 |
| Ausschreibung per E-Mail einreichen | 3 | 3 | 3 | 0 | 0 |
| Ausschreibungsversand klären | 3 | 0 | 0 | 0 | 0 |
| Ausschreibungs-Kundenlinks | 3 | 3 | 3 | 0 | 0 |

## Fachliche Einordnung

Administrator erhält alle elf Bereiche, bleibt aber an konkrete Prüferzuständigkeiten und Fachzustände gebunden. Innendienst kann den vollständigen Regelablauf einschließlich Dokumenten, Freigabe, Abgabe, Ergebnis, Abschlussarchiv, E-Mail-Einreichung und Kundenlink bearbeiten. Nachträgliche Korrekturen und die Klärung eines ungewissen Versands sind als Ausnahmebehandlung zunächst Administrator vorbehalten.

Außendienst kann Ausschreibungen bearbeiten, Dokumente lesen und reguläre Freigabe-, Abgabe-, Ergebnis-, E-Mail- und Kundenlinkabläufe ausführen. Dokumentänderung, Abschlussarchiverstellung, Korrekturen und Versandklärung bleiben gesperrt. Lesender Zugriff sieht Ausschreibungen und Dokumente. Disponent kann Stammdaten der Ausschreibung bearbeiten und Dokumente lesen, erhält jedoch keine Freigabe-, Außenversand-, Ergebnis- oder Abschlussrechte.

Die Werte werden in `tenant_role_permissions` gespeichert, während alle elf `tenant_permission_scopes` weiterhin `is_enabled=0` haben. Dadurch sind sie in der zentralen Rechteverwaltung prüf- und änderbar, aber für `TenantPermissionResolver` operativ unwirksam. Erst eine getrennte Aktivierung der Bereiche und des Arbeitsbereichs kann sie wirksam machen. Auch dann bleiben globale Rechte wie `tenders.view` und `tenders.edit` sowie die fachlichen Prüfungen der einzelnen Services erforderlich.

## Produktiver Stand

Die Matrix ist am 30.09.2026 für Wenzel produktiv vorbereitet worden. Vorher waren keine Mandantenrollen vorhanden. Der bestätigte Lauf legte fünf Rollen und 55 Rollenwerte an; das Rechteaudit enthält dazu 55 Einträge. Die Verteilung entspricht exakt dieser Matrix: 25 Werte der Stufe 0, vier Werte der Stufe 2 und 26 Werte der Stufe 3. Der identische Wiederholungslauf erzeugte keine weitere Rolle und keinen weiteren Rollenwert.

Alle elf Ausschreibungsbereiche bleiben deaktiviert. Benutzerrollenzuordnungen, persönliche Ausnahmen, Rechteadministratoren und bereite Arbeitsbereiche stehen weiterhin auf 0. Die Werte sind damit administrativ vorbereitet, erteilen aber noch keinen operativen Ausschreibungszugriff. Nachweise: `../private/tenant-tender-role-standards-20260930-095243-a81bac/`, Wiederholung `../private/tenant-tender-role-standards-20260930-095326-bb8778/` und Bereitstellung `../private/tenant-tender-role-standards-deploy-20260930-1045/`; SHA-256 des Bereitstellungsmanifests `5e3506cfb075998c1d5454ea4c8920fc6915654cb20a8bf1683b39d821763d33`.
