(() => {
  const form = document.querySelector('[data-email-direct-form]');
  if (!form) return;

  const category = form.querySelector('#email-direct-category');
  const search = form.querySelector('[data-email-recipient-search]');
  const rows = [...form.querySelectorAll('[data-email-recipient-row]')];
  const counter = form.querySelector('[data-email-selected-count]');
  const validationMessage = form.querySelector('[data-email-validation-error]');
  const limit = 100;

  const selected = () => rows.filter((row) => row.querySelector('[data-email-recipient-checkbox]').checked);

  const refresh = () => {
    const query = (search?.value || '').trim().toLocaleLowerCase();
    rows.forEach((row) => {
      const checkbox = row.querySelector('[data-email-recipient-checkbox]');
      const consentNote = row.querySelector('[data-email-recipient-consent]');
      const categories = (row.dataset.categories || '').split(',');
      const categoryAllowed = categories.includes(category.value);
      const textMatches = row.textContent.toLocaleLowerCase().includes(query);
      row.hidden = !textMatches;
      checkbox.disabled = !categoryAllowed;
      if (!categoryAllowed) checkbox.checked = false;
      if (consentNote) {
        consentNote.hidden = categoryAllowed;
        consentNote.textContent = categoryAllowed ? '' : 'Pas de consentement pour cette catégorie';
      }
    });
    const total = selected().length;
    if (counter) counter.textContent = `${total} / ${limit} sélectionné${total === 1 ? '' : 's'}`;
    if (validationMessage) validationMessage.hidden = true;
  };

  category.addEventListener('change', refresh);
  search?.addEventListener('input', refresh);
  form.querySelector('[data-email-select-visible]')?.addEventListener('click', () => {
    let remaining = limit - selected().length;
    rows.forEach((row) => {
      const checkbox = row.querySelector('[data-email-recipient-checkbox]');
      if (!row.hidden && !checkbox.disabled && !checkbox.checked && remaining > 0) {
        checkbox.checked = true;
        remaining -= 1;
      }
    });
    refresh();
  });
  form.querySelector('[data-email-clear-selection]')?.addEventListener('click', () => {
    rows.forEach((row) => { row.querySelector('[data-email-recipient-checkbox]').checked = false; });
    refresh();
  });
  rows.forEach((row) => row.querySelector('[data-email-recipient-checkbox]').addEventListener('change', refresh));
  form.addEventListener('submit', (event) => {
    const count = selected().length;
    if (count < 1 || count > limit) {
      event.preventDefault();
      if (validationMessage) {
        validationMessage.textContent = count < 1
          ? 'Sélectionnez au moins un destinataire autorisé pour cette catégorie.'
          : `Vous pouvez sélectionner au maximum ${limit} destinataires.`;
        validationMessage.hidden = false;
        validationMessage.focus();
      }
      return;
    }
    if (validationMessage) validationMessage.hidden = true;
    if (!window.confirm(`Envoyer ce message à ${count} destinataire${count > 1 ? 's' : ''} ?`)) {
      event.preventDefault();
    }
  });

  refresh();
})();
