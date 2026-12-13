/**
 * iZebra.pl — Generator wizytówek online (Frontend Canvas 72 DPI + Ochrona przed zrzutem ekranu + AI)
 */
(function () {
	'use strict';

	const root = document.getElementById('iz-cg-app');
	if (!root || typeof window.IZ_CARD_GEN === 'undefined') {
		return;
	}

	const CFG = window.IZ_CARD_GEN;

	// Wymiary 96x56 mm przy 72 DPI = 272 x 159 px (celowo niska rozdzielczość podglądu!)
	const W = 272;
	const H = 159;
	const BLEED = 8.5; // 3 mm przy 72 DPI
	const SAFE = 19.8; // 7 mm od krawędzi brutto (3 mm spad + 4 mm strefa bezpieczna)
	const SCALE_FROM_300 = W / 1134; // Przelicznik 1:1 ze współrzędnych produkcyjnych 300 DPI

	const state = {
		company: 'Studio Urody Lumina',
		fullname: 'Anna Kowalska',
		role: 'Kosmetolog & Właścicielka',
		phone: '+48 504 444 498',
		email: 'kontakt@lumina-studio.pl',
		website: 'www.lumina-studio.pl',
		address: 'ul. Mokotowska 42, 00-543 Warszawa',
		tagline: '',
		sides: 'single',
		layout: 'minimal-split',
		fontPair: 'sans-modern',
		backPattern: 'top-bar',
		bgFront: '#FFFFFF',
		bgBack: '#0F172A',
		accent: '#00A8B5',
		textPrimary: '#111827',
		textSecondary: '#4B5563',
		textBack: '#FFFFFF',
		showIcons: true,
		removeLogoBg: true,
		logoOrigImg: null,
		logoImg: null,
		logoPngData: ''
	};

	// Elementy DOM
	const el = {
		aiPrompt: document.getElementById('iz-cg-ai-prompt'),
		aiBtn: document.getElementById('iz-cg-ai-btn'),
		aiQuota: document.getElementById('iz-cg-ai-quota'),
		aiStatus: document.getElementById('iz-cg-ai-status'),
		proposals: document.getElementById('iz-cg-proposals'),
		company: document.getElementById('iz-cg-company'),
		fullname: document.getElementById('iz-cg-fullname'),
		role: document.getElementById('iz-cg-role'),
		phone: document.getElementById('iz-cg-phone'),
		email: document.getElementById('iz-cg-email'),
		website: document.getElementById('iz-cg-website'),
		address: document.getElementById('iz-cg-address'),
		logoInput: document.getElementById('iz-cg-logo'),
		logoClear: document.getElementById('iz-cg-logo-clear'),
		logoHint: document.getElementById('iz-cg-logo-hint'),
		logoRemoveBg: document.getElementById('iz-cg-logo-remove-bg'),
		showIcons: document.getElementById('iz-cg-show-icons'),
		bgFront: document.getElementById('iz-cg-bg-front'),
		accent: document.getElementById('iz-cg-accent'),
		textPrimary: document.getElementById('iz-cg-text-primary'),
		bgBack: document.getElementById('iz-cg-bg-back'),
		templates: document.getElementById('iz-cg-templates'),
		canvasFront: document.getElementById('iz-cg-canvas-front'),
		canvasBack: document.getElementById('iz-cg-canvas-back'),
		backWrap: document.getElementById('iz-cg-back-wrap'),
		protectedStage: document.getElementById('iz-cg-protected-stage'),
		stageCards: document.getElementById('iz-cg-stage-cards'),
		blurOverlay: document.getElementById('iz-cg-blur-overlay'),
		restoreBtn: document.getElementById('iz-cg-restore-btn'),
		orderBtn: document.getElementById('iz-cg-order-btn'),
		orderStatus: document.getElementById('iz-cg-order-status')
	};

	const ctxFront = el.canvasFront ? el.canvasFront.getContext('2d') : null;
	const ctxBack = el.canvasBack ? el.canvasBack.getContext('2d') : null;

	function hexToRgba(hex, alpha) {
		const clean = (hex || '#00A8B5').replace('#', '');
		if (clean.length !== 6) {
			return 'rgba(0,168,181,' + alpha + ')';
		}
		const r = parseInt(clean.slice(0, 2), 16);
		const g = parseInt(clean.slice(2, 4), 16);
		const b = parseInt(clean.slice(4, 6), 16);
		return 'rgba(' + r + ',' + g + ',' + b + ',' + alpha + ')';
	}

	function getFontFamily(pair) {
		if (pair === 'serif-luxury') {
			return 'Georgia, "Times New Roman", serif';
		}
		if (pair === 'geometric-tech') {
			return '"Trebuchet MS", "Segoe UI", Arial, sans-serif';
		}
		return '-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif';
	}

	/**
	 * Rysuje tekst z automatycznym skalowaniem rozmiaru czcionki w dół, jeśli tekst przekroczyłby maxW.
	 */
	function drawTextFit(ctx, text, x, y, maxW, sizePx, weight, ff, align) {
		const str = (text || '').trim();
		if (!str) return;
		let px = sizePx;
		ctx.textAlign = align || 'left';
		ctx.textBaseline = 'alphabetic';
		ctx.font = weight + ' ' + px.toFixed(1) + 'px ' + ff;
		const measured = ctx.measureText(str).width;
		if (maxW > 20 && measured > maxW) {
			px = Math.max(4.5, px * (maxW / measured));
			ctx.font = weight + ' ' + px.toFixed(1) + 'px ' + ff;
		}
		ctx.fillText(str, x, y);
	}

	/**
	 * Wektorowe ikonki kontaktowe w kolorze akcentu (słuchawka, koperta, globus, pinezka).
	 */
	function drawContactIcon(ctx, type, cx, cy, color, bgColor) {
		ctx.save();
		ctx.strokeStyle = color;
		ctx.fillStyle = color;
		ctx.lineWidth = 0.9;
		ctx.lineCap = 'round';
		ctx.lineJoin = 'round';

		if (type === 'phone') {
			ctx.beginPath();
			ctx.arc(cx + 0.8, cy - 0.8, 2.8, Math.PI * 0.55, Math.PI * 0.98);
			ctx.stroke();
			ctx.beginPath();
			ctx.arc(cx - 1.6, cy - 2.0, 1.0, 0, Math.PI * 2);
			ctx.arc(cx + 1.8, cy + 1.6, 1.0, 0, Math.PI * 2);
			ctx.fill();
			ctx.beginPath();
			ctx.moveTo(cx - 1.4, cy - 1.2);
			ctx.lineTo(cx + 1.2, cy + 1.4);
			ctx.stroke();
		} else if (type === 'email') {
			ctx.strokeRect(cx - 2.8, cy - 1.9, 5.6, 3.8);
			ctx.beginPath();
			ctx.moveTo(cx - 2.8, cy - 1.9);
			ctx.lineTo(cx, cy + 0.3);
			ctx.lineTo(cx + 2.8, cy - 1.9);
			ctx.stroke();
		} else if (type === 'website') {
			ctx.beginPath();
			ctx.arc(cx, cy, 2.6, 0, Math.PI * 2);
			ctx.stroke();
			ctx.beginPath();
			ctx.ellipse(cx, cy, 1.2, 2.6, 0, 0, Math.PI * 2);
			ctx.stroke();
			ctx.beginPath();
			ctx.moveTo(cx - 2.6, cy);
			ctx.lineTo(cx + 2.6, cy);
			ctx.stroke();
		} else if (type === 'address') {
			ctx.beginPath();
			ctx.arc(cx, cy - 1.0, 1.9, 0, Math.PI * 2);
			ctx.fill();
			ctx.beginPath();
			ctx.moveTo(cx - 1.7, cy - 0.2);
			ctx.lineTo(cx + 1.7, cy - 0.2);
			ctx.lineTo(cx, cy + 2.9);
			ctx.closePath();
			ctx.fill();
			ctx.fillStyle = bgColor;
			ctx.beginPath();
			ctx.arc(cx, cy - 1.0, 0.75, 0, Math.PI * 2);
			ctx.fill();
		}

		ctx.restore();
	}

	/**
	 * Przetwarza wgrane logo na offscreen canvas (opcjonalne usuwanie jasnego/białego tła R,G,B > 240).
	 */
	function rebuildProcessedLogo() {
		if (!state.logoOrigImg) {
			state.logoImg = null;
			state.logoPngData = '';
			return;
		}
		const img = state.logoOrigImg;
		const maxDim = 700;
		const ratio = Math.min(1, maxDim / Math.max(img.width || 1, img.height || 1));
		const off = document.createElement('canvas');
		off.width = Math.max(1, Math.round((img.width || 300) * ratio));
		off.height = Math.max(1, Math.round((img.height || 300) * ratio));
		const octx = off.getContext('2d');
		octx.clearRect(0, 0, off.width, off.height);
		octx.drawImage(img, 0, 0, off.width, off.height);

		if (state.removeLogoBg) {
			try {
				const imgData = octx.getImageData(0, 0, off.width, off.height);
				const d = imgData.data;
				for (let i = 0; i < d.length; i += 4) {
					const r = d[i];
					const g = d[i + 1];
					const b = d[i + 2];
					const a = d[i + 3];
					if (a === 0) continue;
					if (r > 240 && g > 240 && b > 240) {
						d[i + 3] = 0;
					} else if (r > 226 && g > 226 && b > 226) {
						const minC = Math.min(r, g, b);
						const fade = (minC - 226) / 15;
						d[i + 3] = Math.round(a * (1 - fade));
					}
				}
				octx.putImageData(imgData, 0, 0);
			} catch (err) {
				// Ignore tainted canvas errors if any
			}
		}

		state.logoImg = off;
		try {
			state.logoPngData = off.toDataURL('image/png');
		} catch (err) {
			state.logoPngData = '';
		}
	}

	function drawTrimGuide(ctx) {
		ctx.save();
		ctx.strokeStyle = 'rgba(0, 168, 181, 0.55)';
		ctx.lineWidth = 0.75;
		ctx.setLineDash([3, 3]);
		ctx.strokeRect(BLEED, BLEED, W - BLEED * 2, H - BLEED * 2);
		ctx.restore();
	}

	/**
	 * Gęsta, półprzezroczysta siatka znaku wodnego iZebra.pl – PODGLĄD przechodząca przez tekst i grafikę.
	 */
	function drawWatermarkGrid(ctx) {
		const text = CFG.watermarkTxt || 'iZebra.pl – PODGLĄD';
		ctx.save();
		ctx.translate(W / 2, H / 2);
		ctx.rotate((-26 * Math.PI) / 180);
		ctx.font = '700 10px -apple-system, BlinkMacSystemFont, "Segoe UI", Arial, sans-serif';
		ctx.textAlign = 'center';
		ctx.textBaseline = 'middle';

		for (let y = -H; y <= H; y += 26) {
			for (let x = -W; x <= W; x += 108) {
				const offsetX = ((Math.round(y / 26) % 2) === 0) ? 0 : 54;
				ctx.fillStyle = 'rgba(255, 255, 255, 0.34)';
				ctx.fillText(text, x + offsetX + 0.6, y + 0.6);
				ctx.fillStyle = 'rgba(15, 23, 42, 0.28)';
				ctx.fillText(text, x + offsetX, y);
			}
		}
		ctx.restore();
	}

	function renderFront() {
		if (!ctxFront) return;
		const ctx = ctxFront;
		const s = SCALE_FROM_300;
		const ff = getFontFamily(state.fontPair);

		ctx.clearRect(0, 0, W, H);
		ctx.fillStyle = state.bgFront;
		ctx.fillRect(0, 0, W, H);

		const softAccent = hexToRgba(state.accent, 0.16);

		// Wektorowe tło wg wybranego układu — BEZ ramek obwodowych (wyłącznie pasek przy 1 krawędzi ze spadem 3 mm)
		if (state.layout === 'minimal-split') {
			ctx.fillStyle = state.accent;
			ctx.fillRect(0, 0, 310 * s, H);
			ctx.fillStyle = softAccent;
			ctx.fillRect(310 * s, 0, 10 * s, H);
		} else if (state.layout === 'luxury-edge') {
			// Pasek przy prawej krawędzi wyciągnięty aż do zewnętrznej krawędzi spadu 96x56 mm
			ctx.fillStyle = state.accent;
			ctx.fillRect(W - 58 * s, 0, 58 * s, H);
			ctx.fillRect(SAFE + 2.4, 290 * s, 160 * s, 5 * s);
		} else if (state.layout === 'modern-diagonal') {
			// Wyłącznie lewy skos z pełnym spadem (bez paska po prawej)
			ctx.fillStyle = state.accent;
			ctx.beginPath();
			ctx.moveTo(0, 0);
			ctx.lineTo(420 * s, 0);
			ctx.lineTo(290 * s, H);
			ctx.lineTo(0, H);
			ctx.closePath();
			ctx.fill();
		} else if (state.layout === 'geo-accent') {
			// Wyłącznie dolny pasek wyciągnięty do spadu
			ctx.fillStyle = softAccent;
			ctx.beginPath();
			ctx.arc(W - 60 * s, 40 * s, 230 * s, 0, Math.PI * 2);
			ctx.fill();
			ctx.fillStyle = state.accent;
			ctx.fillRect(0, H - 54 * s, W, 54 * s);
			ctx.fillRect(SAFE + 2.4, SAFE, 110 * s, 8 * s);
		} else if (state.layout === 'editorial-clean') {
			// Wyłącznie górny pasek wyciągnięty do spadu
			ctx.fillStyle = state.accent;
			ctx.fillRect(0, 0, W, 54 * s);
			ctx.fillStyle = softAccent;
			ctx.fillRect(SAFE + 2.4, 275 * s, W - SAFE * 2 - 2.4, 3 * s);
		} else if (state.layout === 'dark-executive') {
			// Wyłącznie lewy pasek wyciągnięty do spadu
			ctx.fillStyle = state.accent;
			ctx.fillRect(0, 0, 54 * s, H);
			ctx.fillRect(SAFE + 2.4, 255 * s, 140 * s, 6 * s);
			ctx.fillStyle = softAccent;
			ctx.beginPath();
			ctx.arc(W - 110 * s, H - 70 * s, 190 * s, 0, Math.PI * 2);
			ctx.fill();
		}

		const isSplit = (state.layout === 'minimal-split' || state.layout === 'modern-diagonal');
		const textX = isSplit ? (385 * s) : (SAFE + 2.4);
		const rightLim = (state.layout === 'luxury-edge') ? (W - SAFE - 8.2) : (W - SAFE - 2.0);
		let headerMax = rightLim - textX;
		const bodyMax = rightLim - textX;

		// Logo (+40% większe, bez białego kafelka) lub monogram
		if (state.logoImg) {
			const maxW = isSplit ? (265 * s) : (280 * s);
			const maxH = isSplit ? (230 * s) : (220 * s);
			const ratio = Math.min(maxW / state.logoImg.width, maxH / state.logoImg.height);
			const dw = state.logoImg.width * ratio;
			const dh = state.logoImg.height * ratio;
			const dx = isSplit ? (155 * s - dw / 2) : (rightLim - dw);
			const dy = isSplit ? ((H - dh) / 2) : (SAFE + 2.4);
			ctx.drawImage(state.logoImg, dx, dy, dw, dh);
			if (!isSplit) {
				headerMax = Math.max(76, (dx - 5.8) - textX);
			}
		} else if (isSplit) {
			const mono = (state.company || 'IZ').trim().slice(0, 2).toUpperCase();
			ctx.fillStyle = '#FFFFFF';
			ctx.font = '700 ' + (74 * s * 1.15).toFixed(1) + 'px ' + ff;
			ctx.textAlign = 'center';
			ctx.textBaseline = 'middle';
			ctx.fillText(mono, 155 * s, H / 2);
		}

		// Teksty przodu (+25% większe, dynamiczne domykanie odstępu przy pustym imieniu/stanowisku)
		let yCur = (state.layout === 'editorial-clean' ? 156 : 146) * s;
		const companyTxt = (state.company || '').trim();
		const fullnameTxt = (state.fullname || '').trim();
		const roleTxt = (state.role || '').trim();

		if (companyTxt) {
			ctx.fillStyle = state.accent;
			drawTextFit(ctx, companyTxt.toUpperCase(), textX, yCur, headerMax, 35 * s * 1.18, '700', ff, 'left');
			yCur += (fullnameTxt ? 68 : 44) * s;
		}
		if (fullnameTxt) {
			ctx.fillStyle = state.textPrimary;
			drawTextFit(ctx, fullnameTxt, textX, yCur, headerMax, 44 * s * 1.18, '700', ff, 'left');
			yCur += (roleTxt ? 46 : 42) * s;
		}
		if (roleTxt) {
			ctx.fillStyle = state.textSecondary;
			drawTextFit(ctx, roleTxt, textX, yCur, headerMax, 25 * s * 1.18, '400', ff, 'left');
			yCur += 36 * s;
		}

		// Dane kontaktowe z opcjonalnymi wektorowymi ikonkami
		const contacts = [];
		if ((state.phone || '').trim()) contacts.push({ type: 'phone', text: state.phone.trim() });
		if ((state.email || '').trim()) contacts.push({ type: 'email', text: state.email.trim() });
		if ((state.website || '').trim()) contacts.push({ type: 'website', text: state.website.trim() });
		if ((state.address || '').trim()) contacts.push({ type: 'address', text: state.address.trim() });

		const lineH = ((contacts.length >= 4 && yCur > 295 * s) ? 48 : 54) * s;
		let yContact = Math.max(245 * s, Math.min(352 * s, yCur + 38 * s));
		const maxBottom = (state.layout === 'geo-accent') ? (H - 76 * s) : (H - SAFE + 1.0);
		if (contacts.length > 0 && (yContact + (contacts.length - 1) * lineH) > maxBottom) {
			yContact = Math.max(230 * s, maxBottom - (contacts.length - 1) * lineH);
		}

		contacts.forEach(function (item, idx) {
			const ly = yContact + idx * lineH;
			if (state.showIcons) {
				drawContactIcon(ctx, item.type, textX + 12 * s, ly - 9 * s, state.accent, state.bgFront);
				ctx.fillStyle = state.textPrimary;
				drawTextFit(ctx, item.text, textX + 40 * s, ly, bodyMax - 40 * s, 23 * s * 1.18, '400', ff, 'left');
			} else {
				ctx.fillStyle = state.textPrimary;
				drawTextFit(ctx, item.text, textX, ly, bodyMax, 23 * s * 1.18, '400', ff, 'left');
			}
		});

		drawTrimGuide(ctx);
		drawWatermarkGrid(ctx);
	}

	function renderBack() {
		if (!ctxBack) return;
		const ctx = ctxBack;
		const s = SCALE_FROM_300;
		const ff = getFontFamily(state.fontPair);

		ctx.clearRect(0, 0, W, H);
		ctx.fillStyle = state.bgBack;
		ctx.fillRect(0, 0, W, H);

		const softAccent = hexToRgba(state.accent, 0.22);

		// Tył: wyłącznie pasek przy JEDNEJ krawędzi ze spadem 3 mm lub czysty układ typograficzny (bez ramek obwodowych)
		if (state.backPattern === 'bottom-bar') {
			ctx.fillStyle = state.accent;
			ctx.fillRect(0, H - 54 * s, W, 54 * s);
		} else if (state.backPattern === 'top-bar') {
			ctx.fillStyle = state.accent;
			ctx.fillRect(0, 0, W, 54 * s);
		} else if (state.backPattern === 'left-bar') {
			ctx.fillStyle = state.accent;
			ctx.fillRect(0, 0, 58 * s, H);
		} else if (state.backPattern === 'dots') {
			ctx.fillStyle = softAccent;
			for (let gx = 100 * s; gx < W - 80 * s; gx += 95 * s) {
				for (let gy = 100 * s; gy < H - 80 * s; gy += 95 * s) {
					ctx.beginPath();
					ctx.arc(gx, gy, 1.5, 0, Math.PI * 2);
					ctx.fill();
				}
			}
		} else {
			ctx.fillStyle = softAccent;
			ctx.beginPath();
			ctx.arc(W / 2, H / 2, 210 * s, 0, Math.PI * 2);
			ctx.fill();
		}

		const backMax = W - SAFE * 2 - 4.8;
		let cy = 320 * s;
		if (state.logoImg) {
			const ratio = Math.min((370 * s) / state.logoImg.width, (225 * s) / state.logoImg.height);
			const dw = state.logoImg.width * ratio;
			const dh = state.logoImg.height * ratio;
			ctx.drawImage(state.logoImg, (W - dw) / 2, 118 * s, dw, dh);
			cy = 415 * s;
		}

		ctx.fillStyle = state.textBack;
		drawTextFit(ctx, (state.company || '').toUpperCase(), W / 2, cy, backMax, 46 * s * 1.18, '700', ff, 'center');

		if (state.tagline) {
			ctx.fillStyle = state.accent;
			drawTextFit(ctx, state.tagline, W / 2, cy + 58 * s, backMax, 25 * s * 1.18, '400', ff, 'center');
		}

		if (state.website) {
			ctx.fillStyle = state.textBack;
			drawTextFit(ctx, state.website, W / 2, H - 92 * s, backMax, 25 * s * 1.18, '400', ff, 'center');
		}

		drawTrimGuide(ctx);
		drawWatermarkGrid(ctx);
	}

	function renderAll() {
		renderFront();
		if (state.sides === 'double') {
			el.backWrap.hidden = false;
			renderBack();
		} else {
			el.backWrap.hidden = true;
		}
		updateOrderButtonLabel();
	}

	function updateOrderButtonLabel() {
		if (!el.orderBtn) return;
		const price = state.sides === 'double' ? (CFG.priceDouble || '70 zł') : (CFG.priceSingle || '55 zł');
		el.orderBtn.innerHTML = 'Załącz projekt i zamów wizytówki (200 szt. / ' + price + ') &rarr;';
	}

	// =========================================================================
	// MAKSYMALNA OCHRONA PODGLĄDU PRZED PRINT SCREENEM I ZAPISEM
	// =========================================================================
	function activateProtectionBlur() {
		if (!el.stageCards || !el.blurOverlay) return;
		el.stageCards.classList.add('is-blurred');
		el.blurOverlay.hidden = false;
	}

	function deactivateProtectionBlur() {
		if (!el.stageCards || !el.blurOverlay) return;
		el.stageCards.classList.remove('is-blurred');
		el.blurOverlay.hidden = true;
	}

	if (el.protectedStage) {
		['contextmenu', 'dragstart', 'selectstart', 'copy'].forEach(function (evtName) {
			el.protectedStage.addEventListener(evtName, function (e) {
				e.preventDefault();
				return false;
			});
		});
	}

	function handleCaptureShortcut(e) {
		const key = (e.key || '').toLowerCase();
		const code = (e.code || '').toLowerCase();
		const isPrintScreen = key === 'printscreen' || code === 'printscreen' || e.keyCode === 44;
		const isPrintOrSave = (e.ctrlKey || e.metaKey) && (key === 'p' || key === 's');
		const isMacShot = e.metaKey && e.shiftKey && (key === '3' || key === '4' || key === '5' || key === 's');

		if (isPrintScreen || isPrintOrSave || isMacShot) {
			if (isPrintOrSave) {
				e.preventDefault();
			}
			activateProtectionBlur();
		}
	}

	window.addEventListener('keydown', handleCaptureShortcut, true);
	window.addEventListener('keyup', handleCaptureShortcut, true);
	window.addEventListener('blur', activateProtectionBlur);
	document.addEventListener('visibilitychange', function () {
		if (document.hidden) {
			activateProtectionBlur();
		}
	});
	window.addEventListener('beforeprint', activateProtectionBlur);

	if (el.restoreBtn) {
		el.restoreBtn.addEventListener('click', deactivateProtectionBlur);
	}

	// =========================================================================
	// POWIĄZANIA FORMULARZA
	// =========================================================================
	['company', 'fullname', 'role', 'phone', 'email', 'website', 'address'].forEach(function (field) {
		if (!el[field]) return;
		el[field].addEventListener('input', function () {
			state[field] = el[field].value;
			renderAll();
		});
	});

	['bgFront', 'accent', 'textPrimary', 'bgBack'].forEach(function (field) {
		if (!el[field]) return;
		el[field].addEventListener('input', function () {
			state[field] = el[field].value;
			renderAll();
		});
	});

	// Wybór jednostronne / dwustronne
	const sideRadios = root.querySelectorAll('input[name="iz_cg_sides"]');
	sideRadios.forEach(function (radio) {
		radio.addEventListener('change', function () {
			state.sides = radio.value === 'double' ? 'double' : 'single';
			sideRadios.forEach(function (r) {
				if (r.parentElement) {
					r.parentElement.classList.toggle('is-active', r.checked);
				}
			});
			renderAll();
		});
	});

	// Wybór szablonu wektorowego
	if (el.templates) {
		el.templates.addEventListener('click', function (e) {
			const btn = e.target.closest('.iz-cg-tpl-btn');
			if (!btn) return;
			const layout = btn.getAttribute('data-layout');
			if (!layout) return;
			state.layout = layout;
			if (layout === 'dark-executive' && state.bgFront.toUpperCase() === '#FFFFFF') {
				state.bgFront = '#111827';
				state.textPrimary = '#F9FAFB';
				state.textSecondary = '#CBD5E1';
				if (el.bgFront) el.bgFront.value = state.bgFront;
				if (el.textPrimary) el.textPrimary.value = state.textPrimary;
			} else if (layout !== 'dark-executive' && state.bgFront.toUpperCase() === '#111827') {
				state.bgFront = '#FFFFFF';
				state.textPrimary = '#111827';
				state.textSecondary = '#4B5563';
				if (el.bgFront) el.bgFront.value = state.bgFront;
				if (el.textPrimary) el.textPrimary.value = state.textPrimary;
			}
			el.templates.querySelectorAll('.iz-cg-tpl-btn').forEach(function (b) {
				b.classList.toggle('is-active', b === btn);
			});
			renderAll();
		});
	}

	if (el.showIcons) {
		el.showIcons.addEventListener('change', function () {
			state.showIcons = !!el.showIcons.checked;
			renderAll();
		});
	}

	if (el.logoRemoveBg) {
		el.logoRemoveBg.addEventListener('change', function () {
			state.removeLogoBg = !!el.logoRemoveBg.checked;
			rebuildProcessedLogo();
			renderAll();
		});
	}

	// Wgranie własnego logo (PNG / JPG / SVG -> bezpieczna rasteryzacja PNG z opcjonalnym usunięciem białego tła)
	if (el.logoInput) {
		el.logoInput.addEventListener('change', function () {
			const file = el.logoInput.files && el.logoInput.files[0];
			if (!file) return;
			if (file.size > 2 * 1024 * 1024) {
				el.logoHint.textContent = 'Plik jest za duży (maks. 2 MB).';
				el.logoInput.value = '';
				return;
			}
			const allowed = ['image/png', 'image/jpeg', 'image/svg+xml'];
			if (allowed.indexOf(file.type) === -1 && !/\.(png|jpe?g|svg)$/i.test(file.name)) {
				el.logoHint.textContent = 'Obsługiwane formaty to wyłącznie PNG, JPG i SVG.';
				el.logoInput.value = '';
				return;
			}
			const reader = new FileReader();
			reader.onload = function (ev) {
				const img = new Image();
				img.onload = function () {
					state.logoOrigImg = img;
					rebuildProcessedLogo();
					el.logoHint.textContent = 'Wgrano logo: ' + file.name;
					if (el.logoClear) el.logoClear.hidden = false;
					renderAll();
				};
				img.onerror = function () {
					el.logoHint.textContent = 'Nie udało się odczytać pliku graficznego.';
				};
				img.src = ev.target.result;
			};
			reader.readAsDataURL(file);
		});
	}

	if (el.logoClear) {
		el.logoClear.addEventListener('click', function () {
			state.logoOrigImg = null;
			state.logoImg = null;
			state.logoPngData = '';
			if (el.logoInput) el.logoInput.value = '';
			el.logoClear.hidden = true;
			el.logoHint.textContent = 'Maks. 2 MB. Białe tło z JPG/PNG usuwane automatycznie.';
			renderAll();
		});
	}

	// =========================================================================
	// ASYSTENT AI (GEMINI API + INTELIGENTNY FALLBACK)
	// =========================================================================
	function applyProposal(prop) {
		state.layout = prop.layout || state.layout;
		state.fontPair = prop.fontPair || 'sans-modern';
		state.backPattern = prop.backPattern || 'top-bar';
		state.bgFront = prop.bgFront || '#FFFFFF';
		state.bgBack = prop.bgBack || '#0F172A';
		state.accent = prop.accent || '#00A8B5';
		state.textPrimary = prop.textPrimary || '#111827';
		state.textSecondary = prop.textSecondary || '#4B5563';
		state.textBack = prop.textBack || '#FFFFFF';
		state.tagline = prop.tagline || '';

		if (el.bgFront) el.bgFront.value = state.bgFront;
		if (el.accent) el.accent.value = state.accent;
		if (el.textPrimary) el.textPrimary.value = state.textPrimary;
		if (el.bgBack) el.bgBack.value = state.bgBack;

		if (el.templates) {
			el.templates.querySelectorAll('.iz-cg-tpl-btn').forEach(function (b) {
				b.classList.toggle('is-active', b.getAttribute('data-layout') === state.layout);
			});
		}

		renderAll();
	}

	function renderProposalCards(proposals) {
		if (!el.proposals) return;
		el.proposals.innerHTML = '';
		proposals.forEach(function (prop, idx) {
			const card = document.createElement('button');
			card.type = 'button';
			card.className = 'iz-cg-prop-card' + (idx === 0 ? ' is-selected' : '');
			card.innerHTML =
				'<span class="iz-cg-prop-swatches">' +
				'<i style="background:' + prop.bgFront + '"></i>' +
				'<i style="background:' + prop.accent + '"></i>' +
				'<i style="background:' + prop.bgBack + '"></i>' +
				'</span>' +
				'<span class="iz-cg-prop-title"></span>';
			card.querySelector('.iz-cg-prop-title').textContent = prop.title || ('Propozycja ' + (idx + 1));
			card.addEventListener('click', function () {
				el.proposals.querySelectorAll('.iz-cg-prop-card').forEach(function (c) {
					c.classList.remove('is-selected');
				});
				card.classList.add('is-selected');
				applyProposal(prop);
			});
			el.proposals.appendChild(card);
		});
		el.proposals.hidden = false;
	}

	if (el.aiBtn) {
		el.aiBtn.addEventListener('click', function () {
			const promptText = (el.aiPrompt ? el.aiPrompt.value : '').trim();
			if (!promptText) {
				el.aiStatus.textContent = 'Wpisz opis branży i stylu, aby AI mogło dobrać kolory i układ.';
				el.aiStatus.className = 'iz-cg-ai-status is-error';
				if (el.aiPrompt) el.aiPrompt.focus();
				return;
			}

			el.aiBtn.disabled = true;
			el.aiStatus.textContent = 'Generuję 3 propozycje projektu wizytówki...';
			el.aiStatus.className = 'iz-cg-ai-status is-loading';

			const fd = new FormData();
			fd.append('action', 'iz_card_ai_propose');
			fd.append('nonce', CFG.nonce);
			fd.append('prompt', promptText);
			fd.append('company', state.company || '');

			fetch(CFG.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				body: fd
			})
				.then(function (r) { return r.json(); })
				.then(function (res) {
					if (res && res.success && res.data && Array.isArray(res.data.proposals)) {
						const rem = typeof res.data.remaining === 'number' ? res.data.remaining : 0;
						if (el.aiQuota) {
							el.aiQuota.innerHTML = 'Pozostało dzisiaj: <strong>' + rem + '/' + CFG.aiLimit + '</strong>';
						}
						renderProposalCards(res.data.proposals);
						if (res.data.proposals[0]) {
							applyProposal(res.data.proposals[0]);
						}
						el.aiStatus.textContent = 'Gotowe! Wybierz jedną z 3 propozycji poniżej lub dopracuj szczegóły.';
						el.aiStatus.className = 'iz-cg-ai-status is-success';
					} else {
						const msg = (res && res.data && res.data.message) ? res.data.message : 'Nie udało się wygenerować propozycji.';
						if (res && res.data && typeof res.data.remaining === 'number' && el.aiQuota) {
							el.aiQuota.innerHTML = 'Pozostało dzisiaj: <strong>' + res.data.remaining + '/' + CFG.aiLimit + '</strong>';
						}
						el.aiStatus.textContent = msg;
						el.aiStatus.className = 'iz-cg-ai-status is-error';
					}
				})
				.catch(function () {
					el.aiStatus.textContent = 'Błąd połączenia z serwerem. Spróbuj ponownie za chwilę.';
					el.aiStatus.className = 'iz-cg-ai-status is-error';
				})
				.finally(function () {
					el.aiBtn.disabled = false;
				});
		});
	}

	// =========================================================================
	// GENEROWANIE PLIKU PRODUKCYJNEGO 300 DPI + DODANIE DO KOSZYKA WOOCOMMERCE
	// =========================================================================
	if (el.orderBtn) {
		el.orderBtn.addEventListener('click', function () {
			if (!state.company.trim() && !state.fullname.trim()) {
				el.orderStatus.textContent = 'Wpisz przynajmniej nazwę firmy przed zamówieniem.';
				el.orderStatus.className = 'iz-cg-order-status is-error';
				return;
			}

			el.orderBtn.disabled = true;
			el.orderStatus.textContent = 'Generuję plik produkcyjny PDF 300 DPI (96×56 mm ze spadami 3 mm) i dodaję wizytówki do koszyka...';
			el.orderStatus.className = 'iz-cg-order-status is-loading';

			const designPayload = {
				company: state.company,
				fullname: state.fullname,
				role: state.role,
				phone: state.phone,
				email: state.email,
				website: state.website,
				address: state.address,
				tagline: state.tagline,
				sides: state.sides,
				layout: state.layout,
				fontPair: state.fontPair,
				backPattern: state.backPattern,
				bgFront: state.bgFront,
				bgBack: state.bgBack,
				accent: state.accent,
				textPrimary: state.textPrimary,
				textSecondary: state.textSecondary,
				textBack: state.textBack,
				showIcons: state.showIcons,
				removeLogoBg: state.removeLogoBg
			};

			const fd = new FormData();
			fd.append('action', 'iz_card_order_attach');
			fd.append('nonce', CFG.nonce);
			fd.append('design', JSON.stringify(designPayload));
			if (state.logoPngData) {
				fd.append('logo_png', state.logoPngData);
			}

			fetch(CFG.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				body: fd
			})
				.then(function (r) { return r.json(); })
				.then(function (res) {
					if (res && res.success && res.data && res.data.redirect_url) {
						el.orderStatus.textContent = 'Projekt został bezpiecznie dołączony! Przekierowuję do koszyka...';
						el.orderStatus.className = 'iz-cg-order-status is-success';
						window.location.href = res.data.redirect_url;
					} else {
						const msg = (res && res.data && res.data.message) ? res.data.message : 'Nie udało się dołączyć projektu do koszyka.';
						el.orderStatus.textContent = msg;
						el.orderStatus.className = 'iz-cg-order-status is-error';
						el.orderBtn.disabled = false;
					}
				})
				.catch(function () {
					el.orderStatus.textContent = 'Błąd połączenia podczas generowania pliku produkcyjnego.';
					el.orderStatus.className = 'iz-cg-order-status is-error';
					el.orderBtn.disabled = false;
				});
		});
	}

	// Pierwsze renderowanie podglądu
	renderAll();
})();
