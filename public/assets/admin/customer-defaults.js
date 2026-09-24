(() => {
    const source = document.querySelectorAll('input[name="value_source"]');
    if (!source.length) return;
    const update = () => {
        const inherited = document.querySelector('input[name="value_source"]:checked')?.value === 'base';
        for (const id of ['customer-payment-terms', 'customer-invoice-cycle']) {
            const input = document.getElementById(id);
            if (!input) continue;
            if (input.dataset.ownValue === undefined) input.dataset.ownValue = input.value;
            if (inherited && !input.disabled) input.dataset.ownValue = input.value;
            if (inherited) input.value = input.dataset.baseValue;
            else if (input.disabled) input.value = input.dataset.ownValue;
            input.disabled = inherited;
        }
    };
    source.forEach(input => input.addEventListener('change', update));
    update();
})();
