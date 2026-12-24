'use strict';

// A form error that belongs to one field: the text sits under the field, a screen reader reads it with the
// field (aria-describedby, aria-invalid), and the keyboard goes there. It leaves as soon as the field changes.
//   if (name.value.trim() === '') return Fields.fail(name, 'Enter a name.');   // always false
const Fields = (() => {
  let next = 0;

  function clear(field) {
    const id = field.dataset.errorId;
    if (!id) return;
    document.getElementById(id)?.remove();
    const others = (field.getAttribute('aria-describedby') ?? '').split(' ').filter((x) => x !== '' && x !== id);
    if (others.length > 0) field.setAttribute('aria-describedby', others.join(' '));
    else field.removeAttribute('aria-describedby');
    field.removeAttribute('aria-invalid');
    delete field.dataset.errorId;
  }

  function fail(field, text) {
    clear(field);
    next += 1;
    const note = document.createElement('p');
    note.id = `field-error-${next}`;
    note.className = 'field-error';
    note.textContent = text; // never innerHTML
    const box = field.type === 'radio' ? field.closest('fieldset') : field.closest('label'); // never inside a label: it would become the field's name
    (box ?? field).after(note);
    field.dataset.errorId = note.id;
    field.setAttribute('aria-invalid', 'true');
    field.setAttribute('aria-describedby', `${note.id} ${field.getAttribute('aria-describedby') ?? ''}`.trim());
    (field.type === 'radio' ? box ?? field : field).addEventListener('input', () => clear(field), { once: true });
    field.focus();
    return false;
  }

  /** For a form that opens again: no error is left from the last time. */
  const clearAll = (form) => form.querySelectorAll('[data-error-id]').forEach(clear);

  return { fail, clear, clearAll };
})();
