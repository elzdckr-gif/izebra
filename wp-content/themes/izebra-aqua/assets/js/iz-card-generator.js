/**
 * iZebra.pl — Generator wizytówek online (6 studyjnych układów DTP, czysty podgląd 72 DPI 1:1 z PDF 300 DPI)
 */
(function () {
	'use strict';

	const root = document.getElementById('iz-cg-app');
	if (!root || typeof window.IZ_CARD_GEN === 'undefined') {
		return;
	}

	const CFG = window.IZ_CARD_GEN;

	// Wymiary 96x56 mm przy 72 DPI = 272 x 159 px (niska rozdzielczość ekranowa, 1:1 z siatką 1134x661 @ 300 DPI)
	const W = 272;
	const H = 159;
	const BLEED = 8.5; // 3 mm przy 72 DPI
	const SAFE = 19.67; // 82 px * (272 / 1134) = 7 mm od krawędzi brutto
	const SCALE_FROM_300 = W / 1134;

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
		layout: 'studio-editorial',
		fontPair: 'sans-modern',
		bgFront: '#FAF9F6',
		bgBack: '#14171F',
		accent: '#0F766E',
		textPrimary: '#14171F',
		textSecondary: '#5C6675',
		textBack: '#F8FAFC',
		showIcons: true,
		removeLogoBg: true,
		logoOrigImg: null,
		logoImg: null,
		logoLightImg: null,
		logoIsDark: false,
		logoPngData: ''
	};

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

	function hexToRgb(hex) {
		const clean = (hex || '#14171F').replace('#', '');
		if (clean.length !== 6) {
			return [20, 23, 31];
		}
		return [
			parseInt(clean.slice(0, 2), 16),
			parseInt(clean.slice(2, 4), 16),
			parseInt(clean.slice(4, 6), 16)
		];
	}

	function hexToRgba(hex, alpha) {
		const rgb = hexToRgb(hex);
		return 'rgba(' + rgb[0] + ',' + rgb[1] + ',' + rgb[2] + ',' + alpha + ')';
	}

	function hexLuminance(hex) {
		const rgb = hexToRgb(hex);
		return 0.299 * rgb[0] + 0.587 * rgb[1] + 0.114 * rgb[2];
	}

	function mixHex(hex1, hex2, ratio) {
		const c1 = hexToRgb(hex1);
		const c2 = hexToRgb(hex2);
		const t = Math.max(0, Math.min(1, ratio));
		const r = Math.round(c1[0] + (c2[0] - c1[0]) * t);
		const g = Math.round(c1[1] + (c2[1] - c1[1]) * t);
		const b = Math.round(c1[2] + (c2[2] - c1[2]) * t);
		return 'rgb(' + r + ',' + g + ',' + b + ')';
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

	function drawTextFit(ctx, text, x, y, maxW, sizePx, weight, ff, align) {
		const str = (text || '').trim();
		if (!str) return;
		let px = sizePx;
		ctx.textAlign = align || 'left';
		ctx.textBaseline = 'alphabetic';
		ctx.font = weight + ' ' + px.toFixed(2) + 'px ' + ff;
		const measured = ctx.measureText(str).width;
		if (maxW > 18 && measured > maxW) {
			px = Math.max(4.4, px * (maxW / measured));
			ctx.font = weight + ' ' + px.toFixed(2) + 'px ' + ff;
		}
		ctx.fillText(str, x, y);
	}

	/**
	 * Studyjne wersaliki z powiększonym trackingiem (rozstrzelone litery dla stanowiska/nagłówków).
	 */
	function drawTrackedFit(ctx, text, x, y, maxW, sizePx, weight, ff, align) {
		const str = (text || '').trim();
		if (!str) return;
		const upper = Array.from(str.toUpperCase());
		const tracked = upper.length <= 38 ? upper.join('\u2009') : str.toUpperCase();
		drawTextFit(ctx, tracked, x, y, maxW, sizePx, weight, ff, align);
	}

	/**
	 * Wektorowe ikonki kontaktowe w kolorze akcentu (słuchawka, koperta, globus, pinezka).
	 */
	function drawContactIcon(ctx, type, cx, cy, color, bgColor) {
		ctx.save();
		ctx.strokeStyle = color;
		ctx.fillStyle = color;
		ctx.lineWidth = 0.85;
		ctx.lineCap = 'round';
		ctx.lineJoin = 'round';

		if (type === 'phone') {
			ctx.beginPath();
			ctx.arc(cx + 0.8, cy - 0.8, 2.6, Math.PI * 0.55, Math.PI * 0.98);
			ctx.stroke();
			ctx.beginPath();
			ctx.arc(cx - 1.5, cy - 1.9, 0.9, 0, Math.PI * 2);
			ctx.arc(cx + 1.7, cy + 1.5, 0.9, 0, Math.PI * 2);
			ctx.fill();
			ctx.beginPath();
			ctx.moveTo(cx - 1.3, cy - 1.1);
			ctx.lineTo(cx + 1.1, cy + 1.3);
			ctx.stroke();
		} else if (type === 'email') {
			ctx.strokeRect(cx - 2.6, cy - 1.7, 5.2, 3.4);
			ctx.beginPath();
			ctx.moveTo(cx - 2.6, cy - 1.7);
			ctx.lineTo(cx, cy + 0.25);
			ctx.lineTo(cx + 2.6, cy - 1.7);
			ctx.stroke();
		} else if (type === 'website') {
			ctx.beginPath();
			ctx.arc(cx, cy, 2.4, 0, Math.PI * 2);
			ctx.stroke();
			ctx.beginPath();
			ctx.ellipse(cx, cy, 1.1, 2.4, 0, 0, Math.PI * 2);
			ctx.stroke();
			ctx.beginPath();
			ctx.moveTo(cx - 2.4, cy);
			ctx.lineTo(cx + 2.4, cy);
			ctx.stroke();
		} else if (type === 'address') {
			ctx.beginPath();
			ctx.arc(cx, cy - 0.9, 1.8, 0, Math.PI * 2);
			ctx.fill();
			ctx.beginPath();
			ctx.moveTo(cx - 1.5, cy - 0.2);
			ctx.lineTo(cx + 1.5, cy - 0.2);
			ctx.lineTo(cx, cy + 2.7);
			ctx.closePath();
			ctx.fill();
			ctx.fillStyle = bgColor;
			ctx.beginPath();
			ctx.arc(cx, cy - 0.9, 0.65, 0, Math.PI * 2);
			ctx.fill();
		}

		ctx.restore();
	}

	/**
	 * Rysuje 1- lub 2-kolumnową sekcję kontaktową z opcjonalnymi ikonkami (zgodnie 1:1 z iz_card_gd_draw_contacts).
	 */
	function drawContactsBlock(ctx, contacts, x, yStart, maxW, lineH, fontPt300, ff, textColor, iconColor, bgColor, twoCols) {
		if (!contacts.length) return;
		const s = SCALE_FROM_300;
		const pxSize = fontPt300 * s * 1.18;

		if (twoCols && contacts.length >= 2) {
			const colGap = 34 * s;
			const colW = (maxW - colGap) / 2;
			const left = contacts.slice(0, 2);
			const right = contacts.slice(2);

			left.forEach(function (item, idx) {
				const ly = yStart + idx * lineH;
				if (state.showIcons) {
					drawContactIcon(ctx, item.type, x + 11 * s, ly - 8 * s, iconColor, bgColor);
					ctx.fillStyle = textColor;
					drawTextFit(ctx, item.text, x + 36 * s, ly, colW - 36 * s, pxSize, '400', ff, 'left');
				} else {
					ctx.fillStyle = textColor;
					drawTextFit(ctx, item.text, x, ly, colW, pxSize, '400', ff, 'left');
				}
			});

			const rx = x + colW + colGap;
			right.forEach(function (item, idx) {
				const ly = yStart + idx * lineH;
				if (state.showIcons) {
					drawContactIcon(ctx, item.type, rx + 11 * s, ly - 8 * s, iconColor, bgColor);
					ctx.fillStyle = textColor;
					drawTextFit(ctx, item.text, rx + 36 * s, ly, colW - 36 * s, pxSize, '400', ff, 'left');
				} else {
					ctx.fillStyle = textColor;
					drawTextFit(ctx, item.text, rx, ly, colW, pxSize, '400', ff, 'left');
				}
			});
			return;
		}

		contacts.forEach(function (item, idx) {
			const ly = yStart + idx * lineH;
			if (state.showIcons) {
				drawContactIcon(ctx, item.type, x + 11 * s, ly - 8 * s, iconColor, bgColor);
				ctx.fillStyle = textColor;
				drawTextFit(ctx, item.text, x + 38 * s, ly, maxW - 38 * s, pxSize, '400', ff, 'left');
			} else {
				ctx.fillStyle = textColor;
				drawTextFit(ctx, item.text, x, ly, maxW, pxSize, '400', ff, 'left');
			}
		});
	}

	/**
	 * Przetwarza wgrane logo (usuwa białe tło R,G,B > 240 + przygotowuje rozjaśniony wariant na ciemne panele).
	 */
	function rebuildProcessedLogo() {
		if (!state.logoOrigImg) {
			state.logoImg = null;
			state.logoLightImg = null;
			state.logoIsDark = false;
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

		let lumSum = 0;
		let lumCount = 0;

		try {
			const imgData = octx.getImageData(0, 0, off.width, off.height);
			const d = imgData.data;
			for (let i = 0; i < d.length; i += 4) {
				const r = d[i];
				const g = d[i + 1];
				const b = d[i + 2];
				let a = d[i + 3];
				if (a === 0) continue;

				if (state.removeLogoBg) {
					if (r > 240 && g > 240 && b > 240) {
						a = 0;
						d[i + 3] = 0;
					} else if (r > 226 && g > 226 && b > 226) {
						const minC = Math.min(r, g, b);
						const fade = (minC - 226) / 15;
						a = Math.round(a * (1 - fade));
						d[i + 3] = a;
					}
				}

				if (a > 64) {
					lumSum += 0.299 * r + 0.587 * g + 0.114 * b;
					lumCount++;
				}
			}
			octx.putImageData(imgData, 0, 0);

			state.logoIsDark = lumCount > 0 && (lumSum / lumCount) < 130;

			if (state.logoIsDark) {
				const lightOff = document.createElement('canvas');
				lightOff.width = off.width;
				lightOff.height = off.height;
				const lctx = lightOff.getContext('2d');
				const lightData = lctx.createImageData(off.width, off.height);
				const ld = lightData.data;
				for (let i = 0; i < d.length; i += 4) {
					const a = d[i + 3];
					if (a === 0) continue;
					const r = d[i];
					const g = d[i + 1];
					const b = d[i + 2];
					const lum = 0.299 * r + 0.587 * g + 0.114 * b;
					if (lum < 140) {
						ld[i] = 248;
						ld[i + 1] = 250;
						ld[i + 2] = 252;
					} else {
						ld[i] = Math.min(255, Math.round(r + (255 - r) * 0.45));
						ld[i + 1] = Math.min(255, Math.round(g + (255 - g) * 0.45));
						ld[i + 2] = Math.min(255, Math.round(b + (255 - b) * 0.45));
					}
					ld[i + 3] = a;
				}
				lctx.putImageData(lightData, 0, 0);
				state.logoLightImg = lightOff;
			} else {
				state.logoLightImg = off;
			}
		} catch (err) {
			state.logoLightImg = off;
			state.logoIsDark = false;
		}

		state.logoImg = off;
		try {
			state.logoPngData = off.toDataURL('image/png');
		} catch (err) {
			state.logoPngData = '';
		}
	}

	/**
	 * Rysuje logo w zadanym boksie z automatycznym rozjaśnieniem na ciemnym panelu (1:1 z iz_card_gd_place_logo).
	 */
	function placeLogo(ctx, surfaceHex, boxX, boxY, maxW, maxH, align) {
		if (!state.logoImg) {
			return { w: 0, h: 0, x: boxX, y: boxY };
		}
		const useLight = hexLuminance(surfaceHex) < 135 && state.logoIsDark && state.logoLightImg;
		const src = useLight ? state.logoLightImg : state.logoImg;
		const scale = Math.min(maxW / src.width, maxH / src.height);
		const dw = src.width * scale;
		const dh = src.height * scale;
		let dx = boxX + (maxW - dw) / 2;
		if (align === 'right') {
			dx = boxX + maxW - dw;
		} else if (align === 'left') {
			dx = boxX;
		}
		const dy = boxY + (maxH - dh) / 2;
		ctx.drawImage(src, dx, dy, dw, dh);
		return { w: dw, h: dh, x: dx, y: dy };
	}

	/**
	 * Dyskretna linia cięcia 90x50 mm (bez żadnego znaku wodnego zasłaniającego projekt!).
	 */
	function drawTrimGuide(ctx) {
		ctx.save();
		ctx.strokeStyle = 'rgba(15, 118, 110, 0.36)';
		ctx.lineWidth = 0.7;
		ctx.setLineDash([3, 3]);
		ctx.strokeRect(BLEED, BLEED, W - BLEED * 2, H - BLEED * 2);
		ctx.restore();
	}

	function fillCardBackground(ctx, baseHex) {
		if (state.layout === 'dark-executive') {
			const rgb = hexToRgb(baseHex);
			const topCol = 'rgb(' + Math.max(0, rgb[0] - 8) + ',' + Math.max(0, rgb[1] - 8) + ',' + Math.max(0, rgb[2] - 6) + ')';
			const botCol = 'rgb(' + Math.min(255, rgb[0] + 14) + ',' + Math.min(255, rgb[1] + 14) + ',' + Math.min(255, rgb[2] + 18) + ')';
			const grad = ctx.createLinearGradient(0, 0, 0, H);
			grad.addColorStop(0, topCol);
			grad.addColorStop(1, botCol);
			ctx.fillStyle = grad;
			ctx.fillRect(0, 0, W, H);
		} else {
			ctx.fillStyle = baseHex;
			ctx.fillRect(0, 0, W, H);
		}
	}

	function getContactsList() {
		const list = [];
		if ((state.phone || '').trim()) list.push({ type: 'phone', text: state.phone.trim() });
		if ((state.email || '').trim()) list.push({ type: 'email', text: state.email.trim() });
		if ((state.website || '').trim()) list.push({ type: 'website', text: state.website.trim() });
		if ((state.address || '').trim()) list.push({ type: 'address', text: state.address.trim() });
		return list;
	}

	function renderFront() {
		if (!ctxFront) return;
		const ctx = ctxFront;
		const s = SCALE_FROM_300;
		const ff = getFontFamily(state.fontPair);

		ctx.clearRect(0, 0, W, H);
		fillCardBackground(ctx, state.bgFront);

		const company = (state.company || '').trim();
		const fullname = (state.fullname || '').trim();
		const role = (state.role || '').trim();
		const tagline = (state.tagline || '').trim();
		const contacts = getContactsList();
		const hairCol = hexToRgba(state.textPrimary, 0.18);
		const softAccent = hexToRgba(state.accent, 0.15);
		const onAccentCol = hexLuminance(state.accent) < 145 ? '#F8FAFC' : '#14171F';

		if (state.layout === 'studio-editorial') {
			// 1. STUDIO EDITORIAL (Minimalistyczny B2B)
			const xLeft = (82 + 12) * s;
			const rightLim = W - (82 + 12) * s;
			let headerMax = rightLim - xLeft;

			if (state.logoImg) {
				const placed = placeLogo(ctx, state.bgFront, rightLim - 290 * s, (82 + 4) * s, 290 * s, 210 * s, 'right');
				headerMax = Math.max(340 * s, (placed.x - 34 * s) - xLeft);
			}

			ctx.fillStyle = state.accent;
			ctx.fillRect(xLeft, (82 + 16) * s, 72 * s, 6 * s);

			let yCur = 158 * s;
			if (company) {
				ctx.fillStyle = state.accent;
				drawTextFit(ctx, company.toUpperCase(), xLeft, yCur, headerMax, 36 * s * 1.18, '700', ff, 'left');
				yCur += (fullname ? 66 : 44) * s;
			}
			if (fullname) {
				ctx.fillStyle = state.textPrimary;
				drawTextFit(ctx, fullname, xLeft, yCur, headerMax, 44 * s * 1.18, '700', ff, 'left');
				yCur += (role ? 46 : 36) * s;
			}
			if (role) {
				ctx.fillStyle = state.textSecondary;
				drawTrackedFit(ctx, role, xLeft, yCur, headerMax, 19 * s * 1.18, '400', ff, 'left');
				yCur += 34 * s;
			}

			const divY = Math.max(320 * s, Math.min(420 * s, yCur + 56 * s));
			ctx.fillStyle = hairCol;
			ctx.fillRect(xLeft, divY, rightLim - xLeft, 2 * s);

			drawContactsBlock(ctx, contacts, xLeft, divY + 54 * s, rightLim - xLeft, 56 * s, 22, ff, state.textPrimary, state.accent, state.bgFront, true);
		} else if (state.layout === 'split-left') {
			// 2. SPLIT LEFT (Nowoczesny Panel Boczny 34% ze spadem 3 mm)
			const panelW = 386 * s;
			ctx.fillStyle = state.accent;
			ctx.fillRect(0, 0, panelW, H);

			if (state.logoImg) {
				placeLogo(ctx, state.accent, 54 * s, 150 * s, panelW - 108 * s, 360 * s, 'center');
			} else {
				const mono = (company || 'IZ').slice(0, 2).toUpperCase();
				ctx.fillStyle = onAccentCol;
				drawTextFit(ctx, mono, panelW / 2, 355 * s, 260 * s, 76 * s * 1.15, '700', ff, 'center');
				if (tagline) {
					drawTextFit(ctx, tagline, panelW / 2, 412 * s, panelW - 90 * s, 17 * s * 1.18, '400', ff, 'center');
				}
			}

			const textX = panelW + 56 * s;
			const bodyMax = (W - (82 + 10) * s) - textX;
			let yCur = 152 * s;

			if (company) {
				ctx.fillStyle = state.accent;
				drawTextFit(ctx, company.toUpperCase(), textX, yCur, bodyMax, 34 * s * 1.18, '700', ff, 'left');
				yCur += (fullname ? 66 : 42) * s;
			}
			if (fullname) {
				ctx.fillStyle = state.textPrimary;
				drawTextFit(ctx, fullname, textX, yCur, bodyMax, 44 * s * 1.18, '700', ff, 'left');
				yCur += (role ? 44 : 38) * s;
			}
			if (role) {
				ctx.fillStyle = state.textSecondary;
				drawTrackedFit(ctx, role, textX, yCur, bodyMax, 18 * s * 1.18, '400', ff, 'left');
				yCur += 32 * s;
			}

			const ruleY = Math.max(242 * s, Math.min(322 * s, yCur + 22 * s));
			ctx.fillStyle = state.accent;
			ctx.fillRect(textX, ruleY, 92 * s, 4 * s);

			const lineH = ((contacts.length >= 4 && ruleY > 295 * s) ? 48 : 54) * s;
			let yContact = ruleY + 52 * s;
			if (contacts.length > 0 && (yContact + (contacts.length - 1) * lineH) > (H - SAFE + 1.0)) {
				yContact = Math.max(240 * s, (H - SAFE + 1.0) - (contacts.length - 1) * lineH);
			}

			drawContactsBlock(ctx, contacts, textX, yContact, bodyMax, lineH, 22, ff, state.textPrimary, state.accent, state.bgFront, false);
		} else if (state.layout === 'dark-executive') {
			// 3. DARK EXECUTIVE (Ciemny Prestiż + dolny pasek akcentu pełnym spadem 3 mm)
			ctx.fillStyle = state.accent;
			ctx.fillRect(0, H - 46 * s, W, 46 * s);

			const xLeft = (82 + 14) * s;
			const rightLim = W - (82 + 14) * s;
			let headerMax = rightLim - xLeft;

			if (state.logoImg) {
				const placed = placeLogo(ctx, state.bgFront, rightLim - 295 * s, (82 + 8) * s, 295 * s, 220 * s, 'right');
				headerMax = Math.max(340 * s, (placed.x - 34 * s) - xLeft);
			}

			let yCur = 154 * s;
			if (company) {
				ctx.fillStyle = state.accent;
				drawTrackedFit(ctx, company, xLeft, yCur, headerMax, 24 * s * 1.18, '700', ff, 'left');
				yCur += (fullname ? 66 : 44) * s;
			}
			if (fullname) {
				ctx.fillStyle = state.textPrimary;
				drawTextFit(ctx, fullname, xLeft, yCur, headerMax, 46 * s * 1.18, '700', ff, 'left');
				yCur += (role ? 46 : 38) * s;
			}
			if (role) {
				ctx.fillStyle = state.textSecondary;
				drawTextFit(ctx, role, xLeft, yCur, headerMax, 24 * s * 1.18, '400', ff, 'left');
				yCur += 34 * s;
			}

			const ruleY = Math.max(256 * s, Math.min(336 * s, yCur + 24 * s));
			ctx.fillStyle = state.accent;
			ctx.fillRect(xLeft, ruleY, 110 * s, 4 * s);

			const lineH = ((contacts.length >= 4 && ruleY > 305 * s) ? 46 : 52) * s;
			let yContact = ruleY + 52 * s;
			if (contacts.length > 0 && (yContact + (contacts.length - 1) * lineH) > (H - 78 * s)) {
				yContact = Math.max(250 * s, (H - 78 * s) - (contacts.length - 1) * lineH);
			}

			drawContactsBlock(ctx, contacts, xLeft, yContact, rightLim - xLeft, lineH, 22, ff, state.textPrimary, state.accent, state.bgFront, false);
		} else if (state.layout === 'soft-organic') {
			// 4. SOFT ORGANIC / BEAUTY (Pastelowe tło + miękki organiczny łuk przy prawej krawędzi ze spadem 3 mm)
			ctx.fillStyle = mixHex(state.bgFront, state.accent, 0.16);
			ctx.beginPath();
			ctx.ellipse(W + 40 * s, H * 0.46, 380 * s, 430 * s, 0, 0, Math.PI * 2);
			ctx.fill();

			ctx.fillStyle = mixHex(state.bgFront, state.accent, 0.28);
			ctx.beginPath();
			ctx.ellipse(W + 115 * s, H * 0.62, 280 * s, 310 * s, 0, 0, Math.PI * 2);
			ctx.fill();

			const xLeft = (82 + 14) * s;
			const rightLim = W - (82 + 10) * s;
			let headerMax = 640 * s;

			if (state.logoImg) {
				const placed = placeLogo(ctx, state.bgFront, rightLim - 300 * s, 140 * s, 300 * s, 250 * s, 'center');
				headerMax = Math.max(360 * s, (placed.x - 32 * s) - xLeft);
			}

			let yCur = 152 * s;
			if (company) {
				ctx.fillStyle = state.accent;
				drawTextFit(ctx, company, xLeft, yCur, headerMax, 36 * s * 1.18, '700', ff, 'left');
				yCur += (fullname ? 64 : 42) * s;
			}
			if (fullname) {
				ctx.fillStyle = state.textPrimary;
				drawTextFit(ctx, fullname, xLeft, yCur, headerMax, 42 * s * 1.18, '700', ff, 'left');
				yCur += (role ? 44 : 36) * s;
			}
			if (role) {
				ctx.fillStyle = state.textSecondary;
				drawTrackedFit(ctx, role, xLeft, yCur, headerMax, 18 * s * 1.18, '400', ff, 'left');
				yCur += 32 * s;
			}

			const lineH = ((contacts.length >= 4 && yCur > 290 * s) ? 48 : 54) * s;
			let yContact = Math.max(256 * s, Math.min(360 * s, yCur + 44 * s));
			if (contacts.length > 0 && (yContact + (contacts.length - 1) * lineH) > (H - SAFE + 1.0)) {
				yContact = Math.max(245 * s, (H - SAFE + 1.0) - (contacts.length - 1) * lineH);
			}

			drawContactsBlock(ctx, contacts, xLeft, yContact, headerMax + 40 * s, lineH, 22, ff, state.textPrimary, state.accent, state.bgFront, false);
		} else if (state.layout === 'bold-brand') {
			// 5. BOLD BRAND (Górny blok barwny ze spadem góra/lewo/prawo + dwukolumnowy dół)
			const bandH = 252 * s;
			ctx.fillStyle = state.accent;
			ctx.fillRect(0, 0, W, bandH);

			const xLeft = (82 + 12) * s;
			const rightLim = W - (82 + 12) * s;

			if (state.logoImg) {
				const placed = placeLogo(ctx, state.accent, xLeft, 56 * s, 270 * s, 160 * s, 'left');
				const tx = placed.x + placed.w + 34 * s;
				const tmax = Math.max(300 * s, rightLim - tx);
				ctx.fillStyle = onAccentCol;
				if (company) {
					drawTextFit(ctx, company.toUpperCase(), tx, (tagline ? 146 : 162) * s, tmax, 38 * s * 1.18, '700', ff, 'left');
				}
				if (tagline) {
					drawTextFit(ctx, tagline, tx, 192 * s, tmax, 20 * s * 1.18, '400', ff, 'left');
				}
			} else {
				ctx.fillStyle = onAccentCol;
				if (company) {
					drawTextFit(ctx, company.toUpperCase(), xLeft, (tagline ? 148 : 168) * s, rightLim - xLeft, 42 * s * 1.18, '700', ff, 'left');
				}
				if (tagline) {
					drawTextFit(ctx, tagline, xLeft, 196 * s, rightLim - xLeft, 21 * s * 1.18, '400', ff, 'left');
				}
			}

			const hasPerson = !!(fullname || role);
			if (hasPerson) {
				const col1W = 430 * s;
				const divX = xLeft + col1W + 26 * s;
				ctx.fillStyle = hairCol;
				ctx.fillRect(divX, bandH + 52 * s, 2 * s, (H - SAFE + 1.4) - (bandH + 52 * s));

				let py = bandH + 114 * s;
				if (fullname) {
					ctx.fillStyle = state.textPrimary;
					drawTextFit(ctx, fullname, xLeft, py, col1W, 38 * s * 1.18, '700', ff, 'left');
					py += 48 * s;
				}
				if (role) {
					ctx.fillStyle = state.textSecondary;
					drawTrackedFit(ctx, role, xLeft, py, col1W, 18 * s * 1.18, '400', ff, 'left');
				}

				const col2X = divX + 34 * s;
				const col2W = rightLim - col2X;
				const lineH = (contacts.length >= 4 ? 54 : 60) * s;
				drawContactsBlock(ctx, contacts, col2X, bandH + 102 * s, col2W, lineH, 22, ff, state.textPrimary, state.accent, state.bgFront, false);
			} else {
				drawContactsBlock(ctx, contacts, xLeft, bandH + 125 * s, rightLim - xLeft, 66 * s, 24, ff, state.textPrimary, state.accent, state.bgFront, true);
			}
		} else {
			// 6. TECH & CLEAN (Precyzyjna siatka korporacyjna z lewym pionowym paskiem akcentu pełnym spadem 3 mm)
			ctx.fillStyle = state.accent;
			ctx.fillRect(0, 0, 52 * s, H);

			ctx.fillStyle = softAccent;
			for (let dx = 0; dx < 4; dx++) {
				for (let dy = 0; dy < 3; dy++) {
					ctx.beginPath();
					ctx.arc(W - (94 + dx * 28) * s, (92 + dy * 28) * s, 0.9, 0, Math.PI * 2);
					ctx.fill();
				}
			}

			const xLeft = 106 * s;
			const rightLim = W - (82 + 10) * s;
			let headerMax = rightLim - xLeft;

			if (state.logoImg) {
				const placed = placeLogo(ctx, state.bgFront, rightLim - 285 * s, (82 + 8) * s, 285 * s, 205 * s, 'right');
				headerMax = Math.max(340 * s, (placed.x - 32 * s) - xLeft);
			}

			let yCur = 152 * s;
			if (company) {
				ctx.fillStyle = state.accent;
				drawTextFit(ctx, company.toUpperCase(), xLeft, yCur, headerMax, 35 * s * 1.18, '700', ff, 'left');
				yCur += (fullname ? 64 : 42) * s;
			}
			if (fullname) {
				ctx.fillStyle = state.textPrimary;
				drawTextFit(ctx, fullname, xLeft, yCur, headerMax, 44 * s * 1.18, '700', ff, 'left');
				yCur += (role ? 44 : 36) * s;
			}
			if (role) {
				ctx.fillStyle = state.textSecondary;
				drawTrackedFit(ctx, role, xLeft, yCur, headerMax, 18 * s * 1.18, '400', ff, 'left');
				yCur += 32 * s;
			}

			const divY = Math.max(264 * s, Math.min(344 * s, yCur + 28 * s));
			ctx.fillStyle = hairCol;
			ctx.fillRect(xLeft, divY, rightLim - xLeft, 2 * s);
			ctx.fillStyle = state.accent;
			ctx.fillRect(xLeft, divY, 120 * s, 4 * s);

			const lineH = ((contacts.length >= 4 && divY > 315 * s) ? 48 : 54) * s;
			let yContact = divY + 52 * s;
			if (contacts.length > 0 && (yContact + (contacts.length - 1) * lineH) > (H - SAFE + 1.0)) {
				yContact = Math.max(256 * s, (H - SAFE + 1.0) - (contacts.length - 1) * lineH);
			}

			drawContactsBlock(ctx, contacts, xLeft, yContact, rightLim - xLeft, lineH, 22, ff, state.textPrimary, state.accent, state.bgFront, false);
		}

		drawTrimGuide(ctx);
	}

	function renderBack() {
		if (!ctxBack) return;
		const ctx = ctxBack;
		const s = SCALE_FROM_300;
		const ff = getFontFamily(state.fontPair);

		ctx.clearRect(0, 0, W, H);
		fillCardBackground(ctx, state.bgBack);

		if (state.layout === 'dark-executive' || state.layout === 'split-left') {
			ctx.fillStyle = state.accent;
			ctx.fillRect(0, H - 46 * s, W, 46 * s);
		} else if (state.layout === 'bold-brand') {
			ctx.fillStyle = state.accent;
			ctx.fillRect(0, 0, W, 46 * s);
		} else if (state.layout === 'tech-clean') {
			ctx.fillStyle = state.accent;
			ctx.fillRect(0, 0, 52 * s, H);
		} else if (state.layout === 'soft-organic') {
			ctx.fillStyle = mixHex(state.bgBack, state.accent, 0.22);
			ctx.beginPath();
			ctx.ellipse(W + 60 * s, H * 0.5, 320 * s, 370 * s, 0, 0, Math.PI * 2);
			ctx.fill();
		} else {
			ctx.fillStyle = state.accent;
			ctx.fillRect(0, H - 38 * s, W, 38 * s);
		}

		const backMax = W - SAFE * 2 - 9.6;
		let cy = 335 * s;
		if (state.logoImg) {
			placeLogo(ctx, state.bgBack, (W - 400 * s) / 2, 108 * s, 400 * s, 245 * s, 'center');
			cy = 420 * s;
		}

		const company = (state.company || '').trim();
		const tagline = (state.tagline || '').trim();
		const website = (state.website || '').trim();

		if (company) {
			ctx.fillStyle = state.textBack;
			drawTrackedFit(ctx, company, W / 2, cy, backMax, (state.logoImg ? 30 : 42) * s * 1.18, '700', ff, 'center');
		}
		if (tagline) {
			ctx.fillStyle = state.accent;
			drawTextFit(ctx, tagline, W / 2, cy + 52 * s, backMax, 22 * s * 1.18, '400', ff, 'center');
		}
		if (website) {
			ctx.fillStyle = state.textBack;
			drawTextFit(ctx, website, W / 2, H - 94 * s, backMax, 24 * s * 1.18, '400', ff, 'center');
		}

		drawTrimGuide(ctx);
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
	// OCHRONA PODGLĄDU PRZED PRINT SCREENEM I ZAPISEM (BEZ ZNAKU WODNEGO)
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

	// Wybór studyjnego szablonu z inteligentnym dopasowaniem kontrastu tła/tekstu
	if (el.templates) {
		el.templates.addEventListener('click', function (e) {
			const btn = e.target.closest('.iz-cg-tpl-btn');
			if (!btn) return;
			const layout = btn.getAttribute('data-layout');
			if (!layout) return;
			const prevDark = hexLuminance(state.bgFront) < 120;
			state.layout = layout;

			if (layout === 'dark-executive' && !prevDark) {
				state.bgFront = '#161A22';
				state.bgBack = '#12151C';
				state.textPrimary = '#F7F5F0';
				state.textSecondary = '#B6BECA';
				if (state.accent.toUpperCase() === '#0F766E') {
					state.accent = '#C6A364';
				}
			} else if (layout !== 'dark-executive' && prevDark) {
				state.bgFront = layout === 'soft-organic' ? '#FAF5EE' : '#FAF9F6';
				state.bgBack = '#14171F';
				state.textPrimary = '#14171F';
				state.textSecondary = '#5C6675';
				if (state.accent.toUpperCase() === '#C6A364') {
					state.accent = layout === 'soft-organic' ? '#B58D54' : '#0F766E';
				}
			} else if (layout === 'soft-organic' && state.bgFront.toUpperCase() === '#FAF9F6') {
				state.bgFront = '#FAF5EE';
			}

			if (el.bgFront) el.bgFront.value = state.bgFront;
			if (el.bgBack) el.bgBack.value = state.bgBack;
			if (el.accent) el.accent.value = state.accent;
			if (el.textPrimary) el.textPrimary.value = state.textPrimary;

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

	// Wgranie własnego logo (PNG / JPG / SVG -> usuwanie białego tła + wariant jasny dla ciemnych paneli)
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
			state.logoLightImg = null;
			state.logoIsDark = false;
			state.logoPngData = '';
			if (el.logoInput) el.logoInput.value = '';
			el.logoClear.hidden = true;
			el.logoHint.textContent = 'Maks. 2 MB. Białe tło z JPG/PNG usuwane automatycznie.';
			renderAll();
		});
	}

	// =========================================================================
	// ASYSTENT AI (GEMINI API + STUDYJNY FALLBACK BRANŻOWY)
	// =========================================================================
	function applyProposal(prop) {
		state.layout = prop.layout || state.layout;
		state.fontPair = prop.fontPair || 'sans-modern';
		state.bgFront = prop.bgFront || '#FAF9F6';
		state.bgBack = prop.bgBack || '#14171F';
		state.accent = prop.accent || '#0F766E';
		state.textPrimary = prop.textPrimary || '#14171F';
		state.textSecondary = prop.textSecondary || '#5C6675';
		state.textBack = prop.textBack || '#F8FAFC';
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
				el.aiStatus.textContent = 'Wpisz opis branży i stylu, aby AI mogło dobrać studyjną paletę i układ.';
				el.aiStatus.className = 'iz-cg-ai-status is-error';
				if (el.aiPrompt) el.aiPrompt.focus();
				return;
			}

			el.aiBtn.disabled = true;
			el.aiStatus.textContent = 'Projektuję 3 studyjne propozycje wizytówki...';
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

	renderAll();
})();
