// Authenticated status reads only: no provider calls, charges or email sends.
(() => {
  const result = document.querySelector('#bv-payment-result');
  if (!result || result.dataset.paymentResult !== 'pending') return;
  const owner = result.dataset.subscription;
  if (!owner) return;
  let checks = 0, busy = false, stopped = false, timer;
  const message = text => { const p = result.querySelector('p'); if (p) p.textContent = text; };
  const check = async () => {
    if (busy || stopped) return;
    window.clearTimeout(timer);
    if (++checks > 60) {
      stopped = true;
      message('Váttanin er ikki komin enn. Kanna teldupostin ella dagfør gjaldsstøðuna. Send ikki gjaldið aftur.');
      return;
    }
    busy = true;
    const controller = new AbortController();
    const timeout = window.setTimeout(() => controller.abort(), 10000);
    try {
      const url = new URL(window.location.href);
      url.searchParams.set('bv_status', String(Date.now()));
      const response = await fetch(url.href, { method: 'GET', credentials: 'same-origin', cache: 'no-store', redirect: 'error', signal: controller.signal });
      if (response.ok) {
        const page = new DOMParser().parseFromString(await response.text(), 'text/html');
        const next = page.querySelector('#bv-payment-result');
        if (!next || next.dataset.subscription !== owner) {
          stopped = true;
          message('Innritanin skal váttast av nýggjum. Opna tína trygga teldupostslóð fyri at síggja støðuna. Send ikki gjaldið aftur.');
          return;
        }
        if (next.dataset.paymentResult !== 'pending') {
          const main = document.querySelector('main'), nextMain = page.querySelector('main');
          if (main && nextMain) { stopped = true; main.replaceWith(nextMain); return; }
        }
      }
    } catch { /* Network errors never change confirmed payment status. */ }
    finally { window.clearTimeout(timeout); busy = false; }
    if (!stopped) timer = window.setTimeout(check, 3000);
  };
  // Check immediately and when returning from another window or browser history.
  window.addEventListener('pageshow', () => { if (!stopped) void check(); });
  document.addEventListener('visibilitychange', () => { if (!document.hidden && !stopped) void check(); });
  void check();
})();
