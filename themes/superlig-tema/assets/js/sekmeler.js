/**
 * Erişilebilir sekmeler (WAI-ARIA Tabs deseni).
 *
 * - Sol/Sağ ok, Home, End ile gezinme; seçili sekme Tab ile odaklanır (roving tabindex).
 * - Adres çubuğundaki #hash seçili sekmeyi tutar (ör. #istatistik).
 * - JS yoksa bütün paneller alt alta görünür (sekme çubuğu gizli kalır).
 */
(() => {
	'use strict';

	document.querySelectorAll('[data-sekmeler]').forEach((wrap) => {
		const tablist = wrap.querySelector('[role="tablist"]');
		if (!tablist) {
			return;
		}
		const tabs = [...tablist.querySelectorAll('[role="tab"]')];
		const panels = tabs.map((tab) => document.getElementById(tab.getAttribute('aria-controls')));
		if (!tabs.length || panels.includes(null)) {
			return;
		}

		const select = (index, { focus = false, updateHash = true } = {}) => {
			tabs.forEach((tab, i) => {
				const on = i === index;
				tab.setAttribute('aria-selected', on ? 'true' : 'false');
				tab.tabIndex = on ? 0 : -1;
				panels[i].hidden = !on;
			});
			if (focus) {
				tabs[index].focus();
			}
			if (updateHash) {
				history.replaceState(null, '', `#${panels[index].id}`);
			}
			// Sayfa yüksekliği değişti: hareket katmanı konumlarını tazelesin.
			wrap.dispatchEvent(new CustomEvent('superlig:sekme', { bubbles: true, detail: { id: panels[index].id } }));
		};

		const fromHash = () => {
			const id = decodeURIComponent(window.location.hash.slice(1));
			const i = panels.findIndex((p) => p.id === id);
			return i >= 0 ? i : 0; // Geçersiz hash → ilk sekme.
		};

		tabs.forEach((tab, i) => {
			tab.addEventListener('click', () => select(i));
			tab.addEventListener('keydown', (e) => {
				const last = tabs.length - 1;
				let next = null;
				if (e.key === 'ArrowRight') {
					next = i === last ? 0 : i + 1;
				} else if (e.key === 'ArrowLeft') {
					next = i === 0 ? last : i - 1;
				} else if (e.key === 'Home') {
					next = 0;
				} else if (e.key === 'End') {
					next = last;
				}
				if (next !== null) {
					e.preventDefault();
					select(next, { focus: true });
				}
			});
		});

		tablist.hidden = false;
		select(fromHash(), { updateHash: false });
		window.addEventListener('hashchange', () => select(fromHash(), { updateHash: false }));
	});
})();
