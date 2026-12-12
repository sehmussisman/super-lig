/**
 * Oyuncu profili penceresi: kadro kartına tıklanınca açılır.
 * Veri sayfadaki <script type="application/json" id="oyuncu-verisi"> bloğundan gelir (sunucuda üretilir).
 * Güvenlik: tüm metin textContent ile; görsel yalnızca aynı siteden, bağlantılar yalnızca https.
 */
(() => {
	'use strict';

	const dataEl = document.getElementById('oyuncu-verisi');
	const dlg = document.querySelector('[data-oyuncu-pencere]');
	if (!dataEl || !dlg || typeof dlg.showModal !== 'function') return;

	// Pencere gizli sekme panelinin içindeyse görünmez: gövdeye taşı.
	const cs = getComputedStyle(dlg.parentElement);
	['--club-1', '--club-2', '--club-text', '--club-accent'].forEach((v) => {
		const val = cs.getPropertyValue(v).trim();
		if (val) dlg.style.setProperty(v, val);
	});
	document.body.append(dlg);

	let data = {};
	try {
		data = JSON.parse(dataEl.textContent || '{}');
	} catch (e) {
		return;
	}

	const el = (tag, cls, text) => {
		const n = document.createElement(tag);
		if (cls) n.className = cls;
		if (text !== undefined && text !== null) n.textContent = String(text);
		return n;
	};
	const sameOrigin = (u) => {
		try {
			return new URL(u, location.href).origin === location.origin;
		} catch (e) {
			return false;
		}
	};
	const https = (u) => typeof u === 'string' && /^https:\/\//.test(u);
	const link = (href, text) => {
		const a = el('a', null, text);
		if (https(href)) {
			a.href = href;
			a.target = '_blank';
			a.rel = 'noopener';
		}
		return a;
	};
	const dateTr = (iso) => {
		const d = new Date(iso + 'T12:00:00Z');
		return Number.isNaN(d.getTime()) ? '' : d.toLocaleDateString('tr-TR', { day: 'numeric', month: 'long', year: 'numeric' });
	};

	function open(id, trigger) {
		const p = data[id];
		if (!p) return;
		const prof = p.profil || null;
		dlg.replaceChildren();

		const close = el('button', 'oyuncu-pencere__kapat', '×');
		close.type = 'button';
		close.setAttribute('aria-label', 'Kapat');
		close.addEventListener('click', () => dlg.close());

		// Baş kısım
		const head = el('header', 'oyuncu-pencere__bas');
		const photo = el('div', 'oyuncu-pencere__foto');
		if (prof && prof.foto && sameOrigin(prof.foto)) {
			const img = el('img');
			img.src = prof.foto;
			img.alt = p.ad;
			img.decoding = 'async';
			photo.append(img);
		} else {
			photo.append(el('span', 'oyuncu-pencere__harf', (p.ad || '?').charAt(0)));
		}
		if (p.no !== null && p.no !== undefined) photo.append(el('span', 'oyuncu-pencere__no num', p.no));
		const who = el('div', 'oyuncu-pencere__kim');
		who.append(el('p', 'oyuncu-pencere__mevki', [p.mevki, p.uyruk].filter(Boolean).join(' · ')));
		const h = el('h2', 'oyuncu-pencere__ad', p.ad);
		h.id = 'oyuncu-pencere-ad';
		who.append(h);
		const born = prof && prof.dogum ? dateTr(prof.dogum) : '';
		const ageLine = [p.yas ? `${p.yas} yaş` : '', born ? `Doğum: ${born}` : ''].filter(Boolean).join(' · ');
		if (ageLine) who.append(el('p', 'oyuncu-pencere__alt', ageLine));
		head.append(photo, who, close);

		// Sezon istatistikleri
		const stats = el('dl', 'oyuncu-pencere__ist');
		[
			['Maç', p.ist.mac],
			['Gol', p.ist.gol],
			['Asist', p.ist.asist],
			['Sarı kart', p.ist.sari],
			['Kırmızı kart', p.ist.kirmizi],
		].forEach(([k, v]) => {
			const d = el('div');
			d.append(el('dt', null, k), el('dd', 'num', v));
			stats.append(d);
		});

		const body = el('div', 'oyuncu-pencere__govde');
		body.append(el('h3', 'ara-baslik', 'Bu sezon (Süper Lig)'), stats);

		// Piyasa değeri: değer kopyalanmaz, kaynağın kendi sayfasına bağlanır (Wikidata P2446 kimliği).
		if (prof && https(prof.tm)) {
			const mv = el('a', 'piyasa-baglanti');
			mv.href = prof.tm;
			mv.target = '_blank';
			mv.rel = 'noopener';
			mv.append(el('span', 'piyasa-baglanti__etiket', 'Piyasa değeri ve değer geçmişi'), el('span', 'piyasa-baglanti__kaynak', 'Transfermarkt ↗'));
			body.append(mv);
		}

		// Kariyer: önce oyuncunun Wikipedia bilgi kutusu (maç/gol, kiralık, altyapı, milli), yoksa Wikidata listesi.
		const box = prof && prof.bilgi && Array.isArray(prof.bilgi.kulupler) && prof.bilgi.kulupler.length ? prof.bilgi : null;
		const career = prof && Array.isArray(prof.kariyer) ? prof.kariyer : [];
		const years = (c) => (c.bas ? c.bas : '?') + '–' + (c.bit ? c.bit : c.bas ? 'devam' : '?');
		const boxYears = (c) => (c.bas ? (c.acik ? `${c.bas}–` : c.bit && c.bit !== c.bas ? `${c.bas}–${c.bit}` : `${c.bas}`) : '?');
		const num = (v) => (v === null || v === undefined ? '—' : v);

		if (box) {
			// Künye: boy, doğum yeri, mevki.
			const facts = [
				['Boy', box.boy ? `${String(box.boy.toFixed(2)).replace('.', ',')} m` : ''],
				['Doğum yeri', box.dogum_yeri],
				['Mevki', box.mevki],
			].filter(([, v]) => v);
			if (facts.length) {
				const dl = el('dl', 'oyuncu-kunye');
				facts.forEach(([k, v]) => {
					const d = el('div');
					d.append(el('dt', null, k), el('dd', null, v));
					dl.append(d);
				});
				body.append(dl);
			}
			const table = (title, rows, withLoan) => {
				if (!rows.length) return;
				body.append(el('h3', 'ara-baslik', title));
				const wrap = el('div', 'tablo-kap');
				const t = el('table', 'tablo num kariyer-tablo');
				const thead = el('thead');
				const hr = el('tr');
				['Yıl', withLoan ? 'Kulüp' : 'Takım', 'Maç', 'Gol'].forEach((h) => {
					const th = el('th', null, h);
					th.scope = 'col';
					hr.append(th);
				});
				thead.append(hr);
				const tb = el('tbody');
				let m = 0;
				let g = 0;
				rows.forEach((c) => {
					const tr = el('tr', c.acik ? 'kariyer-tablo__simdi' : '');
					const club = el('th', null, c.kulup);
					club.scope = 'row';
					if (withLoan && c.kiralik) club.append(el('span', 'kariyer-tablo__kiralik', 'kiralık'));
					tr.append(el('td', null, boxYears(c)), club, el('td', null, num(c.mac)), el('td', null, num(c.gol)));
					tb.append(tr);
					m += Number(c.mac) || 0;
					g += Number(c.gol) || 0;
				});
				const tf = el('tfoot');
				const fr = el('tr');
				const ft = el('th', null, 'Toplam');
				ft.scope = 'row';
				ft.colSpan = 2;
				fr.append(ft, el('td', null, m), el('td', null, g));
				tf.append(fr);
				t.append(thead, tb, tf);
				wrap.append(t);
				body.append(wrap);
			};
			table('Kulüp kariyeri', box.kulupler, true);
			if (Array.isArray(box.altyapi) && box.altyapi.length) {
				body.append(el('h3', 'ara-baslik', 'Altyapı'));
				const ol = el('ol', 'kariyer');
				box.altyapi.forEach((c) => {
					const li = el('li', 'kariyer__satir');
					li.append(el('span', 'kariyer__yil num', boxYears(c)), el('span', 'kariyer__takim', c.kulup));
					ol.append(li);
				});
				body.append(ol);
			}
			table('Milli takım', Array.isArray(box.milli) ? box.milli : [], false);
			body.append(el('p', 'kaynak', 'Maç ve gol sayıları bilgi kutusundaki lig maçlarıdır' + (box.guncelleme ? ` (maddede güncelleme: ${box.guncelleme})` : '') + '.'));
		} else {
			const clubs = career.filter((c) => !c.milli);
			const nats = career.filter((c) => c.milli);
			const list = (title, items) => {
				if (!items.length) return;
				body.append(el('h3', 'ara-baslik', title));
				const ol = el('ol', 'kariyer');
				items.forEach((c) => {
					const li = el('li', 'kariyer__satir' + (c.bas && !c.bit ? ' kariyer__satir--simdi' : ''));
					li.append(el('span', 'kariyer__yil num', years(c)), el('span', 'kariyer__takim', c.takim));
					ol.append(li);
				});
				body.append(ol);
			};
			list('Kulüp kariyeri', clubs);
			list('Milli takım', nats);
			if (!career.length) {
				body.append(el('p', 'kaynak', 'Bu oyuncunun kariyer geçmişi açık kaynaklarda (Wikipedia, Wikidata) henüz kayıtlı değil.'));
			}
		}

		// Kaynaklar
		const src = el('p', 'kaynak kaynak--atif');
		src.append('İstatistik: ESPN');
		if (box && https(box.kaynak)) {
			src.append(' · Kariyer ve künye: ', link(box.kaynak, `Wikipedia (${box.dil === 'en' ? 'en' : 'tr'})`));
			if (box.erisim) src.append(` · erişim ${dateTr(box.erisim)}`);
			src.append(' (', link('https://creativecommons.org/licenses/by-sa/4.0/deed.tr', 'CC BY-SA 4.0'), ')');
		} else if (prof && prof.qid && /^Q\d+$/.test(prof.qid)) {
			src.append(' · Kariyer: ', link('https://www.wikidata.org/wiki/' + prof.qid, 'Wikidata'));
		}
		if (prof && prof.foto) {
			src.append(' · Fotoğraf: ', link(prof.foto_sayfa, prof.foto_kredi || 'Wikimedia Commons'));
			if (prof.foto_lisans) src.append(' (', link(prof.lisans_url, prof.foto_lisans), ')');
		}
		body.append(src);

		dlg.append(head, body);
		dlg.showModal();
		dlg.addEventListener('close', () => trigger && trigger.focus(), { once: true });
	}

	document.addEventListener('click', (e) => {
		const b = e.target.closest('[data-oyuncu]');
		if (b) {
			open(b.dataset.oyuncu, b);
			return;
		}
		// Arka plana tıklayınca kapat.
		if (e.target === dlg) dlg.close();
	});
})();
