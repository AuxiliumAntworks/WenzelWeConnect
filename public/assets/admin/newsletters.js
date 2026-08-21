(function () {
  'use strict';

  function esc(value) {
    return String(value || '').replace(/[&<>"']/g, function (character) {
      return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[character];
    });
  }

  function sourceForm() {
    var form = document.querySelector('[data-newsletter-source-form]');
    if (!form) return;
    var radios = form.querySelectorAll('[name="source_type"]');
    function update() {
      var selected = form.querySelector('[name="source_type"]:checked');
      var value = selected ? selected.value : 'customers';
      form.querySelectorAll('[data-source-panel]').forEach(function (panel) {
        var active = panel.getAttribute('data-source-panel') === value;
        panel.hidden = !active;
        panel.querySelectorAll('input,select,textarea').forEach(function (field) { field.disabled = !active; });
      });
    }
    radios.forEach(function (radio) { radio.addEventListener('change', update); });
    update();
  }

  function editor() {
    var root = document.querySelector('[data-newsletter-editor]');
    var form = document.querySelector('[data-newsletter-campaign-form]');
    if (!root || !form) return;
    var list = root.querySelector('[data-newsletter-blocks]');
    var content = form.querySelector('[data-newsletter-content]');
    var frame = root.querySelector('[data-newsletter-preview-frame]');
    if (!list || !content || !frame) return;

    function selectedValue(name, fallback) {
      var selected = form.querySelector('[name="' + name + '"]:checked');
      return selected ? selected.value : fallback;
    }

    function updateCampaignChoices() {
      var recipientMode = selectedValue('recipient_mode', 'list');
      var titleField = form.querySelector('[name="title"]');
      var editable = !titleField || !titleField.disabled;
      form.querySelectorAll('[data-recipient-panel]').forEach(function (panel) {
        var active = panel.getAttribute('data-recipient-panel') === recipientMode;
        panel.hidden = !active;
        panel.querySelectorAll('input,select,textarea').forEach(function (field) { field.disabled = !active || !editable; if (field.name === 'list_id') field.required = active && editable; });
      });
      var info = selectedValue('design_style', 'newsletter_classic') === 'info_mail';
      var notice = form.querySelector('[data-info-mail-notice]');
      if (notice) notice.hidden = !info;
    }

    function blockTemplate(type) {
      var article = document.createElement('article');
      article.className = 'wc-newsletter-block';
      article.setAttribute('data-newsletter-block', '');
      article.innerHTML = '<div class="wc-newsletter-block__toolbar"><label>Blocktyp <select class="wc-select wc-newsletter-block__type" data-block-type><option value="heading">Überschrift</option><option value="text">Text</option><option value="button">Button</option><option value="divider">Trennlinie</option></select></label><div class="wc-actions"><button class="wc-button wc-button--ghost wc-button--icon" type="button" data-block-up aria-label="Nach oben" uk-icon="arrow-up"></button><button class="wc-button wc-button--ghost wc-button--icon" type="button" data-block-down aria-label="Nach unten" uk-icon="arrow-down"></button><button class="wc-button wc-button--danger wc-button--icon" type="button" data-block-remove aria-label="Entfernen" uk-icon="trash"></button></div></div><div class="wc-field" data-block-text-wrap><label class="wc-field__label">Text</label><textarea class="wc-textarea" rows="4" data-block-text data-editorjs="off" data-plain-text="1"></textarea></div><div class="wc-field" data-block-url-wrap hidden><label class="wc-field__label">Zieladresse (https://)</label><input class="wc-input" type="url" data-block-url placeholder="https://…"></div>';
      article.querySelector('[data-block-type]').value = type;
      syncBlock(article);
      return article;
    }

    function syncBlock(block) {
      var type = block.querySelector('[data-block-type]').value;
      block.querySelector('[data-block-text-wrap]').hidden = type === 'divider';
      block.querySelector('[data-block-url-wrap]').hidden = type !== 'button';
      var text = block.querySelector('[data-block-text]');
      text.rows = type === 'text' ? 6 : 2;
      if (type === 'button' && !text.value) text.value = 'Mehr erfahren';
    }

    function blocks() {
      return Array.from(list.querySelectorAll('[data-newsletter-block]')).map(function (block) {
        return {
          type: block.querySelector('[data-block-type]').value,
          text: block.querySelector('[data-block-text]').value,
          url: block.querySelector('[data-block-url]').value
        };
      });
    }

    function personalize(value) {
      return String(value || '').replaceAll('{vorname}', 'Max').replaceAll('{nachname}', 'Mustermann').replaceAll('{firma}', 'Musterfirma').replaceAll('{email}', 'max@beispiel.at').replaceAll('{jahr}', String(new Date().getFullYear())).replaceAll('{absender}', 'Wenzel Logistics');
    }

    function renderPreview() {
      var body = blocks().map(function (block) {
        var text = personalize(block.text);
        if (block.type === 'heading') return '<h2>' + esc(text) + '</h2>';
        if (block.type === 'button') return block.url ? '<p><a class="preview-button" href="' + esc(block.url) + '">' + esc(text || 'Mehr erfahren') + '</a></p>' : '';
        if (block.type === 'divider') return '<hr>';
        return '<div class="preview-text">' + esc(text).replace(/\n/g, '<br>') + '</div>';
      }).join('');
      var infoMail = selectedValue('design_style', 'newsletter_classic') === 'info_mail';
      var footer = infoMail ? '' : '<div class="footer">Newsletter abbestellen</div>';
      frame.srcdoc = '<!doctype html><html><head><meta charset="utf-8"><style>body{margin:0;background:' + (infoMail ? '#fff' : '#f5f5f5') + ';font:16px/1.65 Arial,sans-serif;color:#252a35;padding:28px 12px}.mail{max-width:576px;margin:auto;background:#fff;border-radius:8px;padding:' + (infoMail ? '8px 0' : '32px') + '}h2{font-size:24px;line-height:1.25;color:#111429;margin:0 0 16px}.preview-text{margin:0 0 16px}.preview-button{display:inline-block;padding:12px 20px;background:#82bc21;color:#111429;text-decoration:none;font-weight:700;border-radius:4px}hr{border:0;border-top:1px solid #d9dde3;margin:24px 0}.footer{border-top:1px solid #d9dde3;margin-top:32px;padding-top:16px;color:#697080;font-size:12px}</style></head><body><div class="mail">' + body + footer + '</div></body></html>';
      content.value = JSON.stringify(blocks());
    }

    root.addEventListener('click', function (event) {
      var add = event.target.closest('[data-add-block]');
      if (add) { list.appendChild(blockTemplate(add.getAttribute('data-add-block'))); renderPreview(); return; }
      var block = event.target.closest('[data-newsletter-block]');
      if (!block) return;
      if (event.target.closest('[data-block-remove]')) block.remove();
      else if (event.target.closest('[data-block-up]') && block.previousElementSibling) list.insertBefore(block, block.previousElementSibling);
      else if (event.target.closest('[data-block-down]') && block.nextElementSibling) list.insertBefore(block.nextElementSibling, block);
      renderPreview();
    });
    root.addEventListener('input', function (event) { if (event.target.matches('[data-block-type],[data-block-text],[data-block-url]')) { if (event.target.matches('[data-block-type]')) syncBlock(event.target.closest('[data-newsletter-block]')); renderPreview(); } });
    root.addEventListener('change', function (event) {
      if (event.target.matches('[data-block-type]')) syncBlock(event.target.closest('[data-newsletter-block]'));
      if (event.target.matches('[name="recipient_mode"],[name="design_style"]')) updateCampaignChoices();
      if (event.target.matches('[data-block-type],[name="design_style"]')) renderPreview();
    });
    form.addEventListener('submit', function () { content.value = JSON.stringify(blocks()); });
    list.querySelectorAll('[data-newsletter-block]').forEach(syncBlock);
    updateCampaignChoices();
    if (Number(form.querySelector('[name="id"]').value || 0) === 0) renderPreview();
  }

  function queue() {
    var button = document.querySelector('[data-newsletter-process]');
    if (!button) return;
    button.addEventListener('click', function () {
      var csrf = document.querySelector('input[name="_csrf"]');
      if (!csrf) return;
      button.disabled = true;
      var body = new URLSearchParams(); body.set('_csrf', csrf.value);
      fetch('/admin/newsletters/process', {method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded','X-Requested-With':'XMLHttpRequest'},body:body.toString(),credentials:'same-origin'})
        .then(function (response) { return response.json(); })
        .then(function (result) { if (!result.ok) throw new Error(result.error || 'Queue-Fehler'); window.location.reload(); })
        .catch(function (error) { button.disabled = false; window.alert(error.message); });
    });
  }

  document.addEventListener('DOMContentLoaded', function () { sourceForm(); editor(); queue(); });
})();
