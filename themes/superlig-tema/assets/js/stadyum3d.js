/**
 * Kulüp sayfası: stadyumun 3D görünümü (MapLibre). Görünür olunca yüklenir, yavaşça döner.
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
				sources: { omt: { type: 'vector', url: cfg.tiles, attribution: cfg.attribution } },
				layers: [
					{ id: 'zemin', type: 'background', paint: { 'background-color': tok('--map-land', '#0B1220') } },
					{ id: 'su', type: 'fill', source: 'omt', 'source-layer': 'water', paint: { 'fill-color': tok('--map-water', '#08172E') } },
					{ id: 'saha', type: 'fill', source: 'omt', 'source-layer': 'landuse', filter: ['==', ['get', 'class'], 'pitch'], paint: { 'fill-color': tok('--map-pitch', '#16A34A'), 'fill-opacity': 0.9 } },
					{ id: 'yol', type: 'line', source: 'omt', 'source-layer': 'transportation', paint: { 'line-color': tok('--map-road-major', '#2A3D66'), 'line-width': 1.5 } },
					{
						id: 'bina',
						type: 'fill-extrusion',
						source: 'omt',
						'source-layer': 'building',
						paint: {
							'fill-extrusion-color': ['interpolate', ['linear'], ['coalesce', ['get', 'render_height'], 0], 0, tok('--map-building', '#1A2A4C'), 40, tok('--club-accent', '#30467A')],
							'fill-extrusion-height': ['coalesce', ['get', 'render_height'], 6],
							'fill-extrusion-base': ['coalesce', ['get', 'render_min_height'], 0],
							'fill-extrusion-opacity': 0.95,
						},
					},
				],
			},
			center: [lng, lat],
			zoom: 16.2,
			pitch: 62,
			bearing: -30,
			interactive: true,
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
			box.classList.add('is-hazir');
			if (!spin) return;
			let last = performance.now();
			const step = (now) => {
				if (!spin) return;
				map.setBearing(map.getBearing() + (now - last) * 0.008);
				last = now;
				requestAnimationFrame(step);
			};
			requestAnimationFrame(step);
		});
	}

	// Sadece görünür olunca kur (performans).
	const io = new IntersectionObserver((entries) => {
		if (entries.some((e) => e.isIntersecting)) {
			io.disconnect();
			init();
		}
	});
	io.observe(box);
})();
