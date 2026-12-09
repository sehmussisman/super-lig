/**
 * Kulüp sergisi: kaydırmaya bağlı sahne.
 * Bölüm ekrana sabitlenir; kaydırma ilerlemesi (0…n-1) her karta --d (uzaklık) ve --ad (mutlak uzaklık) olarak yazılır.
 * Dönüşler CSS'te. Hareket azaltılmışsa veya JS yoksa yatay kaydırılan düz liste kalır.
 */
(() => {
	'use strict';

	const root = document.querySelector('[data-sergi]');
	if (!root || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

	const stage = root.querySelector('[data-sergi-sahne]');
	const cards = [...root.querySelectorAll('[data-sergi-kart]')];
	const counter = root.querySelector('[data-sergi-sayac]');
	const bar = root.querySelector('[data-sergi-cubuk]');
	const n = cards.length;
	if (n < 2) return;

	root.classList.add('sergi--canli');
	const pad = (x) => String(x).padStart(2, '0');

	let active = -1;
	let ticking = false;

	/** Bölümdeki kaydırma ilerlemesi: 0 (ilk kulüp) … 1 (son kulüp). */
	function progress() {
		const r = root.getBoundingClientRect();
		const total = root.offsetHeight - window.innerHeight;
		return total > 0 ? Math.min(1, Math.max(0, -r.top / total)) : 0;
	}

	function render() {
		ticking = false;
		const prog = progress();
		const p = prog * (n - 1);
		cards.forEach((card, i) => {
			const d = i - p;
			card.style.setProperty('--d', d.toFixed(4));
			card.style.setProperty('--ad', Math.abs(d).toFixed(4));
		});
		const now = Math.round(p);
		if (now !== active) {
			if (active >= 0) cards[active].removeAttribute('data-aktif');
			active = now;
			const card = cards[active];
			card.setAttribute('data-aktif', '');
			// Zemin aktif kulübün düz rengine geçer.
			['--club-1', '--club-2', '--club-text', '--club-accent'].forEach((v) => {
				const val = card.style.getPropertyValue(v);
				if (val) stage.style.setProperty(v, val);
			});
			if (counter) counter.textContent = `${pad(active + 1)} / ${pad(n)}`;
		}
		if (bar) bar.style.transform = `scaleX(${prog})`;
	}

	const request = () => {
		if (!ticking) {
			ticking = true;
			requestAnimationFrame(render);
		}
	};
	window.addEventListener('scroll', request, { passive: true });
	window.addEventListener('resize', request);
	render();

	/** i. kulübün tam ortalandığı kaydırma konumu. */
	const targetFor = (i) => {
		const top = root.getBoundingClientRect().top + window.scrollY;
		return top + ((root.offsetHeight - window.innerHeight) * i) / (n - 1);
	};

	// Klavye: bir kulübün bağlantısına odaklanınca o kulübe kaydır.
	root.addEventListener('focusin', (e) => {
		const card = e.target.closest('[data-sergi-kart]');
		if (card) window.scrollTo({ top: targetFor(cards.indexOf(card)), behavior: 'instant' });
	});

	// Kaydırma bitince en yakın kulübe yumuşakça otur (yalnızca bölümün içindeyken).
	if ('onscrollend' in window) {
		window.addEventListener('scrollend', () => {
			const r = root.getBoundingClientRect();
			if (r.top > 0 || r.bottom < window.innerHeight) return;
			const p = progress() * (n - 1);
			const i = Math.round(p);
			if (Math.abs(p - i) > 0.02) window.scrollTo({ top: targetFor(i), behavior: 'smooth' });
		});
	}
})();
