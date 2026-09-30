(function () {
    'use strict';
    const input = document.getElementById('spotRequestLiveSearch');
    const list = document.getElementById('spotRequestSearchList');
    const count = document.getElementById('spotRequestLiveCount');
    const empty = document.getElementById('spotRequestSearchEmpty');
    const close = document.getElementById('spotRequestClose');
    if (close) close.addEventListener('click', function () {
        if (window.opener && !window.opener.closed) window.close();
        else window.location.href = close.dataset.fallbackUrl;
    });
    if (!input || !list) return;
    const cards = Array.from(list.querySelectorAll('.w-spot-search-card'));
    function norm(value) {
        return String(value || '').toLocaleLowerCase('de-DE').normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim();
    }
    function run() {
        const query = norm(input.value);
        let visible = 0;
        cards.forEach(function (card) {
            const matches = !query || norm(card.getAttribute('data-search') || card.textContent).includes(query);
            card.style.display = matches ? '' : 'none';
            if (matches) visible++;
        });
        if (count) count.textContent = visible + ' von ' + cards.length + ' Preisanfragen';
        if (empty) empty.classList.toggle('is-visible', visible === 0);
    }
    // Enter applies the live search without changing the chosen company/all scope.
    input.addEventListener('keydown', function (event) {
        if (event.key === 'Enter') { event.preventDefault(); run(); }
    });
    input.addEventListener('input', run);
    run();
})();
