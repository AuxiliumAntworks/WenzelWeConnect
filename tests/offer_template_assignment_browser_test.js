/* Run with the isolated compact-template HTTP fixture and ?assignment_test=1&fresh=1&long=1. */
(async () => {
  const output = document.createElement('pre');
  output.id = 'assignment-test-result';
  output.setAttribute('role', 'status');
  document.body.prepend(output);
  const assert = (condition, message) => { if (!condition) throw new Error(message); };
  const form = document.querySelector('.w-block-template-form');
  const active = id => form.querySelector(`input[name="block_ids[]"][value="${id}"]`);
  const member = (id, key) => form.querySelector(`input[name="service_membership[${id}][]"][value="${key}"]`);
  const order = (id, key) => form.querySelector(`input[name="service_order[${id}][${key}]"]`);
  const save = async () => {
    const response = await fetch(form.action, { method: 'POST', body: new URLSearchParams(new FormData(form)) });
    assert(response.ok, 'Save rejected: ' + await response.clone().text());
    return new DOMParser().parseFromString(await response.text(), 'text/html');
  };
  const stored = (dom, name, value) => dom.querySelector(`input[name="${name}"][value="${value}"]`)?.checked;
  try {
    assert(!active(7).checked && !member(7, 0).checked, 'New block fixture must begin unselected');
    member(7, 0).click();
    assert(active(7).checked, 'Selecting a new membership must activate its block');
    assert(!order(7, 0).disabled && !order(7, 0).hidden, 'Order remains editable');
    order(7, 0).value = '15';
    member(7, 1).click();
    order(7, 1).value = '5';
    let dom = await save();
    assert(stored(dom, 'block_ids[]', 7), 'Active block lost after save/reload');
    assert(stored(dom, 'service_membership[7][]', 0) && stored(dom, 'service_membership[7][]', 1), 'Multiple new memberships lost');
    assert(stored(dom, 'block_ids[]', 5) && stored(dom, 'service_membership[5][]', 0), 'Existing assignment lost');
    const firstInGroup = key => Array.from(dom.querySelectorAll(`[name^="service_order["][name$="[${key}]"]`)).filter(el => el.value === '10').map(el => el.name);
    assert(firstInGroup(1).includes('service_order[7][1]'), 'New group order lost');
    member(7, 1).click();
    assert(active(7).checked && member(7, 0).checked, 'Removing one membership affected another');
    dom = await save();
    assert(stored(dom, 'service_membership[7][]', 0) && !stored(dom, 'service_membership[7][]', 1), 'Removed membership restored');
    active(7).click();
    form.querySelector('[data-group-title]').dispatchEvent(new Event('input', { bubbles: true }));
    assert(!active(7).checked, 'Refresh undid deliberate deactivation');
    dom = await save();
    assert(!stored(dom, 'block_ids[]', 7) && !stored(dom, 'service_membership[7][]', 0), 'Deactivation did not persist');
    assert(member(18, 0).disabled, 'Disallowed warehouse assignment became available');
    assert(!active(1).checked, 'Unrelated block activated');
    form.querySelector('[data-add-template-group]').click();
    member(7, 2).click();
    assert(active(7).checked, 'Dynamically added group did not activate its selected block');
    dom = await save();
    assert(stored(dom, 'service_membership[7][]', 2), 'Dynamic group assignment lost');
    assert(document.querySelectorAll('header .wc-page-header__back').length === 1, 'Header return changed');
    output.textContent = 'PASS: new and dynamic assignments, save/reload, multiple groups, ordering, removal, explicit deactivation and restrictions.';
  } catch (error) {
    output.textContent = 'FAIL: ' + error.message;
    throw error;
  }
})();
