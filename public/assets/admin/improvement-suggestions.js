(function () {
  'use strict';

  const modal = document.getElementById('w-improvement-modal');
  const form = modal ? modal.querySelector('[data-improvement-form]') : null;
  const openButton = document.querySelector('[data-improvement-open]');
  if (!modal || !form || !openButton) return;

  const pageUrl = form.querySelector('[data-improvement-page-url]');
  const pagePath = form.querySelector('[data-improvement-page-path]');
  const returnPath = form.querySelector('[data-improvement-return-path]');
  const referrerUrl = document.createElement('input');
  const referrerPath = document.createElement('input');
  referrerUrl.type = 'hidden';
  referrerUrl.name = 'referrer_url';
  referrerPath.type = 'hidden';
  referrerPath.name = 'referrer_path';
  form.appendChild(referrerUrl);
  form.appendChild(referrerPath);
  const initialReferrer = document.referrer || '';
  const metadata = form.querySelector('[data-improvement-metadata]');
  const description = form.querySelector('[data-improvement-description]');
  const descriptionPayload = form.querySelector('[data-improvement-description-payload]');
  if (description) description.name = 'suggestion_description';
  function syncDescription() {
    if (description && descriptionPayload) descriptionPayload.value = description.value;
  }
  if (description) {
    description.addEventListener('input', syncDescription);
    description.addEventListener('change', syncDescription);
    description.addEventListener('blur', syncDescription);
  }
  const pageDisplay = form.querySelector('[data-improvement-page-display]');
  const fileInput = form.querySelector('[data-improvement-file]');
  const previewWrap = form.querySelector('[data-improvement-preview-wrap]');
  const preview = form.querySelector('[data-improvement-preview]');
  const status = form.querySelector('[data-improvement-capture-status]');
  const recapture = form.querySelector('[data-improvement-recapture]');
  const remove = form.querySelector('[data-improvement-remove]');
  let previewUrl = '';

  function currentContext() {
    const url = window.location.href;
    const localPath = window.location.pathname + window.location.search + window.location.hash;
    pageUrl.value = url;
    pagePath.value = window.location.pathname;
    returnPath.value = localPath;
    pageDisplay.value = url;
    referrerUrl.value = initialReferrer;
    try {
      referrerPath.value = initialReferrer ? new URL(initialReferrer).pathname : '';
    } catch (error) {
      referrerPath.value = '';
    }
    metadata.value = JSON.stringify({
      title: document.title,
      referrer: initialReferrer,
      viewport_width: window.innerWidth,
      viewport_height: window.innerHeight,
      screen_width: window.screen ? window.screen.width : null,
      screen_height: window.screen ? window.screen.height : null,
      pixel_ratio: window.devicePixelRatio || 1,
      language: navigator.language || '',
      platform: navigator.userAgentData && navigator.userAgentData.platform ? navigator.userAgentData.platform : (navigator.platform || ''),
      screenshot_mode: 'full_page_stitched',
      captured_at: new Date().toISOString()
    });
  }

  function showPreview(file) {
    if (previewUrl) URL.revokeObjectURL(previewUrl);
    previewUrl = file ? URL.createObjectURL(file) : '';
    preview.src = previewUrl;
    previewWrap.hidden = !file;
    remove.hidden = !file;
  }

  function assignScreenshot(blob) {
    const mime = blob.type === 'image/jpeg' ? 'image/jpeg' : 'image/png';
    const extension = mime === 'image/jpeg' ? 'jpg' : 'png';
    const file = new File([blob], 'weconnect-screenshot-' + Date.now() + '.' + extension, { type: mime });
    const transfer = new DataTransfer();
    transfer.items.add(file);
    fileInput.files = transfer.files;
    showPreview(file);
  }

  async function captureScreenshot() {
    currentContext();
    if (!navigator.mediaDevices || typeof navigator.mediaDevices.getDisplayMedia !== 'function') {
      status.textContent = 'Automatische Aufnahme wird von diesem Browser nicht unterstützt. Screenshot bitte manuell auswählen.';
      return false;
    }
    status.textContent = 'Browserfreigabe für den aktuellen Tab wird angefordert …';
    let stream = null;
    try {
      stream = await navigator.mediaDevices.getDisplayMedia({
        video: { displaySurface: 'browser' },
        audio: false,
        preferCurrentTab: true,
        selfBrowserSurface: 'include',
        surfaceSwitching: 'exclude'
      });
      const video = document.createElement('video');
      video.muted = true;
      video.srcObject = stream;
      await video.play();
      await new Promise(function (resolve) {
        requestAnimationFrame(function () { requestAnimationFrame(resolve); });
      });
      if (!video.videoWidth || !video.videoHeight) throw new Error('Kein Bild vom Browser erhalten.');
      const originalX = window.scrollX;
      const originalY = window.scrollY;
      const pageWidth = Math.max(document.documentElement.scrollWidth, document.body ? document.body.scrollWidth : 0, window.innerWidth);
      const pageHeight = Math.max(document.documentElement.scrollHeight, document.body ? document.body.scrollHeight : 0, window.innerHeight);
      const maxWidth = 2200;
      const maxHeight = 30000;
      const maxPixels = 30000000;
      const scale = Math.min(1, maxWidth / pageWidth, maxHeight / pageHeight, Math.sqrt(maxPixels / (pageWidth * pageHeight)));
      const canvas = document.createElement('canvas');
      canvas.width = Math.max(1, Math.round(pageWidth * scale));
      canvas.height = Math.max(1, Math.round(pageHeight * scale));
      const context = canvas.getContext('2d');
      if (!context) throw new Error('Screenshot konnte nicht verarbeitet werden.');

      window.scrollTo(0, 0);
      await new Promise(function (resolve) { setTimeout(resolve, 180); });
      const fixedElements = Array.from(document.querySelectorAll('body *')).filter(function (element) {
        const position = window.getComputedStyle(element).position;
        if (position === 'fixed') return true;
        if (position !== 'sticky') return false;
        const rect = element.getBoundingClientRect();
        return rect.bottom > 0 && rect.top < window.innerHeight;
      });
      const previousVisibility = fixedElements.map(function (element) { return element.style.visibility; });
      const openButtonVisibility = openButton.style.visibility;
      openButton.style.visibility = 'hidden';
      try {
        const maxScrollY = Math.max(0, pageHeight - window.innerHeight);
        const positions = [];
        for (let y = 0; y < maxScrollY; y += window.innerHeight) positions.push(y);
        positions.push(maxScrollY);
        for (let index = 0; index < positions.length; index += 1) {
          if (index > 0) fixedElements.forEach(function (element) { element.style.visibility = 'hidden'; });
          window.scrollTo(0, positions[index]);
          await new Promise(function (resolve) { setTimeout(resolve, 180); });
          await new Promise(function (resolve) { requestAnimationFrame(function () { requestAnimationFrame(resolve); }); });
          const actualY = Math.max(0, Math.round(window.scrollY));
          const visibleCssHeight = Math.min(window.innerHeight, pageHeight - actualY);
          const sourceHeight = Math.max(1, Math.round(video.videoHeight * (visibleCssHeight / window.innerHeight)));
          context.drawImage(
            video,
            0,
            0,
            video.videoWidth,
            sourceHeight,
            0,
            Math.round(actualY * scale),
            canvas.width,
            Math.round(visibleCssHeight * scale)
          );
          status.textContent = 'Gesamte Seite wird aufgenommen … ' + (index + 1) + '/' + positions.length;
        }
      } finally {
        fixedElements.forEach(function (element, index) { element.style.visibility = previousVisibility[index]; });
        openButton.style.visibility = openButtonVisibility;
        window.scrollTo(originalX, originalY);
      }
      let blob = await new Promise(function (resolve) { canvas.toBlob(resolve, 'image/png'); });
      if (!blob) throw new Error('Screenshot konnte nicht erstellt werden.');
      if (blob.size > 8 * 1024 * 1024) {
        blob = await new Promise(function (resolve) { canvas.toBlob(resolve, 'image/jpeg', 0.86); });
      }
      if (!blob || blob.size > 10 * 1024 * 1024) throw new Error('Die vollständige Seite ist zu groß für einen Screenshot.');
      assignScreenshot(blob);
      status.textContent = 'Screenshot der gesamten Seite wurde automatisch eingefügt.';
      return true;
    } catch (error) {
      status.textContent = error && error.name === 'NotAllowedError'
        ? 'Keine Browserfreigabe erteilt. Screenshot kann manuell ausgewählt werden.'
        : (error && error.message ? error.message : 'Screenshot konnte nicht erstellt werden.');
      return false;
    } finally {
      if (stream) stream.getTracks().forEach(function (track) { track.stop(); });
    }
  }

  openButton.addEventListener('click', async function () {
    const originalButtonHtml = openButton.innerHTML;
    openButton.disabled = true;
    openButton.innerHTML = '<span uk-icon="camera"></span> Ganze Seite wird aufgenommen …';
    currentContext();
    await captureScreenshot();
    openButton.disabled = false;
    openButton.innerHTML = originalButtonHtml;
    if (window.UIkit && UIkit.modal) UIkit.modal(modal).show();
  });

  recapture.addEventListener('click', captureScreenshot);
  remove.addEventListener('click', function () {
    fileInput.value = '';
    showPreview(null);
    status.textContent = 'Screenshot entfernt. Eine manuelle Auswahl ist weiterhin möglich.';
  });
  fileInput.addEventListener('change', function () {
    const file = fileInput.files && fileInput.files[0] ? fileInput.files[0] : null;
    showPreview(file);
    status.textContent = file ? 'Screenshot ist zum Senden ausgewählt.' : 'Kein Screenshot ausgewählt.';
  });

  form.addEventListener('submit', function () {
    currentContext();
    syncDescription();
  });
  form.addEventListener('formdata', function (event) {
    syncDescription();
    if (description) event.formData.set('suggestion_description', description.value);
    if (descriptionPayload) event.formData.set('description_payload', descriptionPayload.value);
  });

  if (new URLSearchParams(window.location.search).get('improvement_saved') === '1' && window.UIkit && UIkit.notification) {
    UIkit.notification({ message: 'Verbesserungsvorschlag wurde gespeichert.', status: 'success', pos: 'top-center', timeout: 4500 });
  }
})();
