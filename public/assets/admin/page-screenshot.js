(function () {
  'use strict';

  const button = document.querySelector('[data-page-screenshot]');
  const status = document.querySelector('[data-page-screenshot-status]');
  if (!button || !status) return;
  let rendererPromise;
  let busy = false;

  function renderer() {
    if (!rendererPromise) {
      rendererPromise = new Promise(function (resolve, reject) {
        const script = document.createElement('script');
        script.src = button.dataset.rendererSrc;
        script.onload = function () {
          if (typeof window.html2canvas === 'function') resolve(window.html2canvas);
          else reject(new Error('renderer'));
        };
        script.onerror = function () { script.remove(); reject(new Error('renderer')); };
        document.head.appendChild(script);
      }).catch(function (error) { rendererPromise = null; throw error; });
    }
    return rendererPromise;
  }

  async function capture() {
    const render = await renderer();
    const root = document.documentElement;
    const width = Math.max(root.scrollWidth, document.body.scrollWidth, root.clientWidth);
    const height = Math.max(root.scrollHeight, document.body.scrollHeight, root.clientHeight);
    // Bound canvas memory and dimensions without cropping the document.
    const pixels = navigator.maxTouchPoints > 0 ? 3000000 : 16000000;
    const scale = Math.min(1, 16384 / width, 16384 / height, Math.sqrt(pixels / (width * height)));
    let canvas;
    try {
      canvas = await render(root, {
        width: width, height: height, scale: scale,
        windowWidth: root.clientWidth, windowHeight: window.innerHeight,
        scrollX: 0, scrollY: 0, x: 0, y: 0,
        useCORS: true, allowTaint: false, logging: false, imageTimeout: 10000,
        ignoreElements: function (element) {
          return element.hasAttribute('data-page-screenshot-controls') || element.id === 'w-toast-stack' || element.hasAttribute('data-wc-back-to-top');
        },
        onclone: function (doc) {
          // html2canvas draws input values itself; never reveal password values.
          doc.querySelectorAll('input[type="password"]').forEach(function (input) {
            input.value = input.value ? '••••••••' : '';
          });
        }
      });
      return await new Promise(function (resolve, reject) {
        canvas.toBlob(function (blob) {
          if (blob && blob.size) resolve(blob);
          else reject(new Error('image'));
        }, 'image/png');
      });
    } finally {
      if (canvas) { canvas.width = 0; canvas.height = 0; }
    }
  }

  button.addEventListener('click', async function () {
    if (busy) return;
    if (!window.isSecureContext || !navigator.clipboard || !navigator.clipboard.write || !window.ClipboardItem) {
      status.textContent = 'Dieser Browser kann hier keine Bilder in die Zwischenablage kopieren. Bitte einen aktuellen Browser über HTTPS verwenden.';
      return;
    }
    busy = true;
    button.disabled = true;
    button.setAttribute('aria-busy', 'true');
    status.textContent = 'Screenshot wird erstellt …';
    let captureFailed = false;
    let image;
    try {
      image = capture().catch(function (error) { captureFailed = true; throw error; });
      // Start clipboard.write within the click gesture (required by Safari).
      // Handle image rejection even if clipboard permission is denied immediately.
      image.catch(function () {});
      await navigator.clipboard.write([new ClipboardItem({ 'image/png': image })]);
      status.textContent = 'Screenshot in die Zwischenablage kopiert.';
    } catch (error) {
      status.textContent = captureFailed
        ? 'Screenshot konnte nicht erstellt werden. Bitte erneut versuchen.'
        : 'Kopieren nicht möglich. Bitte den Zugriff auf die Zwischenablage erlauben und erneut versuchen.';
    } finally {
      // Do not start a second rendering while a denied write is still rendering.
      if (image) await image.catch(function () {});
      busy = false;
      button.disabled = false;
      button.removeAttribute('aria-busy');
    }
  });
})();
