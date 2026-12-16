(function () {
	'use strict';

	var root = document.querySelector('.eosite-lio-studio');
	if (!root) {
		return;
	}

	var cfg = typeof EOSITE_LIO_ADMIN !== 'undefined' ? EOSITE_LIO_ADMIN : { restRoot: '', nonce: '', i18n: {} };
	var i18n = cfg.i18n || {};
	var toast = document.getElementById('eosite-lio-toast');

	function t(key, fallback) {
		return (i18n && typeof i18n[key] === 'string') ? i18n[key] : fallback;
	}

	function showToast(msg) {
		if (!toast || !msg) {
			return;
		}
		toast.textContent = msg;
		toast.classList.add('is-visible');
		setTimeout(function () {
			toast.classList.remove('is-visible');
		}, 3400);
	}

	if (toast && toast.classList.contains('is-visible') && toast.textContent.trim()) {
		setTimeout(function () {
			toast.classList.remove('is-visible');
		}, 3400);
	}

	var tabs = Array.prototype.slice.call(root.querySelectorAll('.eosite-lio-tab'));
	var panes = Array.prototype.slice.call(root.querySelectorAll('.eosite-lio-tab-pane'));

	function activateTab(btn, pushHash) {
		var target = btn.getAttribute('data-tab');
		tabs.forEach(function (tabEl) {
			var active = tabEl === btn;
			tabEl.classList.toggle('is-active', active);
			tabEl.setAttribute('aria-selected', active ? 'true' : 'false');
			tabEl.setAttribute('tabindex', active ? '0' : '-1');
		});
		panes.forEach(function (p) {
			var match = p.getAttribute('data-pane') === target;
			p.classList.toggle('is-active', match);
			p.hidden = !match;
		});
		if (pushHash && target && window.history && window.history.replaceState) {
			window.history.replaceState(null, '', '#' + target);
		}
	}

	tabs.forEach(function (btn, idx) {
		btn.addEventListener('click', function () {
			activateTab(btn, true);
		});
		btn.addEventListener('keydown', function (ev) {
			if (ev.key === 'ArrowRight') {
				ev.preventDefault();
				var next = tabs[(idx + 1) % tabs.length];
				next.focus();
				activateTab(next, true);
			} else if (ev.key === 'ArrowLeft') {
				ev.preventDefault();
				var prev = tabs[(idx - 1 + tabs.length) % tabs.length];
				prev.focus();
				activateTab(prev, true);
			} else if (ev.key === 'Home') {
				ev.preventDefault();
				tabs[0].focus();
				activateTab(tabs[0], true);
			} else if (ev.key === 'End') {
				ev.preventDefault();
				tabs[tabs.length - 1].focus();
				activateTab(tabs[tabs.length - 1], true);
			}
		});
	});

	if (window.location.hash) {
		var hashTab = window.location.hash.replace('#', '');
		var matchedTab = tabs.find(function (tabEl) {
			return tabEl.getAttribute('data-tab') === hashTab;
		});
		if (matchedTab) {
			activateTab(matchedTab, false);
		}
	}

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
				showToast(t('copied', 'Copied to clipboard.'));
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
		var tpl = t('estVsJpeg', 'Estimated savings vs JPEG: ~%d%%').replace('%%', '%');
		if (webpRange && webpVal) {
			var wq = parseInt(webpRange.value, 10) || 82;
			webpVal.textContent = String(wq);
			if (webpEst) {
				var wSave = Math.max(12, Math.min(72, Math.round(92 - wq * 0.65)));
				webpEst.textContent = tpl.replace('%d', String(wSave));
			}
		}
		if (avifRange && avifVal) {
			var aq = parseInt(avifRange.value, 10) || 68;
			avifVal.textContent = String(aq);
			if (avifEst) {
				var aSave = Math.max(25, Math.min(84, Math.round(98 - aq * 0.68)));
				avifEst.textContent = tpl.replace('%d', String(aSave));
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
	var bulkModeEl = document.getElementById('eosite-lio-bulk-mode');
	var pauseBtn = document.getElementById('eosite-lio-pause-btn');
	var isBulkPaused = pauseBtn ? pauseBtn.getAttribute('data-paused') === '1' : false;
	var progEl = document.getElementById('eosite-lio-progress');
	var pctEl = document.getElementById('eosite-lio-progress-pct');
	var fillEl = document.getElementById('eosite-lio-progress-fill');
	var streamEl = document.getElementById('eosite-lio-stream');
	var mbEl = document.getElementById('eosite-lio-total-mb');
	var filesEl = document.getElementById('eosite-lio-total-files');
	var folderSubEl = document.getElementById('eosite-lio-folder-files-sub');
	var covPctEl = document.getElementById('eosite-lio-cov-pct');
	var covSubEl = document.getElementById('eosite-lio-cov-sub');
	var ringFgEl = document.getElementById('eosite-lio-ring-fg');

	async function syncPauseState(paused) {
		isBulkPaused = Boolean(paused);
		if (pauseBtn) {
			pauseBtn.setAttribute('data-paused', isBulkPaused ? '1' : '0');
			pauseBtn.textContent = isBulkPaused ? t('resumeQueue', 'Resume Queue') : t('pauseQueue', 'Pause Queue');
		}
		var pRes = await fetch(cfg.restRoot + 'bulk-pause', {
			method: 'POST',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce },
			body: JSON.stringify({ paused: isBulkPaused })
		});
		return pRes.json();
	}

	if (pauseBtn && cfg.restRoot) {
		pauseBtn.addEventListener('click', async function () {
			try {
				var pData = await syncPauseState(!isBulkPaused);
				showToast((pData && pData.message) || (isBulkPaused ? t('pausedMsg', 'Paused.') : t('resumedMsg', 'Resumed.')));
			} catch (e) {
				showToast(t('pauseErr', 'Error updating pause state.'));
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
		right.textContent = (tags.length ? tags.join(' + ') : t('originalKept', 'Original kept')) + ' | ' + t('savedPrefix', 'Saved') + ' ' + String(item.saved_kb || 0) + ' KB';

		row.appendChild(left);
		row.appendChild(right);
		streamEl.insertBefore(row, streamEl.firstChild);
	}

	function updateCoverageKpis(data) {
		if (covPctEl && typeof data.coverage_pct !== 'undefined') {
			covPctEl.textContent = String(data.coverage_pct);
			var pctUnit = document.createElement('span');
			pctUnit.textContent = '%';
			covPctEl.appendChild(pctUnit);
		}
		if (covSubEl && typeof data.optimized_library !== 'undefined' && typeof data.total_library !== 'undefined') {
			covSubEl.textContent = String(data.optimized_library) + ' / ' + String(data.total_library) + ' ' + t('attachmentsUnit', 'attachments');
		}
		if (ringFgEl && typeof data.coverage_pct !== 'undefined') {
			var dash = Math.round((data.coverage_pct / 100) * 251.3 * 10) / 10;
			ringFgEl.setAttribute('stroke-dasharray', String(dash) + ' 251.3');
		}
		if (mbEl && typeof data.total_mb !== 'undefined') {
			mbEl.textContent = String(data.total_mb);
			var unit = document.createElement('span');
			unit.textContent = '\u00A0MB';
			mbEl.appendChild(unit);
		}
		if (filesEl && typeof data.total_files !== 'undefined') {
			filesEl.textContent = String(data.total_files);
		}
	}

	if (bulkBtn && cfg.restRoot) {
		bulkBtn.addEventListener('click', async function () {
			if (tabs[0]) {
				activateTab(tabs[0], true);
			}
			bulkBtn.disabled = true;
			if (isBulkPaused) {
				try {
					await syncPauseState(false);
				} catch (e) {
					isBulkPaused = false;
				}
			}
			var mode = bulkModeEl ? bulkModeEl.value : 'unoptimized';
			if (progEl) {
				progEl.textContent = t('running', 'Optimizing Media Library batch with local codecs…');
			}
			if (streamEl) {
				streamEl.hidden = false;
				while (streamEl.firstChild) {
					streamEl.removeChild(streamEl.firstChild);
				}
			}
			var lastId = 0;
			var totalProcessed = 0;
			var initialTotal = 0;
			try {
				while (true) {
					if (isBulkPaused) {
						if (progEl) {
							progEl.textContent = t('pausedAfter', 'Paused after %d attachments. Click Resume Queue to continue.').replace('%d', String(totalProcessed));
						}
						break;
					}
					var res = await fetch(cfg.restRoot + 'bulk-step', {
						method: 'POST',
						headers: {
							'Content-Type': 'application/json',
							'X-WP-Nonce': cfg.nonce
						},
						body: JSON.stringify({ mode: mode, last_id: lastId, batch_size: 6 })
					});
					var data = await res.json();
					if (!res.ok) {
						throw new Error((data && data.message) || 'Batch failed');
					}
					if (initialTotal === 0) {
						initialTotal = Math.max(1, (data.processed || 0) + (data.remaining || 0));
					}
					totalProcessed += (data.processed || 0);
					lastId = data.next_cursor || lastId;

					var pct = data.has_more
						? Math.min(99, Math.round((totalProcessed / initialTotal) * 100))
						: 100;
					if (pctEl) {
						pctEl.textContent = pct + '%';
					}
					if (fillEl) {
						fillEl.style.width = pct + '%';
					}
					updateCoverageKpis(data);
					if (Array.isArray(data.items)) {
						data.items.forEach(appendStreamRow);
					}
					if (progEl) {
						progEl.textContent = t('batchProgress', '%1$d attachments inspected (%2$d remaining)…')
							.replace('%1$d', String(totalProcessed))
							.replace('%2$d', String(data.remaining || 0));
					}
					if (!data.has_more) {
						break;
					}
				}
				if (!isBulkPaused) {
					if (progEl) {
						progEl.textContent = t('done', 'Bulk local AVIF/WebP optimization complete.') + ' (' + totalProcessed + ')';
					}
					showToast(t('done', 'Bulk local AVIF/WebP optimization complete.'));
				}
			} catch (err) {
				if (progEl) {
					progEl.textContent = t('errorPrefix', 'Error:') + ' ' + err.message;
				}
			} finally {
				bulkBtn.disabled = false;
			}
		});
	}

	var cronToggle = document.getElementById('eosite-lio-cron-toggle');
	if (cronToggle && cfg.restRoot) {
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

	var foldersBtn = document.getElementById('eosite-lio-folders-btn');
	var foldersForce = document.getElementById('eosite-lio-folders-force');
	var foldersStatus = document.getElementById('eosite-lio-folders-status');
	if (foldersBtn && cfg.restRoot) {
		foldersBtn.addEventListener('click', async function () {
			foldersBtn.disabled = true;
			if (foldersStatus) {
				foldersStatus.textContent = t('foldersRun', 'Optimizing theme and custom wp-content image folders…');
			}
			try {
				var res = await fetch(cfg.restRoot + 'optimize-folders', {
					method: 'POST',
					headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce },
					body: JSON.stringify({ force: Boolean(foldersForce && foldersForce.checked) })
				});
				var data = await res.json();
				if (foldersStatus && data && data.message) {
					foldersStatus.textContent = data.message;
				}
				if (folderSubEl && data && typeof data.total_files !== 'undefined') {
					folderSubEl.textContent = t('folderVariants', 'Plus %d theme/folder variants').replace('%d', String(data.total_files));
				}
				if (data && data.message) {
					showToast(data.message);
				}
			} catch (err) {
				if (foldersStatus) {
					foldersStatus.textContent = t('errorPrefix', 'Error:') + ' ' + err.message;
				}
			} finally {
				foldersBtn.disabled = false;
			}
		});
	}

	// Visual Before/After Split-Slider Inspector
	var compareBtn = document.getElementById('eosite-lio-compare-btn');
	var compareOptBtn = document.getElementById('eosite-lio-compare-opt-btn');
	var compareSelect = document.getElementById('eosite-lio-compare-select');
	var compareId = document.getElementById('eosite-lio-compare-id');
	var compareResult = document.getElementById('eosite-lio-compare-result');
	var splitWrap = document.getElementById('eosite-lio-split-wrap');
	var splitStage = document.getElementById('eosite-lio-split-stage');
	var splitBefore = document.getElementById('eosite-lio-split-before');
	var splitHandle = document.getElementById('eosite-lio-split-handle');
	var imgBefore = document.getElementById('eosite-lio-img-before');
	var imgAfter = document.getElementById('eosite-lio-img-after');
	var lblBefore = document.getElementById('eosite-lio-lbl-before');
	var lblAfter = document.getElementById('eosite-lio-lbl-after');
	var splitDims = document.getElementById('eosite-lio-split-dims');
	var barsEl = document.getElementById('eosite-lio-compare-bars');
	var fmtAvifBtn = document.getElementById('eosite-lio-fmt-avif');
	var fmtWebpBtn = document.getElementById('eosite-lio-fmt-webp');
	var lastCompareData = null;
	var splitPct = 50;

	function setSplitPosition(pct) {
		splitPct = Math.max(0, Math.min(100, pct));
		if (splitBefore) {
			splitBefore.style.clipPath = 'inset(0 ' + (100 - splitPct) + '% 0 0)';
		}
		if (splitHandle) {
			splitHandle.style.left = splitPct + '%';
			splitHandle.setAttribute('aria-valuenow', String(Math.round(splitPct)));
		}
	}

	if (splitStage && splitHandle) {
		var dragging = false;
		var updateFromPointer = function (clientX) {
			var rect = splitStage.getBoundingClientRect();
			if (rect.width <= 0) {
				return;
			}
			var pct = ((clientX - rect.left) / rect.width) * 100;
			setSplitPosition(pct);
		};
		splitHandle.addEventListener('pointerdown', function (ev) {
			dragging = true;
			splitHandle.setPointerCapture(ev.pointerId);
		});
		splitStage.addEventListener('pointerdown', function (ev) {
			dragging = true;
			updateFromPointer(ev.clientX);
		});
		window.addEventListener('pointermove', function (ev) {
			if (dragging) {
				updateFromPointer(ev.clientX);
			}
		});
		window.addEventListener('pointerup', function () {
			dragging = false;
		});
		splitHandle.addEventListener('keydown', function (ev) {
			if (ev.key === 'ArrowLeft') {
				ev.preventDefault();
				setSplitPosition(splitPct - 5);
			} else if (ev.key === 'ArrowRight') {
				ev.preventDefault();
				setSplitPosition(splitPct + 5);
			} else if (ev.key === 'Home') {
				ev.preventDefault();
				setSplitPosition(0);
			} else if (ev.key === 'End') {
				ev.preventDefault();
				setSplitPosition(100);
			}
		});
	}

	function renderCompareBars(data) {
		if (!barsEl) {
			return;
		}
		while (barsEl.firstChild) {
			barsEl.removeChild(barsEl.firstChild);
		}
		var maxKb = Math.max(data.orig_kb || 1, data.webp_kb || 0, data.avif_kb || 0);
		var rows = [
			{ label: t('originalLbl', 'Original'), kb: data.orig_kb, pct: 0, isOrig: true },
			{ label: 'WebP', kb: data.webp_kb, pct: data.webp_pct, isOrig: false },
			{ label: 'AVIF', kb: data.avif_kb, pct: data.avif_pct, isOrig: false }
		];
		rows.forEach(function (r) {
			var row = document.createElement('div');
			row.className = 'eosite-lio-bar-row';
			var lbl = document.createElement('strong');
			lbl.textContent = r.label;
			var track = document.createElement('div');
			track.className = 'eosite-lio-bar-track';
			var fill = document.createElement('div');
			fill.className = 'eosite-lio-bar-fill' + (r.isOrig ? ' is-orig' : '');
			fill.style.width = r.kb !== null ? Math.max(4, Math.round((r.kb / maxKb) * 100)) + '%' : '0%';
			track.appendChild(fill);
			var val = document.createElement('span');
			val.textContent = r.kb !== null
				? (r.kb + ' KB' + (r.pct ? ' (-' + r.pct + '%)' : ''))
				: t('notBuilt', 'Not built');
			row.appendChild(lbl);
			row.appendChild(track);
			row.appendChild(val);
			barsEl.appendChild(row);
		});
	}

	function applyTargetFormat(fmt) {
		if (!lastCompareData) {
			return;
		}
		var targetUrl = fmt === 'avif' ? lastCompareData.avif_url : lastCompareData.webp_url;
		var targetKb = fmt === 'avif' ? lastCompareData.avif_kb : lastCompareData.webp_kb;
		if (!targetUrl) {
			targetUrl = lastCompareData.webp_url || lastCompareData.orig_url;
			if (lastCompareData.webp_url && fmt === 'avif') {
				fmt = 'webp';
				targetKb = lastCompareData.webp_kb;
			}
		}
		if (fmtAvifBtn) {
			fmtAvifBtn.classList.toggle('is-active', fmt === 'avif');
			fmtAvifBtn.disabled = !lastCompareData.avif_url;
		}
		if (fmtWebpBtn) {
			fmtWebpBtn.classList.toggle('is-active', fmt === 'webp');
			fmtWebpBtn.disabled = !lastCompareData.webp_url;
		}
		if (imgBefore && lastCompareData.orig_url) {
			imgBefore.src = lastCompareData.orig_url;
		}
		if (imgAfter && targetUrl) {
			imgAfter.src = targetUrl;
		}
		if (lblBefore) {
			lblBefore.textContent = t('originalLbl', 'Original') + ' (' + lastCompareData.orig_kb + ' KB)';
		}
		if (lblAfter) {
			lblAfter.textContent = targetKb !== null
				? (fmt.toUpperCase() + ' (' + targetKb + ' KB)')
				: (fmt.toUpperCase() + ' (' + t('notBuilt', 'Not built') + ')');
		}
	}

	if (fmtAvifBtn) {
		fmtAvifBtn.addEventListener('click', function () { applyTargetFormat('avif'); });
	}
	if (fmtWebpBtn) {
		fmtWebpBtn.addEventListener('click', function () { applyTargetFormat('webp'); });
	}

	async function runCompare(optimizeNow) {
		if (!cfg.restRoot || !compareResult) {
			return;
		}
		if (compareBtn) {
			compareBtn.disabled = true;
		}
		if (compareOptBtn) {
			compareOptBtn.disabled = true;
		}
		compareResult.textContent = t('comparing', 'Inspecting attachment variants…');
		try {
			var attId = compareId && compareId.value ? parseInt(compareId.value, 10) : 0;
			var res = await fetch(cfg.restRoot + 'preview-compare', {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': cfg.nonce
				},
				body: JSON.stringify({ attachment_id: attId || 0, optimize_now: Boolean(optimizeNow) })
			});
			var data = await res.json();
			if (!data || !data.found) {
				compareResult.textContent = t('noAttachments', 'No JPEG/PNG attachment found in the Media Library yet.');
				if (splitWrap) {
					splitWrap.hidden = true;
				}
			} else {
				lastCompareData = data;
				if (!data.avif_url && !data.webp_url) {
					compareResult.textContent = data.filename + ' (#' + data.attachment_id + ') — ' + t('unoptimizedHint', 'No AVIF or WebP variants built yet for this attachment — click "Optimize & Compare" to generate them.');
				} else {
					compareResult.textContent = data.filename + ' (#' + data.attachment_id + ') — ' + t('savedPrefix', 'Saved') + ': ' + data.pct_saved + '% (' + data.total_att_saved_kb + ' KB)';
				}
				if (splitDims) {
					splitDims.textContent = (data.width && data.height) ? (data.width + ' × ' + data.height + ' px') : '';
				}
				renderCompareBars(data);
				applyTargetFormat(data.avif_url ? 'avif' : 'webp');
				setSplitPosition(50);
				if (splitWrap) {
					splitWrap.hidden = false;
				}
			}
		} catch (err) {
			compareResult.textContent = t('errorPrefix', 'Error:') + ' ' + err.message;
		} finally {
			if (compareBtn) {
				compareBtn.disabled = false;
			}
			if (compareOptBtn) {
				compareOptBtn.disabled = false;
			}
		}
	}

	if (compareSelect && compareId) {
		compareSelect.addEventListener('change', function () {
			if (compareSelect.value) {
				compareId.value = compareSelect.value;
				runCompare(false);
			}
		});
	}
	if (compareBtn) {
		compareBtn.addEventListener('click', function () { runCompare(false); });
	}
	if (compareOptBtn) {
		compareOptBtn.addEventListener('click', function () { runCompare(true); });
	}

	// Core Web Vitals Audit
	var auditBtn = document.getElementById('eosite-lio-audit-btn');
	var auditSummary = document.getElementById('eosite-lio-audit-summary');
	var auditWrap = document.getElementById('eosite-lio-audit-table-wrap');
	var auditBody = document.getElementById('eosite-lio-audit-tbody');
	if (auditBtn && cfg.restRoot) {
		auditBtn.addEventListener('click', async function () {
			auditBtn.disabled = true;
			if (auditSummary) {
				auditSummary.textContent = t('auditing', 'Auditing front-page HTML for Core Web Vitals…');
			}
			try {
				var res = await fetch(cfg.restRoot + 'audit-cwv', {
					method: 'POST',
					headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce },
					body: JSON.stringify({})
				});
				var data = await res.json();
				if (auditSummary) {
					auditSummary.textContent = t('cwvScore', 'CWV Image Readiness Score') + ': ' + data.score + '/100 | '
						+ t('imagesLbl', 'Images') + ': ' + data.total_images + ' | '
						+ t('nextGenLbl', 'Next-Gen Ready') + ': ' + data.nextgen_ready + ' | '
						+ t('missingDimsLbl', 'Missing Dimensions') + ': ' + data.missing_dimensions + ' | '
						+ t('heroPriorityLbl', 'Hero fetchpriority="high"') + ': ' + (data.hero_has_fetchpriority ? t('yesLbl', 'Yes') : t('noLbl', 'No'));
				}
				if (auditBody && auditWrap) {
					while (auditBody.firstChild) {
						auditBody.removeChild(auditBody.firstChild);
					}
					if (Array.isArray(data.items) && data.items.length > 0) {
						data.items.forEach(function (item) {
							var tr = document.createElement('tr');
							var tdImg = document.createElement('td');
							tdImg.textContent = String(item.src || '') + (item.is_hero ? ' (Hero)' : '');
							var tdNg = document.createElement('td');
							tdNg.textContent = item.nextgen ? 'AVIF/WebP' : t('originalLbl', 'Original');
							var tdDim = document.createElement('td');
							tdDim.textContent = item.has_dims ? t('setLbl', 'Set') : t('missingLbl', 'Missing');
							var tdNote = document.createElement('td');
							var pill = document.createElement('span');
							pill.className = 'eosite-lio-codec ' + (item.ok ? 'is-on' : 'is-warn');
							pill.textContent = String(item.note || '');
							tdNote.appendChild(pill);
							tr.appendChild(tdImg);
							tr.appendChild(tdNg);
							tr.appendChild(tdDim);
							tr.appendChild(tdNote);
							auditBody.appendChild(tr);
						});
						auditWrap.hidden = false;
					} else {
						auditWrap.hidden = true;
					}
				}
			} catch (err) {
				if (auditSummary) {
					auditSummary.textContent = t('errorPrefix', 'Error:') + ' ' + err.message;
				}
			} finally {
				auditBtn.disabled = false;
			}
		});
	}

	// 1-Click uploads/.htaccess Toggle
	var htaccessBtn = document.getElementById('eosite-lio-htaccess-btn');
	var htaccessBadge = document.getElementById('eosite-lio-htaccess-badge');
	var htaccessStatus = document.getElementById('eosite-lio-htaccess-status');
	if (htaccessBtn && cfg.restRoot) {
		htaccessBtn.addEventListener('click', async function () {
			var nextEnable = htaccessBtn.getAttribute('data-enabled') !== '1';
			htaccessBtn.disabled = true;
			try {
				var res = await fetch(cfg.restRoot + 'htaccess-toggle', {
					method: 'POST',
					headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce },
					body: JSON.stringify({ enabled: nextEnable })
				});
				var data = await res.json();
				var active = Boolean(data && data.enabled);
				htaccessBtn.setAttribute('data-enabled', active ? '1' : '0');
				htaccessBtn.textContent = active
					? t('disableHtaccess', 'Disable Uploads .htaccess Rules')
					: t('enableHtaccess', 'Enable Uploads .htaccess Rules');
				if (htaccessBadge) {
					htaccessBadge.classList.toggle('is-on', active);
					htaccessBadge.classList.toggle('is-off', !active);
					htaccessBadge.textContent = active ? t('activeLbl', 'Active') : t('inactiveLbl', 'Inactive');
				}
				if (htaccessStatus && data && data.message) {
					htaccessStatus.textContent = data.message;
				}
				if (data && data.message) {
					showToast(data.message);
				}
			} catch (err) {
				showToast(t('errorPrefix', 'Error:') + ' ' + err.message);
			} finally {
				htaccessBtn.disabled = false;
			}
		});
	}

	// Recalculate Disk Stats
	var recountBtn = document.getElementById('eosite-lio-recount-btn');
	var recountStatus = document.getElementById('eosite-lio-recount-status');
	if (recountBtn && cfg.restRoot) {
		recountBtn.addEventListener('click', async function () {
			recountBtn.disabled = true;
			if (recountStatus) {
				recountStatus.textContent = t('recounting', 'Recalculating exact disk-verified statistics…');
			}
			try {
				var res = await fetch(cfg.restRoot + 'recount-stats', {
					method: 'POST',
					headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce },
					body: JSON.stringify({})
				});
				var data = await res.json();
				updateCoverageKpis(data);
				if (recountStatus && data && data.message) {
					recountStatus.textContent = data.message;
				}
				if (data && data.message) {
					showToast(data.message);
				}
			} catch (err) {
				if (recountStatus) {
					recountStatus.textContent = t('errorPrefix', 'Error:') + ' ' + err.message;
				}
			} finally {
				recountBtn.disabled = false;
			}
		});
	}

	// Inline Two-Step Destructive Confirmation for Revert All
	var revertBtn = document.getElementById('eosite-lio-revert-btn');
	var revertConfirm = document.getElementById('eosite-lio-revert-confirm');
	var revertYes = document.getElementById('eosite-lio-revert-yes');
	var revertNo = document.getElementById('eosite-lio-revert-no');
	var revertStatus = document.getElementById('eosite-lio-revert-status');

	if (revertBtn && revertConfirm) {
		revertBtn.addEventListener('click', function () {
			revertConfirm.hidden = false;
			if (revertYes) {
				revertYes.focus();
			}
		});
	}
	if (revertNo && revertConfirm) {
		revertNo.addEventListener('click', function () {
			revertConfirm.hidden = true;
			if (revertBtn) {
				revertBtn.focus();
			}
		});
	}
	if (revertYes && cfg.restRoot) {
		revertYes.addEventListener('click', async function () {
			revertYes.disabled = true;
			if (revertBtn) {
				revertBtn.disabled = true;
			}
			if (revertStatus) {
				revertStatus.textContent = t('reverting', 'Removing generated AVIF/WebP siblings safely…');
			}
			var totalRemoved = 0;
			var lastData = null;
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
					lastData = data;
					totalRemoved += (data.reverted_files || 0);
					if (!data.has_more) {
						break;
					}
				}
				if (lastData) {
					updateCoverageKpis(lastData);
				}
				if (revertStatus) {
					revertStatus.textContent = t('reverted', 'All generated AVIF/WebP variants removed. Originals intact.') + ' (' + totalRemoved + ' ' + t('filesDeleted', 'files deleted') + ')';
				}
				if (revertConfirm) {
					revertConfirm.hidden = true;
				}
				showToast(t('reverted', 'All generated AVIF/WebP variants removed. Originals intact.'));
			} finally {
				revertYes.disabled = false;
				if (revertBtn) {
					revertBtn.disabled = false;
				}
			}
		});
	}

	var orphanBtn = document.getElementById('eosite-lio-cleanup-orphans-btn');
	var orphanStatus = document.getElementById('eosite-lio-orphan-status');
	if (orphanBtn && cfg.restRoot) {
		orphanBtn.addEventListener('click', async function () {
			orphanBtn.disabled = true;
			if (orphanStatus) {
				orphanStatus.textContent = t('cleaning', 'Scanning uploads for orphaned AVIF/WebP files…');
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
					orphanStatus.textContent = msg + (data && typeof data.reclaimed_kb !== 'undefined' ? ' (' + data.reclaimed_kb + ' ' + t('freedKb', 'KB freed') + ')' : '');
				}
				showToast(msg);
			} catch (err) {
				if (orphanStatus) {
					orphanStatus.textContent = t('errorPrefix', 'Error:') + ' ' + err.message;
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

	if (exportBtn && cfg.restRoot) {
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
				a.download = 'eosite-local-image-optimizer-blueprint.json';
				document.body.appendChild(a);
				a.click();
				a.remove();
				URL.revokeObjectURL(url);
				showToast(t('blueprintSaved', 'Blueprint exported.'));
			} finally {
				exportBtn.disabled = false;
			}
		});
	}

	if (importBtn && importArea && cfg.restRoot) {
		importBtn.addEventListener('click', async function () {
			var parsed;
			try {
				parsed = JSON.parse(importArea.value || '{}');
			} catch (e) {
				showToast(t('blueprintErr', 'Invalid JSON blueprint payload.'));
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
					bpStatus.textContent = data.message || t('blueprintLoaded', 'Blueprint imported.');
				}
				showToast(data.message || t('blueprintLoaded', 'Blueprint imported.'));
				setTimeout(function () { window.location.reload(); }, 600);
			} catch (err) {
				if (bpStatus) {
					bpStatus.textContent = t('errorPrefix', 'Error:') + ' ' + err.message;
				}
			} finally {
				importBtn.disabled = false;
			}
		});
	}
})();
