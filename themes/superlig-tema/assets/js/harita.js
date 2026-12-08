/**
 * Süper Lig Atlası — ana sayfa haritası.
 *
 * Veri: SADECE kendi REST ucumuz (/wp-json/superlig/v1/harita) ve yerel GeoJSON.
 * Güvenlik: Hiçbir veri innerHTML ile basılmaz; her şey textContent ile kurulur.
 */
(() => {
	'use strict';

	const cfg = window.SUPERLIG_MAP;
	const root = document.querySelector('[data-harita]');
	if (!root || !cfg || typeof window.L === 'undefined') {
		return;
	}
	const L = window.L;

	const canvas = root.querySelector('.harita__tuval');
	const panel = document.querySelector('[data-harita-panel]');
	const sheet = document.querySelector('[data-alt-panel]');
	const retry = root.querySelector('[data-harita-tekrar]');

	const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
	const coarse = window.matchMedia('(pointer: coarse)').matches;

	const GROUP_ZOOM = 8; // Bunun altında çok kulüplü iller tek rozet olarak görünür.
	const CLOSE_ZOOM = 9; // Bunun üstünde işaretlerde monogram görünür.
	const COLLIDE_PX = 40; // Bu mesafeden yakın işaretler çakışıyor sayılır.
	const SPREAD_PX = 34; // Çakışan işaretlerin merkezden uzaklığı.
	const HEX = /^#[0-9a-f]{6}$/i;

	const nf = new Intl.NumberFormat('tr-TR');
	const collator = new Intl.Collator('tr');

	let map = null;
	let provinceLayer = null;
	let markerLayer = null;
	let clubs = [];
	const byPlaka = new Map();
	const provinceLayers = new Map();
	let selectedPlaka = null;
	let sheetClubId = null;

	/* ---------- Küçük DOM yardımcıları ---------- */

	const el = (tag, className, text) => {
		const node = document.createElement(tag);
		if (className) {
			node.className = className;
		}
		if (text !== undefined && text !== null) {
			node.textContent = String(text);
		}
		return node;
	};

	const setClubColors = (node, club) => {
		node.style.setProperty('--c1', HEX.test(club.renk_1) ? club.renk_1 : '');
		node.style.setProperty('--c2', HEX.test(club.renk_2) ? club.renk_2 : '');
		node.style.setProperty('--ct', HEX.test(club.metin_1) ? club.metin_1 : '');
	};

	const go = (url) => {
		// Sadece kendi sitemizdeki adreslere git.
		try {
			const target = new URL(url, window.location.href);
			if (target.origin === window.location.origin) {
				window.location.assign(target.href);
			}
		} catch (e) {
			/* geçersiz adres: hiçbir şey yapma */
		}
	};

	/* ---------- Mini kart (ipucu ve mobil alt panel ortak) ---------- */

	const FORM_LETTER = { W: 'G', D: 'B', L: 'M', G: 'G', B: 'B', M: 'M' };

	function miniCard(club) {
		const card = el('div', 'mini-kart');
		setClubColors(card, club);

		const head = el('div', 'mini-kart__ust');
		head.append(el('span', null, club.ad));
		card.append(head);

		const dl = el('dl');
		const row = (label, value) => {
			dl.append(el('dt', null, label), el('dd', 'num', value));
		};
		row('Stadyum', club.stadyum ? club.stadyum.ad : '—');
		row('Kapasite', club.stadyum && club.stadyum.kapasite ? nf.format(club.stadyum.kapasite) : '—');
		row('Sıra', club.sira ? `${club.sira}.` : '—');
		row('Puan', club.puan !== null && club.puan !== undefined ? club.puan : '—');
		if (club.form) {
			const letters = club.form
				.slice(-5)
				.split('')
				.map((ch) => FORM_LETTER[ch.toUpperCase()] || ch)
				.join(' ');
			row('Son 5 maç', letters);
		}
		card.append(dl);

		if (!club.sira) {
			card.append(el('p', 'mini-kart__not', 'Sıra ve form: canlı veri bekleniyor.'));
		}
		return card;
	}

	/* ---------- Mobil alt panel ---------- */

	function openSheet(club) {
		if (!sheet) {
			go(club.url);
			return;
		}
		sheet.replaceChildren();
		sheet.append(miniCard(club));
		const actions = el('div', 'alt-panel__eylemler');
		const link = el('a', 'dugme', 'Kulübe git');
		link.href = club.url;
		const close = el('button', 'dugme dugme--ikincil', 'Kapat');
		close.type = 'button';
		close.addEventListener('click', closeSheet);
		actions.append(link, close);
		sheet.append(actions);
		sheet.hidden = false;
		sheetClubId = club.id;
		link.focus({ preventScroll: true });
	}

	function closeSheet() {
		if (sheet) {
			sheet.hidden = true;
			sheet.replaceChildren();
		}
		sheetClubId = null;
	}

	/* ---------- Yan panel ---------- */

	function renderProvinceList() {
		if (!panel) {
			return;
		}
		panel.replaceChildren();
		panel.append(el('h3', 'panel__title', 'İller'));
		panel.append(el('p', 'panel__hint', 'Haritada bir ile dokunun veya aşağıdan seçin.'));
		const list = el('ul', 'il-listesi');
		[...byPlaka.entries()]
			.sort((a, b) => b[1].length - a[1].length || collator.compare(a[1][0].stadyum.il, b[1][0].stadyum.il))
			.forEach(([plaka, list2]) => {
				const li = el('li');
				const btn = el('button', 'il-dugme');
				btn.type = 'button';
				btn.append(el('span', null, list2[0].stadyum.il), el('span', 'il-dugme__sayi', `${list2.length} kulüp`));
				btn.addEventListener('click', () => selectProvince(plaka, true));
				li.append(btn);
				list.append(li);
			});
		panel.append(list);
	}

	function renderProvincePanel(plaka, focusPanel) {
		if (!panel) {
			return;
		}
		const list = byPlaka.get(plaka) || [];
		panel.replaceChildren();
		const title = el('h3', 'panel__title', list[0].stadyum.il);
		title.tabIndex = -1;
		panel.append(title, el('p', 'panel__hint', `${list.length} kulüp`));
		const ul = el('ul', 'kulup-listesi');
		list.forEach((club) => {
			const li = el('li');
			const a = el('a', 'kulup-satir');
			a.href = club.url;
			const badge = el('span', 'rozet rozet--kucuk', club.kisa_ad);
			setClubColors(badge, club);
			badge.setAttribute('aria-hidden', 'true');
			const body = el('span');
			body.append(el('span', 'kulup-satir__ad', club.ad), el('span', 'kulup-satir__alt', club.stadyum.ad));
			a.append(badge, body);
			li.append(a);
			ul.append(li);
		});
		panel.append(ul);
		const back = el('button', 'dugme-metin', '← Tüm Türkiye');
		back.type = 'button';
		back.addEventListener('click', resetView);
		panel.append(back);
		if (focusPanel) {
			title.focus({ preventScroll: true });
		}
	}

	/* ---------- Seçim ve görünüm ---------- */

	function selectProvince(plaka, focusPanel) {
		const layer = provinceLayers.get(plaka);
		if (!layer || !byPlaka.has(plaka)) {
			return;
		}
		if (selectedPlaka !== null && provinceLayers.get(selectedPlaka)) {
			provinceLayers.get(selectedPlaka).getElement()?.classList.remove('is-secili');
		}
		selectedPlaka = plaka;
		layer.getElement()?.classList.add('is-secili');
		closeSheet();

		// İl sınırına sığdır; tek stadyumlu illerde de işaret ayrık görünsün.
		const bounds = L.latLngBounds(byPlaka.get(plaka).map((c) => [c.stadyum.lat, c.stadyum.lng]));
		const target = byPlaka.get(plaka).length > 1 ? bounds : layer.getBounds();
		map.fitBounds(target, {
			padding: [48, 48],
			maxZoom: 11,
			animate: !reduceMotion,
			duration: 0.4,
		});
		renderProvincePanel(plaka, focusPanel);
	}

	function resetView() {
		if (selectedPlaka !== null && provinceLayers.get(selectedPlaka)) {
			provinceLayers.get(selectedPlaka).getElement()?.classList.remove('is-secili');
		}
		selectedPlaka = null;
		closeSheet();
		map.fitBounds(provinceLayer.getBounds(), { padding: [8, 8], animate: !reduceMotion, duration: 0.4 });
		renderProvinceList();
	}

	/* ---------- İşaretler ---------- */

	function addClubMarker(club, shownLatLng) {
		const real = L.latLng(club.stadyum.lat, club.stadyum.lng);
		const pos = shownLatLng || real;

		if (shownLatLng) {
			// Kaydırılan işareti gerçek noktaya ince bir çizgiyle bağla.
			L.polyline([real, shownLatLng], { className: 'harita-cizgi', interactive: false }).addTo(markerLayer);
			L.circleMarker(real, {
				radius: 3,
				stroke: false,
				fillOpacity: 1,
				fillColor: HEX.test(club.renk_1) ? club.renk_1 : '#94A3B8',
				interactive: false,
			}).addTo(markerLayer);
		}

		const icon = el('span', 'isaret');
		if (club.sira === 1) {
			icon.classList.add('isaret--lider');
		}
		const dot = el('span', 'isaret__nokta');
		setClubColors(dot, club);
		dot.append(el('span', 'isaret__harf', club.kisa_ad));
		icon.append(dot);

		const marker = L.marker(pos, {
			icon: L.divIcon({ html: icon, className: 'isaret-kap', iconSize: [44, 44], iconAnchor: [22, 22] }),
			keyboard: true,
			riseOnHover: true,
		});

		marker.on('add', () => {
			const node = marker.getElement();
			if (!node) {
				return;
			}
			node.setAttribute('role', 'link');
			node.setAttribute(
				'aria-label',
				`${club.ad}: ${club.stadyum.ad}, ${club.stadyum.il}. Kulüp sayfasını aç.`
			);
			node.removeAttribute('title');
			if (!coarse) {
				node.addEventListener('focus', () => marker.openTooltip());
				node.addEventListener('blur', () => marker.closeTooltip());
			}
		});

		if (!coarse) {
			marker.bindTooltip(() => miniCard(club), {
				direction: 'top',
				offset: [0, -16],
				opacity: 1,
			});
		}

		marker.on('click', (ev) => {
			const original = ev.originalEvent;
			const viaKeyboard = original && (original.type === 'keypress' || original.type === 'keydown');
			if (coarse && !viaKeyboard && sheetClubId !== club.id) {
				openSheet(club); // 1. dokunuş: kart
				return;
			}
			go(club.url); // 2. dokunuş, fare tıklaması veya Enter: sayfa
		});

		marker.addTo(markerLayer);
	}

	function addGroupBadge(plaka, list) {
		const lat = list.reduce((s, c) => s + c.stadyum.lat, 0) / list.length;
		const lng = list.reduce((s, c) => s + c.stadyum.lng, 0) / list.length;
		const name = list[0].stadyum.il;
		const badge = el('span', 'grup-rozet', `${name} · ${list.length}`);
		const marker = L.marker([lat, lng], {
			icon: L.divIcon({ html: badge, className: 'isaret-kap', iconSize: [0, 0] }),
			keyboard: true,
			riseOnHover: true,
		});
		marker.on('add', () => {
			const node = marker.getElement();
			if (node) {
				node.setAttribute('role', 'button');
				node.setAttribute('aria-label', `${name}: ${list.length} kulüp. Yakınlaştır.`);
			}
		});
		marker.on('click', () => selectProvince(plaka, false));
		marker.addTo(markerLayer);
	}

	function renderMarkers() {
		markerLayer.clearLayers();
		const zoom = map.getZoom();
		root.classList.toggle('harita--yakin', zoom >= CLOSE_ZOOM);

		if (zoom < GROUP_ZOOM) {
			byPlaka.forEach((list, plaka) => {
				if (list.length > 1) {
					addGroupBadge(plaka, list);
				} else {
					addClubMarker(list[0], null);
				}
			});
			return;
		}

		// Piksel uzayında çakışma çözümü. Ada göre sıralı → her seferinde aynı yerleşim (deterministik).
		const points = clubs
			.map((club) => ({ club, p: map.latLngToLayerPoint([club.stadyum.lat, club.stadyum.lng]) }))
			.sort((a, b) => collator.compare(a.club.ad, b.club.ad));
		const groups = [];
		points.forEach((pt) => {
			const g = groups.find((grp) => grp.some((o) => o.p.distanceTo(pt.p) < COLLIDE_PX));
			if (g) {
				g.push(pt);
			} else {
				groups.push([pt]);
			}
		});
		groups.forEach((g) => {
			if (g.length === 1) {
				addClubMarker(g[0].club, null);
				return;
			}
			const cx = g.reduce((s, o) => s + o.p.x, 0) / g.length;
			const cy = g.reduce((s, o) => s + o.p.y, 0) / g.length;
			const radius = SPREAD_PX * Math.max(1, g.length / 3);
			g.forEach((o, i) => {
				const angle = -Math.PI / 2 + (2 * Math.PI * i) / g.length;
				const shown = map.layerPointToLatLng(L.point(cx + radius * Math.cos(angle), cy + radius * Math.sin(angle)));
				addClubMarker(o.club, shown);
			});
		});
	}

	/* ---------- İller ---------- */

	function provinceTooltip(feature) {
		const plaka = feature.properties.number;
		const box = el('div', 'ipucu-il');
		const list = byPlaka.get(plaka);
		box.append(el('strong', null, list ? list[0].stadyum.il : feature.properties.name));
		box.append(el('span', null, list ? `${list.length} Süper Lig kulübü` : 'Süper Lig kulübü yok'));
		return box;
	}

	/* ---------- Kurulum ---------- */

	function build(geo, data) {
		if (map) {
			map.remove();
		}
		byPlaka.clear();
		provinceLayers.clear();

		clubs = (data.kulupler || []).filter(
			(c) => c.stadyum && typeof c.stadyum.lat === 'number' && typeof c.stadyum.lng === 'number'
		);
		clubs.forEach((c) => {
			const p = c.stadyum.il_plaka;
			if (!byPlaka.has(p)) {
				byPlaka.set(p, []);
			}
			byPlaka.get(p).push(c);
		});

		map = L.map(canvas, {
			attributionControl: false,
			zoomSnap: 0.25,
			minZoom: 4,
			maxZoom: 13,
			scrollWheelZoom: false, // Sayfa kaydırmasını gasp etmesin.
			dragging: !coarse, // Mobilde tek parmak sayfayı kaydırır…
			touchZoom: true, // …iki parmak haritayı yakınlaştırır.
			tap: false,
			zoomAnimation: !reduceMotion,
			fadeAnimation: !reduceMotion,
			markerZoomAnimation: !reduceMotion,
		});

		provinceLayer = L.geoJSON(geo, {
			style: (feature) => ({
				className: byPlaka.has(feature.properties.number) ? 'il il--takimli' : 'il',
			}),
			onEachFeature: (feature, layer) => {
				const plaka = feature.properties.number;
				provinceLayers.set(plaka, layer);
				layer.bindTooltip(() => provinceTooltip(feature), { sticky: true, direction: 'top', opacity: 1 });
				layer.on('mouseover', () => layer.getElement()?.classList.add('is-hover'));
				layer.on('mouseout', () => layer.getElement()?.classList.remove('is-hover'));
				layer.on('click', () => selectProvince(plaka, false));
			},
		}).addTo(map);

		markerLayer = L.layerGroup().addTo(map);

		const bounds = provinceLayer.getBounds();
		map.fitBounds(bounds, { padding: [8, 8], animate: false });
		map.setMaxBounds(bounds.pad(0.25));

		map.on('zoomend', renderMarkers);
		map.on('click', closeSheet);
		renderMarkers();
		renderProvinceList();

		// Kapsayıcı boyutu değişince (döndürme, pencere) haritayı yeniden sığdır.
		let t;
		window.addEventListener('resize', () => {
			clearTimeout(t);
			t = setTimeout(() => map.invalidateSize(), 150);
		});
	}

	async function load() {
		root.dataset.durum = 'yukleniyor';
		try {
			const [geoRes, dataRes] = await Promise.all([
				fetch(cfg.geoUrl, { credentials: 'same-origin' }),
				fetch(cfg.restUrl, { credentials: 'same-origin', headers: { Accept: 'application/json' } }),
			]);
			if (!geoRes.ok || !dataRes.ok) {
				throw new Error('HTTP');
			}
			const [geo, data] = await Promise.all([geoRes.json(), dataRes.json()]);
			root.dataset.durum = 'hazir';
			build(geo, data);
		} catch (e) {
			root.dataset.durum = 'hata';
		}
	}

	if (retry) {
		retry.addEventListener('click', load);
	}
	document.addEventListener('keydown', (e) => {
		if (e.key === 'Escape') {
			closeSheet();
		}
	});

	load();
})();
