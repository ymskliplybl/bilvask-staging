// Read the current authenticated page only. Never initiate or retry a payment.
(() => {
  const result = document.querySelector('#bv-payment-result');
  if (!result || result.dataset.paymentResult !== 'pending') return;
  let checks = 0;
  const check = async () => {
    if (++checks > 20) {
      result.querySelector('p').textContent = 'Váttanin er ikki komin enn. Kanna teldupostin ella dagfør gjaldsstøðuna. Send ikki gjaldið aftur.';
      return;
    }
    try {
      const response = await fetch(window.location.href, { method: 'GET', credentials: 'same-origin', cache: 'no-store', redirect: 'error' });
      if (response.ok) {
        const page = new DOMParser().parseFromString(await response.text(), 'text/html');
        const next = page.querySelector('#bv-payment-result');
        if (!next) return; // Session expired: do not replace the page with another customer's view.
        if (next.dataset.paymentResult !== 'pending') { window.location.reload(); return; }
      }
    } catch { /* Transient network failure does not alter payment status. */ }
    window.setTimeout(check, 3000);
  };
  window.setTimeout(check, 3000);
})();
