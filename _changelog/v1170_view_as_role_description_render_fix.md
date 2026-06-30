# v1170 – Ansicht als Funktion: Rollenbeschreibung sauber darstellen

## Problem
In der Superadmin-Seite „Ansicht als Funktion“ wurde die Rollenbeschreibung teilweise als rohes Editor.js-JSON angezeigt.

## Lösung
Die Rollenbeschreibung wird vor der Ausgabe über die vorhandene Editor.js-/Klartext-Normalisierung in lesbaren Text umgewandelt. Mehrzeilige Beschreibungen werden sauber mit Zeilenumbrüchen dargestellt.

## Betroffen
- `/admin/system/view-as-role`
- `public/index.php`
