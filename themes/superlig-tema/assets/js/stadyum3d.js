/**
 * Kulüp sayfası: stadyumun gerçek uydu görüntüsü + arazi ile 3D görünümü (MapLibre).
 * Görünür olunca kurulur, yavaşça döner; kullanıcı dokununca durur.
 */
(() => {
	'use strict';

	const box = document.querySelector('[data-stadyum-3d]');
	const cfg = window.SUPERLIG_MAP;
	if (!box || !cfg || typeof window.maplibregl === 'undefined') return;

	const lat = parseFloat(box.dataset.lat);
	const lng = parseFloat(box.dataset.lng);
	if (!Number.isFinite(lat) || !Number.isFinite(lng)) return;

	const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
	const css = getComputedStyle(document.documentElement);
	const tok = (n, d) => css.getPropertyValue(n).trim() || d;

	function init() {
		const map = new window.maplibregl.Map({
			container: box,
			style: {
				version: 8,
				sources: {
					uydu: { type: 'raster', tiles: [cfg.imagery], tileSize: 256, maxzoom: 19, attribution: cfg.imageryAttribution },
					dem: { type: 'raster-dem', tiles: [cfg.dem], tileSize: 256, maxzoom: 14, encoding: 'terrarium', attribution: cfg.demAttribution },
				},
				sky: {
					'sky-color': tok('--map-sky', '#0B1A33'),
					'horizon-color': tok('--map-horizon', '#3A5A8C'),
					'fog-color': tok('--map-land', '#0B1220'),
					'sky-horizon-blend': 0.6,
					'horizon-fog-blend': 0.6,
					'fog-ground-blend': 0.9,
				},
				layers: [
					{ id: 'zemin', type: 'background', paint: { 'background-color': tok('--map-land', '#0B1220') } },
					{ id: 'uydu', type: 'raster', source: 'uydu', paint: { 'raster-brightness-max': 0.95, 'raster-contrast': 0.08 } },
				],
			},
			center: [lng, lat],
			zoom: 16.4,
			pitch: 60,
			bearing: -30,
			maxPitch: 75,
			cooperativeGestures: true,
			attributionControl: false,
			locale: {
				'CooperativeGesturesHandler.WindowsHelpText': 'Yakınlaştırmak için Ctrl + kaydırma',
				'CooperativeGesturesHandler.MacHelpText': 'Yakınlaştırmak için ⌘ + kaydırma',
				'CooperativeGesturesHandler.MobileHelpText': 'Gezmek için iki parmak kullanın',
			},
		});
		map.addControl(new window.maplibregl.AttributionControl({ compact: true }), 'bottom-right');

		let spin = !reduce;
		const stop = () => {
			spin = false;
		};
		['mousedown', 'touchstart', 'wheel'].forEach((e) => box.addEventListener(e, stop, { passive: true }));
		map.on('load', () => {
			map.setTerrain({ source: 'dem', exaggeration: 1.2 });
			box.classList.add('is-hazir');
			if (!spin) return;
			let last = performance.now();
			const step = (now) => {
				if (!spin) return;
				map.setBearing(map.getBearing() + (now - last) * 0.006);
				last = now;
				requestAnimationFrame(step);
			};
			requestAnimationFrame(step);
		});
	}

	const io = new IntersectionObserver((entries) => {
		if (entries.some((e) => e.isIntersecting)) {
			io.disconnect();
			init();
		}
	});
	io.observe(box);
})();
