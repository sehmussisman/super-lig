/**
 * Süper Lig Atlası — 3D sahne (MapLibre GL).
 *
 * - Altlık: OpenFreeMap vektör karoları (OSM). Binalar ve tribünler gerçek yüksekliklerinde 3D.
 * - Veri: SADECE kendi REST ucumuz (/wp-json/superlig/v1/harita).
 * - Güvenlik: dış veri hiçbir zaman innerHTML ile basılmaz (textContent).
 * - Hareket: prefers-reduced-motion açıksa uçuş/dönme yok, anında geçiş.
 */
(() => {
	'use strict';

	const cfg = window.SUPERLIG_MAP;
	const stage = document.querySelector('[data-sahne]');
	if (!stage || !cfg || typeof window.maplibregl === 'undefined') {
		return;
	}
	const ml = window.maplibregl;

	const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
	const coarse = window.matchMedia('(pointer: coarse)').matches;
	const css = getComputedStyle(document.documentElement);
	const tok = (name) => css.getPropertyValue(name).trim();

	const HEX = /^#[0-9a-f]{6}$/i;
	const TURKEY = [
		[25.6, 35.8],
		[44.9, 42.2],
	];
	const GROUP_BELOW = 7.2; // Bu yakınlığın altında çok kulüplü il tek rozet.
	const LABEL_FROM = 8.5; // Bu yakınlıktan sonra kulüp adı etiketi görünür.
	const COLLIDE = 46; // px — çakışma eşiği.
	const nf = new Intl.NumberFormat('tr-TR');
	const collator = new Intl.Collator('tr');

	const el = (tag, cls, text) => {
		const n = document.createElement(tag);
		if (cls) n.className = cls;
		if (text !== undefined && text !== null) n.textContent = String(text);
		return n;
	};
	/** Arma: yalnızca kendi sitemizdeki yerel dosya (dış adres kabul edilmez). */
	const badge = (c, cls) => {
		const b = el('span', `rozet ${cls}`);
		paint(b, c);
		let ok = false;
		try {
			ok = !!c.logo && new URL(c.logo, location.href).origin === location.origin;
		} catch (e) {
			ok = false;
		}
		if (ok) {
			b.classList.add('rozet--logo');
			const img = el('img');
			img.src = c.logo;
			img.alt = '';
			img.decoding = 'async';
			b.append(img);
		} else {
			b.textContent = c.kisa_ad || '';
		}
		b.setAttribute('aria-hidden', 'true');
		return b;
	};
	const paint = (node, c) => {
		if (HEX.test(c.renk_1)) node.style.setProperty('--c1', c.renk_1);
		if (HEX.test(c.renk_2)) node.style.setProperty('--c2', c.renk_2);
		if (HEX.test(c.metin_1)) node.style.setProperty('--ct', c.metin_1);
		if (HEX.test(c.vurgu)) node.style.setProperty('--ca', c.vurgu);
	};

	const drawer = stage.querySelector('[data-cekmece]');
	const band = stage.querySelector('[data-puan-bandi]');
	const ticker = stage.querySelector('[data-kayan]');

	let map;
	let clubs = [];
	let league = {};
	const markers = new Map(); // club.id → {marker, el, club}
	const groups = new Map(); // plaka → {marker, list}
	let selected = null;
	let orbiting = false;
	let hoverPlaka = null;

	/* ================= Harita stili (tokens.css renkleriyle) ================= */

	function style() {
		const c = {
			land: tok('--map-land') || '#0B1220',
			building: tok('--map-building') || '#1A2A4C',
			buildingTop: tok('--map-building-top') || '#30467A',
			label: tok('--color-text') || '#E2E8F0',
			halo: tok('--color-bg') || '#0B1220',
			sky: tok('--map-sky') || '#0B1A33',
			horizon: tok('--map-horizon') || '#3A5A8C',
		};
		return {
			version: 8,
			glyphs: cfg.glyphs,
			sources: {
				// Gerçek uydu görüntüsü (Esri World Imagery).
				uydu: {
					type: 'raster',
					tiles: [cfg.imagery],
					tileSize: 256,
					maxzoom: 19,
					attribution: cfg.imageryAttribution,
				},
				// Gerçek arazi yüksekliği (AWS Open Data, Terrarium).
				dem: {
					type: 'raster-dem',
					tiles: [cfg.dem],
					tileSize: 256,
					maxzoom: 14,
					encoding: 'terrarium',
					attribution: cfg.demAttribution,
				},
				omt: { type: 'vector', url: cfg.tiles, attribution: cfg.attribution },
			},
			sky: {
				'sky-color': c.sky,
				'horizon-color': c.horizon,
				'fog-color': c.land,
				'sky-horizon-blend': 0.6,
				'horizon-fog-blend': 0.7,
				'fog-ground-blend': 0.85,
				'atmosphere-blend': ['interpolate', ['linear'], ['zoom'], 4, 0.9, 12, 0.3],
			},
			layers: [
				{ id: 'zemin', type: 'background', paint: { 'background-color': c.land } },
				{
					id: 'uydu',
					type: 'raster',
					source: 'uydu',
					paint: {
						// Ülke görünümünde "gece" tonu, stadyuma yaklaştıkça gerçek renkler.
						'raster-brightness-max': ['interpolate', ['linear'], ['zoom'], 5, 0.42, 10, 0.7, 14, 0.95],
						'raster-saturation': ['interpolate', ['linear'], ['zoom'], 5, -0.45, 12, -0.05],
						'raster-contrast': 0.08,
						'raster-fade-duration': reduce ? 0 : 300,
					},
				},
				{
					id: 'rolyef',
					type: 'hillshade',
					source: 'dem',
					maxzoom: 13,
					paint: {
						'hillshade-exaggeration': ['interpolate', ['linear'], ['zoom'], 5, 0.55, 12, 0.15],
						'hillshade-shadow-color': '#02060D',
						'hillshade-highlight-color': '#7C93BD',
						'hillshade-accent-color': '#0B1220',
					},
				},
				{
					id: 'bina-3d',
					type: 'fill-extrusion',
					source: 'omt',
					'source-layer': 'building',
					minzoom: 13,
					maxzoom: 15.6,
					filter: ['!', ['has', 'hide_3d']],
					paint: {
						'fill-extrusion-color': ['interpolate', ['linear'], ['coalesce', ['get', 'render_height'], 0], 0, c.building, 40, c.buildingTop],
						'fill-extrusion-height': ['coalesce', ['get', 'render_height'], 6],
						'fill-extrusion-base': ['coalesce', ['get', 'render_min_height'], 0],
						// Yakında gerçek fotoğraf öne çıksın diye kaybolur.
						'fill-extrusion-opacity': ['interpolate', ['linear'], ['zoom'], 13, 0.75, 15.5, 0],
					},
				},
				{
					id: 'sehir-adi',
					type: 'symbol',
					source: 'omt',
					'source-layer': 'place',
					minzoom: 5.5,
					maxzoom: 11,
					filter: ['in', ['get', 'class'], ['literal', ['city']]],
					layout: {
						'text-field': ['coalesce', ['get', 'name:tr'], ['get', 'name']],
						'text-font': ['Noto Sans Regular'],
						'text-size': ['interpolate', ['linear'], ['zoom'], 5, 10, 10, 13],
						'text-letter-spacing': 0.1,
						'text-transform': 'uppercase',
					},
					paint: { 'text-color': c.label, 'text-halo-color': c.halo, 'text-halo-width': 1.6, 'text-opacity': 0.8 },
				},
			],
		};
	}

	/* ================= İşaretler ================= */

	function makeMarker(club) {
		const btn = el('button', 'pin');
		btn.type = 'button';
		paint(btn, club);
		if (club.sira === 1) btn.classList.add('pin--lider');
		btn.setAttribute(
			'aria-label',
			`${club.ad}, ${club.stadyum.ad}, ${club.stadyum.il}` + (club.sira ? `, ligde ${club.sira}.` : '') + '. Stadyuma uç.'
		);
		const tail = el('span', 'pin__kuyruk');
		const dot = badge(club, 'pin__nokta');
		const tag = el('span', 'pin__etiket');
		tag.append(el('strong', null, club.ad));
		if (club.sira) tag.append(el('span', 'pin__sira', `${club.sira}.`));
		btn.append(tail, dot, tag);

		btn.addEventListener('click', (e) => {
			e.stopPropagation();
			selectClub(club, true);
		});
		btn.addEventListener('mouseenter', () => btn.classList.add('is-hover'));
		btn.addEventListener('mouseleave', () => btn.classList.remove('is-hover'));

		const marker = new ml.Marker({ element: btn, anchor: 'center', opacity: '1', opacityWhenCovered: '1' })
			.setLngLat([club.stadyum.lng, club.stadyum.lat])
			.addTo(map);
		markers.set(club.id, { marker, el: btn, club });
	}

	function makeGroup(plaka, list) {
		const btn = el('button', 'grup');
		btn.type = 'button';
		const name = list[0].stadyum.il;
		btn.append(el('span', 'grup__ad', name), el('span', 'grup__sayi', list.length));
		const chips = el('span', 'grup__renkler');
		list.forEach((c) => {
			const s = el('span', 'grup__renk');
			paint(s, c);
			chips.append(s);
		});
		btn.append(chips);
		btn.setAttribute('aria-label', `${name}: ${list.length} kulüp. Yakınlaştır.`);
		btn.addEventListener('click', (e) => {
			e.stopPropagation();
			flyToProvince(plaka);
		});
		const lng = list.reduce((s, c) => s + c.stadyum.lng, 0) / list.length;
		const lat = list.reduce((s, c) => s + c.stadyum.lat, 0) / list.length;
		const marker = new ml.Marker({ element: btn, anchor: 'center', opacity: '1', opacityWhenCovered: '1' }).setLngLat([lng, lat]).addTo(map);
		groups.set(plaka, { marker, el: btn, list });
	}

	/** Yakınlığa göre: grup rozeti / tekil işaret, çakışma ayrıştırma ve etiketler. */
	function layout() {
		const z = map.getZoom();
		stage.classList.toggle('sahne--etiketli', z >= LABEL_FROM);
		stage.classList.toggle('sahne--yakin', z >= 14.5);
		const grouped = new Set();
		groups.forEach((g) => {
			const on = z < GROUP_BELOW;
			g.el.hidden = !on;
			if (on) g.list.forEach((c) => grouped.add(c.id));
		});

		// Görünen tekil işaretler için deterministik ayrıştırma (ada göre sıralı).
		const visible = [];
		markers.forEach((m) => {
			const hide = grouped.has(m.club.id);
			m.el.hidden = hide;
			if (!hide) visible.push(m);
		});
		visible.sort((a, b) => collator.compare(a.club.ad, b.club.ad));
		const pts = visible.map((m) => ({ m, p: map.project([m.club.stadyum.lng, m.club.stadyum.lat]) }));
		const clusters = [];
		pts.forEach((pt) => {
			const c = clusters.find((cl) => cl.some((o) => Math.hypot(o.p.x - pt.p.x, o.p.y - pt.p.y) < COLLIDE));
			c ? c.push(pt) : clusters.push([pt]);
		});
		clusters.forEach((cl) => {
			if (cl.length === 1) {
				setOffset(cl[0].m, 0, 0);
				return;
			}
			const r = COLLIDE * 0.75 * Math.max(1, cl.length / 3);
			cl.forEach((o, i) => {
				const a = -Math.PI / 2 + (2 * Math.PI * i) / cl.length;
				setOffset(o.m, r * Math.cos(a), r * Math.sin(a));
			});
		});
	}

	function setOffset(m, dx, dy) {
		m.marker.setOffset([dx, dy]);
		// Kuyruk: kaydırılmış işareti gerçek noktaya bağlayan ince çizgi.
		const len = Math.hypot(dx, dy);
		m.el.style.setProperty('--kuyruk', `${len}px`);
		m.el.style.setProperty('--aci', `${Math.atan2(-dy, -dx)}rad`);
		m.el.classList.toggle('pin--kaymis', len > 0);
	}

	/* ================= Kamera ================= */

	const fly = (opts) => (reduce ? map.jumpTo(opts) : map.flyTo({ ...opts, essential: true }));

	function stopOrbit() {
		orbiting = false;
	}

	function orbit() {
		if (reduce) return;
		orbiting = true;
		let last = performance.now();
		const step = (now) => {
			if (!orbiting) return;
			const dt = now - last;
			last = now;
			map.setBearing(map.getBearing() + dt * 0.006);
			requestAnimationFrame(step);
		};
		requestAnimationFrame(step);
	}

	function overview(animate = true) {
		stopOrbit();
		const cam = map.cameraForBounds(TURKEY, { padding: padding() });
		const opts = { ...cam, pitch: 32, bearing: -6, padding: 0 };
		if (!animate || reduce) map.jumpTo(opts);
		else map.flyTo({ ...opts, duration: 1800, essential: true });
	}

	function padding() {
		const w = window.innerWidth;
		const h = window.innerHeight;
		const v = Math.round(Math.min(120, h * 0.12));
		return w >= 1024 ? { top: v, bottom: v + 40, left: Math.round(Math.min(360, w * 0.26)), right: 40 } : { top: 40, bottom: 80, left: 16, right: 16 };
	}

	function flyToProvince(plaka) {
		stopOrbit();
		const list = clubs.filter((c) => c.stadyum.il_plaka === plaka);
		if (!list.length) return;
		const b = new ml.LngLatBounds();
		list.forEach((c) => b.extend([c.stadyum.lng, c.stadyum.lat]));
		const cam = map.cameraForBounds(b, { padding: padding(), maxZoom: 12.5 });
		stage.classList.add('sahne--secili');
		fly({ ...cam, pitch: 48, bearing: -12, padding: 0, duration: 2200, curve: 1.5 });
		openProvince(plaka, list);
	}

	/* ================= Seçim ve çekmece ================= */

	function selectClub(club, focusDrawer) {
		stopOrbit();
		if (selected) markers.get(selected.id)?.el.classList.remove('is-secili');
		selected = club;
		const m = markers.get(club.id);
		m?.el.classList.add('is-secili');
		// Her kulübe kendi açısı: deterministik "sinematik" giriş.
		const bearing = ((club.id * 47) % 120) - 60;
		stage.classList.add('sahne--secili');
		const side = window.innerWidth >= 768 ? { top: 0, bottom: 0, left: 0, right: 400 } : { top: 0, bottom: 260, left: 0, right: 0 };
		fly({ center: [club.stadyum.lng, club.stadyum.lat], zoom: 16.3, pitch: 64, bearing, padding: side, speed: 0.9, curve: 1.6 });
		map.once('moveend', () => {
			if (selected === club) orbit();
		});
		openClub(club, focusDrawer);
	}

	function clearSelection() {
		if (selected) markers.get(selected.id)?.el.classList.remove('is-secili');
		selected = null;
		stage.classList.remove('sahne--secili');
		closeDrawer();
		overview();
	}

	function openDrawer() {
		drawer.hidden = false;
		requestAnimationFrame(() => drawer.classList.add('is-acik'));
	}

	function closeDrawer() {
		drawer.classList.remove('is-acik');
		const done = () => {
			if (!drawer.classList.contains('is-acik')) drawer.hidden = true;
		};
		reduce ? done() : setTimeout(done, 300);
	}

	function formChips(form) {
		const wrap = el('span', 'form');
		const names = { G: 'Galibiyet', B: 'Beraberlik', M: 'Mağlubiyet' };
		form.split('').forEach((ch) => {
			const s = el('abbr', `form__mac form__mac--${ch.toLowerCase()}`, ch);
			s.title = names[ch] || ch;
			wrap.append(s);
		});
		return wrap;
	}

	function nextMatchFor(club) {
		const list = (league.siradaki || []).filter((f) => f.ev.id === club.id || f.dep.id === club.id);
		return list[0] || null;
	}

	function lastResultFor(club) {
		const list = (league.sonuclar || []).filter((f) => f.ev.id === club.id || f.dep.id === club.id);
		return list[0] || null;
	}

	function openClub(club, focusDrawer) {
		drawer.replaceChildren();
		paint(drawer, club);
		drawer.setAttribute('aria-label', `${club.ad} kartı`);

		const head = el('div', 'cekmece__bas');
		const crest = badge(club, 'rozet--cekmece');
		crest.style.viewTransitionName = 'kulup-rozet';
		const titles = el('div');
		titles.append(el('span', 'cekmece__ust', club.stadyum.il), el('h2', 'cekmece__ad', club.ad));
		const close = el('button', 'cekmece__kapat', '×');
		close.type = 'button';
		close.setAttribute('aria-label', 'Kartı kapat ve Türkiye görünümüne dön');
		close.addEventListener('click', clearSelection);
		head.append(crest, titles, close);

		const stats = el('dl', 'cekmece__istatistik');
		const stat = (label, value) => {
			const d = el('div');
			d.append(el('dt', null, label), el('dd', 'num', value));
			stats.append(d);
		};
		stat('Sıra', club.sira ? `${club.sira}.` : '—');
		stat('Puan', club.puan ?? '—');
		stat('Averaj', club.averaj === null || club.averaj === undefined ? '—' : (club.averaj > 0 ? '+' : '') + club.averaj);

		const body = el('div', 'cekmece__govde');
		if (club.bolge) body.append(el('p', 'cekmece__bolge', club.bolge));
		if (club.form) {
			const row = el('div', 'cekmece__satir');
			row.append(el('span', 'cekmece__etiket', 'Son 5 maç'), formChips(club.form));
			body.append(row);
		}
		const stad = el('div', 'cekmece__satir');
		stad.append(
			el('span', 'cekmece__etiket', 'Stadyum'),
			el('span', null, `${club.stadyum.ad}${club.stadyum.kapasite ? ' · ' + nf.format(club.stadyum.kapasite) + ' kişi' : ''}`)
		);
		body.append(stad);

		const next = nextMatchFor(club);
		if (next) {
			const box = el('div', 'cekmece__mac');
			box.append(el('span', 'cekmece__etiket', 'Sıradaki maç'));
			const line = el('div', 'mac-satir');
			const side = (t) => {
				const s = el('span', 'mac-satir__takim');
				const b = badge(t, 'rozet--mini');
				s.append(b, el('span', null, t.ad));
				return s;
			};
			line.append(side(next.ev), el('span', 'mac-satir__vs', 'VS'), side(next.dep));
			box.append(line, el('span', 'cekmece__not', next.tarih));
			body.append(box);
		}
		const last = lastResultFor(club);
		if (last) {
			const r = el('div', 'cekmece__satir');
			r.append(el('span', 'cekmece__etiket', 'Son maç'), el('span', 'num', `${last.ev.ad} ${last.ev_gol}–${last.dep_gol} ${last.dep.ad}`));
			body.append(r);
		}

		const actions = el('div', 'cekmece__eylem');
		const go = el('a', 'dugme dugme--kulup', 'Kulüp sayfası');
		go.href = club.url;
		go.append(el('span', 'dugme__ok', '→'));
		const back = el('button', 'dugme dugme--hayalet', 'Türkiye');
		back.type = 'button';
		back.addEventListener('click', clearSelection);
		actions.append(go, back);

		drawer.append(head, stats, body, actions);
		openDrawer();
		if (focusDrawer) go.focus({ preventScroll: true });
	}

	function openProvince(plaka, list) {
		if (selected) markers.get(selected.id)?.el.classList.remove('is-secili');
		selected = null;
		drawer.replaceChildren();
		drawer.style.removeProperty('--c1');
		const head = el('div', 'cekmece__bas cekmece__bas--il');
		const titles = el('div');
		titles.append(el('span', 'cekmece__ust', `${list.length} kulüp`), el('h2', 'cekmece__ad', list[0].stadyum.il));
		const close = el('button', 'cekmece__kapat', '×');
		close.type = 'button';
		close.setAttribute('aria-label', 'Kapat ve Türkiye görünümüne dön');
		close.addEventListener('click', clearSelection);
		head.append(titles, close);
		const ul = el('ul', 'cekmece__liste');
		list
			.slice()
			.sort((a, b) => (a.sira || 99) - (b.sira || 99))
			.forEach((c) => {
				const li = el('li');
				const b = el('button', 'liste-kulup');
				b.type = 'button';
				const badge = badge(c, 'rozet--mini');
				const txt = el('span', 'liste-kulup__ad', c.ad);
				const pts = el('span', 'liste-kulup__puan num', c.sira ? `${c.sira}. · ${c.puan} P` : '');
				b.append(badge, txt, pts);
				b.addEventListener('click', () => selectClub(c, true));
				li.append(b);
				ul.append(li);
			});
		drawer.append(head, ul);
		openDrawer();
	}

	/* ================= Puan bandı ve kayan sonuçlar ================= */

	function renderBand() {
		if (!band || !league.puan || !league.puan.length) return;
		const list = el('ol', 'bant__liste');
		league.puan.slice(0, 8).forEach((r, i) => {
			const li = el('li', 'bant__satir');
			li.style.setProperty('--i', i);
			if (r.kulup) paint(li, r.kulup);
			const btn = el('button', 'bant__dugme');
			btn.type = 'button';
			btn.append(
				el('span', 'bant__sira num', r.sira),
				el('span', 'bant__renk'),
				el('span', 'bant__ad', r.ad),
				el('span', 'bant__puan num', r.puan)
			);
			btn.setAttribute('aria-label', `${r.sira}. ${r.ad}, ${r.puan} puan. Stadyuma uç.`);
			const club = clubs.find((c) => r.kulup && c.id === r.kulup.id);
			if (club) btn.addEventListener('click', () => selectClub(club, true));
			li.append(btn);
			list.append(li);
		});
		band.querySelector('[data-bant-icerik]').replaceChildren(list);
		band.classList.add('is-hazir');
	}

	function renderTicker() {
		if (!ticker || !league.sonuclar || !league.sonuclar.length) return;
		const track = el('div', 'kayan__iz');
		const make = () => {
			const ul = el('ul', 'kayan__liste');
			league.sonuclar.forEach((f) => {
				const li = el('li', 'kayan__mac');
				const t = (team) => {
					const s = el('span', 'kayan__takim');
					const b = badge(team, 'rozet--mini');
					s.append(b, el('span', null, team.ad));
					return s;
				};
				li.append(t(f.ev), el('span', 'kayan__skor num', `${f.ev_gol} – ${f.dep_gol}`), t(f.dep));
				ul.append(li);
			});
			return ul;
		};
		const second = make();
		second.setAttribute('aria-hidden', 'true'); // Sonsuz kaydırma kopyası.
		track.append(make(), second);
		ticker.querySelector('[data-kayan-icerik]').replaceChildren(track);
	}

	/* ================= Kurulum ================= */

	async function boot() {
		stage.dataset.durum = 'yukleniyor';
		let geo;
		try {
			const [dRes, gRes] = await Promise.all([
				fetch(cfg.restUrl, { credentials: 'same-origin', headers: { Accept: 'application/json' } }),
				fetch(cfg.geoUrl, { credentials: 'same-origin' }),
			]);
			if (!dRes.ok || !gRes.ok) throw new Error('http');
			const data = await dRes.json();
			geo = await gRes.json();
			clubs = (data.kulupler || []).filter((c) => c.stadyum && typeof c.stadyum.lat === 'number');
			league = data.lig || {};
		} catch (e) {
			stage.dataset.durum = 'hata';
			return;
		}

		map = new ml.Map({
			container: stage.querySelector('[data-harita]'),
			style: style(),
			bounds: TURKEY,
			fitBoundsOptions: { padding: padding() },
			pitch: 0,
			maxPitch: 75,
			minZoom: 4.2,
			maxZoom: 18,
			attributionControl: false,
			cooperativeGestures: coarse, // Mobil: tek parmak sayfayı kaydırır, iki parmak haritayı.
			dragRotate: true,
			pitchWithRotate: true,
			fadeDuration: reduce ? 0 : 300,
			locale: {
				'CooperativeGesturesHandler.WindowsHelpText': 'Yakınlaştırmak için Ctrl + kaydırma',
				'CooperativeGesturesHandler.MacHelpText': 'Yakınlaştırmak için ⌘ + kaydırma',
				'CooperativeGesturesHandler.MobileHelpText': 'Haritayı gezmek için iki parmak kullanın',
				'NavigationControl.ZoomIn': 'Yakınlaştır',
				'NavigationControl.ZoomOut': 'Uzaklaştır',
				'NavigationControl.ResetBearing': 'Kuzeye döndür',
			},
		});
		map.addControl(new ml.NavigationControl({ visualizePitch: true }), 'bottom-right');
		map.addControl(new ml.AttributionControl({ compact: true }), 'bottom-right');
		map.scrollZoom.setWheelZoomRate(1 / 300);

		map.on('load', () => {
			// Gerçek arazi: dağlar ve vadiler 3D.
			map.setTerrain({ source: 'dem', exaggeration: 1.35 });
			const plakas = new Set(clubs.map((c) => c.stadyum.il_plaka));
			map.addSource('iller', { type: 'geojson', data: geo, promoteId: 'number' });
			map.addLayer({
				id: 'il-dolgu',
				type: 'fill',
				source: 'iller',
				maxzoom: 11,
				paint: {
					'fill-color': [
						'case',
						['boolean', ['feature-state', 'hover'], false],
						tok('--map-province-hover') || '#22355E',
						// Takımı olan il aydınlık (uydu görünür), olmayan karartılmış.
						['in', ['get', 'number'], ['literal', [...plakas]]],
						'rgba(0,0,0,0)',
						tok('--map-province') || '#13203D',
					],
					'fill-opacity': ['interpolate', ['linear'], ['zoom'], 5, 0.55, 9, 0.2, 11, 0],
				},
			}, 'bina-3d');
			map.addLayer({
				id: 'il-sinir',
				type: 'line',
				source: 'iller',
				maxzoom: 12,
				paint: {
					'line-color': tok('--map-border') || '#33507F',
					'line-width': ['interpolate', ['linear'], ['zoom'], 5, 0.5, 9, 1.2],
					'line-opacity': ['interpolate', ['linear'], ['zoom'], 5, 0.9, 11, 0],
				},
			});

			// İl üzerinde gezinme: ipucu + vurgu.
			const tip = new ml.Popup({ closeButton: false, closeOnClick: false, className: 'il-ipucu', offset: 12 });
			map.on('mousemove', 'il-dolgu', (e) => {
				const f = e.features && e.features[0];
				if (!f) return;
				if (hoverPlaka !== null) map.setFeatureState({ source: 'iller', id: hoverPlaka }, { hover: false });
				hoverPlaka = f.id;
				map.setFeatureState({ source: 'iller', id: hoverPlaka }, { hover: true });
				const n = clubs.filter((c) => c.stadyum.il_plaka === f.id).length;
				const box = el('div');
				box.append(el('strong', null, n ? clubs.find((c) => c.stadyum.il_plaka === f.id).stadyum.il : f.properties.name));
				box.append(el('span', null, n ? `${n} Süper Lig kulübü` : 'Süper Lig kulübü yok'));
				tip.setLngLat(e.lngLat).setDOMContent(box).addTo(map);
				map.getCanvas().style.cursor = n ? 'pointer' : '';
			});
			map.on('mouseleave', 'il-dolgu', () => {
				if (hoverPlaka !== null) map.setFeatureState({ source: 'iller', id: hoverPlaka }, { hover: false });
				hoverPlaka = null;
				tip.remove();
				map.getCanvas().style.cursor = '';
			});
			map.on('click', 'il-dolgu', (e) => {
				const f = e.features && e.features[0];
				if (f && clubs.some((c) => c.stadyum.il_plaka === f.id) && map.getZoom() < 10) flyToProvince(f.id);
			});

			// İşaretler.
			const byPlaka = new Map();
			clubs.forEach((c) => {
				makeMarker(c);
				const p = c.stadyum.il_plaka;
				if (!byPlaka.has(p)) byPlaka.set(p, []);
				byPlaka.get(p).push(c);
			});
			byPlaka.forEach((list, p) => {
				if (list.length > 1) makeGroup(p, list);
			});
			map.on('zoom', layout);
			map.on('rotate', layout);
			map.on('pitch', layout);
			layout();

			renderBand();
			renderTicker();
			stage.dataset.durum = 'hazir';

			// Açılış: yavaşça eğilen kamera.
			if (!reduce) {
				setTimeout(() => map.easeTo({ pitch: 32, bearing: -6, duration: 2600, easing: (t) => 1 - Math.pow(1 - t, 3) }), 250);
			}
		});

		map.on('error', (e) => {
			// Karo hatası haritayı öldürmesin; kulüpler yine görünür.
			if (e && e.error && /tiles|style|glyph/i.test(String(e.error.message || ''))) {
				stage.classList.add('sahne--karo-hata');
			}
		});

		// Kullanıcı müdahale edince dönmeyi durdur.
		['mousedown', 'touchstart', 'wheel'].forEach((ev) =>
			map.getCanvasContainer().addEventListener(ev, stopOrbit, { passive: true })
		);
		map.on('click', () => {
			if (selected) stopOrbit();
		});

		document.addEventListener('keydown', (e) => {
			if (e.key === 'Escape' && !drawer.hidden) clearSelection();
		});
		stage.querySelector('[data-turkiye]')?.addEventListener('click', clearSelection);
	}

	stage.querySelector('[data-tekrar]')?.addEventListener('click', () => window.location.reload());
	boot();
})();
