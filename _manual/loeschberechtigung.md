# Löschberechtigung für Angebote und Ausschreibungen

Stand 09.11.2026. Nutzerauftrag: Für jeden Benutzer festlegen können, ob er Angebote und/oder Ausschreibungen löschen darf.

## Vergabe

Benutzerverwaltung → Benutzer bearbeiten (`/system/users/edit?id=…`) → **Rollen**. Dort gibt es zwei Zusatzrollen, die zusätzlich zur Grundrolle angehakt werden:

| Zusatzrolle | Berechtigung | Wirkung |
| --- | --- | --- |
| Angebote löschen | `offers.trash` | Angebote in den Papierkorb verschieben, Angebots-Papierkorb ansehen (Menüpunkt, „Verwalten“, Seite), wiederherstellen |
| Ausschreibungen löschen | `tenders.delete` | Ausschreibungen in den Papierkorb verschieben, Ausschreibungs-Papierkorb ansehen, wiederherstellen |

„Löschen“ bedeutet weiterhin **Papierkorb**: wiederherstellbar, Dokumente, Nachweise und Verlauf bleiben erhalten. Endgültiges Löschen gibt es nicht.

## Entscheidungen (Nutzer, 09.11.2026)

- Papierkorb statt endgültigem Löschen. Die Berechtigung umfasst auch Papierkorb ansehen und Wiederherstellen.
- Angebote werden **eingeschränkt**: Ohne „Angebote löschen“ gibt es keinen Papierkorb-Button, keinen Menüpunkt und keinen Zugriff auf die Papierkorbseite. Bisher durfte das jeder mit Angebots-Leserecht. Es gibt keine Vorbelegung.
- Zwei getrennte Zusatzrollen.
- **Superadmin** hat beide Rechte automatisch, wie alle Rechte. Ein aktiver **Sysadmin** hat sie immer.
- **Neuer Schlüssel** `offers.trash`: Das bestehende, bisher ungenutzte `offers.delete` („Angebote löschen/stornieren“) hängt an den Grundrollen Innendienst, Disponent und Administrator. Es gewährt den Papierkorb **nicht**.

## Weitere Bedingungen (unverändert)

- Angebote: Angebots-Leserecht bleibt erforderlich. Im Mandantenweg gelten zusätzlich die Mandanten-Aktionsrechte `trash.move`, `trash.view` und `trash.restore`.
- Ausschreibungen: Schreibrecht für Ausschreibungen im jeweiligen Mandanten bleibt erforderlich. Keine Rollenansicht und keine Impersonation. Laufender Versand blockiert weiterhin.
- Kontoaktivität und Rollenzuordnung werden beim Schreiben innerhalb der Transaktion live geprüft (`App\Auth\TrashPermission::allows`). Ein Rollenentzug oder eine Kontosperre wirkt sofort.
- Das Protokoll bleibt erhalten: `audit_logs` (`offer.hidden`, `offer.restored`) bzw. `tender_activity_log`. Im Ausschreibungsprotokoll steht `sysadmin` jetzt mit dem tatsächlichen Wert.

## Technik

- `app/Auth/TrashPermission.php`: gemeinsame Prüfung für Anzeige (`can`) und Schreiben (`allows`, SQL-Fragment `userSql`).
- Migrationen 490 (Rechte und Zusatzrollen) und 491 (neuer Schlüssel `offers.trash`, Rolle umgehängt). Additiv und wiederholbar.
- Tests: `tests/trash_permission_mariadb_test.php`, `tests/tenant_tender_trash_mariadb_test.php`, `tests/tenant_offer_trash_mariadb_test.php`, `tests/tender_delete_controller_test.php`.

## Bereitstellung und Status

- **Unerwartete Synchronisierung:** Alle Dateien sowie die Migrationen 490 und 491 waren am 09.11.2026 bereits wenige Minuten nach dem lokalen Speichern produktiv, ohne Upload durch den Agenten. Belegt durch Hashabgleich und lesende DB-Prüfung. 489, 490 und 491 fehlen in `schema_migrations`. Ein regulärer Lauf `php tools/migrate.php migrate` führt sie wiederholbar nach.
- Lokal geprüft (isolierte MariaDB und synthetische Webkopie): Rechte- und Migrationsfälle, Mandantenwege, HTTP-Matrix im Angebots-Altweg (Innendienst ohne Recht → 403, Kundenbetreuer mit Zusatzrolle → Verschieben und Wiederherstellen, Rollenentzug und gesperrtes Konto während der Sitzung), Benutzerseite und Angebotsdetail bei 1440 und 390 px. Nachweise: `nachweise/loeschberechtigung-20261109/`.
- **Nicht lokal im Browser geprüft:** Ausschreibungs-Buttons im Mandantenweg, weil die Webkopie keine Ausschreibungsdaten hat. Dieser Weg ist durch MariaDB- und Controller-Tests abgedeckt.
- Produktive Abnahme: offen.
- Rücksicherung: `/Users/wernermoritz/WeConnect-Sicherungen/loeschberechtigung-20261109/` (`RUECKSICHERUNG.md`).
