# v1313_logistics_child_pagebreak_section_fix

## Fix

- PDF-Rendering von Logistik-Child-Bausteinen mit manuellem Seitenumbruch korrigiert.
- Einleitender Text vor der SPOT-Matrix bleibt erhalten, wenn `{{pdf_pagebreak}}` am Ende des Einleitungstextes steht.
- Logistik-Child-Abschnitte werden am PDF-Pagebreak sauber getrennt:
  - Abschnitt 1: Titel + Einleitungstext
  - Seitenumbruch
  - Abschnitt 2: SPOT-Matrix / restlicher strukturierter Inhalt
- `page-break-inside:avoid` umschließt keine manuellen Seitenumbrüche mehr.
- Der globale Logistik-Wrapper wurde entschärft, damit keine offenen DIV-Strukturen über mPDF-Segmente hinweg entstehen.

## Technische Notiz

Ursache war nicht mehr die Variable selbst, sondern die Gruppierung im Logistik-Überbaustein. Der Marker lag innerhalb eines geschlossenen Child-Renderings, das anschließend nochmals in einen zusammenhaltenden Abschnitt verpackt wurde. mPDF kann Seitenumbrüche innerhalb solcher Blockstrukturen instabil verarbeiten.
