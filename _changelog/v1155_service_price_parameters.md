# v1155 Leistungen: neue Preisparameter

- Leistungen unterstützen zusätzliche Parameter:
  - Aufpreis je Lieferung in EUR
  - Aufpreis je Lieferung in %
  - € pro Mann und angefangenen 15 Minuten
  - € pro Mann und angefangenen 30 Minuten
  - € pro Mann und angefangener Stunde
- Bestehende Werte bleiben kompatibel:
  - `absolute` wird als „Aufpreis je Lieferung in EUR“ angezeigt.
  - `percent` wird als „Aufpreis je Lieferung in %“ angezeigt.
- Migration 133 erweitert `offer_service_options.price_mode`.
