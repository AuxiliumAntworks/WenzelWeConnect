# Frachtmatrix-Zellverweise reparieren (Migration 507)

Nutzerauftrag 17.11.2026: Angebot 794 (`AN26-00038-V5`) ließ sich nicht duplizieren. Entscheidung des Nutzers: Variante 1 – Daten per Migration reparieren, vorher vollständiger PDF-Vergleich.

## Festgestellte Ursache (Produktivstand, lesend geprüft)

- Wenzel (Mandant 1) nutzt für Angebote noch den bisherigen Weg (`tenant_area_releases` ohne `offers` für Mandant 1); Duplizieren läuft über `OfferCloneService` → `OfferFreightCloneService::copy()`.
- Die Zellen der Frachtmatrix 141 von Angebot 794 verweisen in `offer_matrix_row_id` auf IDs wie 3500233. Das sind `change_logs`-IDs der beim Anlegen protokollierten Matrixzeilen (z. B. `change_logs` 3500233 → `offer_freight_matrix_rows` 4611), nicht Matrixzeilen-IDs.
- `OfferFreightCloneService::mapped()` bricht dabei mit „Frachtmatrix verweist auf Daten außerhalb des Ursprungsangebots.“ ab; der Kopiervorgang wird zurückgerollt. Lokal mit der Datenkopie und dem echten Service reproduziert (20/20 Angebote).
- Entstehung: `lastInsertId()` nach auditiertem INSERT (AuditedPDO) in der Matrix-Übernahme, Daten vom 07.10. bis 28.10.2026. Im Code seit 02.11.2026 behoben (`OfferFreightMatrixService`, `lastInsertIdForTable`); danach keine neuen Fälle.
- Betroffen: 3.377 Zellen, 52 Matrizen, 20 Angebote, alle Mandant 1 (Wenzel): 659 (versendet), 666, 669 (erstellt), 681, 685, 690, 693, 695, 744, 750, 759, 763, 767, 776, 778, 787, 794, 799, 807, 813 (Entwurf). Jede Zelle ist über `change_logs` eindeutig zuordenbar; Preis, Zone, Baustein und Tarifzeile stimmen mit der Quellfrachtzeile überein; je Frachtzeile genau eine Zelle.
- Nebenbefund (nicht Teil dieses Pakets): 7.087 Zellen gehören zu 125 nicht mehr vorhandenen Matrizen. Sie stören das Duplizieren nicht; Bereinigung nur nach gesonderter Entscheidung.

## Umsetzung

`_database/migrations/507_offer_freight_matrix_cell_row_relink.sql` setzt nur `offer_matrix_row_id` der verwaisten Zellen auf die in `change_logs` protokollierte Zeile derselben Matrix. Schutzbedingungen: Quellfrachtzeile im selben Angebot/Baustein, gleiche Tarifzeile, gleicher Preis. `updated_at` und alle übrigen Spalten bleiben unverändert. Wiederholbar. Kein Code geändert. Mandantenumfang: Daten liegen ausschließlich bei Wenzel; die Migration ist generisch (keine Mandanten- oder Angebots-IDs im SQL).

## Prüfungen (lokal, isolierte MariaDB 10.11)

- Datenkopie der 20 Angebote (nur Fracht-/Bausteintabellen, lesend geholt): 3.377 → 0 verwaiste Zellen, übrige Zellspalten identisch, zweiter Lauf 0 Zeilen, Laufzeit 44–52 ms.
- `MigrationRunner`: Dry-Run ohne Änderung, `migrate` 1 Datei, `status` ohne offene, zweiter `migrate` leer.
- PDF: Frachtausgabe `OfferFreightPdfRenderer::html()` (mPDF-Weg; produktiv `pdf_engine=auto`) mit produktiven Abstandsstufen für alle 59 Frachtbausteine vorher/nachher **byte-identisch**; Preise numerisch identisch. Nach der Reparatur liest das PDF die Zellen aus dem Angebotsstand statt der Frachtzeilen mit aktuellem Tarifstamm; die dabei abweichenden Gruppenmetadaten (Matrixname, Länderbereich, Lademittel, Gewicht, Höhe) werden im Frachttemplate nicht ausgegeben. Der SimplePdf-Notmodus (`pdf_engine=native`) ist nicht aktiv und wurde nicht verglichen. Übrige PDF-Bestandteile lesen die Zellen nicht und wurden nicht erzeugt.
- Kopierprobe `OfferFreightCloneService::copy()` (Transaktion zurückgerollt): vorher 20/20 Abbruch, nachher 20/20 erfolgreich ohne verwaiste Zellen.
- `EXPLAIN` gegen Produktion: nur Index-/Primärschlüsselzugriffe; Tabelle gesamt 18.955 Zellen.
- Regressionstest `php tests/offer_freight_matrix_cell_row_relink_mariadb_test.php` (synthetisch: belegte Zuordnung, Preisabweichung, fremde Protokolltabelle, gesunde Zelle, Wiederholung, Kopie): grün.
- Nachweise: `_manual/nachweise/frachtmatrix-zellverweise-20261117/`.

Nicht geprüft: vollständige Dokument-PDFs (Deckblatt, übrige Bausteine) – sie hängen nicht von den Zellen ab; Duplizieren über die Oberfläche (nur Service-Ebene lokal); produktive Ausführung.

## Sicherung

`../WeConnect-Sicherungen/20261117-frachtmatrix-zellverweise/` (außerhalb des Projektordners): alle 3.377 betroffenen Zellen vor der Migration, Rücksicherungs-SQL, `LIESMICH.md`, `SHA256SUMS`.

## Ausführung auf Produktion

Produktiv enthält `schema_migrations` nur 16 Einträge (geprüft 17.11.2026). `php tools/migrate.php migrate` würde zahlreiche ältere Dateien als offen ansehen. Deshalb:

1. `_database/migrations/507_offer_freight_matrix_cell_row_relink.sql` hochladen.
2. `/opt/plesk/php/8.5/bin/php tools/migrate.php migrate --dry-run` ansehen. Nur ausführen, wenn ausschließlich bekannte, beabsichtigte Dateien offen sind; sonst ausschließlich den Inhalt von 507 ausführen (wie bei den bisherigen Einzelmigrationen).
3. Erwartung danach: keine Zelle mit verwaistem Verweis; Angebot 794 lässt sich duplizieren.

Status: bereitgestellt im Projektordner, nicht hochgeladen, nicht ausgeführt, produktiv nicht abgenommen.
