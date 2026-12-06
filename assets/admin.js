(function () {
	'use strict';
	var root = document.querySelector('.if-studio');
	if (!root || typeof IFORCE_DATA === 'undefined') return;

	var toast = document.getElementById('if-toast');
	if (toast && toast.classList.contains('is-visible') && toast.textContent.trim()) {
		setTimeout(function () { toast.classList.remove('is-visible'); }, 3400);
	}

	root.querySelectorAll('.if-preset-btn').forEach(function (pBtn) {
		pBtn.addEventListener('click', function () {
			var w = document.getElementById('if-webp-q');
			var a = document.getElementById('if-avif-q');
			if (w) w.value = pBtn.getAttribute('data-webp');
			if (a) a.value = pBtn.getAttribute('data-avif');
		});
	});

	var btn = document.getElementById('eosite-if-bulk-btn');
	var prog = document.getElementById('eosite-if-progress');
	var pctEl = document.getElementById('if-progress-pct');
	var fillEl = document.getElementById('if-progress-fill');
	var stream = document.getElementById('if-conversion-stream');
	var mbEl = document.getElementById('if-total-mb');
	var filesEl = document.getElementById('if-total-files');

	if (btn) {
		btn.addEventListener('click', async function () {
			btn.disabled = true;
			prog.textContent = IFORCE_DATA.i18n.running;
			if (stream) { stream.hidden = false; stream.innerHTML = ''; }
			var page = 1;
			var total = 0;
			try {
				while (true) {
					var fd = new FormData();
					fd.append('action', 'eosite_if_bulk_step');
					fd.append('nonce', IFORCE_DATA.nonce);
					fd.append('paged', page);
					var r = await fetch(IFORGE_DATA.ajaxUrl, { method: 'POST', body: fd });
					var j = await r.json();
					if (!j.success) throw new Error((j.data && j.data.message) || 'Batch error');
					total += (j.data.processed || 0);
					var totalPages = j.data.total_pages || 1;
					var pct = Math.min(100, Math.round((page / totalPages) * 100));
					if (pctEl) pctEl.textContent = pct + '%';
					if (fillEl) fillEl.style.width = pct + '%';
					if (mbEl && typeof j.data.total_mb !== 'undefined') mbEl.innerHTML = j.data.total_mb + ' <small>MB</small>';
					if (filesEl && typeof j.data.total_files !== 'undefined') filesEl.textContent = String(j.data.total_files);

					if (stream && Array.isArray(j.data.items)) {
						j.data.items.forEach(function (it) {
							var row = document.createElement('div');
							row.className = 'if-stream-row';
							var tags = [];
							if (it.avif) tags.push('AVIF');
							if (it.webp) tags.push('WebP');
							row.innerHTML = '<span><strong>' + String(it.filename) + '</strong> (' + it.orig_kb + ' KB)</span>' +
								'<span>' + (tags.length ? tags.join('+') : 'Skipped') + ' | Saved ' + it.saved_kb + ' KB</span>';
							stream.prepend(row);
						});
					}
					prog.textContent = 'Batch ' + page + '/' + totalPages + ' (' + total + ' attachments inspected)';
					if (!j.data.has_more) break;
					page++;
				}
				prog.textContent = IFORCE_DATA.i18n.done + ' (' + total + ')';
			} catch (err) {
				prog.textContent = 'Error: ' + err.message;
			} finally {
				btn.disabled = false;
			}
		});
	}
})();
