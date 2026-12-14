(() => {
    const box = document.querySelector('#krone-booking .ka-stripe');
    if (!box) return;
    const button = box.querySelector('button');
    const refund = box.dataset.kind === 'refund';
    const status = box.querySelector('[role=status]');
    let edited = false;
    document.addEventListener('input', event => { if (event.isTrusted) edited = true; });
    async function check() {
        button.disabled = true;
        status.textContent = refund ? 'Erstattung wird mit Stripe abgeglichen …' : 'Zahlung wird mit Stripe abgeglichen …';
        try {
            const response = await fetch(window.ajaxurl, {
                method: 'POST',
                body: new URLSearchParams({
                    action: 'krone_stripe_review', booking_id: box.dataset.booking, nonce: box.dataset.nonce,
                    kind: refund ? 'refund' : 'payment'
                })
            });
            const result = await response.json();
            if (result.success) {
                status.textContent = (refund ? 'Stripe-Erstattung bestätigt.' : 'Stripe-Zahlung bestätigt.') + ' Für den aktuellen Stand die Buchung neu öffnen.';
                if (!edited && box.dataset.auto === '1') window.location.reload();
                return;
            }
            status.textContent = result.data || 'Anmeldung prüfen und Buchung neu öffnen.';
        } catch {
            status.textContent = 'Abgleich unterbrochen. Buchung neu öffnen und Status prüfen.';
        }
        button.disabled = false;
    }
    button.addEventListener('click', check);
    if (box.dataset.auto === '1') check();
})();
