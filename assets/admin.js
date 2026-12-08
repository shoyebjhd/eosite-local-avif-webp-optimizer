(function () {
	'use strict';

	var root = document.querySelector('.eosite-lio-studio');
	if (!root) {
		return;
	}

	var cfg = typeof EOSITE_LIO_ADMIN !== 'undefined' ? EOSITE_LIO_ADMIN : null;
	var toast = document.getElementById('eosite-lio-toast');

	function showToast(msg) {
		if (!toast || !msg) {
			return;
		}
		toast.textContent = msg;
		toast.classList.add('is-visible');
		setTimeout(function () {
			toast.classList.remove('is-visible');
		}, 3200);
	}

	if (toast && toast.classList.contains('is-visible') && toast.textContent.trim()) {
		setTimeout(function () {
			toast.classList.remove('is-visible');
		}, 3400);
	}

	var tabs = Array.prototype.slice.call(root.querySelectorAll('.eosite-lio-tab'));
	var panes = Array.prototype.slice.call(root.querySelectorAll('.eosite-lio-tab-pane'));

	function activateTab(btn) {
		var target = btn.getAttribute('data-tab');
		tabs.forEach(function (t) {
			var active = t === btn;
			t.classList.toggle('is-active', active);
			t.setAttribute('aria-selected', active ? 'true' : 'false');
		});
		panes.forEach(function (p) {
			p.classList.toggle('is-active', p.getAttribute('data-pane') === target);
		});
	}

	tabs.forEach(function (btn, idx) {
		btn.addEventListener('click', function () {
			activateTab(btn);
		});
		btn.addEventListener('keydown', function (ev) {
			if (ev.key === 'ArrowRight') {
				var next = tabs[(idx + 1) % tabs.length];
				next.focus();
				activateTab(next);
			} else if (ev.key === 'ArrowLeft') {
				var prev = tabs[(idx - 1 + tabs.length) % tabs.length];
				prev.focus();
				activateTab(prev);
			}
		});
	});

	root.querySelectorAll('.eosite-lio-copy-btn').forEach(function (btn) {
		btn.addEventListener('click', function () {
			if (!navigator.clipboard) {
				return;
			}
			var targetId = btn.getAttribute('data-copy-target');
			var el = targetId ? document.getElementById(targetId) : null;
			if (!el) {
				return;
			}
			navigator.clipboard.writeText(el.textContent || '').then(function () {
				showToast(cfg ? cfg.i18n.copied : 'Copied.');
			});
		});
	});

	var webpRange = document.getElementById('eosite-lio-webp-q');
	var avifRange = document.getElementById('eosite-lio-avif-q');
	var webpVal = document.getElementById('eosite-lio-webp-val');
	var avifVal = document.getElementById('eosite-lio-avif-val');
	var webpEst = document.getElementById('eosite-lio-webp-est');
	var avifEst = document.getElementById('eosite-lio-avif-est');

	function updateQualityEstimate() {
		if (webpRange && webpVal) {
			var wq = parseInt(webpRange.value, 10) || 82;
			webpVal.textContent = String(wq);
			if (webpEst) {
				var wSave = Math.max(12, Math.min(72, Math.round(92 - wq * 0.65)));
				webpEst.textContent = 'Estimated savings vs JPEG: ~' + wSave + '%';
			}
		}
		if (avifRange && avifVal) {
			var aq = parseInt(avifRange.value, 10) || 68;
			avifVal.textContent = String(aq);
			if (avifEst) {
				var aSave = Math.max(25, Math.min(84, Math.round(98 - aq * 0.68)));
				avifEst.textContent = 'Estimated savings vs JPEG: ~' + aSave + '%';
			}
		}
	}

	if (webpRange) {
		webpRange.addEventListener('input', updateQualityEstimate);
	}
	if (avifRange) {
		avifRange.addEventListener('input', updateQualityEstimate);
	}
	updateQualityEstimate();

	root.querySelectorAll('.eosite-lio-preset-btn').forEach(function (pBtn) {
		pBtn.addEventListener('click', function () {
			if (webpRange) {
				webpRange.value = pBtn.getAttribute('data-webp') || '82';
			}
			if (avifRange) {
				avifRange.value = pBtn.getAttribute('data-avif') || '68';
			}
			updateQualityEstimate();
		});
	});

	var bulkBtn = document.getElementById('eosite-lio-bulk-btn');
	var pauseBtn = document.getElementById('eosite-lio-pause-btn');
	var isBulkPaused = pauseBtn ? pauseBtn.getAttribute('data-paused') === '1' : false;
	var progEl = document.getElementById('eosite-lio-progress');
	var pctEl = document.getElementById('eosite-lio-progress-pct');
	var fillEl = document.getElementById('eosite-lio-progress-fill');
	var streamEl = document.getElementById('eosite-lio-stream');
	var mbEl = document.getElementById('eosite-lio-total-mb');
	var filesEl = document.getElementById('eosite-lio-total-files');

	if (pauseBtn && cfg) {
		pauseBtn.addEventListener('click', async function () {
			isBulkPaused = !isBulkPaused;
			pauseBtn.setAttribute('data-paused', isBulkPaused ? '1' : '0');
			pauseBtn.textContent = isBulkPaused ? 'Resume Bulk Queue' : 'Pause Queue';
			try {
				var pRes = await fetch(cfg.restRoot + 'bulk-pause', {
					method: 'POST',
					headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce },
					body: JSON.stringify({ paused: isBulkPaused })
				});
				var pData = await pRes.json();
				showToast((pData && pData.message) || (isBulkPaused ? 'Paused.' : 'Resumed.'));
			} catch (e) {
				showToast('Error updating pause state.');
			}
		});
	}

	function appendStreamRow(item) {
		if (!streamEl) {
			return;
		}
		var row = document.createElement('div');
		row.className = 'eosite-lio-stream-row';

		var left = document.createElement('span');
		var strong = document.createElement('strong');
		strong.textContent = String(item.filename || '');
		left.appendChild(strong);
		left.appendChild(document.createTextNode(' (' + String(item.orig_kb || 0) + ' KB)'));

		var tags = [];
		if (item.avif) {
			tags.push('AVIF');
		}
		if (item.webp) {
			tags.push('WebP');
		}
		var right = document.createElement('span');
		right.textContent = (tags.length ? tags.join(' + ') : 'Original kept') + ' | Saved ' + String(item.saved_kb || 0) + ' KB';

		row.appendChild(left);
		row.appendChild(right);
		streamEl.insertBefore(row, streamEl.firstChild);
	}

	if (bulkBtn && cfg) {
		bulkBtn.addEventListener('click', async function () {
			if (tabs[0]) {
				activateTab(tabs[0]);
			}
			bulkBtn.disabled = true;
			if (progEl) {
				progEl.textContent = cfg.i18n.running;
			}
			if (streamEl) {
				streamEl.hidden = false;
				while (streamEl.firstChild) {
					streamEl.removeChild(streamEl.firstChild);
				}
			}
			var page = 1;
			var total = 0;
			try {
				while (true) {
					if (isBulkPaused) {
						if (progEl) {
							progEl.textContent = 'Paused at batch ' + page + ' (' + total + ' attachments inspected). Click Resume to continue.';
						}
						break;
					}
					var res = await fetch(cfg.restRoot + 'bulk-step', {
						method: 'POST',
						headers: {
							'Content-Type': 'application/json',
							'X-WP-Nonce': cfg.nonce
						},
						body: JSON.stringify({ paged: page })
					});
					var data = await res.json();
					if (!res.ok) {
						throw new Error(data.message || 'Batch failed');
					}
					total += (data.processed || 0);
					var totalPages = data.total_pages || 1;
					var pct = Math.min(100, Math.round((page / totalPages) * 100));
					if (pctEl) {
						pctEl.textContent = pct + '%';
					}
					if (fillEl) {
						fillEl.style.width = pct + '%';
					}
					if (mbEl && typeof data.total_mb !== 'undefined') {
						mbEl.textContent = String(data.total_mb);
						var unit = document.createElement('span');
						unit.textContent = ' MB';
						mbEl.appendChild(unit);
					}
					if (filesEl && typeof data.total_files !== 'undefined') {
						filesEl.textContent = String(data.total_files);
					}
					if (Array.isArray(data.items)) {
						data.items.forEach(appendStreamRow);
					}
					if (progEl) {
						progEl.textContent = 'Batch ' + page + '/' + totalPages + ' (' + total + ' attachments inspected)';
					}
					if (!data.has_more) {
						break;
					}
					page++;
				}
				if (progEl) {
					progEl.textContent = cfg.i18n.done + ' (' + total + ')';
				}
				showToast(cfg.i18n.done);
			} catch (err) {
				if (progEl) {
					progEl.textContent = 'Error: ' + err.message;
				}
			} finally {
				bulkBtn.disabled = false;
			}
		});
	}

	var cronToggle = document.getElementById('eosite-lio-cron-toggle');
	if (cronToggle && cfg) {
		cronToggle.addEventListener('change', async function () {
			var res = await fetch(cfg.restRoot + 'toggle-cron', {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': cfg.nonce
				},
				body: JSON.stringify({ enabled: cronToggle.checked ? 1 : 0 })
			});
			var data = await res.json();
			if (data && data.message) {
				showToast(data.message);
			}
		});
	}

	var revertBtn = document.getElementById('eosite-lio-revert-btn');
	var revertStatus = document.getElementById('eosite-lio-revert-status');
	var compareBtn = document.getElementById('eosite-lio-compare-btn');
	var compareId = document.getElementById('eosite-lio-compare-id');
	var compareResult = document.getElementById('eosite-lio-compare-result');

	if (compareBtn && compareResult && cfg) {
		compareBtn.addEventListener('click', async function () {
			compareBtn.disabled = true;
			compareResult.textContent = 'Comparing local file variants...';
			try {
				var attId = compareId && compareId.value ? parseInt(compareId.value, 10) : 0;
				var res = await fetch(cfg.restRoot + 'preview-compare', {
					method: 'POST',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': cfg.nonce
					},
					body: JSON.stringify({ attachment_id: attId || 0 })
				});
				var data = await res.json();
				if (!data || !data.found) {
					compareResult.textContent = 'No JPEG/PNG attachment found for comparison yet.';
				} else {
					var parts = [
						data.filename + ' (#' + data.attachment_id + ')',
						'Original: ' + data.orig_kb + ' KB',
						'WebP: ' + (data.webp_kb !== null ? data.webp_kb + ' KB' : 'n/a'),
						'AVIF: ' + (data.avif_kb !== null ? data.avif_kb + ' KB' : 'n/a'),
						'Savings: ' + data.pct_saved + '%'
					];
					compareResult.textContent = parts.join(' | ');
				}
			} catch (err) {
				compareResult.textContent = 'Error: ' + err.message;
			} finally {
				compareBtn.disabled = false;
			}
		});
	}
	if (revertBtn && cfg) {
		revertBtn.addEventListener('click', async function () {
			if (!window.confirm(cfg.i18n.confirmRevert)) {
				return;
			}
			revertBtn.disabled = true;
			if (revertStatus) {
				revertStatus.textContent = cfg.i18n.reverting;
			}
			var totalRemoved = 0;
			try {
				while (true) {
					var res = await fetch(cfg.restRoot + 'revert-all', {
						method: 'POST',
						headers: {
							'Content-Type': 'application/json',
							'X-WP-Nonce': cfg.nonce
						},
						body: JSON.stringify({ paged: 1 })
					});
					var data = await res.json();
					totalRemoved += (data.reverted_files || 0);
					if (!data.has_more) {
						break;
					}
				}
				if (revertStatus) {
					revertStatus.textContent = cfg.i18n.reverted + ' (' + totalRemoved + ' files deleted)';
				}
				showToast(cfg.i18n.reverted);
			} finally {
				revertBtn.disabled = false;
			}
		});
	}

	var orphanBtn = document.getElementById('eosite-lio-cleanup-orphans-btn');
	var orphanStatus = document.getElementById('eosite-lio-orphan-status');
	if (orphanBtn && cfg) {
		orphanBtn.addEventListener('click', async function () {
			orphanBtn.disabled = true;
			if (orphanStatus) {
				orphanStatus.textContent = cfg.i18n.cleaning || 'Scanning...';
			}
			try {
				var res = await fetch(cfg.restRoot + 'cleanup-orphans', {
					method: 'POST',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': cfg.nonce
					},
					body: JSON.stringify({})
				});
				var data = await res.json();
				var msg = (data && data.message) ? data.message : 'Orphan cleanup finished.';
				if (orphanStatus) {
					orphanStatus.textContent = msg + (data && typeof data.reclaimed_kb !== 'undefined' ? ' (' + data.reclaimed_kb + ' KB freed)' : '');
				}
				showToast(msg);
			} catch (err) {
				if (orphanStatus) {
					orphanStatus.textContent = 'Error: ' + err.message;
				}
			} finally {
				orphanBtn.disabled = false;
			}
		});
	}

	var exportBtn = document.getElementById('eosite-lio-export-btn');
	var importBtn = document.getElementById('eosite-lio-import-btn');
	var importArea = document.getElementById('eosite-lio-import-json');
	var bpStatus = document.getElementById('eosite-lio-blueprint-status');

	if (exportBtn && cfg) {
		exportBtn.addEventListener('click', async function () {
			exportBtn.disabled = true;
			try {
				var res = await fetch(cfg.restRoot + 'blueprint', {
					method: 'GET',
					headers: { 'X-WP-Nonce': cfg.nonce }
				});
				var data = await res.json();
				var json = JSON.stringify(data, null, 2);
				if (importArea) {
					importArea.value = json;
				}
				var blob = new Blob([json], { type: 'application/json' });
				var url = URL.createObjectURL(blob);
				var a = document.createElement('a');
				a.href = url;
				a.download = 'imageforge-blueprint.json';
				document.body.appendChild(a);
				a.click();
				a.remove();
				URL.revokeObjectURL(url);
				showToast('Blueprint exported.');
			} finally {
				exportBtn.disabled = false;
			}
		});
	}

	if (importBtn && importArea && cfg) {
		importBtn.addEventListener('click', async function () {
			var parsed;
			try {
				parsed = JSON.parse(importArea.value || '{}');
			} catch (e) {
				showToast(cfg.i18n.blueprintErr || 'Invalid JSON.');
				return;
			}
			importBtn.disabled = true;
			try {
				var res = await fetch(cfg.restRoot + 'blueprint', {
					method: 'POST',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': cfg.nonce
					},
					body: JSON.stringify(parsed)
				});
				var data = await res.json();
				if (!res.ok) {
					throw new Error((data && data.message) || 'Import failed');
				}
				if (bpStatus) {
					bpStatus.textContent = data.message || 'Imported.';
				}
				showToast(data.message || 'Blueprint imported.');
				setTimeout(function () { window.location.reload(); }, 600);
			} catch (err) {
				if (bpStatus) {
					bpStatus.textContent = 'Error: ' + err.message;
				}
			} finally {
				importBtn.disabled = false;
			}
		});
	}
})();
