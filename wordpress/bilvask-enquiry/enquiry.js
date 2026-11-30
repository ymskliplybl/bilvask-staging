(() => {
  const form = document.querySelector('#booking-form');
  const name = form?.querySelector('#contact-name');
  const email = form?.querySelector('#contact-email');
  const preview = form?.querySelector('button[type="submit"]');
  if (!name || !email || !preview) return;

  const button = document.createElement('button');
  button.type = 'button';
  button.className = preview.className;
  button.textContent = 'Send fyrispurning';
  const status = document.createElement('p');
  status.setAttribute('role', 'status');
  status.hidden = true;
  preview.after(button, status);

  const draftNotice = form.closest('#fyrispurningur')?.querySelector('.enquiry-intro');
  for (const paragraph of draftNotice?.querySelectorAll('p') ?? []) {
    if (paragraph.textContent.includes('Einki verður sent')) {
      paragraph.textContent = 'Sí prísdømi goymir eitt uppkast á tíni eind. Vel Send fyrispurning fyri at senda okkum tínar upplýsingar. Eingin tíð verður bílagt.';
    }
  }

  button.addEventListener('click', async () => {
    status.hidden = false;
    if (!name.value.trim() || !email.value.trim() || !email.validity.valid) {
      status.textContent = 'Skriva navn og ein gildugan teldupostbústað.';
      (!name.value.trim() ? name : email).focus();
      return;
    }
    if (!form.reportValidity()) return;

    const selectedLabel = key => {
      const field = form.elements.namedItem(key);
      return field && !field.disabled && field.value ? field.selectedOptions[0].textContent.trim() : '';
    };
    const body = new URLSearchParams({
      action: 'bilvask_enquiry',
      nonce: bilvaskEnquiry.nonce,
      name: name.value.trim(),
      email: email.value.trim(),
      phone: form.querySelector('#contact-phone')?.value.trim() ?? '',
      service: selectedLabel('service'),
      vehicle: selectedLabel('vehicle'),
      plan: selectedLabel('plan'),
      date: form.elements.date.value,
      notes: form.elements.notes.value,
    });
    button.disabled = true;
    status.textContent = 'Sendir fyrispurning…';
    try {
      const response = await fetch(bilvaskEnquiry.url, { method: 'POST', body });
      const result = await response.json();
      status.textContent = result.data;
      if (!result.success) button.disabled = false;
    } catch {
      status.textContent = 'Eingin váttan kom frá heimasíðuni. Ring til okkara, um tú ert í iva.';
      button.disabled = false;
    }
  });
})();
