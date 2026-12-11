/**
 * Puan eğrisi ipucu: fare, dokunma ve klavye (ok tuşları, Home/End, Esc).
 * Grafik sunucuda tam çizilir; bu dosya yalnızca ipucunu ekler. Metin textContent ile yazılır.
 */
(() => {
	for (const fig of document.querySelectorAll('[data-grafik]')) {
		const plot = fig.querySelector('[data-grafik-alan]');
		const marks = plot ? [...plot.querySelectorAll('[data-ipucu]')] : [];
		if (!marks.length) continue;
		const tip = plot.querySelector('[data-ipucu-kutu]');
		const guide = plot.querySelector('[data-kilavuz]');
		const xs = marks.map((m) => parseFloat(m.style.left));
		let active = -1;

		const show = (i) => {
			active = i;
			tip.textContent = marks[i].dataset.ipucu;
			tip.style.left = guide.style.left = `${xs[i]}%`;
			tip.dataset.yon = xs[i] > 66 ? 'sol' : xs[i] < 34 ? 'sag' : 'orta';
			tip.hidden = guide.hidden = false;
			marks.forEach((m, j) => m.classList.toggle('is-aktif', j === i));
		};
		const hide = () => {
			tip.hidden = guide.hidden = true;
			marks.forEach((m) => m.classList.remove('is-aktif'));
		};
		const nearest = (clientX) => {
			const r = plot.getBoundingClientRect();
			const p = ((clientX - r.left) / r.width) * 100;
			let best = 0;
			xs.forEach((x, i) => { if (Math.abs(x - p) < Math.abs(xs[best] - p)) best = i; });
			return best;
		};

		plot.addEventListener('pointermove', (e) => show(nearest(e.clientX)));
		plot.addEventListener('pointerdown', (e) => show(nearest(e.clientX)));
		plot.addEventListener('pointerleave', (e) => {
			if (e.pointerType === 'mouse' && document.activeElement !== plot) hide();
		});
		plot.addEventListener('focus', () => show(active < 0 ? marks.length - 1 : active));
		plot.addEventListener('blur', hide);
		plot.addEventListener('keydown', (e) => {
			const last = marks.length - 1;
			const next = { ArrowLeft: active - 1, ArrowRight: active + 1, Home: 0, End: last }[e.key];
			if (e.key === 'Escape') { hide(); return; }
			if (next === undefined) return;
			e.preventDefault();
			show(Math.max(0, Math.min(last, next)));
		});
	}
})();
