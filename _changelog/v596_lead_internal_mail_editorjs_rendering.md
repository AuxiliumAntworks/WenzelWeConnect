# v596 – Lead interne Mail: Editor.js-Ausgabe korrigiert

- Editor.js-JSON wird vor dem internen Mailversand in HTML umgewandelt.
- Klartext und bereits vorhandenes HTML bleiben kompatibel.
- Der Rohwert wird nur im Mailprotokoll gespeichert, nicht an den Empfänger gesendet.
- Die interne Mailmaske nutzt nun denselben Rich-Text-Editor wie der übrige Mailversand.
- Absatzumbrüche und Formatierungen bleiben erhalten.
