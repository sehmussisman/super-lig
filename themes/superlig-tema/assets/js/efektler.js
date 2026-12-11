/**
 * Sayfa genel efektleri:
 * - Kaydırınca beliren bölümler (.belir)
 * - Sayılar ilk görünüşte sayarak artar ([data-sayac])
 * - Sayfa geçişlerinde kulüp rozetinin "uçması" (View Transitions)
 * prefers-reduced-motion açıksa hepsi anında, animasyonsuz.
 */
(() => {
	'use strict';

	const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

	/* Beliren bölümler */
	const items = document.querySelectorAll('.belir');
	if (reduce || !('IntersectionObserver' in window)) {
		items.forEach((n) => n.classList.add('is-gorunur'));
	} else {
		const io = new IntersectionObserver(
			(entries) => {
				entries.forEach((e) => {
					if (e.isIntersecting) {
						e.target.classList.add('is-gorunur');
						io.unobserve(e.target);
					}
				});
			},
			{ rootMargin: '0px 0px -8% 0px' }
		);
		items.forEach((n) => io.observe(n));
	}

	/*
	 * Sayaçlar — yedek yol. hareket.js (GSAP) yüklendiyse sayaçlar ona devredilir.
	 * Ertelenmiş (defer) betiklerin hepsi DOMContentLoaded'dan önce çalışır; bu yüzden karar o anda verilir.
	 */
	const startCounters = () => {
		if (window.SuperligHareket) return;
		const nf = new Intl.NumberFormat('tr-TR');
		const counters = document.querySelectorAll('[data-sayac]');
		const run = (node) => {
			const target = parseInt(node.dataset.sayac, 10);
			if (!Number.isFinite(target)) return;
			if (reduce) {
				node.textContent = nf.format(target);
				return;
			}
			const start = performance.now();
			const dur = 1200;
			const tick = (now) => {
				const t = Math.min(1, (now - start) / dur);
				const eased = 1 - Math.pow(1 - t, 3);
				node.textContent = nf.format(Math.round(target * eased));
				if (t < 1) requestAnimationFrame(tick);
			};
			requestAnimationFrame(tick);
		};
		if ('IntersectionObserver' in window) {
			const io2 = new IntersectionObserver((entries) => {
				entries.forEach((e) => {
					if (e.isIntersecting) {
						run(e.target);
						io2.unobserve(e.target);
					}
				});
			});
			counters.forEach((n) => io2.observe(n));
		} else {
			counters.forEach(run);
		}
	};
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', startCounters, { once: true });
	} else {
		startCounters();
	}

	/* Kulüp kartına tıklanınca, rozeti sonraki sayfadaki büyük rozete dönüşecek şekilde işaretle. */
	document.addEventListener('click', (e) => {
		const link = e.target.closest('a[data-vt-rozet]');
		if (!link) return;
		document.querySelectorAll('[style*="view-transition-name"]').forEach((n) => {
			if (n.dataset.vtSabit === undefined) n.style.viewTransitionName = '';
		});
		const badge = link.querySelector('.rozet');
		if (badge) badge.style.viewTransitionName = 'kulup-rozet';
	});
})();
