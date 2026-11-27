/* „Systemadresse zuordnen“: Adressauswahl als Livesuche mit der gemeinsamen Komponente (Adresspool Paket 3). */
(function () {
    'use strict';
    function init() {
        if (!window.WenzelCompanyPicker) return;
        document.querySelectorAll('select[data-source-assign-target]').forEach(function (select) {
            window.WenzelCompanyPicker.enhanceSelect(select, {kind: 'address'});
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
