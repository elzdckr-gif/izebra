/**
 * iZebra.pl — Generator wizytówek online
 * - 6 studyjnych układów DTP 1:1 z wektorowym PDF w krzywych (bezpieczny margines min. 8 mm od linii cięcia)
 * - Interaktywne przesuwanie (Drag & Drop myszką i dotykiem) logo oraz bloku tekstów + "Resetuj ułożenie"
 * - Czysty podgląd 72 DPI cały czas widoczny (bez znaku wodnego i bez rozmywania przy utracie fokusu)
 * - Przekierowanie na Wizytówki Standard lub Wizytówki Express 24h z automatycznym podpięciem Pliku nr 1 i Pliku nr 2
 */
(function () {
	'use strict';

	const root = document.getElementById('iz-cg-app');
	if (!root || typeof window.IZ_CARD_GEN === 'undefined') {
		return;
	}

	const CFG = window.IZ_CARD_GEN;

	// Wymiary 96x56 mm przy 72 DPI = 272 x 159 px (skala 1:1 z siatką 1134 x 661)
	const W300 = 1134;
	const H300 = 661;
	const SAFE300 = 130; // 3 mm spad + 8 mm bezpiecznego marginesu = 11 mm = 130 jednostek @ 300 DPI

	const W = 272;
	const H = 159;
	const SCALE_FROM_300 = W / W300;
	const BLEED = 8.5; // 3 mm
	const SAFE = SAFE300 * SCALE_FROM_300; // 11 mm od krawędzi brutto (8 mm od linii cięcia 90x50 mm)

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
		logoPngData: '',
		// Przesunięcia Drag & Drop w jednostkach siatki 1134x661 (1:1 z generatorem wektorowym PDF)
		logoOffsetX: 0,
		logoOffsetY: 0,
		textOffsetX: 0,
		textOffsetY: 0,
		backLogoOffsetX: 0,
		backLogoOffsetY: 0,
		backTextOffsetX: 0,
		backTextOffsetY: 0
	};

	// Aktualne prostokąty trafień (hitboxes) w jednostkach 1134x661 dla Drag & Drop
	const hitboxes = {
		front: { logo: null, text: null },
		back: { logo: null, text: null }
	};

	let activeDrag = null; // { side: 'front'|'back', target: 'logo'|'text', startX300, startY300, origOX, origOY }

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
		resetPosBtn: document.getElementById('iz-cg-reset-pos'),
		goStandardBtn: document.getElementById('iz-cg-go-standard'),
		goExpressBtn: document.getElementById('iz-cg-go-express'),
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

	function drawTextFit(ctx, text, x300, y300, maxW300, size300, weight, ff, align) {
		const str = (text || '').trim();
		if (!str) return;
		const s = SCALE_FROM_300;
		let px = size300 * s * 1.18;
		const maxW = maxW300 * s;
		ctx.textAlign = align || 'left';
		ctx.textBaseline = 'alphabetic';
		ctx.font = weight + ' ' + px.toFixed(2) + 'px ' + ff;
		const measured = ctx.measureText(str).width;
		if (maxW > 12 && measured > maxW) {
			px = Math.max(4.2, px * (maxW / measured));
			ctx.font = weight + ' ' + px.toFixed(2) + 'px ' + ff;
		}
		ctx.fillText(str, x300 * s, y300 * s);
	}

	function drawTrackedFit(ctx, text, x300, y300, maxW300, size300, weight, ff, align) {
		const str = (text || '').trim();
		if (!str) return;
		const upper = Array.from(str.toUpperCase());
		const tracked = upper.length <= 38 ? upper.join('\u2009') : str.toUpperCase();
		drawTextFit(ctx, tracked, x300, y300, maxW300, size300, weight, ff, align);
	}

	function drawContactIcon(ctx, type, cx300, cy300, color, bgColor) {
		const s = SCALE_FROM_300;
		const cx = cx300 * s;
		const cy = cy300 * s;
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
			ctx.arc(cx - 1.5, cy - 1.8, 0.9, 0, Math.PI * 2);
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
			ctx.arc(cx, cy - 0.9, 1.85, 0, Math.PI * 2);
			ctx.fill();
			ctx.beginPath();
			ctx.moveTo(cx - 1.6, cy - 0.2);
			ctx.lineTo(cx + 1.6, cy - 0.2);
			ctx.lineTo(cx, cy + 2.7);
			ctx.closePath();
			ctx.fill();
			ctx.fillStyle = bgColor;
			ctx.beginPath();
			ctx.arc(cx, cy - 0.9, 0.7, 0, Math.PI * 2);
			ctx.fill();
		}

		ctx.restore();
	}

	function drawContactsBlock(ctx, contacts, x300, yStart300, maxW300, lineH300, pt300, ff, textColor, iconColor, bgColor, twoCols) {
		if (!contacts.length) return;

		if (twoCols && contacts.length >= 2) {
			const colGap = 30;
			const colW = (maxW300 - colGap) / 2;
			const left = contacts.slice(0, 2);
			const right = contacts.slice(2);

			left.forEach(function (item, idx) {
				const ly = yStart300 + idx * lineH300;
				if (state.showIcons) {
					drawContactIcon(ctx, item.type, x300 + 11, ly - 8, iconColor, bgColor);
					ctx.fillStyle = textColor;
					drawTextFit(ctx, item.text, x300 + 36, ly, colW - 36, pt300, '400', ff, 'left');
				} else {
					ctx.fillStyle = textColor;
					drawTextFit(ctx, item.text, x300, ly, colW, pt300, '400', ff, 'left');
				}
			});

			const rx = x300 + colW + colGap;
			right.forEach(function (item, idx) {
				const ly = yStart300 + idx * lineH300;
				if (state.showIcons) {
					drawContactIcon(ctx, item.type, rx + 11, ly - 8, iconColor, bgColor);
					ctx.fillStyle = textColor;
					drawTextFit(ctx, item.text, rx + 36, ly, colW - 36, pt300, '400', ff, 'left');
				} else {
					ctx.fillStyle = textColor;
					drawTextFit(ctx, item.text, rx, ly, colW, pt300, '400', ff, 'left');
				}
			});
			return;
		}

		contacts.forEach(function (item, idx) {
			const ly = yStart300 + idx * lineH300;
			if (state.showIcons) {
				drawContactIcon(ctx, item.type, x300 + 11, ly - 8, iconColor, bgColor);
				ctx.fillStyle = textColor;
				drawTextFit(ctx, item.text, x300 + 38, ly, maxW300 - 38, pt300, '400', ff, 'left');
			} else {
				ctx.fillStyle = textColor;
				drawTextFit(ctx, item.text, x300, ly, maxW300, pt300, '400', ff, 'left');
			}
		});
	}

	function rebuildProcessedLogo() {
		if (!state.logoOrigImg) {
			state.logoImg = null;
			state.logoLightImg = null;
			state.logoIsDark = false;
			state.logoPngData = '';
			return;
		}
		const img = state.logoOrigImg;
		const maxDim = 750;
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
	 * Wstawia logo z uwzględnieniem przesunięcia Drag & Drop przyciętego do bezpiecznego obszaru 8 mm od linii cięcia (SAFE300 = 130).
	 */
	function placeLogo300(ctx, side, surfaceHex, boxX, boxY, maxW, maxH, align) {
		if (!state.logoImg) {
			hitboxes[side].logo = null;
			return { w: 0, h: 0, x: boxX, y: boxY };
		}
		const s = SCALE_FROM_300;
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
		let dy = boxY + (maxH - dh) / 2;

		const ox = side === 'back' ? state.backLogoOffsetX : state.logoOffsetX;
		const oy = side === 'back' ? state.backLogoOffsetY : state.logoOffsetY;

		dx = Math.max(SAFE300, Math.min(W300 - SAFE300 - dw, dx + ox));
		dy = Math.max(SAFE300, Math.min(H300 - SAFE300 - dh, dy + oy));

		ctx.drawImage(src, dx * s, dy * s, dw * s, dh * s);
		hitboxes[side].logo = { x: dx, y: dy, w: dw, h: dh };
		return { w: dw, h: dh, x: dx, y: dy };
	}

	function clampTextX(side, baseX, blockW, minX, maxRight) {
		const ox = side === 'back' ? state.backTextOffsetX : state.textOffsetX;
		const availW = Math.max(80, maxRight - minX);
		const bw = Math.min(blockW, availW);
		return Math.max(minX, Math.min(maxRight - bw, baseX + ox));
	}

	function clampTextY(side, baseTop, blockH, minTop, maxBot) {
		const oy = side === 'back' ? state.backTextOffsetY : state.textOffsetY;
		const bh = Math.min(blockH, maxBot - minTop);
		return Math.max(minTop, Math.min(maxBot - bh, baseTop + oy));
	}

	/**
	 * Dyskretna linia cięcia 90x50 mm + podczas przeciągania widoczna pomocnicza ramka bezpiecznego marginesu 8 mm.
	 */
	function drawGuides(ctx, side) {
		ctx.save();
		ctx.strokeStyle = 'rgba(15, 118, 110, 0.36)';
		ctx.lineWidth = 0.7;
		ctx.setLineDash([3, 3]);
		ctx.strokeRect(BLEED, BLEED, W - BLEED * 2, H - BLEED * 2);

		if (activeDrag && activeDrag.side === side) {
			ctx.strokeStyle = 'rgba(217, 119, 6, 0.55)';
			ctx.lineWidth = 0.7;
			ctx.setLineDash([2, 2]);
			ctx.strokeRect(SAFE, SAFE, W - SAFE * 2, H - SAFE * 2);

			const hb = hitboxes[side][activeDrag.target];
			if (hb) {
				const s = SCALE_FROM_300;
				ctx.strokeStyle = 'rgba(0, 168, 181, 0.85)';
				ctx.lineWidth = 0.9;
				ctx.setLineDash([2, 2]);
				ctx.strokeRect(hb.x * s - 2, hb.y * s - 2, hb.w * s + 4, hb.h * s + 4);
			}
		}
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
		const onAccentCol = hexLuminance(state.accent) < 145 ? '#F8FAFC' : '#14171F';

		hitboxes.front.logo = null;

		if (state.layout === 'studio-editorial') {
			// 1. STUDIO EDITORIAL (margines bezpieczny SAFE300 = 130)
			const xBase = SAFE300;
			const rightLim = W300 - SAFE300;
			let headerMax = rightLim - xBase;

			if (state.logoImg) {
				const placed = placeLogo300(ctx, 'front', state.bgFront, rightLim - 265, SAFE300, 265, 190, 'right');
				if (placed.y < 310) {
					headerMax = Math.max(320, (placed.x - 28) - xBase);
				}
			}

			const bTop = clampTextY('front', SAFE300, 392, SAFE300, H300 - SAFE300);
			const dShift = bTop - SAFE300;
			const tx = clampTextX('front', xBase, headerMax, SAFE300, rightLim);

			ctx.fillStyle = state.accent;
			ctx.fillRect(tx * s, (SAFE300 + 4 + dShift) * s, 68 * s, 5 * s);

			let yCur = 172 + dShift;
			if (company) {
				ctx.fillStyle = state.accent;
				drawTextFit(ctx, company.toUpperCase(), tx, yCur, headerMax, 33, '700', ff, 'left');
				yCur += fullname ? 56 : 38;
			}
			if (fullname) {
				ctx.fillStyle = state.textPrimary;
				drawTextFit(ctx, fullname, tx, yCur, headerMax, 40, '700', ff, 'left');
				yCur += role ? 40 : 32;
			}
			if (role) {
				ctx.fillStyle = state.textSecondary;
				drawTrackedFit(ctx, role, tx, yCur, headerMax, 18, '400', ff, 'left');
				yCur += 28;
			}

			const rows = Math.max(1, Math.ceil(contacts.length / 2));
			const divY = Math.min((H300 - SAFE300) - (rows * 48) - 10, Math.max(yCur + 36, 368 + dShift));
			ctx.fillStyle = hairCol;
			ctx.fillRect(tx * s, divY * s, (rightLim - tx) * s, 2 * s);

			drawContactsBlock(ctx, contacts, tx, divY + 44, rightLim - tx, 48, 22, ff, state.textPrimary, state.accent, state.bgFront, true);
			hitboxes.front.text = { x: tx, y: bTop, w: rightLim - tx, h: 392 };
		} else if (state.layout === 'split-left') {
			// 2. SPLIT LEFT (panel 370, teksty i logo >= 130 od krawędzi)
			const panelW = 370;
			ctx.fillStyle = state.accent;
			ctx.fillRect(0, 0, panelW * s, H);

			if (state.logoImg) {
				placeLogo300(ctx, 'front', state.accent, SAFE300, 180, panelW - SAFE300 - 28, 300, 'center');
			} else {
				const monoCx = (SAFE300 + panelW - 20) / 2;
				const mono = (company || 'IZ').slice(0, 2).toUpperCase();
				ctx.fillStyle = onAccentCol;
				drawTextFit(ctx, mono, monoCx, 350, panelW - SAFE300 - 24, 68, '700', ff, 'center');
			}

			const baseX = panelW + 46;
			const rightLim = W300 - SAFE300;
			const bodyMax = rightLim - baseX;

			const tx = clampTextX('front', baseX, bodyMax, panelW + 24, rightLim);
			const bTop = clampTextY('front', SAFE300, 392, SAFE300, H300 - SAFE300);
			const dShift = bTop - SAFE300;
			const bMax = rightLim - tx;

			let yCur = 166 + dShift;
			if (company) {
				ctx.fillStyle = state.accent;
				drawTextFit(ctx, company.toUpperCase(), tx, yCur, bMax, 31, '700', ff, 'left');
				yCur += fullname ? 54 : 36;
			}
			if (fullname) {
				ctx.fillStyle = state.textPrimary;
				drawTextFit(ctx, fullname, tx, yCur, bMax, 39, '700', ff, 'left');
				yCur += role ? 38 : 32;
			}
			if (role) {
				ctx.fillStyle = state.textSecondary;
				drawTrackedFit(ctx, role, tx, yCur, bMax, 17, '400', ff, 'left');
				yCur += 26;
			}

			const ruleY = Math.max(236 + dShift, Math.min(305 + dShift, yCur + 16));
			ctx.fillStyle = state.accent;
			ctx.fillRect(tx * s, ruleY * s, 84 * s, 4 * s);

			const lineH = contacts.length >= 4 ? 43 : 48;
			let yContact = ruleY + 44;
			const maxBot = H300 - SAFE300 - 4;
			if (contacts.length > 0 && (yContact + (contacts.length - 1) * lineH) > maxBot) {
				yContact = Math.max(ruleY + 32, maxBot - (contacts.length - 1) * lineH);
			}

			drawContactsBlock(ctx, contacts, tx, yContact, bMax, lineH, 21, ff, state.textPrimary, state.accent, state.bgFront, false);
			hitboxes.front.text = { x: tx, y: bTop, w: bMax, h: 392 };
		} else if (state.layout === 'dark-executive') {
			// 3. DARK EXECUTIVE
			ctx.fillStyle = state.accent;
			ctx.fillRect(0, (H300 - 44) * s, W, 44 * s);

			const xBase = SAFE300;
			const rightLim = W300 - SAFE300;
			let headerMax = rightLim - xBase;

			if (state.logoImg) {
				const placed = placeLogo300(ctx, 'front', state.bgFront, rightLim - 265, SAFE300, 265, 195, 'right');
				if (placed.y < 310) {
					headerMax = Math.max(320, (placed.x - 28) - xBase);
				}
			}

			const tx = clampTextX('front', xBase, headerMax, SAFE300, rightLim);
			const bTop = clampTextY('front', SAFE300, 392, SAFE300, H300 - SAFE300);
			const dShift = bTop - SAFE300;

			let yCur = 166 + dShift;
			if (company) {
				ctx.fillStyle = state.accent;
				drawTrackedFit(ctx, company, tx, yCur, headerMax, 22, '700', ff, 'left');
				yCur += fullname ? 56 : 38;
			}
			if (fullname) {
				ctx.fillStyle = state.textPrimary;
				drawTextFit(ctx, fullname, tx, yCur, headerMax, 41, '700', ff, 'left');
				yCur += role ? 40 : 32;
			}
			if (role) {
				ctx.fillStyle = state.textSecondary;
				drawTextFit(ctx, role, tx, yCur, headerMax, 22, '400', ff, 'left');
				yCur += 28;
			}

			const ruleY = Math.max(240 + dShift, Math.min(308 + dShift, yCur + 16));
			ctx.fillStyle = state.accent;
			ctx.fillRect(tx * s, ruleY * s, 96 * s, 4 * s);

			const lineH = contacts.length >= 4 ? 43 : 48;
			let yContact = ruleY + 44;
			const maxBot = H300 - SAFE300 - 4;
			if (contacts.length > 0 && (yContact + (contacts.length - 1) * lineH) > maxBot) {
				yContact = Math.max(ruleY + 32, maxBot - (contacts.length - 1) * lineH);
			}

			drawContactsBlock(ctx, contacts, tx, yContact, rightLim - tx, lineH, 21, ff, state.textPrimary, state.accent, state.bgFront, false);
			hitboxes.front.text = { x: tx, y: bTop, w: rightLim - tx, h: 392 };
		} else if (state.layout === 'soft-organic') {
			// 4. SOFT ORGANIC / BEAUTY
			ctx.fillStyle = mixHex(state.bgFront, state.accent, 0.16);
			ctx.beginPath();
			ctx.ellipse((W300 + 40) * s, H * 0.46, 380 * s, 430 * s, 0, 0, Math.PI * 2);
			ctx.fill();

			ctx.fillStyle = mixHex(state.bgFront, state.accent, 0.28);
			ctx.beginPath();
			ctx.ellipse((W300 + 115) * s, H * 0.62, 280 * s, 310 * s, 0, 0, Math.PI * 2);
			ctx.fill();

			const xBase = SAFE300;
			const rightLim = W300 - SAFE300;
			let headerMax = 580;

			if (state.logoImg) {
				const placed = placeLogo300(ctx, 'front', state.bgFront, rightLim - 265, 155, 265, 220, 'center');
				headerMax = Math.max(320, (placed.x - 28) - xBase);
			}

			const tx = clampTextX('front', xBase, headerMax, SAFE300, rightLim);
			const bTop = clampTextY('front', SAFE300, 392, SAFE300, H300 - SAFE300);
			const dShift = bTop - SAFE300;

			let yCur = 168 + dShift;
			if (company) {
				ctx.fillStyle = state.accent;
				drawTextFit(ctx, company, tx, yCur, headerMax, 34, '700', ff, 'left');
				yCur += fullname ? 54 : 36;
			}
			if (fullname) {
				ctx.fillStyle = state.textPrimary;
				drawTextFit(ctx, fullname, tx, yCur, headerMax, 39, '700', ff, 'left');
				yCur += role ? 38 : 32;
			}
			if (role) {
				ctx.fillStyle = state.textSecondary;
				drawTrackedFit(ctx, role, tx, yCur, headerMax, 17, '400', ff, 'left');
				yCur += 26;
			}

			const lineH = contacts.length >= 4 ? 43 : 48;
			let yContact = Math.max(250 + dShift, Math.min(336 + dShift, yCur + 32));
			const maxBot = H300 - SAFE300 - 4;
			if (contacts.length > 0 && (yContact + (contacts.length - 1) * lineH) > maxBot) {
				yContact = Math.max(yCur + 24, maxBot - (contacts.length - 1) * lineH);
			}

			const contactsMaxW = Math.min(headerMax + 30, rightLim - tx);
			drawContactsBlock(ctx, contacts, tx, yContact, contactsMaxW, lineH, 21, ff, state.textPrimary, state.accent, state.bgFront, false);
			hitboxes.front.text = { x: tx, y: bTop, w: headerMax, h: 392 };
		} else if (state.layout === 'bold-brand') {
			// 5. BOLD BRAND
			const bandH = 256;
			ctx.fillStyle = state.accent;
			ctx.fillRect(0, 0, W, bandH * s);

			const xBase = SAFE300;
			const rightLim = W300 - SAFE300;

			if (state.logoImg) {
				const placed = placeLogo300(ctx, 'front', state.accent, xBase, SAFE300, 235, 112, 'left');
				const rightSpace = rightLim - (placed.x + placed.w + 30);
				const leftSpace = (placed.x - 30) - xBase;
				const useRight = rightSpace >= leftSpace;
				const hx = useRight ? (placed.x + placed.w + 30) : xBase;
				const hmax = Math.max(0, useRight ? rightSpace : leftSpace);
				if (hmax >= 80) {
					ctx.fillStyle = onAccentCol;
					if (company) {
						drawTextFit(ctx, company.toUpperCase(), hx, tagline ? 174 : 192, hmax, 34, '700', ff, 'left');
					}
					if (tagline) {
						drawTextFit(ctx, tagline, hx, 216, hmax, 19, '400', ff, 'left');
					}
				}
			} else {
				ctx.fillStyle = onAccentCol;
				if (company) {
					drawTextFit(ctx, company.toUpperCase(), xBase, tagline ? 174 : 196, rightLim - xBase, 38, '700', ff, 'left');
				}
				if (tagline) {
					drawTextFit(ctx, tagline, xBase, 218, rightLim - xBase, 19, '400', ff, 'left');
				}
			}

			const hasPerson = !!(fullname || role);
			const bTop = clampTextY('front', bandH + 36, 235, bandH + 20, H300 - SAFE300);
			const dShift = bTop - (bandH + 36);
			const blockSpanW = hasPerson ? Math.min(rightLim - xBase, 740) : (rightLim - xBase);
			const tx = clampTextX('front', xBase, blockSpanW, SAFE300, rightLim);

			if (hasPerson) {
				const col1W = 340;
				const divX = tx + col1W + 22;
				ctx.fillStyle = hairCol;
				ctx.fillRect(divX * s, (bandH + 36 + dShift) * s, 2 * s, ((H300 - SAFE300) - (bandH + 36 + dShift)) * s);

				let py = bandH + 90 + dShift;
				if (fullname) {
					ctx.fillStyle = state.textPrimary;
					drawTextFit(ctx, fullname, tx, py, col1W, 35, '700', ff, 'left');
					py += 44;
				}
				if (role) {
					ctx.fillStyle = state.textSecondary;
					drawTrackedFit(ctx, role, tx, py, col1W, 17, '400', ff, 'left');
				}

				const col2X = divX + 28;
				const col2W = Math.max(180, rightLim - col2X);
				const lineH = contacts.length >= 4 ? 45 : 52;
				drawContactsBlock(ctx, contacts, col2X, bandH + 78 + dShift, col2W, lineH, 21, ff, state.textPrimary, state.accent, state.bgFront, false);
			} else {
				drawContactsBlock(ctx, contacts, tx, bandH + 96 + dShift, rightLim - tx, 56, 22, ff, state.textPrimary, state.accent, state.bgFront, true);
			}

			hitboxes.front.text = { x: tx, y: bTop, w: rightLim - tx, h: 235 };
		} else {
			// 6. TECH & CLEAN
			ctx.fillStyle = state.accent;
			ctx.fillRect(0, 0, 52 * s, H);

			ctx.fillStyle = mixHex(state.bgFront, state.accent, 0.22);
			for (let dx = 0; dx < 4; dx++) {
				for (let dy = 0; dy < 3; dy++) {
					ctx.beginPath();
					ctx.arc((W300 - SAFE300 - dx * 26) * s, (SAFE300 + dy * 26) * s, 0.85, 0, Math.PI * 2);
					ctx.fill();
				}
			}

			const xBase = SAFE300;
			const rightLim = W300 - SAFE300;
			let headerMax = rightLim - xBase;

			if (state.logoImg) {
				const placed = placeLogo300(ctx, 'front', state.bgFront, rightLim - 260, SAFE300, 260, 190, 'right');
				if (placed.y < 310) {
					headerMax = Math.max(320, (placed.x - 28) - xBase);
				}
			}

			const tx = clampTextX('front', xBase, headerMax, SAFE300, rightLim);
			const bTop = clampTextY('front', SAFE300, 392, SAFE300, H300 - SAFE300);
			const dShift = bTop - SAFE300;

			let yCur = 166 + dShift;
			if (company) {
				ctx.fillStyle = state.accent;
				drawTextFit(ctx, company.toUpperCase(), tx, yCur, headerMax, 32, '700', ff, 'left');
				yCur += fullname ? 54 : 36;
			}
			if (fullname) {
				ctx.fillStyle = state.textPrimary;
				drawTextFit(ctx, fullname, tx, yCur, headerMax, 40, '700', ff, 'left');
				yCur += role ? 38 : 32;
			}
			if (role) {
				ctx.fillStyle = state.textSecondary;
				drawTrackedFit(ctx, role, tx, yCur, headerMax, 17, '400', ff, 'left');
				yCur += 26;
			}

			const divY = Math.max(244 + dShift, Math.min(310 + dShift, yCur + 18));
			ctx.fillStyle = hairCol;
			ctx.fillRect(tx * s, divY * s, (rightLim - tx) * s, 2 * s);
			ctx.fillStyle = state.accent;
			ctx.fillRect(tx * s, divY * s, 108 * s, 4 * s);

			const lineH = contacts.length >= 4 ? 43 : 48;
			let yContact = divY + 44;
			const maxBot = H300 - SAFE300 - 4;
			if (contacts.length > 0 && (yContact + (contacts.length - 1) * lineH) > maxBot) {
				yContact = Math.max(divY + 32, maxBot - (contacts.length - 1) * lineH);
			}

			drawContactsBlock(ctx, contacts, tx, yContact, rightLim - tx, lineH, 21, ff, state.textPrimary, state.accent, state.bgFront, false);
			hitboxes.front.text = { x: tx, y: bTop, w: rightLim - tx, h: 392 };
		}

		drawGuides(ctx, 'front');
	}

	function renderBack() {
		if (!ctxBack) return;
		const ctx = ctxBack;
		const s = SCALE_FROM_300;
		const ff = getFontFamily(state.fontPair);

		ctx.clearRect(0, 0, W, H);
		fillCardBackground(ctx, state.bgBack);

		hitboxes.back.logo = null;

		if (state.layout === 'dark-executive' || state.layout === 'split-left') {
			ctx.fillStyle = state.accent;
			ctx.fillRect(0, (H300 - 44) * s, W, 44 * s);
		} else if (state.layout === 'bold-brand') {
			ctx.fillStyle = state.accent;
			ctx.fillRect(0, 0, W, 44 * s);
		} else if (state.layout === 'tech-clean') {
			ctx.fillStyle = state.accent;
			ctx.fillRect(0, 0, 52 * s, H);
		} else if (state.layout === 'soft-organic') {
			ctx.fillStyle = mixHex(state.bgBack, state.accent, 0.22);
			ctx.beginPath();
			ctx.ellipse((W300 + 60) * s, H * 0.5, 320 * s, 370 * s, 0, 0, Math.PI * 2);
			ctx.fill();
		} else {
			ctx.fillStyle = state.accent;
			ctx.fillRect(0, (H300 - 38) * s, W, 38 * s);
		}

		const backMax = W300 - SAFE300 * 2;
		let cyBase = 330;
		if (state.logoImg) {
			placeLogo300(ctx, 'back', state.bgBack, (W300 - 360) / 2, SAFE300, 360, 210, 'center');
			cyBase = 405;
		}

		const company = (state.company || '').trim();
		const tagline = (state.tagline || '').trim();
		const website = (state.website || '').trim();

		const cx = Math.max(SAFE300 + 160, Math.min(W300 - SAFE300 - 160, W300 / 2 + state.backTextOffsetX));
		const cy = Math.max(SAFE300 + 40, Math.min(H300 - SAFE300 - (website ? 64 : 10), cyBase + state.backTextOffsetY));
		const availBackMax = Math.min(backMax, Math.max(200, 2 * Math.min(cx - SAFE300, (W300 - SAFE300) - cx)));

		if (company) {
			ctx.fillStyle = state.textBack;
			drawTrackedFit(ctx, company, cx, cy, availBackMax, state.logoImg ? 28 : 38, '700', ff, 'center');
		}
		if (tagline) {
			ctx.fillStyle = state.accent;
			drawTextFit(ctx, tagline, cx, Math.min(H300 - SAFE300 - 36, cy + 44), availBackMax, 20, '400', ff, 'center');
		}
		if (website) {
			ctx.fillStyle = state.textBack;
			drawTextFit(ctx, website, cx, H300 - SAFE300 - 6, availBackMax, 22, '400', ff, 'center');
		}

		hitboxes.back.text = { x: cx - 220, y: cy - 38, w: 440, h: 120 };
		drawGuides(ctx, 'back');
	}

	function renderAll() {
		renderFront();
		if (state.sides === 'double') {
			el.backWrap.hidden = false;
			renderBack();
		} else {
			el.backWrap.hidden = true;
		}
	}

	// =========================================================================
	// INTERAKTYWNE PRZESUWANIE MYSZKĄ I DOTYKIEM (DRAG & DROP) + BLOKADA PRAWOKLIKU
	// =========================================================================
	function getCanvasPoint300(canvas, clientX, clientY) {
		const rect = canvas.getBoundingClientRect();
		if (!rect.width || !rect.height) return { x: 0, y: 0 };
		return {
			x: ((clientX - rect.left) / rect.width) * W300,
			y: ((clientY - rect.top) / rect.height) * H300
		};
	}

	function hitTestSide(side, pt300) {
		const hbLogo = hitboxes[side].logo;
		if (hbLogo && pt300.x >= hbLogo.x - 16 && pt300.x <= hbLogo.x + hbLogo.w + 16 && pt300.y >= hbLogo.y - 16 && pt300.y <= hbLogo.y + hbLogo.h + 16) {
			return 'logo';
		}
		const hbText = hitboxes[side].text;
		if (hbText && pt300.x >= hbText.x - 16 && pt300.x <= hbText.x + hbText.w + 16 && pt300.y >= hbText.y - 16 && pt300.y <= hbText.y + hbText.h + 16) {
			return 'text';
		}
		return 'text';
	}

	function bindCanvasDrag(canvas, side) {
		if (!canvas) return;

		canvas.addEventListener('contextmenu', function (e) {
			e.preventDefault();
			return false;
		});

		canvas.addEventListener('pointerdown', function (e) {
			if (e.button && e.button !== 0) return;
			const pt = getCanvasPoint300(canvas, e.clientX, e.clientY);
			const target = hitTestSide(side, pt);
			if (!target) return;

			e.preventDefault();
			if (canvas.setPointerCapture) {
				try { canvas.setPointerCapture(e.pointerId); } catch (err) {}
			}

			let origOX = 0;
			let origOY = 0;
			if (side === 'back') {
				origOX = target === 'logo' ? state.backLogoOffsetX : state.backTextOffsetX;
				origOY = target === 'logo' ? state.backLogoOffsetY : state.backTextOffsetY;
			} else {
				origOX = target === 'logo' ? state.logoOffsetX : state.textOffsetX;
				origOY = target === 'logo' ? state.logoOffsetY : state.textOffsetY;
			}

			activeDrag = {
				side: side,
				target: target,
				pointerId: e.pointerId,
				startX300: pt.x,
				startY300: pt.y,
				origOX: origOX,
				origOY: origOY
			};
			canvas.classList.add('is-dragging');
			renderAll();
		});

		canvas.addEventListener('pointermove', function (e) {
			const pt = getCanvasPoint300(canvas, e.clientX, e.clientY);
			if (!activeDrag || activeDrag.side !== side) {
				const hoverTarget = hitTestSide(side, pt);
				canvas.style.cursor = hoverTarget ? 'grab' : 'default';
				return;
			}
			e.preventDefault();
			const dx = pt.x - activeDrag.startX300;
			const dy = pt.y - activeDrag.startY300;

			if (side === 'back') {
				if (activeDrag.target === 'logo') {
					state.backLogoOffsetX = activeDrag.origOX + dx;
					state.backLogoOffsetY = activeDrag.origOY + dy;
				} else {
					state.backTextOffsetX = activeDrag.origOX + dx;
					state.backTextOffsetY = activeDrag.origOY + dy;
				}
			} else {
				if (activeDrag.target === 'logo') {
					state.logoOffsetX = activeDrag.origOX + dx;
					state.logoOffsetY = activeDrag.origOY + dy;
				} else {
					state.textOffsetX = activeDrag.origOX + dx;
					state.textOffsetY = activeDrag.origOY + dy;
				}
			}
			renderAll();
		});

		function endDrag(e) {
			if (!activeDrag || activeDrag.side !== side) return;
			if (canvas.releasePointerCapture && e && typeof e.pointerId === 'number') {
				try { canvas.releasePointerCapture(e.pointerId); } catch (err) {}
			}
			// Zapisz realnie przycięty offset, aby kolejne przesunięcie startowało bez "martwego luzu"
			activeDrag = null;
			canvas.classList.remove('is-dragging');
			renderAll();
		}

		canvas.addEventListener('pointerup', endDrag);
		canvas.addEventListener('pointercancel', endDrag);
	}

	bindCanvasDrag(el.canvasFront, 'front');
	bindCanvasDrag(el.canvasBack, 'back');

	if (el.protectedStage) {
		el.protectedStage.addEventListener('contextmenu', function (e) {
			e.preventDefault();
			return false;
		});
	}

	function resetOffsets() {
		state.logoOffsetX = 0;
		state.logoOffsetY = 0;
		state.textOffsetX = 0;
		state.textOffsetY = 0;
		state.backLogoOffsetX = 0;
		state.backLogoOffsetY = 0;
		state.backTextOffsetX = 0;
		state.backTextOffsetY = 0;
		renderAll();
	}

	if (el.resetPosBtn) {
		el.resetPosBtn.addEventListener('click', resetOffsets);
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

	if (el.templates) {
		el.templates.addEventListener('click', function (e) {
			const btn = e.target.closest('.iz-cg-tpl-btn');
			if (!btn) return;
			const layout = btn.getAttribute('data-layout');
			if (!layout) return;
			const prevDark = hexLuminance(state.bgFront) < 120;
			state.layout = layout;
			resetOffsets();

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
					state.logoOffsetX = 0;
					state.logoOffsetY = 0;
					state.backLogoOffsetX = 0;
					state.backLogoOffsetY = 0;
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
			state.logoOffsetX = 0;
			state.logoOffsetY = 0;
			state.backLogoOffsetX = 0;
			state.backLogoOffsetY = 0;
			if (el.logoInput) el.logoInput.value = '';
			el.logoClear.hidden = true;
			el.logoHint.textContent = 'Maks. 2 MB. Białe tło z JPG/PNG usuwane automatycznie.';
			renderAll();
		});
	}

	// =========================================================================
	// ASYSTENT AI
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
		resetOffsets();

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
						el.aiStatus.textContent = 'Gotowe! Wybierz jedną z 3 propozycji poniżej lub przesuń elementy myszką.';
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
	// GENEROWANIE WEKTOROWEGO PDF W KRZYWYCH + PRZEKIEROWANIE NA KARTĘ PRODUKTU
	// =========================================================================
	function prepareAndGoToProduct(targetMode) {
		if (!state.company.trim() && !state.fullname.trim()) {
			el.orderStatus.textContent = 'Wpisz przynajmniej nazwę firmy przed przejściem dalej.';
			el.orderStatus.className = 'iz-cg-order-status is-error';
			return;
		}

		if (el.goStandardBtn) el.goStandardBtn.disabled = true;
		if (el.goExpressBtn) el.goExpressBtn.disabled = true;

		const label = targetMode === 'express' ? 'Wizytówki Express 24h' : 'Wizytówki Standard';
		el.orderStatus.textContent = 'Generuję wektorowy plik PDF w krzywych (96×56 mm) i przenoszę na kartę ' + label + '...';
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
			removeLogoBg: state.removeLogoBg,
			logoOffsetX: Math.round(state.logoOffsetX),
			logoOffsetY: Math.round(state.logoOffsetY),
			textOffsetX: Math.round(state.textOffsetX),
			textOffsetY: Math.round(state.textOffsetY),
			backLogoOffsetX: Math.round(state.backLogoOffsetX),
			backLogoOffsetY: Math.round(state.backLogoOffsetY),
			backTextOffsetX: Math.round(state.backTextOffsetX),
			backTextOffsetY: Math.round(state.backTextOffsetY)
		};

		const fd = new FormData();
		fd.append('action', 'iz_card_prepare_files');
		fd.append('nonce', CFG.nonce);
		fd.append('target_mode', targetMode);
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
					el.orderStatus.textContent = 'Gotowe! Załączam pliki produkcyjne na karcie produktu...';
					el.orderStatus.className = 'iz-cg-order-status is-success';
					window.location.href = res.data.redirect_url;
				} else {
					const msg = (res && res.data && res.data.message) ? res.data.message : 'Nie udało się przygotować plików produkcyjnych.';
					el.orderStatus.textContent = msg;
					el.orderStatus.className = 'iz-cg-order-status is-error';
					if (el.goStandardBtn) el.goStandardBtn.disabled = false;
					if (el.goExpressBtn) el.goExpressBtn.disabled = false;
				}
			})
			.catch(function () {
				el.orderStatus.textContent = 'Błąd połączenia podczas generowania pliku produkcyjnego.';
				el.orderStatus.className = 'iz-cg-order-status is-error';
				if (el.goStandardBtn) el.goStandardBtn.disabled = false;
				if (el.goExpressBtn) el.goExpressBtn.disabled = false;
			});
	}

	if (el.goStandardBtn) {
		el.goStandardBtn.addEventListener('click', function () {
			prepareAndGoToProduct('standard');
		});
	}

	if (el.goExpressBtn) {
		el.goExpressBtn.addEventListener('click', function () {
			prepareAndGoToProduct('express');
		});
	}

	renderAll();
})();
