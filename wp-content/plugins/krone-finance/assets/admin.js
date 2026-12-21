document.querySelectorAll('.krone-finance .kf-payment .kf-copy-link').forEach((button) => {
	const panel = button.closest('.kf-payment');
	const link = panel.querySelector('.kf-booking-link');
	const status = panel.querySelector('.kf-copy-status');

	button.addEventListener('click', async () => {
		try {
			await navigator.clipboard.writeText(link.href);
			status.textContent = 'Buchungslink kopiert.';
		} catch {
			status.textContent = 'Bitte per Rechtsklick auf „Buchungsseite öffnen“ die Link-Adresse kopieren.';
		}
	});
});
