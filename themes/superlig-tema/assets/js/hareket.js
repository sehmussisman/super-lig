/**
 * Hareket çekirdeği (GSAP + ScrollTrigger + CustomEase, yerel kopya).
 *
 * - Süre ve easing tokens.css'ten okunur; JS'e süre/easing yazılmaz.
 * - gsap.matchMedia() üç durumu ayırır: masaüstü, mobil (<768 px) ve azaltılmış hareket.
 * - Sahne dosyaları (sergi.js vb.) window.SuperligHareket.add() ile kaydolur.
 * - Sayaçlar: görünür olunca 0'dan son değere sayar; ilk ekranda görünenler saymaz (titreme olmasın).
 *
 * HARİTA ÖNCELİKLİDİR: .sahne ve içi, [data-harita], [data-stadyum-3d] ve bunların ebeveynleri
 * hiçbir zaman hedeflenmez (bkz. isSafe). pin, normalizeScroll ve map.resize() kullanılmaz.
 *
 * GSAP yüklenemezse bu dosya hiçbir şey yapmaz; efektler.js sayaçları eski yoldan çalıştırır.
 */
(() => {
	'use strict';

	const { gsap, ScrollTrigger, CustomEase } = window;
	if (!gsap || !ScrollTrigger || !CustomEase) return;

	gsap.registerPlugin(ScrollTrigger, CustomEase);
	// Mobilde adres çubuğu açılıp kapanınca yeniden ölçüm yapılmasın (sayfa zıplamasın).
	ScrollTrigger.config({ ignoreMobileResize: true });

	/* ---------- Token okuma ---------- */

	const readVar = (name) => getComputedStyle(document.documentElement).getPropertyValue(name).trim();

	/** "600ms" → 0.6, "0.6s" → 0.6, "0.6" (birimsiz) → 0.6 saniye. */
	const seconds = (name) => {
		const raw = readVar(name);
		const n = parseFloat(raw);
		if (!Number.isFinite(n)) return 0;
		return raw.endsWith('ms') ? n / 1000 : n;
	};

	/** tokens.css'teki cubic-bezier'den aynı eğriyi CustomEase ile üretir; adı döndürür. */
	const easeFromToken = (name, fallback) => {
		const m = readVar(name).match(/cubic-bezier\(([^)]+)\)/);
		if (!m) return fallback;
		const id = 'sl' + name.replace(/[^a-z0-9]/gi, '');
		if (!CustomEase.get(id)) CustomEase.create(id, m[1].replace(/\s+/g, ''));
		return id;
	};

	const EASE = Object.freeze({
		out: easeFromToken('--ease-out', 'power2.out'),
		cine: easeFromToken('--ease-cine', 'expo.out'),
	});

	/** Süreler her matchMedia çalışmasında yeniden okunur (azaltılmış harekette token'lar 0'a iner). */
	const tokens = () => ({
		dur1: seconds('--dur-1'),
		dur2: seconds('--dur-2'),
		dur3: seconds('--dur-3'),
		stagger: seconds('--stagger'),
		count: seconds('--dur-count'),
		chainMax: seconds('--dur-chain-max'),
		scrub: seconds('--scrub-smooth'),
		ease: EASE,
	});

	/* ---------- Senaryolar ---------- */

	const MQ = Object.freeze({
		masaustu: '(min-width: 768px) and (prefers-reduced-motion: no-preference)',
		mobil: '(max-width: 767.98px) and (prefers-reduced-motion: no-preference)',
		azalt: '(prefers-reduced-motion: reduce)',
	});

	/* ---------- Harita koruması ---------- */

	const FORBIDDEN = '.sahne, [data-harita], [data-stadyum-3d]';

	/** Öğe haritanın içinde değilse ve haritayı içermiyorsa animasyona uygundur. */
	const isSafe = (el) => !!el && !el.closest(FORBIDDEN) && !el.querySelector(FORBIDDEN);

	/** Seçiciye uyan ve harita kuralına uyan öğeler. */
	const select = (selector, root = document) => gsap.utils.toArray(selector, root).filter(isSafe);

	/* ---------- Kayıt ---------- */

	const mm = gsap.matchMedia();

	/**
	 * Bir sahneyi kaydeder. fn(durum, t, ctx) her senaryo değişiminde yeniden çalışır;
	 * oluşturduğu tween ve ScrollTrigger'lar senaryo değişince otomatik geri alınır.
	 * fn bir temizlik fonksiyonu döndürebilir (gözlemciler, dinleyiciler için).
	 */
	const add = (fn) => mm.add(MQ, (ctx) => fn(ctx.conditions, tokens(), ctx));

	/* ---------- Yaşam döngüsü ---------- */

	// Fontlar gelince ölçüler değişir: bir kez yeniden hesapla. (Harita boyutu değişmez; map.resize() gerekmez.)
	if (document.fonts && document.fonts.ready) document.fonts.ready.then(() => ScrollTrigger.refresh());
	// Geri tuşuyla önbellekten (bfcache) dönülünce konumları tazele.
	window.addEventListener('pageshow', (e) => {
		if (e.persisted) ScrollTrigger.refresh();
	});

	/* ---------- Sayaçlar ---------- */

	const nf = new Intl.NumberFormat('tr-TR');

	add((durum, t) => {
		if (durum.azalt) return undefined; // Sunucudan gelen son değer olduğu gibi kalır.

		const nodes = select('[data-sayac]');
		if (!nodes.length) return undefined;

		// Önce hepsini oku, sonra yaz (düzen bir kez hesaplanır).
		const vh = window.innerHeight;
		const items = nodes
			.map((el) => {
				const r = el.getBoundingClientRect();
				return {
					el,
					target: parseInt(el.dataset.sayac, 10),
					final: el.textContent,
					onScreen: r.width > 0 && r.bottom > 0 && r.top < vh,
				};
			})
			.filter((it) => Number.isFinite(it.target) && it.target > 0 && !it.onScreen);

		items.forEach((it) => {
			// Son değerin genişliği baştan ayrılır: sayarken yanındakiler kaymaz (CLS 0).
			it.el.style.minInlineSize = `${it.final.length}ch`;
			it.el.textContent = '0';
		});

		const tweens = [];
		const run = (it) => {
			const obj = { v: 0 };
			tweens.push(gsap.to(obj, {
				v: it.target,
				duration: t.count,
				ease: t.ease.cine,
				onUpdate: () => {
					it.el.textContent = nf.format(Math.round(obj.v));
				},
				onComplete: () => {
					it.el.textContent = it.final;
				},
			}));
		};

		// Gizli sekmedeki sayaçlar da sekme açılıp görünür olunca sayar.
		const io = new IntersectionObserver((entries) => {
			entries.forEach((e) => {
				if (!e.isIntersecting) return;
				io.unobserve(e.target);
				const it = items.find((x) => x.el === e.target);
				if (it) run(it);
			});
		});
		items.forEach((it) => io.observe(it.el));

		// Senaryo değişince (ör. hareket azaltıldı): gözlemciyi kapat, son değeri geri yaz.
		return () => {
			io.disconnect();
			tweens.forEach((tw) => tw.kill());
			items.forEach((it) => {
				it.el.textContent = it.final;
				it.el.style.minInlineSize = '';
			});
		};
	});

	window.SuperligHareket = Object.freeze({ gsap, ScrollTrigger, MQ, EASE, tokens, isSafe, select, add });
})();
