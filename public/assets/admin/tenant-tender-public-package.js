(() => {
    'use strict';
    const root = document.querySelector('[data-public-package]');
    if (!root) return;
    const link = Number(root.dataset.linkId || 0), csrf = root.dataset.csrf || '';
    const node = name => root.querySelector('[data-public-package-' + name + ']');
    const status = node('status'), content = node('content'), help = node('help');
    let token = new URLSearchParams(location.hash.slice(1)).get('token') || '';
    history.replaceState(null, '', root.dataset.portalUrl || location.pathname + location.search);
    const fail = (temporary = false) => {
        if (status) {
            status.hidden = false;
            status.textContent = temporary
                ? 'Die Unterlagen konnten gerade nicht geladen werden. Bitte versuchen Sie es erneut.'
                : 'Der Kundenlink ist ungültig, abgelaufen oder wurde widerrufen.';
        }
        if (content) content.hidden = true;
        if (help) help.hidden = temporary;
        root.setAttribute('data-public-package-error', '1');
    };
    // A missing fragment may be resumed only by the server's existing session grant.
    if (!link || !csrf || (token !== '' && !/^[a-f0-9]{64}$/.test(token))) {
        token = ''; fail(); return;
    }
    const body = new URLSearchParams({_csrf: csrf, link: String(link), token});
    token = '';
    fetch(root.dataset.accessUrl || '/tender/package-access', {
        method: 'POST', credentials: 'same-origin', cache: 'no-store',
        headers: {'Accept': 'application/json', 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'},
        body: body.toString()
    }).then(async response => {
        const data = await response.json().catch(() => null);
        if (!response.ok || !data || !data.ok) {
            fail(response.status >= 500); return;
        }
        node('tenant').textContent = data.tenant_name;
        node('tenant').hidden = false;
        node('title').textContent = data.title;
        node('expires').textContent = data.expires_label;
        node('hash').textContent = data.package_sha256;
        node('download').href = data.download_url;
        if (data.template && node('heading')) {
            node('heading').textContent = data.template.heading;
            document.title = data.template.heading.replace(/\u00ad/g, '') + ' · Kundenportal';
            node('download').textContent = data.template.button;
            // HTML is sanitized by TenderPackageTemplateService after authorization.
            node('body').innerHTML = data.template.body_html;
            node('notice').innerHTML = data.template.notice_html;
        }
        if (status) status.hidden = true;
        if (help) help.hidden = true;
        if (content) content.hidden = false;
        root.setAttribute('data-public-package-ready', '1');
    }).catch(() => fail(true));
})();
