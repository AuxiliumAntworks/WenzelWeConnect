(() => {
  'use strict';
  const start = () => {
    const node = document.getElementById('wc-design-parameter-config');
    if (!node) return;
    const config = JSON.parse(node.textContent);
    const paths = ['design', 'design-patterns', 'design-system', 'project-colors', 'customer-portal'];
    document.querySelectorAll('a[href]').forEach(link => {
      const url = new URL(link.href, location.href);
      if (url.origin === location.origin && paths.some(path => url.pathname.replace(/\/$/, '') === '/system/settings/' + path) && !url.searchParams.has('scope')) {
        url.searchParams.set('scope', String(config.scope)); link.href = url.href;
      }
    });
    document.querySelectorAll('form:has([name="design_context"])').forEach(form => {
      if (form.matches('[data-design-copy]')) {
        const select = form.elements.design_source;
        const update = () => { form.elements.design_source_signature.value = select.selectedOptions[0]?.dataset.signature || ''; };
        select.addEventListener('change', update); update(); return;
      }
      if (form.matches('[data-design-restore]')) return;
      const fields = Array.from(form.querySelectorAll('input[name],select[name],textarea[name]'));
      const seen = new Set();
      const pending = new Set();
      let failed = false;
      const track = operation => {
        pending.add(operation);
        form.elements._design_controls_ready.value = '0';
        operation.then(() => {
          pending.delete(operation);
          if (!pending.size && !failed) form.elements._design_controls_ready.value = '1';
        }, error => {
          failed = true;
          console.error('Designfelder konnten nicht vollständig initialisiert werden.', error);
        });
      };
      fields.forEach(field => {
        let key = field.name === 'toast_duration_seconds' ? 'toast_duration_ms' : field.name;
        if (field.type === 'file') key = 'asset:' + config.files[field.name];
        const definition = config.fields[key];
        if (!definition || seen.has(key) || (field.type === 'hidden' && !field.hasAttribute('data-design-compound'))) return;
        seen.add(key);
        if (Object.hasOwn(config.submitted || {}, field.name) && field.type !== 'file') {
          if (field.type === 'checkbox') field.checked = config.submitted[field.name] === '1';
          else field.value = config.submitted[field.name];
        }
        const present = document.createElement('input'); present.type = 'hidden'; present.name = 'present[]'; present.value = key; form.append(present);
        const source = document.createElement('label'); source.className = 'wc-design-parameter-source';
        const own = document.createElement('input'); own.type = 'checkbox'; own.name = 'own[' + key + ']'; own.value = '1'; own.checked = config.scope === 0 || config.own.includes(key);
        const sourceText = document.createElement('span'); source.append(own, sourceText);
        let original = field.type === 'checkbox' ? field.checked : field.value;
        if (!field.id) field.id = 'design-parameter-' + key.replace(/[^a-z0-9_-]/gi, '-');
        const siblingLabel = field.parentElement.querySelector('label');
        if (!field.labels?.length && siblingLabel && !siblingLabel.querySelector('input,select,textarea')) siblingLabel.htmlFor = field.id;
        const nativeLabel = field.closest('label');
        const host = field.closest('.wc-design-field,.wc-field,.wc-design-upload,.wc-spacing-item') || nativeLabel || field.parentElement;
        // Avoid a label nested in the label of the existing field.
        if (host.tagName === 'LABEL') {
          const container = document.createElement('div');
          Array.from(host.attributes).forEach(attr => { if (attr.name !== 'for') container.setAttribute(attr.name, attr.value); });
          const title = host.querySelector('span');
          if (!field.id) field.id = 'design-parameter-' + key.replace(/[^a-z0-9_-]/gi, '-');
          if (title) { const label = document.createElement('label'); Array.from(title.attributes).forEach(attr => label.setAttribute(attr.name, attr.value)); label.htmlFor = field.id; label.append(...title.childNodes); title.replaceWith(label); }
          container.append(...host.childNodes, source); host.replaceWith(container);
        }
        else (host.querySelector('[data-design-source-container]') || host).append(source);
        const mediaHost = field.type === 'file' ? field.closest('.wc-design-upload') : null;
        const mediaPreview = field.type === 'file' && field.dataset.previewTarget ? document.getElementById(field.dataset.previewTarget) : null;
        const backgroundPreview = mediaHost?.querySelector('.wc-design-upload__preview--login');
        const savedBackground = backgroundPreview?.style.backgroundImage || '';
        const savedMediaPreview = mediaPreview ? Array.from(mediaPreview.childNodes).map(node => node.cloneNode(true)) : [];
        const switchMedia = () => {
          if (mediaPreview) mediaPreview.replaceChildren(...savedMediaPreview.map(node => node.cloneNode(true)));
          const mediaKey = config.files[field.name];
          const inherited = !own.checked;
          const reference = config.base[key];
          const previewUrl = new URL('/system/settings/design-media', location.origin);
          previewUrl.searchParams.set('scope', String(config.scope));
          previewUrl.searchParams.set('key', mediaKey);
          previewUrl.searchParams.set('source', 'base');
          if (reference) previewUrl.searchParams.set('v', reference);
          if (backgroundPreview) backgroundPreview.style.backgroundImage = inherited
            ? (reference ? 'linear-gradient(rgba(17,20,41,.35),rgba(17,20,41,.35)),url("' + previewUrl.href + '")' : '')
            : savedBackground;
          if (inherited && mediaPreview && reference && !mediaPreview.querySelector('img')) {
            const img = document.createElement('img'); img.alt = 'Geerbtes Markenmedium';
            img.className = 'wc-design-parameter-media'; img.src = previewUrl.href; mediaPreview.prepend(img);
          }
          mediaHost?.querySelectorAll('img[src],a[href]').forEach(element => {
            const attr = element.tagName === 'IMG' ? 'src' : 'href';
            const url = new URL(element.getAttribute(attr), location.href);
            if (url.pathname !== '/system/settings/design-media' || url.searchParams.get('key') !== mediaKey) return;
            if (element.tagName === 'A') element.hidden = inherited && !reference;
            if (inherited && !reference && element.tagName === 'IMG') { element.remove(); return; }
            if (inherited) { url.searchParams.set('source', 'base'); url.searchParams.set('v', reference || ''); }
            else url.searchParams.delete('source');
            element.setAttribute(attr, url.href);
          });
        };
        const change = async (switching = false) => {
          form.elements._design_controls_ready.value = '0';
          own.disabled = true;
          if (field._wenzelEditorJS) {
            await field._wenzelEditorJS.isReady;
            if (switching && !own.checked) field.value = JSON.stringify(await field._wenzelEditorJS.save());
          }
          sourceText.textContent = config.scope === 0 ? 'Grundwert' : (own.checked ? 'Eigene Werte' : 'Grundwert verwenden');
          own.setAttribute('aria-label', 'Eigene Werte: ' + ((field.type === 'file' ? mediaHost?.querySelector(':scope > label')?.textContent : (field.labels?.[0]?.textContent || document.getElementById(field.getAttribute('aria-labelledby'))?.textContent))?.trim().split('\n')[0] || key));
          const disabled = !config.write || !own.checked;
          if (switching && field.type !== 'file') {
            if (!own.checked) { original = field.type === 'checkbox' ? field.checked : field.value; }
            let value = own.checked ? original : (config.base[key] ?? definition.default ?? '');
            if (key === 'toast_duration_ms' && !own.checked) value = Number(value) / 1000;
            if (field.type === 'checkbox') field.checked = own.checked ? Boolean(value) : value === '1';
            else field.value = value;
          }
          if (field.type === 'file' && switching) { field.value = ''; switchMedia(); }
          field.disabled = disabled;
          const dropdown = field.closest('.wc-dropdown,.w-dropdown');
          dropdown?.querySelectorAll('button').forEach(button => { button.disabled = disabled; });
          if (field._wenzelEditorJS) {
            await field._wenzelEditorJS.isReady;
            if (switching) {
              let data;
              try { data = JSON.parse(field.value); } catch (_) { /* Existing plain text. */ }
              if (!Array.isArray(data?.blocks)) data = {blocks: field.value.split('\n').map(text=>({type:'paragraph',data:{text:text.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;')}}))};
              await field._wenzelEditorJS.render(data);
            }
            await field._wenzelEditorJS.readOnly.toggle(disabled);
            const holder = field.parentElement.querySelector('.w-editorjs-holder');
            if (holder && !holder.querySelector('[data-editor-variable-button]')) {
              field.disabled = false;
              window.WenzelEditorVariables?.editorjs(field._wenzelEditorJS, field, holder);
              field.disabled = disabled;
            }
            holder?.querySelectorAll('[data-editor-variable-button]').forEach(button => { button.disabled = disabled; });
          }
          if (field.tagName === 'TEXTAREA') field.toggleAttribute('data-mail-template-inherited', disabled);
          const picker = field.closest('.wc-file-picker');
          picker?.querySelectorAll('label').forEach(label => label.setAttribute('aria-disabled', String(disabled)));
          field.dispatchEvent(new Event('change', {bubbles: true}));
          own.disabled = !config.write || config.scope === 0;
        };
        own.disabled = !config.write || config.scope === 0;
        own.addEventListener('change', () => track(change(true)));
        track(change());
      });
      if (!config.write) form.querySelectorAll('input,select,textarea,button').forEach(control => { control.disabled = true; });
      if (!seen.size) form.elements._design_controls_ready.value = '1';
    });
  };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
