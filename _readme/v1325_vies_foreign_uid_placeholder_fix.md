# Installation v1325

Das Paket vollständig über den vorhandenen Projektstand einspielen.

## Prüfung nach dem Deployment

1. Kundenanlage oder Kundenbearbeitung öffnen.
2. Eine ausländische UID prüfen, bei der VIES keine Firmenstammdaten liefert, beispielsweise den gemeldeten Fall `DE813103355`.
3. Erwartetes Ergebnis:
   - UID wird als gültig bestätigt.
   - Name und Adresse werden als „nicht von VIES bereitgestellt“ angezeigt.
   - Es wird kein `---` in Kundenfelder übernommen.
   - Vorhandene Kundenfelder bleiben unverändert.
   - Prüfdatum wird beispielsweise als `22.06.2026` dargestellt.
4. Zusätzlich eine UID prüfen, für die VIES Name und Adresse liefert. Diese Daten müssen weiterhin übernommen werden.

Keine Datenbankmigration erforderlich.
