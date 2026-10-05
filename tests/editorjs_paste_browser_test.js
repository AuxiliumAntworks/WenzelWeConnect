/* Run with tests/support/editorjs-paste.html served on an isolated local host. */
(function () {
  const output = document.getElementById('result');
  const area = document.querySelector('textarea');
  let checks = 0;
  function assert(ok, message) { if (!ok) throw new Error(message); checks++; }
  const pause = () => new Promise(resolve => setTimeout(resolve, 100));
  async function paste(types, initial = '', start = null, end = null) {
    const editor = area._wenzelEditorJS;
    await editor.render({ blocks: [{ type: 'paragraph', data: { text: initial } }] });
    const element = document.querySelector('.ce-paragraph');
    element.focus();
    const range = document.createRange();
    if (start !== null) {
      range.setStart(element.firstChild, start); range.setEnd(element.firstChild, end);
    } else { range.selectNodeContents(element); range.collapse(false); }
    getSelection().removeAllRanges(); getSelection().addRange(range);
    const data = new DataTransfer();
    Object.entries(types).forEach(([type, value]) => data.setData(type, value));
    element.dispatchEvent(new ClipboardEvent('paste', { bubbles: true, cancelable: true, clipboardData: data }));
    await pause();
    return editor.save();
  }
  function text(data) { return data.blocks.map(block => block.data.text || '').join('|'); }
  document.getElementById('run').addEventListener('click', async function () {
    this.disabled = true; checks = 0; output.textContent = 'Prüfung läuft …';
    try {
      await area._wenzelEditorJS.isReady;
      let data = await paste({ 'text/html': '<p>Für\ndie Be- und Entladung ist je eine Stunde frei, danach verrechnen wir je weitere\nStunde € 65,-.</p>', 'text/plain': 'Für\ndie Be- und Entladung ist je eine Stunde frei, danach verrechnen wir je weitere\nStunde € 65,-.' });
      assert(text(data) === 'Für die Be- und Entladung ist je eine Stunde frei, danach verrechnen wir je weitere Stunde € 65,-.', 'HTML aus Angebot: ' + text(data));
      data = await paste({ 'text/plain': 'Für\r\ndie Be- und Entladung\rje weitere\nStunde € 65,-.\n\nZweiter Absatz' });
      assert(text(data) === 'Für die Be- und Entladung je weitere Stunde € 65,-.|Zweiter Absatz', 'Reiner Text / Absätze: ' + text(data));
      data = await paste({ 'text/html': '<p>Erster <b>fetter</b> Absatz<br>Zweite Zeile</p><p><i>Zweiter</i> Absatz</p>', 'text/plain': 'Erster fetter Absatz\nZweite Zeile\n\nZweiter Absatz' });
      assert(data.blocks.length === 2 && /<br\s*\/?\s*>/.test(text(data)) && text(data).includes('<b>fetter</b>') && text(data).includes('<i>Zweiter</i>'), 'Absatz, BR, Formatierung: ' + text(data));
      data = await paste({ 'text/html': '<h3>Kopf\nText</h3><ul><li>Eins\nweiter</li><li>Zwei<ul><li>Unter\nPunkt</li></ul></li></ul>', 'text/plain': 'Kopf Text\nEins weiter\nZwei\nUnter Punkt' });
      assert(data.blocks.some(block => block.type === 'header' && block.data.text === 'Kopf Text'), 'Überschrift erhalten');
      assert(data.blocks.some(block => block.type === 'list') && JSON.stringify(data).includes('Unter Punkt'), 'Verschachtelte Liste erhalten');
      data = await paste({ 'text/plain': '- Eins\n- Zwei\n\n1. Drei\n2. Vier' });
      assert(text(data).includes('- Eins') && text(data).includes('- Zwei') && text(data).includes('1. Drei') && data.blocks.length >= 4, 'Plain-Text-Listen bleiben getrennt');
      const special = 'A\u0000B\u0007C\u00adD\u200bE\ufeffF\u202eG\u2066H\u2069I\tJ\u0085K\u2028L 👩‍💻 فارسی‌زبان {company.name}';
      data = await paste({ 'text/html': '<p>' + special + '&#10;Ende</p>', 'text/plain': special });
      assert(text(data) === 'ABCDEFGHI J K L 👩‍💻 فارسی‌زبان {company.name} Ende', 'Steuerzeichen / Emoji / ZWNJ / Variable: ' + text(data));
      data = await paste({ 'text/plain': 'neu\nweiter' }, 'Vor ALT nach', 4, 7);
      assert(text(data) === 'Vor neu weiter nach', 'Auswahl ersetzen / Einfügeposition: ' + text(data));
      data = await paste({ 'application/x-editor-js': JSON.stringify([{ tool: 'paragraph', data: { text: '<small>Intern\nklein</small><br>bewusst' } }, { tool: 'list', data: { style: 'unordered', meta: {}, items: [{ content: 'Listen\ntext', meta: {}, items: [] }] } }]), 'text/plain': 'Intern klein' });
      assert(text(data).includes('<small>Intern klein</small><br>bewusst') && JSON.stringify(data).includes('Listen text'), 'Interne Editor-Blöcke');
      data = await paste({ 'text/html': '<p>Text\n<b onclick="bad()">fett</b><img src=x onerror="bad()"><script>bad()</script></p>', 'text/plain': 'Text fett' });
      assert(!JSON.stringify(data).match(/onclick|onerror|<script|<img/), 'Bestehende HTML-Sanitierung');
      const old = { blocks: [{ type: 'paragraph', data: { text: 'Alt\nBestand<br>bewusst' } }] };
      await area._wenzelEditorJS.render(old);
      data = await area._wenzelEditorJS.save();
      assert(data.blocks[0].data.text === old.blocks[0].data.text, 'Gespeicherter Bestand unverändert');
      const clean = await paste({ 'text/plain': 'Für\ndie Be- und Entladung ist je eine Stunde frei.\n\nEine besonders lange Unternehmensbezeichnung GmbH, Beispielstraße 123, 1010 Wien, Österreich.' });
      document.querySelector('form').requestSubmit(); await pause();
      const saved = JSON.parse(document.getElementById('saved').textContent);
      assert(JSON.stringify(saved.blocks) === JSON.stringify(clean.blocks), 'Formular übermittelt bereinigten Inhalt');
      await area._wenzelEditorJS.render(saved);
      assert(JSON.stringify((await area._wenzelEditorJS.save()).blocks) === JSON.stringify(saved.blocks), 'Speichern / Wiederladen');
      output.textContent = 'OK – ' + checks + ' Prüfungen bestanden';
    } catch (error) { output.textContent = 'FEHLER: ' + error.message; console.error(error); }
    finally { this.disabled = false; }
  });
})();
