(() => {
  const root = document.getElementById('customer-leads-activities');
  const input = root?.querySelector('[data-tenant-lead-search]');
  if (!input) return;
  const rows = [...root.querySelectorAll('[data-tenant-lead-row]')];
  const empty = root.querySelector('[data-tenant-lead-empty]');
  input.addEventListener('input', () => {
    const term = input.value.trim().toLowerCase();
    rows.forEach(row => { row.hidden = !row.dataset.search.includes(term); });
    empty.hidden = rows.some(row => !row.hidden);
  });
})();
