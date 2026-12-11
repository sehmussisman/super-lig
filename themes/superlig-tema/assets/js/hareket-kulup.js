/**
 * Kulüp sayfası hareketleri (hareket.js çekirdeğini kullanır).
 *
 * 1) Yapışkan kimlik: hero'daki arma sekme çubuğunun altına girince, sekme çubuğundaki AYRI kopya
 *    (arma + kısa ad) belirir. Masaüstünde kopya, hero armasının son konumundan kendi yerine uçar.
 *    Hero'daki asıl armanın YALNIZCA konumu okunur; .kulup-hero ve içine hiçbir stil, class veya transform yazılmaz.
 *    Kimlik dekoratiftir (aria-hidden, pointer-events: none): 3D stadyumun etkileşimini engellemez.
 * 2) Tarihçe: sekme ilk açıldığında şampiyonluk yılları sırayla belirir (sabitleme yok).
 *
 * Hareket azaltılmışsa: uçuş ve giriş yok; kimlik anında görünür / gizlenir.
 */
(() => {
	'use strict';

	const H = window.SuperligHareket;
	if (!H) return;
	const { gsap, ScrollTrigger } = H;

	// Sayfa tamamen yüklenene kadar (ilk ölçümler, #hash ile açılış) kimlik uçmadan, doğrudan gösterilir.
	let ready = false;
	const markReady = () => requestAnimationFrame(() => {
		ready = true;
	});
	if (document.readyState === 'complete') markReady();
	else window.addEventListener('load', markReady, { once: true });

	/* ---------- 1) Yapışkan kimlik ---------- */

	const slot = document.querySelector('[data-sekme-kimlik]');
	const bar = slot && slot.closest('.sekme-cubugu');
	// Hero'daki asıl arma: yalnızca konumu okunur.
	const heroBadge = document.querySelector('.kulup-hero [data-vt-sabit] > .rozet');

	if (slot && bar && heroBadge && H.isSafe(slot)) {
		const mark = slot.querySelector('.rozet');
		const name = slot.querySelector('.sekme-kimlik__ad');
		const parts = [mark, name].filter(Boolean);
		const PROPS = 'transform,opacity,visibility'; // Rozetin satır içi kulüp renkleri korunur.
		slot.hidden = false; // Alan artık ayrılı; içerik görünmez başlar.

		H.add((durum, t) => {
			gsap.set(parts, { autoAlpha: 0 });

			const show = (fly) => {
				gsap.killTweensOf(parts);
				gsap.set(parts, { clearProps: 'transform' });
				if (durum.azalt) {
					gsap.set(parts, { autoAlpha: 1 });
					return;
				}
				if (fly && ready && durum.masaustu && mark) {
					// Kopya, hero armasının ekrandaki son konumuna ve boyutuna oturtulur, sonra yerine uçar.
					// Hero arması yalnızca getBoundingClientRect ile okunur (Flip.fit ona satır içi stil yazıyordu).
					const a = heroBadge.getBoundingClientRect();
					const b = mark.getBoundingClientRect();
					const from = {
						x: a.left + a.width / 2 - (b.left + b.width / 2),
						y: a.top + a.height / 2 - (b.top + b.height / 2),
						scaleX: b.width ? a.width / b.width : 1,
						scaleY: b.height ? a.height / b.height : 1,
					};
					gsap.fromTo(
						mark,
						{ ...from, autoAlpha: 1 },
						{ x: 0, y: 0, scaleX: 1, scaleY: 1, rotation: 0, duration: t.dur3, ease: t.ease.cine, clearProps: 'transform' }
					);
					if (name) {
						gsap.fromTo(
							name,
							{ autoAlpha: 0, x: -t.space3 },
							{ autoAlpha: 1, x: 0, duration: t.dur3, delay: t.dur1, ease: t.ease.cine, clearProps: 'transform' }
						);
					}
					return;
				}
				gsap.to(parts, { autoAlpha: 1, duration: t.dur2, ease: t.ease.out });
			};

			const hide = () => {
				gsap.killTweensOf(parts);
				if (durum.azalt) {
					gsap.set(parts, { autoAlpha: 0, clearProps: 'transform' });
					return;
				}
				gsap.to(parts, {
					autoAlpha: 0,
					duration: t.dur2,
					ease: t.ease.out,
					onComplete: () => gsap.set(parts, { clearProps: 'transform' }),
				});
			};

			// Hero arması sekme çubuğunun alt kenarının altına girince kimlik belirir.
			const st = ScrollTrigger.create({
				trigger: heroBadge,
				start: () => `bottom top+=${t.headerH + bar.offsetHeight}`,
				end: 'max',
				onEnter: () => show(true),
				onLeaveBack: hide,
			});
			if (st.isActive) show(false);

			return () => {
				gsap.killTweensOf(parts);
				gsap.set(parts, { clearProps: PROPS });
			};
		});
	}

	/* ---------- 2) Tarihçe: şampiyonluk yılları ---------- */

	const panel = document.getElementById('tarihce');
	const vitrin = panel && panel.querySelector('.vitrin');

	if (vitrin && H.isSafe(vitrin)) {
		let started = false;
		const start = () => {
			if (started || panel.hidden) return;
			started = true;
			H.add((durum, t) => {
				if (durum.azalt) return;
				const lists = gsap.utils.toArray('.kupa__yillar', vitrin);
				if (!lists.length) return;
				// Her kupanın yılları kendi içinde sırayla; zincir --dur-chain-max'ı geçmez.
				const spread = Math.max(0, t.chainMax - t.dur3);
				const tl = gsap.timeline({ scrollTrigger: { trigger: vitrin, start: 'top 85%', once: true } });
				lists.forEach((list) => {
					tl.from(
						list.children,
						{ opacity: 0, y: t.space3, duration: t.dur3, ease: t.ease.cine, stagger: { amount: spread }, clearProps: 'opacity,transform' },
						0
					);
				});
			});
		};
		document.addEventListener('superlig:sekme', (e) => {
			if (e.detail && e.detail.id === 'tarihce') start();
		});
		start(); // Sayfa #tarihce ile açıldıysa veya sekmeler JS'i yoksa panel zaten görünür.
	}
})();
