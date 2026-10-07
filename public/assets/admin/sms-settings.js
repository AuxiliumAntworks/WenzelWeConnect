(() => {
    'use strict';
    const type = document.getElementById('sms-sender-type');
    const sender = document.getElementById('sms-sender');
    if (!type || !sender) return;
    const update = () => { sender.required = type.value === 'international'; };
    type.addEventListener('change', update);
    update();
})();
