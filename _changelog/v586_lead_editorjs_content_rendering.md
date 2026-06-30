# v586 – Lead-Inhalte korrekt darstellen

- Editor.js-JSON in `description` und `result_text` wird in der Lead-Detailansicht als formatierter Inhalt gerendert.
- Leere Editor.js-Dokumente (`blocks: []`) werden als „—“ dargestellt.
- Im Bearbeitungsformular werden bestehende Editor.js-Inhalte als lesbarer Klartext geladen, nicht als JSON-Rohwert.
- Normale Klartexte bleiben vollständig kompatibel.
