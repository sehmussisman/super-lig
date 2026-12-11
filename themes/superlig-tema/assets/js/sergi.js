/**
 * Kulüp sergisi: kaydırmaya bağlı sahne (ScrollTrigger ile).
 *
 * Sabitleme CSS'te (position: sticky); ScrollTrigger pin KULLANILMAZ. Bölümün yüksekliği CSS'teki gibi kalır.
 * Kaydırma ilerlemesi (0…n-1) her karta --d (uzaklık) ve --ad (mutlak uzaklık) olarak yazılır; dönüşler CSS'te.
 * Aktif kulüp değişince zemin o kulübün DÜZ rengine geçer (CSS geçişi) ve dev kulüp adı harf harf yükselir.
 *
 * Yakalama (snap) yalnızca sergi sabitken ve ilk/son kulübün dışında çalışır: sayfayı haritaya ya da
 * lig merkezine doğru asla çekmez. Rahatsız ederse aşağıdaki SNAP satırını false yapın.
 *
 * Hareket azaltılmışsa, JS yoksa veya GSAP yüklenemezse yatay kaydırılan düz liste kalır.
 */
(() => {
	'use strict';

	/** Kulüpler arasında yakalama. Kapatmak için false yapın. */
	const SNAP = true;

	const root = document.querySelector('[data-sergi]');
	const H = window.SuperligHareket;
	if (!root || !H || !H.isSafe(root)) return;

	const { gsap, ScrollTrigger } = H;
	const SplitText = window.SplitText;
	if (SplitText) gsap.registerPlugin(SplitText);

	const stage = root.querySelector('[data-sergi-sahne]');
	const cards = [...root.querySelectorAll('[data-sergi-kart]')];
	const counter = root.querySelector('[data-sergi-sayac]');
	const bar = root.querySelector('[data-sergi-cubuk]');
	const n = cards.length;
	if (n < 2) return;

	const pad = (x) => String(x).padStart(2, '0');
	const CLUB_VARS = ['--club-1', '--club-2', '--club-text', '--club-accent'];
	const FAR = 3; // Bu uzaklıktan ötedeki kartlar zaten görünmez: her karede yazılmaz.

	H.add((durum, t) => {
		if (durum.azalt) return undefined; // Statik liste.

		root.classList.add('sergi--canli');

		let active = -1;
		const far = new Array(n).fill(false);
		const splits = new Map();
		let letters = null;

		/** Aktif kulübün dev adı harf harf maskenin altından yükselir (yalnızca masaüstü). */
		const revealName = (card) => {
			if (letters) letters.progress(1);
			if (!durum.masaustu || !SplitText) return;
			const dev = card.querySelector('.sergi__dev');
			if (!dev) return;
			let split = splits.get(dev);
			if (!split) {
				split = new SplitText(dev, { type: 'chars', mask: 'chars', aria: 'none' });
				splits.set(dev, split);
			}
			letters = gsap.from(split.chars, {
				yPercent: 100,
				duration: t.dur3,
				ease: t.ease.cine,
				stagger: { amount: Math.max(0, Math.min(t.stagger * split.chars.length, t.chainMax - t.dur3)) },
			});
		};

		const setActive = (i) => {
			if (i === active) return;
			if (active >= 0) cards[active].removeAttribute('data-aktif');
			active = i;
			const card = cards[active];
			card.setAttribute('data-aktif', '');
			// Zemin aktif kulübün düz rengine geçer (gradyan yok).
			CLUB_VARS.forEach((v) => {
				const val = card.style.getPropertyValue(v);
				if (val) stage.style.setProperty(v, val);
			});
			if (counter) counter.textContent = `${pad(active + 1)} / ${pad(n)}`;
			revealName(card);
		};

		/** p: 0 (ilk kulüp) … n-1 (son kulüp). */
		const render = (p) => {
			for (let i = 0; i < n; i++) {
				const d = i - p;
				const isFar = Math.abs(d) > FAR;
				if (isFar && far[i]) continue;
				far[i] = isFar;
				cards[i].style.setProperty('--d', d.toFixed(4));
				cards[i].style.setProperty('--ad', Math.abs(d).toFixed(4));
			}
			if (bar) bar.style.transform = `scaleX(${(p / (n - 1)).toFixed(4)})`;
			setActive(Math.round(p));
		};

		const state = { p: 0 };
		const step = 1 / (n - 1);

		const tween = gsap.to(state, {
			p: n - 1,
			ease: 'none',
			onUpdate: () => render(state.p),
			scrollTrigger: {
				trigger: root,
				// Sticky sahnenin ekrana yapışık olduğu aralık: bölümün üstü ekranın üstüne değdiğinden
				// altı ekranın altına değene kadar.
				start: 'top top',
				end: 'bottom bottom',
				scrub: t.scrub || true,
				snap: SNAP
					? {
						snapTo: (value) => {
							// Sergi dışında, ilk kulübün ilk yarısında ve son kulübün son yarısında yakalama yok:
							// giriş ve çıkışta sayfa haritaya ya da lig merkezine doğru çekilmez.
							const st = tween.scrollTrigger;
							if (!st || !st.isActive) return value;
							const p = value / step;
							if (p < 0.5 || p > n - 1.5) return value;
							return Math.round(p) * step;
						},
						directional: false,
						delay: t.dur1,
						duration: { min: t.dur2, max: t.dur3 },
						ease: t.ease.cine,
						inertia: false,
					}
					: false,
			},
		});

		render(0);

		/** i. kulübün tam ortalandığı kaydırma konumu. */
		const targetFor = (i) => {
			const st = tween.scrollTrigger;
			return st.start + ((st.end - st.start) * i) / (n - 1);
		};

		// Klavye: bir kulübün bağlantısına odaklanınca o kulübe git ve yumuşatmayı beklemeden göster
		// (odaklanan bağlantı hemen görünür olsun).
		const onFocus = (e) => {
			const card = e.target.closest('[data-sergi-kart]');
			if (!card) return;
			const i = cards.indexOf(card);
			window.scrollTo({ top: targetFor(i), behavior: 'instant' });
			ScrollTrigger.update();
			const scrubTween = tween.scrollTrigger && tween.scrollTrigger.getTween();
			if (scrubTween) scrubTween.progress(1);
			tween.progress(i / (n - 1));
		};
		root.addEventListener('focusin', onFocus);

		// Senaryo değişince (ör. hareket azaltıldı): her şeyi bugünkü statik hale döndür.
		return () => {
			root.removeEventListener('focusin', onFocus);
			if (letters) letters.progress(1);
			splits.forEach((s) => s.revert());
			root.classList.remove('sergi--canli');
			cards.forEach((c) => {
				c.removeAttribute('data-aktif');
				c.style.removeProperty('--d');
				c.style.removeProperty('--ad');
			});
			CLUB_VARS.forEach((v) => stage.style.removeProperty(v));
			if (bar) bar.style.transform = '';
		};
	});
})();
