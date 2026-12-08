/**
 * Sıralanabilir tablolar: <table data-siralanabilir>, başlıklarda <button data-sutun="n" data-tur="sayi|metin">.
 * aria-sort ile ekran okuyuculara sıralama durumu bildirilir.
 */
(() => {
	'use strict';
	const collator = new Intl.Collator('tr', { numeric: true });

	document.querySelectorAll('table[data-siralanabilir]').forEach((table) => {
		const tbody = table.tBodies[0];
		const headers = [...table.querySelectorAll('th[data-sutun]')];
		headers.forEach((th) => {
			const btn = th.querySelector('button');
			if (!btn) return;
			btn.addEventListener('click', () => {
				const col = parseInt(th.dataset.sutun, 10);
				const numeric = th.dataset.tur === 'sayi';
				// İlk tıklama: sayılarda büyükten küçüğe, metinde A→Z. Sonraki tıklamalar yönü çevirir.
				const current = th.getAttribute('aria-sort');
				const dir = current === 'descending' ? true : current === 'ascending' ? false : !numeric;
				headers.forEach((h) => h.removeAttribute('aria-sort'));
				th.setAttribute('aria-sort', dir ? 'ascending' : 'descending');
				const rows = [...tbody.rows];
				rows.sort((a, b) => {
					const x = a.cells[col].dataset.deger ?? a.cells[col].textContent.trim();
					const y = b.cells[col].dataset.deger ?? b.cells[col].textContent.trim();
					const r = numeric ? parseFloat(x || '0') - parseFloat(y || '0') : collator.compare(x, y);
					return dir ? r : -r;
				});
				tbody.append(...rows);
			});
		});
	});
})();
