/**
 * Ana sayfa hareketleri (hareket.js çekirdeğini kullanır).
 *
 * Puan durumu: tablo görünür olunca satırlar sırayla belirir, Avrupa ve düşme bölgesi şeritleri
 * yukarıdan aşağı çizilir, lider satırının altında kulüp renginde bir çizgi süzülür.
 * Toplam süre --dur-chain-max'ı geçmez. Hareket azaltılmışsa tablo bugünkü gibi durur.
 *
 * HARİTA ÖNCELİKLİDİR: .sahne ve içi hedeflenmez (SuperligHareket.select bunu süzer).
 */
(() => {
	'use strict';

	const H = window.SuperligHareket;
	if (!H) return;
	const { gsap } = H;

	/* ---------- Puan durumu ---------- */

	const table = H.select('table.puan')[0];
	if (table) {
		H.add((durum, t) => {
			if (durum.azalt) return undefined;

			const rows = gsap.utils.toArray('tbody .puan__satir', table);
			if (!rows.length) return undefined;
			const zones = gsap.utils.toArray('tbody .puan__bolge[title]', table);

			// Lider çizgisi: dekoratif, yalnızca bu senaryo boyunca var.
			const leaderCell = rows[0].querySelector('th');
			let line = null;
			if (leaderCell && rows[0].style.getPropertyValue('--club-accent')) {
				line = document.createElement('span');
				line.className = 'lider-cizgi';
				line.setAttribute('aria-hidden', 'true');
				leaderCell.appendChild(line);
			}

			// Zaman bütçesi: satırların gecikme toplamı + bir satırın süresi = --dur-chain-max.
			const spread = Math.max(0, t.chainMax - t.dur3);
			const zoneSpread = Math.max(0, Math.min(spread, t.chainMax - spread - t.dur2));

			const tl = gsap.timeline({
				scrollTrigger: { trigger: table, start: 'top 85%', once: true },
			});

			if (durum.mobil) {
				// Mobil: yalnızca ilk 10 satır sırayla, gerisi onuncuyla birlikte.
				const head = rows.slice(0, 10);
				const tail = rows.slice(10);
				tl.from(head, { opacity: 0, y: t.space3, duration: t.dur3, ease: t.ease.cine, stagger: { amount: spread }, clearProps: 'opacity,transform' });
				if (tail.length) tl.from(tail, { opacity: 0, y: t.space3, duration: t.dur3, ease: t.ease.cine, clearProps: 'opacity,transform' }, spread);
			} else {
				tl.from(rows, { opacity: 0, y: t.space3, duration: t.dur3, ease: t.ease.cine, stagger: { amount: spread }, clearProps: 'opacity,transform' });
			}

			if (zones.length) {
				tl.from(
					zones,
					{ scaleY: 0, transformOrigin: 'center top', duration: t.dur2, ease: t.ease.out, stagger: { amount: zoneSpread }, clearProps: 'transform' },
					spread
				);
			}

			if (line) {
				tl.fromTo(
					line,
					{ scaleX: 0, transformOrigin: 'left center' },
					{ scaleX: 1, duration: t.dur3, ease: t.ease.cine },
					t.dur1
				);
			}

			// Senaryo değişince eklenen çizgiyi kaldır (tween'leri matchMedia kendisi geri alır).
			return () => {
				if (line) line.remove();
			};
		});
	}
})();
