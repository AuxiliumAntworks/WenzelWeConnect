document.querySelectorAll('[data-vat-country-blacklist]').forEach(section => {
    const boxes = [...section.querySelectorAll('input[name="vat_excluded_countries[]"]')];
    const update = () => { section.querySelector('[data-vat-country-count]').textContent = boxes.filter(box => box.checked).length + ' Länder ausgeschlossen'; };
    section.addEventListener('change', update);
    section.querySelectorAll('[data-vat-select]').forEach(button => button.addEventListener('click', () => {
        boxes.forEach(box => {
            if (button.dataset.vatSelect === 'clear') box.checked = false;
            else if (box.dataset.vatEu === '0') box.checked = true;
        });
        update();
    }));
    update();
});
