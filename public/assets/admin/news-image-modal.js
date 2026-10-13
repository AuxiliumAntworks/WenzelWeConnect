(function () {
    'use strict';
    if (!window.UIkit || document.querySelector('[data-news-image-modal]')) return;
    const images = document.querySelectorAll('[data-news-modal-content] img[data-news-image-id]');
    if (!images.length) return;

    const modal = document.createElement('div');
    modal.className = 'uk-modal-container';
    modal.id = 'news-image-modal';
    modal.setAttribute('data-news-image-modal', '');
    modal.setAttribute('aria-label', 'Vergrößerte News-Abbildung');
    modal.innerHTML = '<div class="uk-modal-dialog uk-modal-body uk-padding-remove-horizontal" role="dialog" aria-modal="true" aria-label="Vergrößerte News-Abbildung">' +
        '<button class="uk-modal-close-default" type="button" uk-close aria-label="Bild schließen"></button>' +
        '<img class="wc-news-image-modal__image uk-margin-top" alt="">' +
        '<div class="uk-padding-small"><div class="wc-actions"><button class="wc-button wc-button--secondary uk-modal-close" type="button">Schließen</button></div></div></div>';
    document.body.appendChild(modal);
    const preview = modal.querySelector('img');
    const dialog = UIkit.modal(modal, {stack: true});
    let source = null;
    modal.addEventListener('hidden', function (event) {
        if (event.target !== modal) return;
        preview.removeAttribute('src');
        if (source && source.isConnected) source.focus({preventScroll: true});
        source = null;
    });
    images.forEach(function (image) {
        image.tabIndex = 0;
        image.setAttribute('role', 'button');
        image.setAttribute('aria-haspopup', 'dialog');
        image.setAttribute('aria-controls', modal.id);
        image.setAttribute('aria-label', image.alt ? 'Bild vergrößern: ' + image.alt : 'Bild vergrößern');
        function open(event) {
            event.preventDefault();
            event.stopPropagation();
            source = image;
            preview.alt = image.alt;
            preview.src = image.currentSrc || image.src;
            dialog.show();
        }
        image.addEventListener('click', open);
        image.addEventListener('keydown', function (event) {
            if (event.key === 'Enter' || event.key === ' ') open(event);
        });
    });
}());
