# v498 – Nummerierung Deckblatt/Einleitung im Angebot

## Problem
Die Angebotsbaustein-Nummerierung hatte die Sonderlogik verloren, dass **Deckblatt** und **Einleitung** nicht als fachliche Angebotsbausteine mitzählen dürfen.

## Lösung
- Deckblatt und Einleitung werden wieder robust als nummerierungsfrei erkannt.
- Erkennung funktioniert unabhängig davon, ob der Code als `block_code`, `library_code` oder `code` im jeweiligen Query-Kontext vorliegt.
- Fallback auf `library_default_display_number` wird für Deckblatt/Einleitung unterdrückt.
- In der Angebotsübersicht wird für Deckblatt/Einleitung wieder `—` angezeigt.
- „Nummerierung setzen“ zählt erst ab den fachlichen Bausteinen.

## Ergebnis
Deckblatt und Einleitung verschieben die Nummerierung nicht mehr.
