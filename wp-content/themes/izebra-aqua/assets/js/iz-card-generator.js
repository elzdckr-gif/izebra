/**
 * iZebra.pl — Generator wizytówek „Opisz wizytówkę -> AI generuje 3 propozycje”
 * (Konva.js Retina + Matematyczny walidator układu 6 mm + wektorowy PDF w krzywych)
 */
(function () {
	'use strict';

	const root = document.getElementById('iz-cg-app');
	if (!root || typeof window.IZ_CARD_GEN === 'undefined' || typeof window.Konva === 'undefined') {
		return;
	}

	const CFG = window.IZ_CARD_GEN;
	const PT_TO_MM = 25.4 / 72;
	const BLEED_MM = 3;
	const SAFE_MARGIN_MM = 6;
	const BASE_PX_PER_MM = 5.2;
	const STORAGE_KEY = 'iz_cg_form_v3';

	window.Konva.pixelRatio = Math.max(2.5, window.devicePixelRatio || 1);

	const SAMPLE_FIELDS = {
		company: 'Studio Urody Lumina',
		fullname: 'Anna Kowalska',
		role: 'Kosmetolog & Właścicielka',
		phone: '+48 504 444 498',
		email: 'kontakt@lumina-studio.pl',
		website: 'www.lumina-studio.pl',
		address: 'ul. Mokotowska 42, 00-543 Warszawa',
		extra: ''
	};

	const DEFAULT_DESIGN = {
		name: 'Studio Minimal',
		layoutType: 'left-classic',
		logoPosition: 'top-right',
		front: { bgColorHex: '#FFFFFF', accentColorHex: '#0F766E', primaryTextHex: '#0F172A', secondaryTextHex: '#334155', fontFamily: 'Montserrat', accentBar: 'none', bgDataUrl: '' },
		back: { bgColorHex: '#14171F', accentColorHex: '#0F766E', primaryTextHex: '#FFFFFF', secondaryTextHex: '#E2E8F0', centerLogoAndQr: true }
	};

	const fieldsData = Object.assign({}, SAMPLE_FIELDS);

	const state = {
		format: '90x50',
		sides: 'single',
		activeSide: 'front',
		viewMode: 'work',
		editMode: 'text',
		zoom: 1,
		backMode: 'center-brand',
		backHeadline: 'Nasza oferta',
		backOffer: '• Zabiegi pielęgnacyjne twarzy\n• Stylizacja brwi i rzęs\n• Konsultacje kosmetologiczne',
		design: JSON.parse(JSON.stringify(DEFAULT_DESIGN)),
		hasGeneratedOnce: false,
		selectedId: null,
		bgColorFront: '#FFFFFF',
		bgColorBack: '#14171F',
		accentFront: '#0F766E',
		accentBack: '#0F766E',
		accentBarFront: 'none',
		accentBarBack: 'none',
		dividerYFront: 0,
		dividerYBack: 0,
		bgImageFrontData: '',
		bgImageBackData: '',
		bgImageFrontObj: null,
		bgImageBackObj: null,
		bgBoxFront: null,
		bgBoxBack: null,
		logoBgMode: 'none',
		logoBgTol: 38,
		logoOrigImg: null,
		logoImg: null,
		logoPngData: '',
		logoBackMode: 'same',
		logoBackOrigImg: null,
		logoBackImg: null,
		logoBackPngData: '',
		uploadedRawDataUrl: '',
		uploadedFileName: '',
		uploadedFileType: '',
		uploadRole: 'logo',
		logoBoxFront: { xMm: 62, yMm: 6, wMm: 22, hMm: 13 },
		logoBoxBack: { xMm: 33, yMm: 10, wMm: 24, hMm: 13 },
		qrEnabled: false,
		qrText: '',
		qrPlacement: 'front',
		qrColorMode: 'auto',
		qrBoxFront: null,
		qrBoxBack: null,
		elementsFront: [],
		elementsBack: []
	};

	const el = {
		clearFieldsBtn: document.getElementById('iz-cg-clear-fields'),
		restoreFieldsBtn: document.getElementById('iz-cg-restore-fields'),
		backFieldsWrap: document.getElementById('iz-cg-back-fields'),
		backMode: document.getElementById('iz-cg-back-mode'),
		backOfferFields: document.getElementById('iz-cg-back-offer-fields'),
		backHeadline: document.getElementById('iz-cg-back-headline'),
		backOffer: document.getElementById('iz-cg-back-offer'),
		logoInput: document.getElementById('iz-cg-logo'),
		logoClear: document.getElementById('iz-cg-logo-clear'),
		logoHint: document.getElementById('iz-cg-logo-hint'),
		uploadRoleBox: document.getElementById('iz-cg-upload-role-box'),
		reconstructPanel: document.getElementById('iz-cg-reconstruct-panel'),
		reconstructNotes: document.getElementById('iz-cg-reconstruct-notes'),
		reconstructBtn: document.getElementById('iz-cg-reconstruct-btn'),
		clarifyBox: document.getElementById('iz-cg-clarify-box'),
		clarifyList: document.getElementById('iz-cg-clarify-list'),
		clarifyApply: document.getElementById('iz-cg-clarify-apply'),
		reconstructStatus: document.getElementById('iz-cg-reconstruct-status'),
		logoBgTools: document.getElementById('iz-cg-logo-bg-tools'),
		logoTol: document.getElementById('iz-cg-logo-tol'),
		logoTolVal: document.getElementById('iz-cg-logo-tol-val'),
		logoBackWrap: document.getElementById('iz-cg-logo-back-wrap'),
		logoBackUploadRow: document.getElementById('iz-cg-logo-back-upload-row'),
		logoBackInput: document.getElementById('iz-cg-logo-back'),
		logoBackClear: document.getElementById('iz-cg-logo-back-clear'),
		qrEnable: document.getElementById('iz-cg-qr-enable'),
		qrFields: document.getElementById('iz-cg-qr-fields'),
		qrText: document.getElementById('iz-cg-qr-text'),
		qrPlacement: document.getElementById('iz-cg-qr-placement'),
		qrColorMode: document.getElementById('iz-cg-qr-color-mode'),
		aiPrompt: document.getElementById('iz-cg-ai-prompt'),
		aiChips: document.getElementById('iz-cg-ai-chips'),
		aiBtn: document.getElementById('iz-cg-ai-btn'),
		aiBtnLabel: document.getElementById('iz-cg-ai-btn-label'),
		aiQuota: document.getElementById('iz-cg-ai-quota'),
		aiStatus: document.getElementById('iz-cg-ai-status'),
		bgUpload: document.getElementById('iz-cg-bg-upload'),
		bgColorInput: document.getElementById('iz-cg-bg-color'),
		bgTools: document.getElementById('iz-cg-bg-tools'),
		bgFitBtn: document.getElementById('iz-cg-bg-fit'),
		bgCenterBtn: document.getElementById('iz-cg-bg-center'),
		bgClearBtn: document.getElementById('iz-cg-bg-clear'),
		tabBack: document.getElementById('iz-cg-tab-back'),
		resetPosBtn: document.getElementById('iz-cg-reset-pos'),
		konvaMount: document.getElementById('iz-cg-konva-mount'),
		legend: document.getElementById('iz-cg-legend'),
		dimBleed: document.getElementById('iz-cg-dim-bleed'),
		dimTrim: document.getElementById('iz-cg-dim-trim'),
		addLineBtn: document.getElementById('iz-cg-add-line'),
		selectedLabel: document.getElementById('iz-cg-selected-label'),
		lineEmptyHint: document.getElementById('iz-cg-line-empty-hint'),
		lineControls: document.getElementById('iz-cg-line-controls'),
		elText: document.getElementById('iz-cg-el-text'),
		elFont: document.getElementById('iz-cg-el-font'),
		elSize: document.getElementById('iz-cg-el-size'),
		elBold: document.getElementById('iz-cg-el-bold'),
		elColor: document.getElementById('iz-cg-el-color'),
		elDelete: document.getElementById('iz-cg-el-delete'),
		elIconType: document.getElementById('iz-cg-el-icon-type'),
		elIconStyle: document.getElementById('iz-cg-el-icon-style'),
		goStandardBtn: document.getElementById('iz-cg-go-standard'),
		goExpressBtn: document.getElementById('iz-cg-go-express'),
		orderStatus: document.getElementById('iz-cg-order-status')
	};

	let stage = null;
	let bgLayer = null;
	let contentLayer = null;
	let guideLayer = null;
	let uidSeq = 1;

	function getFormatDims() {
		if (state.format === '85x55') {
			return { trimW: 85, trimH: 55, bleedW: 91, bleedH: 61 };
		}
		return { trimW: 90, trimH: 50, bleedW: 96, bleedH: 56 };
	}

	function getPxPerMm() {
		return BASE_PX_PER_MM * state.zoom;
	}

	function hexLuminance(hex) {
		const h = (hex || '#FFFFFF').replace('#', '');
		if (h.length !== 6) return 1;
		const r = parseInt(h.slice(0, 2), 16) / 255;
		const g = parseInt(h.slice(2, 4), 16) / 255;
		const b = parseInt(h.slice(4, 6), 16) / 255;
		return 0.299 * r + 0.587 * g + 0.114 * b;
	}

	function getActiveElements() {
		return state.activeSide === 'back' ? state.elementsBack : state.elementsFront;
	}

	function getSelectedElement() {
		const list = getActiveElements();
		for (let i = 0; i < list.length; i++) {
			if (list[i].id === state.selectedId) return list[i];
		}
		return null;
	}

	function saveFormToStorage() {
		try {
			const payload = {
				format: state.format,
				sides: state.sides,
				backMode: state.backMode,
				backHeadline: state.backHeadline,
				backOffer: state.backOffer,
				qrEnabled: state.qrEnabled,
				qrText: state.qrText,
				qrPlacement: state.qrPlacement,
				qrColorMode: state.qrColorMode,
				aiPrompt: el.aiPrompt ? el.aiPrompt.value : '',
				fields: fieldsData
			};
			window.localStorage.setItem(STORAGE_KEY, JSON.stringify(payload));
		} catch (e) {}
	}

	function restoreFormFromStorage() {
		try {
			const raw = window.localStorage.getItem(STORAGE_KEY);
			if (!raw) return;
			const d = JSON.parse(raw);
			if (!d || typeof d !== 'object') return;
			if (d.format === '85x55' || d.format === '90x50') state.format = d.format;
			if (d.sides === 'double' || d.sides === 'single') state.sides = d.sides;
			if (d.backMode === 'offer' || d.backMode === 'center-brand') state.backMode = d.backMode;
			if (typeof d.backHeadline === 'string') state.backHeadline = d.backHeadline;
			if (typeof d.backOffer === 'string') state.backOffer = d.backOffer;
			if (typeof d.qrEnabled === 'boolean') state.qrEnabled = d.qrEnabled;
			if (typeof d.qrText === 'string') state.qrText = d.qrText;
			if (d.qrPlacement) state.qrPlacement = d.qrPlacement;
			if (d.qrColorMode) state.qrColorMode = d.qrColorMode;
			if (d.fields && typeof d.fields === 'object') {
				Object.keys(fieldsData).forEach(function (k) {
					if (typeof d.fields[k] === 'string') fieldsData[k] = d.fields[k];
				});
			}
			syncInputsFromState(d.aiPrompt);
		} catch (e) {}
	}

	function syncInputsFromState(aiPromptStr) {
		root.querySelectorAll('input[data-field]').forEach(function (inp) {
			const k = inp.getAttribute('data-field');
			if (typeof fieldsData[k] === 'string') inp.value = fieldsData[k];
		});
		root.querySelectorAll('input[name="iz_cg_format"]').forEach(function (r) {
			r.checked = (r.value === state.format);
			r.closest('.iz-cg-radio-pill').classList.toggle('is-active', r.checked);
		});
		root.querySelectorAll('input[name="iz_cg_sides"]').forEach(function (r) {
			r.checked = (r.value === state.sides);
			r.closest('.iz-cg-radio-pill').classList.toggle('is-active', r.checked);
		});
		if (el.backFieldsWrap) el.backFieldsWrap.hidden = (state.sides !== 'double');
		if (el.tabBack) el.tabBack.hidden = (state.sides !== 'double');
		if (el.backMode) el.backMode.value = state.backMode;
		if (el.backOfferFields) el.backOfferFields.hidden = (state.backMode !== 'offer');
		if (el.backHeadline) el.backHeadline.value = state.backHeadline;
		if (el.backOffer) el.backOffer.value = state.backOffer;
		if (el.qrEnable) el.qrEnable.checked = state.qrEnabled;
		if (el.qrFields) el.qrFields.hidden = !state.qrEnabled;
		if (el.qrText) el.qrText.value = state.qrText;
		if (el.qrPlacement) el.qrPlacement.value = state.qrPlacement;
		if (el.qrColorMode) el.qrColorMode.value = state.qrColorMode;
		if (typeof aiPromptStr === 'string' && el.aiPrompt) el.aiPrompt.value = aiPromptStr;
		syncBackLogoControls();
	}

	function buildQrModules(text) {
		const txt = (text || '').trim();
		if (!txt || typeof window.qrcode !== 'function') return null;
		try {
			const qr = window.qrcode(0, 'M');
			qr.addData(txt);
			qr.make();
			const n = qr.getModuleCount();
			const rows = [];
			for (let r = 0; r < n; r++) {
				let row = '';
				for (let c = 0; c < n; c++) {
					row += qr.isDark(r, c) ? '1' : '0';
				}
				rows.push(row);
			}
			return rows;
		} catch (e) {
			return null;
		}
	}

	function fitLogoBoxToAspect(box, img) {
		if (!box || !img) return box;
		const nw = img.naturalWidth || img.width || 0;
		const nh = img.naturalHeight || img.height || 0;
		if (!nw || !nh) return box;
		const maxW = Math.max(4, box.wMm);
		const maxH = Math.max(4, box.hMm);
		const scale = Math.min(maxW / nw, maxH / nh);
		const fitW = +(nw * scale).toFixed(2);
		const fitH = +(nh * scale).toFixed(2);
		return {
			xMm: +(box.xMm + (maxW - fitW) / 2).toFixed(2),
			yMm: +(box.yMm + (maxH - fitH) / 2).toFixed(2),
			wMm: fitW,
			hMm: fitH
		};
	}

	function measureWrappedHeightMm(text, fontFamily, fontSizePt, bold, maxWMm) {
		const testPxPerMm = 4;
		const fontPx = fontSizePt * PT_TO_MM * testPxPerMm;
		const node = new Konva.Text({
			text: text,
			fontFamily: fontFamily || 'Montserrat',
			fontSize: fontPx,
			fontStyle: bold ? 'bold' : 'normal',
			width: Math.max(12, maxWMm * testPxPerMm),
			wrap: 'word',
			lineHeight: 1.22
		});
		return Math.max(fontSizePt * PT_TO_MM * 1.22, node.height() / testPxPerMm);
	}

	function resolveQrColor(bgHex) {
		if (state.qrColorMode === 'black') return '#000000';
		if (state.qrColorMode === 'white') return '#FFFFFF';
		return hexLuminance(bgHex) < 0.45 ? '#FFFFFF' : '#0F172A';
	}

	function measureImageSafeBoxLuminance(img, dims, bgBox) {
		if (!img || !img.width || !img.height) return null;
		try {
			const scale = 2; // 2 px / mm
			const w = Math.round(dims.bleedW * scale);
			const h = Math.round(dims.bleedH * scale);
			const off = document.createElement('canvas');
			off.width = w;
			off.height = h;
			const ctx = off.getContext('2d');
			ctx.fillStyle = '#FFFFFF';
			ctx.fillRect(0, 0, w, h);
			if (bgBox) {
				ctx.drawImage(img, bgBox.xMm * scale, bgBox.yMm * scale, bgBox.wMm * scale, bgBox.hMm * scale);
			} else {
				ctx.drawImage(img, 0, 0, w, h);
			}
			const sx = Math.round((BLEED_MM + SAFE_MARGIN_MM) * scale);
			const sy = Math.round((BLEED_MM + SAFE_MARGIN_MM) * scale);
			const sw = Math.max(8, Math.round((dims.trimW - SAFE_MARGIN_MM * 2) * scale));
			const sh = Math.max(8, Math.round((dims.trimH - SAFE_MARGIN_MM * 2) * scale));
			const px = ctx.getImageData(sx, sy, sw, sh).data;
			let sum = 0;
			let cnt = 0;
			for (let i = 0; i < px.length; i += 16) {
				sum += (0.299 * px[i] + 0.587 * px[i + 1] + 0.114 * px[i + 2]) / 255;
				cnt++;
			}
			return cnt > 0 ? (sum / cnt) : null;
		} catch (e) {
			return null;
		}
	}

	// =========================================================================
	// MATEMATYCZNY WALIDATOR UKŁADU (SafeBox 6 mm + pomiar pikseli tła AI + strefy Logo/QR)
	// =========================================================================
	function validateAndFixCardLayout(proposal, side, dims) {
		const isBack = (side === 'back');
		const cfg = isBack ? (proposal.back || {}) : (proposal.front || {});
		const bgHex = cfg.bgColorHex || (isBack ? '#14171F' : '#FFFFFF');
		const activeBgImg = isBack ? state.bgImageBackObj : state.bgImageFrontObj;
		const activeBgBox = isBack ? state.bgBoxBack : state.bgBoxFront;
		const pxLum = activeBgImg ? measureImageSafeBoxLuminance(activeBgImg, dims, activeBgBox) : null;
		const effectiveLum = (pxLum !== null) ? pxLum : hexLuminance(bgHex);
		const isDark = effectiveLum < 0.45;

		// Twarda kontrola kontrastu: ciemny tekst na jasnym tle (luminance >= 0.45), biały tylko na ciemnym tle
		const primaryHex = isDark ? '#FFFFFF' : '#0F172A';
		const secondaryHex = isDark ? '#E2E8F0' : '#334155';
		let accentHex = cfg.accentColorHex || '#0F766E';
		if (!isDark && hexLuminance(accentHex) > 0.55) {
			accentHex = '#0F766E';
		} else if (isDark && hexLuminance(accentHex) < 0.35) {
			accentHex = '#38BDF8';
		}
		const fontFam = (!isBack && cfg.fontFamily) ? cfg.fontFamily : (proposal.front && proposal.front.fontFamily ? proposal.front.fontFamily : 'Montserrat');

		// Krok 1: Bezpieczny prostokąt SafeBox (margines 6 mm)
		const safeX = SAFE_MARGIN_MM;
		const safeY = SAFE_MARGIN_MM;
		const safeW = dims.trimW - SAFE_MARGIN_MM * 2; // 78 mm (90x50) | 73 mm (85x55)
		const safeH = dims.trimH - SAFE_MARGIN_MM * 2; // 38 mm (90x50) | 43 mm (85x55)

		const hasLogo = isBack
			? (state.logoBackMode === 'custom' ? !!state.logoBackImg : (state.logoBackMode === 'same' && !!state.logoImg))
			: !!state.logoImg;
		const logoImgRef = isBack
			? (state.logoBackMode === 'custom' ? state.logoBackImg : state.logoImg)
			: state.logoImg;

		const qrModules = (state.qrEnabled && state.qrText.trim()) ? buildQrModules(state.qrText.trim()) : null;
		const hasQr = !!qrModules && (
			state.qrPlacement === 'both' ||
			(!isBack && state.qrPlacement === 'front') ||
			(isBack && state.qrPlacement === 'back')
		);

		let logoBox = null;
		let qrBox = null;

		if (isBack && state.backMode === 'center-brand') {
			// Czysta wycentrowana strona rewersu
			if (hasLogo && hasQr) {
				logoBox = fitLogoBoxToAspect({ xMm: safeX + (safeW - 26) / 2, yMm: safeY + 2, wMm: 26, hMm: 14 }, logoImgRef);
				const qrSize = dims.trimW === 85 ? 17 : 16;
				qrBox = {
					text: state.qrText.trim(),
					xMm: +(safeX + (safeW - qrSize) / 2).toFixed(2),
					yMm: +(safeY + safeH - qrSize - 1).toFixed(2),
					sizeMm: qrSize,
					color: resolveQrColor(bgHex),
					bgType: isDark ? 'white' : 'transparent',
					modules: qrModules
				};
			} else if (hasLogo) {
				logoBox = fitLogoBoxToAspect({ xMm: safeX + (safeW - 32) / 2, yMm: safeY + (safeH - 18) / 2 - 3, wMm: 32, hMm: 18 }, logoImgRef);
			} else if (hasQr) {
				const qrSize = 22;
				qrBox = {
					text: state.qrText.trim(),
					xMm: +(safeX + (safeW - qrSize) / 2).toFixed(2),
					yMm: +(safeY + (safeH - qrSize) / 2 - 2).toFixed(2),
					sizeMm: qrSize,
					color: resolveQrColor(bgHex),
					bgType: isDark ? 'white' : 'transparent',
					modules: qrModules
				};
			}
			const backLines = [];
			if (fieldsData.company.trim() && !hasLogo) {
				backLines.push({
					id: 'line_' + (uidSeq++), key: 'company', text: fieldsData.company.trim(),
					xMm: safeX, yMm: +(safeY + (hasQr ? safeH - 6 : safeH / 2 - 4)).toFixed(2),
					maxWMm: safeW, fontFamily: fontFam, fontSizePt: 11.5, bold: true,
					align: 'center', color: primaryHex, iconType: 'none', iconStyle: 'none'
				});
			} else if (fieldsData.website.trim() && !hasQr) {
				backLines.push({
					id: 'line_' + (uidSeq++), key: 'website', text: fieldsData.website.trim(),
					xMm: safeX, yMm: +(safeY + safeH - 5.5).toFixed(2),
					maxWMm: safeW, fontFamily: fontFam, fontSizePt: 8.5, bold: false,
					align: 'center', color: isDark ? '#FFFFFF' : accentHex, iconType: 'none', iconStyle: 'none'
				});
			}
			return { bgColor: bgHex, accent: accentHex, primaryHex: primaryHex, secondaryHex: secondaryHex, elements: backLines, logoBox: logoBox, qrBox: qrBox };
		}

		// Krok 2: Rezerwacja stref dla Logo i Kodu QR (prawa strefa) + zakaz wąskich kolumn
		let leftShift = 0;
		const accentBar = !isBack ? (cfg.accentBar || 'none') : 'none';
		if (accentBar === 'left-strip') leftShift = 2.2;

		const textX = safeX + leftShift;
		let headerMaxW = safeW - leftShift;
		let contactMaxW = safeW - leftShift;

		if (hasLogo && hasQr) {
			const logoX = proposal.logoPosition === 'top-center' ? (safeX + (safeW - 22) / 2) : (safeX + safeW - 22);
			logoBox = fitLogoBoxToAspect({ xMm: logoX, yMm: safeY, wMm: 22, hMm: 13 }, logoImgRef);
			const qrSize = dims.trimW === 85 ? 17 : 16;
			qrBox = {
				text: state.qrText.trim(),
				xMm: +(safeX + safeW - qrSize).toFixed(2),
				yMm: +(safeY + safeH - qrSize).toFixed(2),
				sizeMm: qrSize,
				color: resolveQrColor(bgHex),
				bgType: isDark ? 'white' : 'transparent',
				modules: qrModules
			};
			headerMaxW = safeW - leftShift - 22 - 4;
			contactMaxW = headerMaxW; // 52 mm (90x50) | 47 mm (85x55) — zawsze >= 42 mm!
		} else if (hasLogo) {
			const logoX = proposal.logoPosition === 'top-center' ? (safeX + (safeW - 24) / 2) : (safeX + safeW - 24);
			logoBox = fitLogoBoxToAspect({ xMm: logoX, yMm: safeY, wMm: 24, hMm: 15 }, logoImgRef);
			headerMaxW = safeW - leftShift - 24 - 4; // 50 mm | 45 mm
			contactMaxW = safeW - leftShift; // Poniżej logo może iść na pełną szerokość 78/73 mm
		} else if (hasQr) {
			const qrSize = 17;
			qrBox = {
				text: state.qrText.trim(),
				xMm: +(safeX + safeW - qrSize).toFixed(2),
				yMm: +(safeY + safeH - qrSize).toFixed(2),
				sizeMm: qrSize,
				color: resolveQrColor(bgHex),
				bgType: isDark ? 'white' : 'transparent',
				modules: qrModules
			};
			headerMaxW = safeW - leftShift - 17 - 4;
			contactMaxW = headerMaxW; // 57 mm | 52 mm — jedna równa kolumna!
		}

		// Krok 3: Lista niepustych linijek ze ustandaryzowanymi rozmiarami
		const specs = [];
		if (isBack) {
			if (state.backHeadline.trim()) {
				specs.push({ key: '', text: state.backHeadline.trim(), sizePt: 11.5, bold: true, color: primaryHex, isHeader: true, iconType: 'none' });
			}
			const offerRows = (state.backOffer || '').split(/\r?\n/).map(function (s) { return s.trim(); }).filter(Boolean).slice(0, 5);
			offerRows.forEach(function (row) {
				specs.push({ key: '', text: row, sizePt: 8.5, bold: false, color: secondaryHex, isHeader: false, iconType: 'none' });
			});
		} else {
			if (fieldsData.company.trim()) specs.push({ key: 'company', text: fieldsData.company.trim(), sizePt: 11.5, bold: true, color: isDark ? accentHex : accentHex, isHeader: true, iconType: 'none' });
			if (fieldsData.fullname.trim()) specs.push({ key: 'fullname', text: fieldsData.fullname.trim(), sizePt: 12.5, bold: true, color: primaryHex, isHeader: true, iconType: 'none' });
			if (fieldsData.role.trim()) specs.push({ key: 'role', text: fieldsData.role.trim(), sizePt: 9.0, bold: false, color: secondaryHex, isHeader: true, iconType: 'none' });
			if (fieldsData.phone.trim()) specs.push({ key: 'phone', text: fieldsData.phone.trim(), sizePt: 8.5, bold: false, color: primaryHex, isHeader: false, iconType: 'phone' });
			if (fieldsData.email.trim()) specs.push({ key: 'email', text: fieldsData.email.trim(), sizePt: 8.5, bold: false, color: primaryHex, isHeader: false, iconType: 'email' });
			if (fieldsData.website.trim()) specs.push({ key: 'website', text: fieldsData.website.trim(), sizePt: 8.5, bold: false, color: primaryHex, isHeader: false, iconType: 'website' });
			if (fieldsData.address.trim()) specs.push({ key: 'address', text: fieldsData.address.trim(), sizePt: 8.5, bold: false, color: secondaryHex, isHeader: false, iconType: 'address' });
			if (fieldsData.extra.trim()) specs.push({ key: 'extra', text: fieldsData.extra.trim(), sizePt: 8.5, bold: false, color: secondaryHex, isHeader: false, iconType: 'none' });
		}

		// Krok 4 & 5: Dynamiczny stacking + Auto-dopasowanie wysokości do SafeBox
		const startY = (!isBack && accentBar === 'top-strip') ? 13.5 : safeY;
		if (!isBack && accentBar === 'top-strip' && logoBox && logoBox.yMm < 13.5) {
			logoBox.yMm = 13.5;
		}
		function runStack(gapY, sectionGap, fontScale) {
			let curY = startY;
			let prevWasHeader = true;
			const placed = [];
			if (!isBack && accentBar === 'top-strip' && proposal.topHeaderText && proposal.topHeaderText.trim()) {
				const stripTextCol = hexLuminance(accentHex) < 0.50 ? '#FFFFFF' : '#0F172A';
				placed.push({
					id: 'line_' + (uidSeq++),
					key: '',
					text: proposal.topHeaderText.trim(),
					xMm: safeX,
					yMm: 3.6,
					maxWMm: safeW,
					fontFamily: fontFam,
					fontSizePt: 11.0,
					bold: true,
					align: 'left',
					color: stripTextCol,
					iconType: 'none',
					iconStyle: 'none'
				});
			}
			for (let i = 0; i < specs.length; i++) {
				const sp = specs[i];
				if (i > 0) {
					curY += (!sp.isHeader && prevWasHeader) ? sectionGap : gapY;
				}
				const pt = +(sp.sizePt * fontScale).toFixed(2);
				const useW = (sp.isHeader || (hasLogo && curY < startY + 17)) ? headerMaxW : contactMaxW;
				const iconPad = (sp.iconType !== 'none') ? pt * PT_TO_MM * 1.45 : 0;
				const hMm = measureWrappedHeightMm(sp.text, fontFam, pt, sp.bold, useW - iconPad);
				placed.push({
					id: 'line_' + (uidSeq++),
					key: sp.key,
					text: sp.text,
					xMm: +textX.toFixed(2),
					yMm: +curY.toFixed(2),
					maxWMm: +useW.toFixed(2),
					fontFamily: fontFam,
					fontSizePt: pt,
					bold: sp.bold,
					align: (!hasLogo && !hasQr && proposal.layoutType === 'center-modern') ? 'center' : 'left',
					color: sp.color,
					iconType: sp.iconType,
					iconStyle: sp.iconType !== 'none' ? 'line' : 'none'
				});
				curY += hMm;
				prevWasHeader = sp.isHeader;
			}
			return { placed: placed, bottomY: curY };
		}

		let res = runStack(1.6, 3.2, 1.0);
		if (res.bottomY > safeY + safeH) {
			res = runStack(1.0, 2.0, 1.0);
		}
		let scale = 0.94;
		while (res.bottomY > safeY + safeH && scale >= 0.72) {
			res = runStack(0.8, 1.6, scale);
			scale -= 0.05;
		}
		let dividerY = 0;
		if (!isBack && proposal.hasDividerLine) {
			const footerEl = res.placed.find(function (elItem) { return elItem.key === 'address' || elItem.key === 'extra'; });
			if (footerEl && footerEl.yMm > startY + 8) {
				dividerY = +(footerEl.yMm - 1.6).toFixed(2);
			}
		}

		return {
			bgColor: bgHex,
			accent: accentHex,
			primaryHex: primaryHex,
			secondaryHex: secondaryHex,
			elements: res.placed,
			logoBox: logoBox,
			qrBox: qrBox,
			dividerY: dividerY
		};
	}

	function applyActiveProposal(preserveManualBg) {
		const prop = state.design || DEFAULT_DESIGN;
		const dims = getFormatDims();

		if (!preserveManualBg) {
			const bgUrl = (prop.front && prop.front.bgDataUrl) ? prop.front.bgDataUrl : '';
			if (bgUrl) {
				const img = new Image();
				img.onload = function () {
					state.bgImageFrontObj = img;
					state.bgImageFrontData = bgUrl;
					state.bgBoxFront = fitBgBoxCover(img);
					if (el.bgTools) el.bgTools.hidden = false;
					// Przelicz układ ponownie po załadowaniu obrazka tła, aby zmierzyć rzeczywistą luminancję pikseli!
					applyActiveProposal(true);
				};
				img.src = bgUrl;
				return;
			} else {
				state.bgImageFrontObj = null;
				state.bgImageFrontData = '';
				state.bgBoxFront = null;
				if (el.bgTools) el.bgTools.hidden = !getActiveBgObj();
			}
		}

		const frontRes = validateAndFixCardLayout(prop, 'front', dims);
		const backRes = validateAndFixCardLayout(prop, 'back', dims);

		state.bgColorFront = frontRes.bgColor;
		state.accentFront = frontRes.accent;
		state.accentBarFront = (prop.front && prop.front.accentBar) ? prop.front.accentBar : 'none';
		state.dividerYFront = frontRes.dividerY || 0;
		state.elementsFront = frontRes.elements;
		if (frontRes.logoBox) state.logoBoxFront = frontRes.logoBox;
		state.qrBoxFront = frontRes.qrBox;

		state.bgColorBack = backRes.bgColor;
		state.accentBack = backRes.accent;
		state.accentBarBack = 'none';
		state.dividerYBack = backRes.dividerY || 0;
		state.elementsBack = backRes.elements;
		if (backRes.logoBox) state.logoBoxBack = backRes.logoBox;
		state.qrBoxBack = backRes.qrBox;

		if (el.bgColorInput) {
			el.bgColorInput.value = state.activeSide === 'back' ? state.bgColorBack : state.bgColorFront;
		}
		state.selectedId = null;
		updateLineEditorPanel();
		renderStage();
	}

	// =========================================================================
	// TŁO 2D + LOGO (USUWANIE TŁA BIAŁEGO / CZARNEGO)
	// =========================================================================
	function getActiveBgObj() {
		return state.activeSide === 'back' ? state.bgImageBackObj : state.bgImageFrontObj;
	}
	function getActiveBgBox() {
		return state.activeSide === 'back' ? state.bgBoxBack : state.bgBoxFront;
	}
	function setActiveBgBox(box) {
		if (state.activeSide === 'back') state.bgBoxBack = box;
		else state.bgBoxFront = box;
	}
	function fitBgBoxCover(img) {
		const d = getFormatDims();
		if (!img || !img.width || !img.height) return { xMm: 0, yMm: 0, wMm: d.bleedW, hMm: d.bleedH };
		const s = Math.max(d.bleedW / img.width, d.bleedH / img.height);
		const wMm = +(img.width * s).toFixed(2);
		const hMm = +(img.height * s).toFixed(2);
		return { xMm: +((d.bleedW - wMm) / 2).toFixed(2), yMm: +((d.bleedH - hMm) / 2).toFixed(2), wMm: wMm, hMm: hMm };
	}

	function rebuildProcessedLogo() {
		if (!state.logoOrigImg) {
			state.logoImg = null;
			state.logoPngData = '';
			return;
		}
		const img = state.logoOrigImg;
		const maxDim = 750;
		const ratio = Math.min(1, maxDim / Math.max(img.width || 1, img.height || 1));
		const off = document.createElement('canvas');
		off.width = Math.max(1, Math.round((img.width || 300) * ratio));
		off.height = Math.max(1, Math.round((img.height || 300) * ratio));
		const ctx = off.getContext('2d');
		ctx.drawImage(img, 0, 0, off.width, off.height);

		if (state.logoBgMode === 'white' || state.logoBgMode === 'black') {
			const imgData = ctx.getImageData(0, 0, off.width, off.height);
			const d = imgData.data;
			const tol = state.logoBgTol || 38;
			for (let i = 0; i < d.length; i += 4) {
				if (d[i + 3] === 0) continue;
				const r = d[i], g = d[i + 1], b = d[i + 2];
				if (state.logoBgMode === 'white') {
					const dist = Math.max(255 - r, 255 - g, 255 - b);
					if (dist <= tol) d[i + 3] = 0;
					else if (dist <= tol + 18) d[i + 3] = Math.round(d[i + 3] * ((dist - tol) / 18));
				} else {
					const dist = Math.max(r, g, b);
					if (dist <= tol) d[i + 3] = 0;
					else if (dist <= tol + 18) d[i + 3] = Math.round(d[i + 3] * ((dist - tol) / 18));
				}
			}
			ctx.putImageData(imgData, 0, 0);
		}

		const dataUrl = off.toDataURL('image/png');
		const outImg = new Image();
		outImg.onload = function () {
			state.logoImg = outImg;
			state.logoPngData = dataUrl;
			applyActiveProposal(true);
		};
		outImg.src = dataUrl;
	}

	// =========================================================================
	// IKONY WEKTOROWE SVG NA PŁÓTNIE KONVA (1:1 Z PDF)
	// =========================================================================
	function createKonvaIconGroup(type, style, cx, cy, halfPx, color, bgHex) {
		const grp = new Konva.Group({ x: cx, y: cy, listening: false });
		const r = Math.max(3, halfPx);
		const lw = Math.max(0.9, r * 0.28);
		const filled = (style === 'filled');

		if (type === 'phone') {
			if (filled) {
				grp.add(new Konva.Circle({ x: 0, y: 0, radius: r, fill: color }));
				grp.add(new Konva.Rect({ x: -r * 0.34, y: -r * 0.56, width: r * 0.68, height: r * 1.12, cornerRadius: 1.5, fill: bgHex }));
			} else {
				grp.add(new Konva.Rect({ x: -r * 0.48, y: -r * 0.78, width: r * 0.96, height: r * 1.56, cornerRadius: 1.5, stroke: color, strokeWidth: lw }));
				grp.add(new Konva.Circle({ x: 0, y: r * 0.48, radius: r * 0.14, fill: color }));
			}
		} else if (type === 'email') {
			if (filled) {
				grp.add(new Konva.Rect({ x: -r, y: -r * 0.68, width: r * 2, height: r * 1.36, fill: color }));
				grp.add(new Konva.Line({ points: [-r * 0.9, -r * 0.52, 0, r * 0.18, r * 0.9, -r * 0.52], stroke: bgHex, strokeWidth: lw }));
			} else {
				grp.add(new Konva.Rect({ x: -r, y: -r * 0.68, width: r * 2, height: r * 1.36, stroke: color, strokeWidth: lw }));
				grp.add(new Konva.Line({ points: [-r, -r * 0.58, 0, r * 0.15, r, -r * 0.58], stroke: color, strokeWidth: lw }));
			}
		} else if (type === 'website') {
			grp.add(new Konva.Circle({ x: 0, y: 0, radius: r * 0.92, stroke: color, strokeWidth: lw }));
			grp.add(new Konva.Ellipse({ x: 0, y: 0, radiusX: r * 0.44, radiusY: r * 0.92, stroke: color, strokeWidth: lw * 0.85 }));
			grp.add(new Konva.Line({ points: [-r * 0.92, 0, r * 0.92, 0], stroke: color, strokeWidth: lw * 0.85 }));
		} else if (type === 'address') {
			grp.add(new Konva.Circle({ x: 0, y: -r * 0.22, radius: r * 0.58, fill: filled ? color : undefined, stroke: filled ? undefined : color, strokeWidth: lw }));
			grp.add(new Konva.Line({ points: [-r * 0.45, r * 0.1, 0, r * 0.92, r * 0.45, r * 0.1], closed: true, fill: filled ? color : undefined, stroke: filled ? undefined : color, strokeWidth: lw }));
			if (filled) grp.add(new Konva.Circle({ x: 0, y: -r * 0.22, radius: r * 0.22, fill: bgHex }));
		} else if (type === 'social') {
			grp.add(new Konva.Circle({ x: -r * 0.55, y: 0, radius: r * 0.26, fill: color }));
			grp.add(new Konva.Circle({ x: r * 0.45, y: -r * 0.52, radius: r * 0.26, fill: color }));
			grp.add(new Konva.Circle({ x: r * 0.45, y: r * 0.52, radius: r * 0.26, fill: color }));
			grp.add(new Konva.Line({ points: [r * 0.45, -r * 0.52, -r * 0.55, 0, r * 0.45, r * 0.52], stroke: color, strokeWidth: lw }));
		}
		return grp;
	}

	// =========================================================================
	// RENDEROWANIE PŁÓTNA KONVA.JS
	// =========================================================================
	function renderStage() {
		if (!el.konvaMount) return;
		const d = getFormatDims();
		const pxPerMm = getPxPerMm();
		const isWork = (state.viewMode === 'work');
		const isBgMode = (state.editMode === 'bg');
		const oxMm = isWork ? BLEED_MM : 0;
		const oyMm = isWork ? BLEED_MM : 0;
		const stageWMm = isWork ? d.bleedW : d.trimW;
		const stageHMm = isWork ? d.bleedH : d.trimH;
		const stageW = Math.round(stageWMm * pxPerMm);
		const stageH = Math.round(stageHMm * pxPerMm);

		if (el.dimBleed) el.dimBleed.textContent = d.bleedW + '×' + d.bleedH + ' mm';
		if (el.dimTrim) el.dimTrim.textContent = d.trimW + '×' + d.trimH + ' mm';
		if (el.legend) el.legend.hidden = !isWork;

		if (stage) stage.destroy();
		stage = new Konva.Stage({ container: 'iz-cg-konva-mount', width: stageW, height: stageH });

		bgLayer = new Konva.Layer();
		contentLayer = new Konva.Layer({ listening: !isBgMode });
		guideLayer = new Konva.Layer({ listening: false });

		const bgColor = state.activeSide === 'back' ? state.bgColorBack : state.bgColorFront;
		const accentColor = state.activeSide === 'back' ? state.accentBack : state.accentFront;
		const accentBar = state.activeSide === 'back' ? state.accentBarBack : state.accentBarFront;
		const bgImgObj = getActiveBgObj();
		let bgBox = getActiveBgBox();
		if (bgImgObj && !bgBox) {
			bgBox = fitBgBoxCover(bgImgObj);
			setActiveBgBox(bgBox);
		}

		bgLayer.add(new Konva.Rect({ x: 0, y: 0, width: stageW, height: stageH, fill: bgColor }));

		// Wektorowy pasek akcentu (pełny spad 3 mm, 1:1 z PDF)
		if (!bgImgObj && accentBar === 'left-strip') {
			bgLayer.add(new Konva.Rect({
				x: 0,
				y: 0,
				width: (oxMm + 4.2) * pxPerMm,
				height: stageH,
				fill: accentColor,
				listening: false
			}));
		} else if (!bgImgObj && accentBar === 'bottom-strip') {
			bgLayer.add(new Konva.Rect({
				x: 0,
				y: stageH - (oyMm + 3.8) * pxPerMm,
				width: stageW,
				height: (oyMm + 3.8) * pxPerMm,
				fill: accentColor,
				listening: false
			}));
		} else if (!bgImgObj && accentBar === 'top-strip') {
			bgLayer.add(new Konva.Rect({
				x: 0,
				y: 0,
				width: stageW,
				height: (oyMm + 11.0) * pxPerMm,
				fill: accentColor,
				listening: false
			}));
		}

		const dividerY = state.activeSide === 'back' ? state.dividerYBack : state.dividerYFront;
		if (dividerY > 0) {
			bgLayer.add(new Konva.Line({
				points: [(oxMm + SAFE_MARGIN_MM) * pxPerMm, (oyMm + dividerY) * pxPerMm, stageW - (oxMm + SAFE_MARGIN_MM) * pxPerMm, (oyMm + dividerY) * pxPerMm],
				stroke: '#CBD5E1',
				strokeWidth: 1,
				listening: false
			}));
		}

		if (bgImgObj && bgBox) {
			const xOff = (oxMm - BLEED_MM) * pxPerMm;
			const yOff = (oyMm - BLEED_MM) * pxPerMm;
			const bgNode = new Konva.Image({
				x: xOff + bgBox.xMm * pxPerMm,
				y: yOff + bgBox.yMm * pxPerMm,
				width: bgBox.wMm * pxPerMm,
				height: bgBox.hMm * pxPerMm,
				image: bgImgObj,
				draggable: isBgMode
			});
			if (isBgMode) {
				bgNode.on('mouseenter', function () { stage.container().style.cursor = 'move'; });
				bgNode.on('mouseleave', function () { stage.container().style.cursor = 'default'; });
				const syncBgBox = function () {
					const sx = bgNode.scaleX(), sy = bgNode.scaleY();
					bgBox.xMm = +((bgNode.x() - xOff) / pxPerMm).toFixed(2);
					bgBox.yMm = +((bgNode.y() - yOff) / pxPerMm).toFixed(2);
					bgBox.wMm = +(Math.max(10, (bgNode.width() * sx) / pxPerMm)).toFixed(2);
					bgBox.hMm = +(Math.max(10, (bgNode.height() * sy) / pxPerMm)).toFixed(2);
					bgNode.width(bgBox.wMm * pxPerMm);
					bgNode.height(bgBox.hMm * pxPerMm);
					bgNode.scaleX(1);
					bgNode.scaleY(1);
				};
				bgNode.on('dragend', syncBgBox);
				bgNode.on('transformend', function () { syncBgBox(); renderStage(); });
			}
			bgLayer.add(bgNode);
			if (isBgMode) {
				bgLayer.add(new Konva.Transformer({
					nodes: [bgNode], keepRatio: true, rotateEnabled: false,
					borderStroke: '#00A8B5', anchorStroke: '#00A8B5', anchorFill: '#FFFFFF', anchorSize: 9
				}));
			}
		}

		bgLayer.on('click tap', function () {
			if (!isBgMode) {
				state.selectedId = null;
				updateLineEditorPanel();
				renderStage();
			}
		});

		// Logo aktywnej strony
		const activeLogoImg = (state.activeSide === 'back')
			? (state.logoBackMode === 'none' ? null : (state.logoBackMode === 'custom' ? state.logoBackImg : state.logoImg))
			: state.logoImg;
		if (activeLogoImg) {
			const lb = state.activeSide === 'back' ? state.logoBoxBack : state.logoBoxFront;
			const logoNode = new Konva.Image({
				x: (oxMm + lb.xMm) * pxPerMm,
				y: (oyMm + lb.yMm) * pxPerMm,
				width: lb.wMm * pxPerMm,
				height: lb.hMm * pxPerMm,
				image: activeLogoImg,
				draggable: !isBgMode
			});
			logoNode.on('mouseenter', function () { stage.container().style.cursor = 'grab'; });
			logoNode.on('mouseleave', function () { stage.container().style.cursor = 'default'; });
			logoNode.on('click tap', function (e) {
				e.cancelBubble = true;
				if (!isBgMode && state.selectedId !== '__logo__') {
					state.selectedId = '__logo__';
					updateLineEditorPanel();
					renderStage();
				}
			});
			logoNode.on('dragstart', function (e) {
				e.cancelBubble = true;
				if (!isBgMode) {
					state.selectedId = '__logo__';
					updateLineEditorPanel();
					logoNode.moveToTop();
				}
			});
			const syncLogoBox = function () {
				const sx = logoNode.scaleX(), sy = logoNode.scaleY();
				lb.xMm = +((logoNode.x() / pxPerMm) - oxMm).toFixed(2);
				lb.yMm = +((logoNode.y() / pxPerMm) - oyMm).toFixed(2);
				lb.wMm = +(Math.max(4, (logoNode.width() * sx) / pxPerMm)).toFixed(2);
				lb.hMm = +(Math.max(4, (logoNode.height() * sy) / pxPerMm)).toFixed(2);
				logoNode.width(lb.wMm * pxPerMm);
				logoNode.height(lb.hMm * pxPerMm);
				logoNode.scaleX(1);
				logoNode.scaleY(1);
			};
			logoNode.on('dragmove', function () {
				lb.xMm = +((logoNode.x() / pxPerMm) - oxMm).toFixed(2);
				lb.yMm = +((logoNode.y() / pxPerMm) - oyMm).toFixed(2);
			});
			logoNode.on('dragend', function () { syncLogoBox(); renderStage(); });
			logoNode.on('transformend', function () { syncLogoBox(); renderStage(); });
			contentLayer.add(logoNode);

			if (!isBgMode && state.selectedId === '__logo__') {
				contentLayer.add(new Konva.Transformer({
					nodes: [logoNode], keepRatio: true, rotateEnabled: false,
					enabledAnchors: ['top-left', 'top-right', 'bottom-left', 'bottom-right'],
					borderStroke: '#00A8B5', anchorStroke: '#00A8B5', anchorFill: '#FFFFFF', anchorSize: 9
				}));
			}
		}

		// Kod QR aktywnej strony
		const qb = state.activeSide === 'back' ? state.qrBoxBack : state.qrBoxFront;
		if (qb && Array.isArray(qb.modules) && qb.modules.length >= 11) {
			const nMod = qb.modules.length;
			const quiet = 2;
			const qrPx = qb.sizeMm * pxPerMm;
			const cellPx = qrPx / (nMod + quiet * 2);
			const qrGrp = new Konva.Group({
				x: (oxMm + qb.xMm) * pxPerMm,
				y: (oyMm + qb.yMm) * pxPerMm,
				width: qrPx,
				height: qrPx,
				draggable: !isBgMode
			});
			qrGrp.add(new Konva.Rect({
				x: 0, y: 0, width: qrPx, height: qrPx,
				fill: qb.bgType === 'white' ? '#FFFFFF' : 'rgba(0,0,0,0.001)'
			}));
			for (let r = 0; r < nMod; r++) {
				const rowStr = qb.modules[r] || '';
				let c = 0;
				while (c < nMod) {
					if (rowStr[c] === '1') {
						let run = 1;
						while (c + run < nMod && rowStr[c + run] === '1') run++;
						qrGrp.add(new Konva.Rect({
							x: (quiet + c) * cellPx,
							y: (quiet + r) * cellPx,
							width: run * cellPx + 0.15,
							height: cellPx + 0.15,
							fill: qb.color || '#000000',
							listening: false
						}));
						c += run;
					} else c++;
				}
			}
			qrGrp.on('mouseenter', function () { stage.container().style.cursor = 'grab'; });
			qrGrp.on('mouseleave', function () { stage.container().style.cursor = 'default'; });
			qrGrp.on('click tap', function (e) {
				e.cancelBubble = true;
				if (!isBgMode && state.selectedId !== '__qr__') {
					state.selectedId = '__qr__';
					updateLineEditorPanel();
					renderStage();
				}
			});
			qrGrp.on('dragstart', function (e) {
				e.cancelBubble = true;
				if (!isBgMode) {
					state.selectedId = '__qr__';
					updateLineEditorPanel();
					qrGrp.moveToTop();
				}
			});
			qrGrp.on('dragmove', function () {
				qb.xMm = +((qrGrp.x() / pxPerMm) - oxMm).toFixed(2);
				qb.yMm = +((qrGrp.y() / pxPerMm) - oyMm).toFixed(2);
			});
			qrGrp.on('dragend', function () {
				qb.xMm = +((qrGrp.x() / pxPerMm) - oxMm).toFixed(2);
				qb.yMm = +((qrGrp.y() / pxPerMm) - oyMm).toFixed(2);
				renderStage();
			});
			qrGrp.on('transformend', function () {
				const avgScale = (qrGrp.scaleX() + qrGrp.scaleY()) / 2;
				qb.xMm = +((qrGrp.x() / pxPerMm) - oxMm).toFixed(2);
				qb.yMm = +((qrGrp.y() / pxPerMm) - oyMm).toFixed(2);
				qb.sizeMm = +(Math.max(8, Math.min(46, qb.sizeMm * avgScale))).toFixed(2);
				qrGrp.scaleX(1);
				qrGrp.scaleY(1);
				renderStage();
			});
			contentLayer.add(qrGrp);
			if (!isBgMode && state.selectedId === '__qr__') {
				contentLayer.add(new Konva.Transformer({
					nodes: [qrGrp], keepRatio: true, rotateEnabled: false,
					enabledAnchors: ['top-left', 'top-right', 'bottom-left', 'bottom-right'],
					borderStroke: '#00A8B5', anchorStroke: '#00A8B5', anchorFill: '#FFFFFF', anchorSize: 9
				}));
			}
		}

		// Niezależne linijki tekstu
		const list = getActiveElements();
		list.forEach(function (item) {
			const txtStr = (item.text || '').trim();
			if (!txtStr) return;

			const fontPx = item.fontSizePt * PT_TO_MM * pxPerMm;
			const boxW = item.maxWMm * pxPerMm;
			const hasIcon = (item.iconType && item.iconType !== 'none' && item.iconStyle && item.iconStyle !== 'none');
			const iconGap = hasIcon ? fontPx * 1.45 : 0;
			const isSelected = (!isBgMode && item.id === state.selectedId);

			const grp = new Konva.Group({
				x: (oxMm + item.xMm) * pxPerMm,
				y: (oyMm + item.yMm) * pxPerMm,
				draggable: !isBgMode
			});

			const availTextW = Math.max(14, boxW - iconGap);
			const textNode = new Konva.Text({
				text: txtStr,
				fontFamily: item.fontFamily || 'Montserrat',
				fontSize: fontPx,
				fontStyle: item.bold ? 'bold' : 'normal',
				fill: item.color || '#0F172A',
				width: availTextW,
				wrap: 'word',
				lineHeight: 1.22,
				align: item.align || 'left'
			});
			const measuredH = Math.max(fontPx * 1.22, textNode.height());
			const textX = (item.align === 'right') ? (boxW - availTextW) : iconGap;
			const iconCx = fontPx * 0.45;
			textNode.x(textX);
			textNode.y(0);

			const hitLeft = hasIcon ? Math.min(textX - iconGap, iconCx - fontPx * 0.5) : textX;
			const hitW = Math.max(24, (textX + availTextW) - hitLeft + 6);
			const hitH = Math.max(14, measuredH + 4);
			grp.add(new Konva.Rect({ x: hitLeft - 3, y: -2, width: hitW, height: hitH, fill: 'rgba(0,0,0,0.001)' }));

			if (hasIcon) {
				grp.add(createKonvaIconGroup(item.iconType, item.iconStyle, iconCx, fontPx * 0.52, fontPx * 0.36, item.color || '#0F172A', bgColor));
			}
			grp.add(textNode);

			if (isSelected) {
				grp.add(new Konva.Rect({
					x: hitLeft - 3, y: -2, width: hitW, height: hitH,
					stroke: '#00A8B5', strokeWidth: 1.1, dash: [4, 3], listening: false
				}));
			}

			grp.on('mouseenter', function () { stage.container().style.cursor = 'grab'; });
			grp.on('mouseleave', function () { stage.container().style.cursor = 'default'; });
			grp.on('click tap', function (e) {
				e.cancelBubble = true;
				if (state.selectedId !== item.id) {
					state.selectedId = item.id;
					updateLineEditorPanel();
					renderStage();
				}
			});
			grp.on('dragstart', function (e) {
				e.cancelBubble = true;
				if (state.selectedId !== item.id) {
					state.selectedId = item.id;
					updateLineEditorPanel();
				}
				grp.moveToTop();
			});
			grp.on('dragmove', function () {
				item.xMm = +((grp.x() / pxPerMm) - oxMm).toFixed(2);
				item.yMm = +((grp.y() / pxPerMm) - oyMm).toFixed(2);
			});
			grp.on('dragend', function () {
				item.xMm = +((grp.x() / pxPerMm) - oxMm).toFixed(2);
				item.yMm = +((grp.y() / pxPerMm) - oyMm).toFixed(2);
				renderStage();
			});
			contentLayer.add(grp);
		});

		if (isWork) {
			guideLayer.add(new Konva.Rect({
				x: BLEED_MM * pxPerMm, y: BLEED_MM * pxPerMm,
				width: d.trimW * pxPerMm, height: d.trimH * pxPerMm,
				stroke: '#EF4444', strokeWidth: 1, dash: [5, 4], listening: false
			}));
			guideLayer.add(new Konva.Rect({
				x: (BLEED_MM + SAFE_MARGIN_MM) * pxPerMm, y: (BLEED_MM + SAFE_MARGIN_MM) * pxPerMm,
				width: (d.trimW - SAFE_MARGIN_MM * 2) * pxPerMm, height: (d.trimH - SAFE_MARGIN_MM * 2) * pxPerMm,
				stroke: '#10B981', strokeWidth: 1, dash: [4, 4], listening: false
			}));
		}

		stage.add(bgLayer);
		stage.add(contentLayer);
		stage.add(guideLayer);
	}

	function syncBackLogoControls() {
		if (el.logoBackWrap) el.logoBackWrap.hidden = !(state.sides === 'double' && state.logoImg);
		if (el.logoBackUploadRow) el.logoBackUploadRow.hidden = (state.logoBackMode !== 'custom');
		if (el.logoBackClear) el.logoBackClear.hidden = !state.logoBackImg;
	}

	function updateLineEditorPanel() {
		const item = getSelectedElement();
		if (!item) {
			if (el.selectedLabel) el.selectedLabel.textContent = 'Kliknij element na podglądzie';
			if (el.lineEmptyHint) el.lineEmptyHint.hidden = false;
			if (el.lineControls) el.lineControls.hidden = true;
			return;
		}
		if (el.selectedLabel) el.selectedLabel.textContent = (item.text || 'Linijka').slice(0, 24);
		if (el.lineEmptyHint) el.lineEmptyHint.hidden = true;
		if (el.lineControls) el.lineControls.hidden = false;
		if (el.elText) el.elText.value = item.text || '';
		if (el.elFont) el.elFont.value = item.fontFamily || 'Montserrat';
		if (el.elSize) el.elSize.value = item.fontSizePt || 8.5;
		if (el.elColor) el.elColor.value = item.color || '#0F172A';
		if (el.elBold) el.elBold.classList.toggle('is-active', !!item.bold);
		if (el.elIconType) el.elIconType.value = item.iconType || 'none';
		if (el.elIconStyle) el.elIconStyle.value = item.iconStyle || 'none';
		root.querySelectorAll('.iz-cg-align-group .iz-cg-tool-btn').forEach(function (b) {
			b.classList.toggle('is-active', b.getAttribute('data-align') === (item.align || 'left'));
		});
	}

	function loadFontFamily(family) {
		if (!document.fonts || typeof document.fonts.load !== 'function') return Promise.resolve();
		const fam = family.indexOf(' ') >= 0 ? '"' + family + '"' : family;
		return Promise.all([
			document.fonts.load('400 16px ' + fam).catch(function () {}),
			document.fonts.load('700 16px ' + fam).catch(function () {})
		]);
	}

	function preloadInitialFonts() {
		if (!document.fonts || typeof document.fonts.load !== 'function') return Promise.resolve();
		const jobs = [
			document.fonts.load('400 16px "Montserrat"').catch(function () {}),
			document.fonts.load('700 16px "Montserrat"').catch(function () {}),
			document.fonts.load('400 16px "Roboto"').catch(function () {}),
			document.fonts.load('700 16px "Roboto"').catch(function () {})
		];
		const timeout = new Promise(function (resolve) { setTimeout(resolve, 1200); });
		return Promise.race([Promise.all(jobs), timeout]);
	}

	// =========================================================================
	// ZDARZENIA FORMULARZA 4 KROKÓW
	// =========================================================================
	root.querySelectorAll('input[name="iz_cg_format"]').forEach(function (radio) {
		radio.addEventListener('change', function () {
			state.format = radio.value === '85x55' ? '85x55' : '90x50';
			root.querySelectorAll('input[name="iz_cg_format"]').forEach(function (r) {
				r.closest('.iz-cg-radio-pill').classList.toggle('is-active', r.checked);
			});
			if (state.bgImageFrontObj) state.bgBoxFront = fitBgBoxCover(state.bgImageFrontObj);
			if (state.bgImageBackObj) state.bgBoxBack = fitBgBoxCover(state.bgImageBackObj);
			saveFormToStorage();
			applyActiveProposal(true);
		});
	});

	root.querySelectorAll('input[name="iz_cg_sides"]').forEach(function (radio) {
		radio.addEventListener('change', function () {
			state.sides = radio.value === 'double' ? 'double' : 'single';
			root.querySelectorAll('input[name="iz_cg_sides"]').forEach(function (r) {
				r.closest('.iz-cg-radio-pill').classList.toggle('is-active', r.checked);
			});
			if (el.backFieldsWrap) el.backFieldsWrap.hidden = (state.sides !== 'double');
			if (el.tabBack) el.tabBack.hidden = (state.sides !== 'double');
			if (state.sides === 'single' && state.activeSide === 'back') {
				state.activeSide = 'front';
				root.querySelectorAll('.iz-cg-side-tab').forEach(function (t) {
					t.classList.toggle('is-active', t.getAttribute('data-side') === 'front');
				});
			}
			syncBackLogoControls();
			saveFormToStorage();
			applyActiveProposal(true);
		});
	});

	root.querySelectorAll('input[data-field]').forEach(function (inp) {
		inp.addEventListener('input', function () {
			const k = inp.getAttribute('data-field');
			fieldsData[k] = inp.value;
			saveFormToStorage();
			applyActiveProposal(true);
		});
	});

	if (el.clearFieldsBtn) {
		el.clearFieldsBtn.addEventListener('click', function () {
			Object.keys(fieldsData).forEach(function (k) { fieldsData[k] = ''; });
			syncInputsFromState();
			saveFormToStorage();
			applyActiveProposal(true);
		});
	}

	if (el.restoreFieldsBtn) {
		el.restoreFieldsBtn.addEventListener('click', function () {
			Object.assign(fieldsData, SAMPLE_FIELDS);
			syncInputsFromState();
			saveFormToStorage();
			applyActiveProposal(true);
		});
	}

	if (el.backMode) {
		el.backMode.addEventListener('change', function () {
			state.backMode = el.backMode.value === 'offer' ? 'offer' : 'center-brand';
			if (el.backOfferFields) el.backOfferFields.hidden = (state.backMode !== 'offer');
			saveFormToStorage();
			applyActiveProposal(true);
		});
	}
	if (el.backHeadline) {
		el.backHeadline.addEventListener('input', function () {
			state.backHeadline = el.backHeadline.value;
			saveFormToStorage();
			applyActiveProposal(true);
		});
	}
	if (el.backOffer) {
		el.backOffer.addEventListener('input', function () {
			state.backOffer = el.backOffer.value;
			saveFormToStorage();
			applyActiveProposal(true);
		});
	}

	// Wgrywanie pliku: Logo / Tło / Gotowy projekt do odtworzenia pod druk (AI Vision)
	function cropLogoFromUploadedDataUrl(dataUrl, cropBox, onDone) {
		if (!dataUrl || !cropBox || cropBox.wPct < 3 || cropBox.hPct < 3) {
			if (onDone) onDone(null);
			return;
		}
		const srcImg = new Image();
		srcImg.onload = function () {
			const sx = Math.max(0, Math.round((cropBox.xPct / 100) * srcImg.width));
			const sy = Math.max(0, Math.round((cropBox.yPct / 100) * srcImg.height));
			const sw = Math.max(12, Math.round((cropBox.wPct / 100) * srcImg.width));
			const sh = Math.max(12, Math.round((cropBox.hPct / 100) * srcImg.height));
			const off = document.createElement('canvas');
			off.width = sw;
			off.height = sh;
			off.getContext('2d').drawImage(srcImg, sx, sy, sw, sh, 0, 0, sw, sh);
			const croppedUrl = off.toDataURL('image/png');
			const croppedImg = new Image();
			croppedImg.onload = function () {
				state.logoBgMode = cropBox.bgToRemove === 'dark' ? 'black' : (cropBox.bgToRemove === 'light' ? 'white' : 'none');
				state.logoOrigImg = croppedImg;
				if (el.logoBgTools) el.logoBgTools.hidden = false;
				rebuildProcessedLogo();
				if (onDone) onDone(croppedImg);
			};
			croppedImg.src = croppedUrl;
		};
		srcImg.onerror = function () { if (onDone) onDone(null); };
		srcImg.src = dataUrl;
	}

	function applyUploadRole(role) {
		state.uploadRole = role || 'logo';
		root.querySelectorAll('input[name="iz_cg_upload_role"]').forEach(function (r) {
			r.checked = (r.value === state.uploadRole);
		});
		if (el.reconstructPanel) el.reconstructPanel.hidden = (state.uploadRole !== 'reconstruct');

		if (!state.uploadedRawDataUrl) return;
		const isPdf = (state.uploadedFileType === 'application/pdf' || /\.pdf$/i.test(state.uploadedFileName));

		if (state.uploadRole === 'reconstruct') {
			// NIGDY nie wklejaj całego przesłanego zdjęcia wizytówki jako logo ani tło!
			state.logoOrigImg = null;
			state.logoImg = null;
			state.logoPngData = '';
			state.bgImageFrontObj = null;
			state.bgImageFrontData = '';
			state.bgBoxFront = null;
			if (el.logoBgTools) el.logoBgTools.hidden = true;
			applyActiveProposal(true);
			return;
		}
		if (isPdf) {
			if (el.logoHint) el.logoHint.textContent = 'Plik PDF może być użyty w opcji „Gotowy projekt do odtworzenia pod druk (AI Vision)”.';
			return;
		}
		if (state.uploadRole === 'bg') {
			if (el.logoBgTools) el.logoBgTools.hidden = true;
			const img = new Image();
			img.onload = function () {
				const box = fitBgBoxCover(img);
				if (state.activeSide === 'back') {
					state.bgImageBackObj = img; state.bgImageBackData = state.uploadedRawDataUrl; state.bgBoxBack = box;
				} else {
					state.bgImageFrontObj = img; state.bgImageFrontData = state.uploadedRawDataUrl; state.bgBoxFront = box;
				}
				if (el.bgTools) el.bgTools.hidden = false;
				applyActiveProposal(true);
			};
			img.src = state.uploadedRawDataUrl;
			return;
		}
		// 'logo'
		const img = new Image();
		img.onload = function () {
			state.logoOrigImg = img;
			if (el.logoBgTools) el.logoBgTools.hidden = false;
			syncBackLogoControls();
			rebuildProcessedLogo();
		};
		img.src = state.uploadedRawDataUrl;
	}

	function runVisionReconstruction(extraInstructions) {
		if (!state.uploadedRawDataUrl) return;
		const notes = ((el.reconstructNotes ? el.reconstructNotes.value.trim() : '') + ' ' + (extraInstructions || '')).trim();
		if (el.reconstructBtn) el.reconstructBtn.disabled = true;
		if (el.clarifyApply) el.clarifyApply.disabled = true;
		if (el.reconstructStatus) {
			el.reconstructStatus.textContent = 'AI Vision analizuje wzór (OCR, układ, kolory, fonty) i układa pod druk (min. 6 mm od cięcia)...';
			el.reconstructStatus.className = 'iz-cg-ai-status is-loading';
		}

		const fd = new FormData();
		fd.append('action', 'iz_card_reconstruct_design');
		fd.append('nonce', CFG.nonce);
		fd.append('format', state.format);
		fd.append('file_data', state.uploadedRawDataUrl);
		fd.append('instructions', notes);

		fetch(CFG.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd })
			.then(function (r) { return r.json(); })
			.then(function (res) {
				if (!res || !res.success || !res.data) {
					const msg = (res && res.data && res.data.message) ? res.data.message : 'Nie udało się odtworzyć projektu.';
					if (el.reconstructStatus) {
						el.reconstructStatus.textContent = msg;
						el.reconstructStatus.className = 'iz-cg-ai-status is-error';
					}
					return;
				}
				if (el.aiQuota && typeof res.data.remaining !== 'undefined') {
					el.aiQuota.innerHTML = 'Pozostało prób AI dziś: <strong>' + (res.data.remaining >= 99 ? '&infin; (Admin)' : (res.data.remaining + '/5')) + '</strong>';
				}
				if (res.data.fields && typeof res.data.fields === 'object') {
					Object.keys(fieldsData).forEach(function (k) {
						if (typeof res.data.fields[k] === 'string' && res.data.fields[k] !== '') {
							fieldsData[k] = res.data.fields[k];
						}
					});
					if (typeof res.data.fields.backHeadline === 'string' && res.data.fields.backHeadline !== '') {
						state.backHeadline = res.data.fields.backHeadline;
					}
					if (typeof res.data.fields.backText === 'string' && res.data.fields.backText !== '') {
						state.backOffer = res.data.fields.backText;
					}
				}
				if (res.data.isDoubleSided) {
					state.sides = 'double';
					state.backMode = (state.backHeadline || state.backOffer) && res.data.fields && (res.data.fields.backHeadline || res.data.fields.backText) ? 'offer' : 'center-brand';
				}
				if (res.data.qr && (res.data.qr.detected || res.data.qr.content)) {
					state.qrEnabled = true;
					state.qrText = res.data.qr.content || (fieldsData.website ? ('https://' + fieldsData.website.replace(/^https?:\/\//i, '')) : '');
					state.qrPlacement = res.data.qr.placement || 'front';
				}
				syncInputsFromState();
				saveFormToStorage();

				// Wyczyść cały wzór i wytnij wyłącznie logoCropBox (jeśli AI wykryło wyraźny znak)
				state.logoOrigImg = null;
				state.logoImg = null;
				state.logoPngData = '';
				state.bgImageFrontObj = null;
				state.bgImageFrontData = '';
				state.bgBoxFront = null;

				if (res.data.design) {
					state.design = res.data.design;
					const fontToLoad = (state.design.front && state.design.front.fontFamily) ? state.design.front.fontFamily : 'Montserrat';
					loadFontFamily(fontToLoad).then(function () {
						if (res.data.logoCropBox && state.uploadedFileType !== 'application/pdf') {
							cropLogoFromUploadedDataUrl(state.uploadedRawDataUrl, res.data.logoCropBox, function () {
								applyActiveProposal(false);
							});
						} else {
							applyActiveProposal(false);
						}
					});
				}
				const qs = Array.isArray(res.data.clarifyingQuestions) ? res.data.clarifyingQuestions : [];
				if (qs.length > 0 && el.clarifyBox && el.clarifyList) {
					el.clarifyList.innerHTML = '';
					qs.forEach(function (qText, idx) {
						const wrap = document.createElement('div');
						wrap.className = 'iz-cg-clarify-item';
						const lbl = document.createElement('label');
						lbl.setAttribute('for', 'iz-cg-clarify-q-' + idx);
						lbl.textContent = qText;
						const inp = document.createElement('input');
						inp.type = 'text';
						inp.id = 'iz-cg-clarify-q-' + idx;
						inp.className = 'iz-cg-input iz-cg-clarify-input';
						inp.setAttribute('data-question', qText);
						inp.placeholder = 'Wpisz odpowiedź lub zostaw puste...';
						wrap.appendChild(lbl);
						wrap.appendChild(inp);
						el.clarifyList.appendChild(wrap);
					});
					el.clarifyBox.hidden = false;
				} else if (el.clarifyBox) {
					el.clarifyBox.hidden = true;
				}
				if (el.reconstructStatus) {
					el.reconstructStatus.textContent = qs.length > 0
						? 'Odtworzono wstępny projekt! Odpowiedz na pytania powyżej, jeśli chcesz doprecyzować szczegóły.'
						: 'Gotowe! Projekt został odtworzony wektorowo pod druk (spady 3 mm, margines min. 6 mm od cięcia).';
					el.reconstructStatus.className = 'iz-cg-ai-status is-success';
				}
			})
			.catch(function () {
				if (el.reconstructStatus) {
					el.reconstructStatus.textContent = 'Błąd połączenia podczas analizy pliku.';
					el.reconstructStatus.className = 'iz-cg-ai-status is-error';
				}
			})
			.finally(function () {
				if (el.reconstructBtn) el.reconstructBtn.disabled = false;
				if (el.clarifyApply) el.clarifyApply.disabled = false;
			});
	}

	root.querySelectorAll('input[name="iz_cg_upload_role"]').forEach(function (radio) {
		radio.addEventListener('change', function () {
			applyUploadRole(radio.value || 'logo');
		});
	});

	if (el.reconstructBtn) {
		el.reconstructBtn.addEventListener('click', function () {
			runVisionReconstruction('');
		});
	}

	if (el.clarifyApply) {
		el.clarifyApply.addEventListener('click', function () {
			const answers = [];
			if (el.clarifyList) {
				el.clarifyList.querySelectorAll('.iz-cg-clarify-input').forEach(function (inp) {
					const val = inp.value.trim();
					if (val) answers.push(inp.getAttribute('data-question') + ' -> ' + val);
				});
			}
			runVisionReconstruction(answers.join('; '));
		});
	}

	if (el.logoInput) {
		el.logoInput.addEventListener('change', function () {
			const file = el.logoInput.files && el.logoInput.files[0];
			if (!file) return;
			if (file.size > 6 * 1024 * 1024) {
				el.logoHint.textContent = 'Plik jest za duży (maks. 6 MB).';
				el.logoInput.value = '';
				return;
			}
			const reader = new FileReader();
			reader.onload = function (ev) {
				state.uploadedRawDataUrl = ev.target.result;
				state.uploadedFileName = file.name;
				state.uploadedFileType = file.type || '';
				if (el.logoClear) el.logoClear.hidden = false;
				if (el.uploadRoleBox) el.uploadRoleBox.hidden = false;
				if (el.logoHint) el.logoHint.textContent = 'Wgrano plik: ' + file.name;
				const isPdf = (state.uploadedFileType === 'application/pdf' || /\.pdf$/i.test(file.name));
				applyUploadRole(isPdf ? 'reconstruct' : state.uploadRole);
			};
			reader.readAsDataURL(file);
		});
	}

	if (el.logoClear) {
		el.logoClear.addEventListener('click', function () {
			state.uploadedRawDataUrl = '';
			state.uploadedFileName = '';
			state.uploadedFileType = '';
			state.logoOrigImg = null;
			state.logoImg = null;
			state.logoPngData = '';
			state.logoBgMode = 'none';
			if (el.logoInput) el.logoInput.value = '';
			el.logoClear.hidden = true;
			if (el.uploadRoleBox) el.uploadRoleBox.hidden = true;
			if (el.reconstructPanel) el.reconstructPanel.hidden = true;
			if (el.clarifyBox) el.clarifyBox.hidden = true;
			if (el.logoBgTools) el.logoBgTools.hidden = true;
			el.logoHint.textContent = 'Obsługa JPG, PNG, WebP, SVG i PDF (maks. 6 MB).';
			syncBackLogoControls();
			applyActiveProposal(true);
		});
	}

	root.querySelectorAll('.iz-cg-logo-bg-btn').forEach(function (btn) {
		btn.addEventListener('click', function () {
			state.logoBgMode = btn.getAttribute('data-bg-mode') || 'none';
			root.querySelectorAll('.iz-cg-logo-bg-btn').forEach(function (b) { b.classList.toggle('is-active', b === btn); });
			rebuildProcessedLogo();
		});
	});

	if (el.logoTol) {
		el.logoTol.addEventListener('input', function () {
			state.logoBgTol = parseInt(el.logoTol.value, 10) || 38;
			if (el.logoTolVal) el.logoTolVal.textContent = String(state.logoBgTol);
			if (state.logoBgMode !== 'none') rebuildProcessedLogo();
		});
	}

	root.querySelectorAll('input[name="iz_cg_logo_back_mode"]').forEach(function (radio) {
		radio.addEventListener('change', function () {
			state.logoBackMode = radio.value || 'same';
			syncBackLogoControls();
			applyActiveProposal(true);
		});
	});

	if (el.logoBackInput) {
		el.logoBackInput.addEventListener('change', function () {
			const file = el.logoBackInput.files && el.logoBackInput.files[0];
			if (!file || file.size > 2 * 1024 * 1024) return;
			const reader = new FileReader();
			reader.onload = function (ev) {
				const img = new Image();
				img.onload = function () {
					state.logoBackOrigImg = img;
					state.logoBackImg = img;
					const off = document.createElement('canvas');
					off.width = Math.min(750, img.width || 300);
					off.height = Math.round(off.width * ((img.height || 300) / (img.width || 300)));
					off.getContext('2d').drawImage(img, 0, 0, off.width, off.height);
					state.logoBackPngData = off.toDataURL('image/png');
					syncBackLogoControls();
					applyActiveProposal(true);
				};
				img.src = ev.target.result;
			};
			reader.readAsDataURL(file);
		});
	}

	if (el.logoBackClear) {
		el.logoBackClear.addEventListener('click', function () {
			state.logoBackOrigImg = null;
			state.logoBackImg = null;
			state.logoBackPngData = '';
			if (el.logoBackInput) el.logoBackInput.value = '';
			syncBackLogoControls();
			applyActiveProposal(true);
		});
	}

	// Kod QR
	if (el.qrEnable) {
		el.qrEnable.addEventListener('change', function () {
			state.qrEnabled = !!el.qrEnable.checked;
			if (el.qrFields) el.qrFields.hidden = !state.qrEnabled;
			if (state.qrEnabled && !state.qrText && fieldsData.website.trim()) {
				state.qrText = 'https://' + fieldsData.website.trim().replace(/^https?:\/\//i, '');
				if (el.qrText) el.qrText.value = state.qrText;
			}
			saveFormToStorage();
			applyActiveProposal(true);
		});
	}
	if (el.qrText) {
		el.qrText.addEventListener('input', function () {
			state.qrText = el.qrText.value;
			saveFormToStorage();
			applyActiveProposal(true);
		});
	}
	if (el.qrPlacement) {
		el.qrPlacement.addEventListener('change', function () {
			state.qrPlacement = el.qrPlacement.value;
			saveFormToStorage();
			applyActiveProposal(true);
		});
	}
	if (el.qrColorMode) {
		el.qrColorMode.addEventListener('change', function () {
			state.qrColorMode = el.qrColorMode.value;
			saveFormToStorage();
			applyActiveProposal(true);
		});
	}

	// 6 szybkich chipów inspiracji + przycisk Generuj 3 propozycje AI
	if (el.aiChips) {
		el.aiChips.querySelectorAll('.iz-cg-chip').forEach(function (chip) {
			chip.addEventListener('click', function () {
				if (el.aiPrompt) {
					el.aiPrompt.value = chip.getAttribute('data-prompt') || '';
					saveFormToStorage();
				}
			});
		});
	}

	if (el.aiBtn) {
		el.aiBtn.addEventListener('click', function () {
			const desc = el.aiPrompt ? el.aiPrompt.value.trim() : '';
			saveFormToStorage();
			el.aiBtn.disabled = true;
			if (el.aiStatus) {
				el.aiStatus.textContent = 'AI projektuje 3 propozycje wizytówki (paleta, układ, płaskie tło 2D)...';
				el.aiStatus.className = 'iz-cg-ai-status is-loading';
			}

			const fd = new FormData();
			fd.append('action', 'iz_card_ai_generate_one');
			fd.append('nonce', CFG.nonce);
			fd.append('format', state.format);
			fd.append('sides', state.sides);
			fd.append('hasLogo', state.logoImg ? '1' : '0');
			fd.append('hasQr', state.qrEnabled ? '1' : '0');
			fd.append('qrPlacement', state.qrPlacement);
			fd.append('description', desc);

			fetch(CFG.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd })
				.then(function (r) { return r.json(); })
				.then(function (res) {
					const single = (res && res.success && res.data) ? (res.data.design || (Array.isArray(res.data.proposals) ? res.data.proposals[0] : null)) : null;
					if (single) {
						if (el.aiQuota && typeof res.data.remaining !== 'undefined') {
							el.aiQuota.innerHTML = 'Pozostało prób AI dziś: <strong>' + (res.data.remaining >= 99 ? '&infin; (Admin)' : (res.data.remaining + '/5')) + '</strong>';
						}
						state.design = single;
						state.hasGeneratedOnce = true;
						if (el.aiBtnLabel) el.aiBtnLabel.textContent = 'Generuj ponownie / Zastosuj poprawki';
						const fontToLoad = (single.front && single.front.fontFamily) ? single.front.fontFamily : 'Montserrat';
						loadFontFamily(fontToLoad).then(function () {
							applyActiveProposal(false);
						});
						if (el.aiStatus) {
							el.aiStatus.textContent = 'Gotowe! Projekt wygenerowany na podstawie Twojego opisu. Możesz go poprawić opisem lub przesunąć elementy myszką.';
							el.aiStatus.className = 'iz-cg-ai-status is-success';
						}
					}
				})
				.catch(function () {
					if (el.aiStatus) {
						el.aiStatus.textContent = 'Błąd połączenia podczas generowania projektu.';
						el.aiStatus.className = 'iz-cg-ai-status is-error';
					}
				})
				.finally(function () {
					el.aiBtn.disabled = false;
				});
		});
	}

	// Zakładki Przód/Tył, Zoom, Tryb roboczy/przycięty, Edycja tła
	root.querySelectorAll('.iz-cg-side-tab').forEach(function (tab) {
		tab.addEventListener('click', function () {
			state.activeSide = tab.getAttribute('data-side') === 'back' ? 'back' : 'front';
			root.querySelectorAll('.iz-cg-side-tab').forEach(function (t) { t.classList.toggle('is-active', t === tab); });
			state.selectedId = null;
			if (el.bgColorInput) el.bgColorInput.value = state.activeSide === 'back' ? state.bgColorBack : state.bgColorFront;
			if (el.bgTools) el.bgTools.hidden = !getActiveBgObj();
			updateLineEditorPanel();
			renderStage();
		});
	});

	root.querySelectorAll('.iz-cg-zoom-btn').forEach(function (btn) {
		btn.addEventListener('click', function () {
			state.zoom = parseFloat(btn.getAttribute('data-zoom')) || 1;
			root.querySelectorAll('.iz-cg-zoom-btn').forEach(function (b) { b.classList.toggle('is-active', b === btn); });
			renderStage();
		});
	});

	root.querySelectorAll('.iz-cg-mode-btn').forEach(function (btn) {
		btn.addEventListener('click', function () {
			state.viewMode = btn.getAttribute('data-mode') === 'trimmed' ? 'trimmed' : 'work';
			root.querySelectorAll('.iz-cg-mode-btn').forEach(function (b) { b.classList.toggle('is-active', b === btn); });
			renderStage();
		});
	});

	root.querySelectorAll('.iz-cg-edit-mode-btn').forEach(function (btn) {
		btn.addEventListener('click', function () {
			state.editMode = btn.getAttribute('data-edit-mode') === 'bg' ? 'bg' : 'text';
			root.querySelectorAll('.iz-cg-edit-mode-btn').forEach(function (b) { b.classList.toggle('is-active', b === btn); });
			renderStage();
		});
	});

	if (el.resetPosBtn) {
		el.resetPosBtn.addEventListener('click', function () { applyActiveProposal(true); });
	}

	if (el.bgUpload) {
		el.bgUpload.addEventListener('change', function () {
			const file = el.bgUpload.files && el.bgUpload.files[0];
			if (!file || file.size > 6 * 1024 * 1024) return;
			const reader = new FileReader();
			reader.onload = function (ev) {
				const img = new Image();
				img.onload = function () {
					const box = fitBgBoxCover(img);
					if (state.activeSide === 'back') {
						state.bgImageBackObj = img; state.bgImageBackData = ev.target.result; state.bgBoxBack = box;
					} else {
						state.bgImageFrontObj = img; state.bgImageFrontData = ev.target.result; state.bgBoxFront = box;
					}
					if (el.bgTools) el.bgTools.hidden = false;
					el.bgUpload.value = '';
					applyActiveProposal(true);
				};
				img.src = ev.target.result;
			};
			reader.readAsDataURL(file);
		});
	}
	if (el.bgFitBtn) el.bgFitBtn.addEventListener('click', function () { if (getActiveBgObj()) { setActiveBgBox(fitBgBoxCover(getActiveBgObj())); renderStage(); } });
	if (el.bgCenterBtn) el.bgCenterBtn.addEventListener('click', function () {
		const b = getActiveBgBox(), d = getFormatDims();
		if (b) { b.xMm = +((d.bleedW - b.wMm) / 2).toFixed(2); b.yMm = +((d.bleedH - b.hMm) / 2).toFixed(2); renderStage(); }
	});
	if (el.bgClearBtn) el.bgClearBtn.addEventListener('click', function () {
		if (state.activeSide === 'back') { state.bgImageBackData = ''; state.bgImageBackObj = null; state.bgBoxBack = null; }
		else { state.bgImageFrontData = ''; state.bgImageFrontObj = null; state.bgBoxFront = null; }
		if (el.bgTools) el.bgTools.hidden = true;
		renderStage();
	});
	if (el.bgColorInput) {
		el.bgColorInput.addEventListener('input', function () {
			if (state.activeSide === 'back') state.bgColorBack = el.bgColorInput.value;
			else state.bgColorFront = el.bgColorInput.value;
			renderStage();
		});
	}

	// Ręczna korekta zaznaczonej linijki
	if (el.addLineBtn) {
		el.addLineBtn.addEventListener('click', function () {
			const list = getActiveElements();
			const bg = state.activeSide === 'back' ? state.bgColorBack : state.bgColorFront;
			const newItem = {
				id: 'line_' + (uidSeq++), key: '', text: 'Dodatkowy tekst',
				xMm: 6, yMm: Math.min(38, 8 + list.length * 4.5), maxWMm: 72,
				fontFamily: 'Montserrat', fontSizePt: 8.5, bold: false, align: 'left',
				color: hexLuminance(bg) < 0.45 ? '#FFFFFF' : '#0F172A',
				iconType: 'none', iconStyle: 'none'
			};
			list.push(newItem);
			state.selectedId = newItem.id;
			updateLineEditorPanel();
			renderStage();
		});
	}
	if (el.elText) el.elText.addEventListener('input', function () { const it = getSelectedElement(); if (it) { it.text = el.elText.value; renderStage(); } });
	if (el.elFont) el.elFont.addEventListener('change', function () {
		const it = getSelectedElement();
		if (!it) return;
		it.fontFamily = el.elFont.value;
		loadFontFamily(it.fontFamily).then(function () { if (contentLayer) contentLayer.batchDraw(); renderStage(); });
	});
	if (el.elSize) el.elSize.addEventListener('input', function () { const it = getSelectedElement(); if (it) { it.fontSizePt = Math.max(5, Math.min(36, parseFloat(el.elSize.value) || 8.5)); renderStage(); } });
	if (el.elBold) el.elBold.addEventListener('click', function () { const it = getSelectedElement(); if (it) { it.bold = !it.bold; updateLineEditorPanel(); renderStage(); } });
	if (el.elColor) el.elColor.addEventListener('input', function () { const it = getSelectedElement(); if (it) { it.color = el.elColor.value; renderStage(); } });
	if (el.elIconType) el.elIconType.addEventListener('change', function () {
		const it = getSelectedElement();
		if (it) { it.iconType = el.elIconType.value; if (it.iconType !== 'none' && it.iconStyle === 'none') it.iconStyle = 'line'; updateLineEditorPanel(); renderStage(); }
	});
	if (el.elIconStyle) el.elIconStyle.addEventListener('change', function () { const it = getSelectedElement(); if (it) { it.iconStyle = el.elIconStyle.value; renderStage(); } });
	root.querySelectorAll('.iz-cg-align-group .iz-cg-tool-btn').forEach(function (b) {
		b.addEventListener('click', function () { const it = getSelectedElement(); if (it) { it.align = b.getAttribute('data-align') || 'left'; updateLineEditorPanel(); renderStage(); } });
	});
	if (el.elDelete) el.elDelete.addEventListener('click', function () {
		const list = getActiveElements();
		const idx = list.findIndex(function (x) { return x.id === state.selectedId; });
		if (idx >= 0) { list.splice(idx, 1); state.selectedId = null; updateLineEditorPanel(); renderStage(); }
	});

	// =========================================================================
	// EKSPORT DO WEKTOROWEGO PDF W KRZYWYCH + MINIATURKI sRGB DO KOSZYKA
	// =========================================================================
	function renderCroppedBackgroundPng300(side) {
		const imgObj = side === 'back' ? state.bgImageBackObj : state.bgImageFrontObj;
		const box = side === 'back' ? state.bgBoxBack : state.bgBoxFront;
		const bgHex = side === 'back' ? state.bgColorBack : state.bgColorFront;
		if (!imgObj || !box) return '';
		const d = getFormatDims();
		const dpi300 = 300 / 25.4;
		const off = document.createElement('canvas');
		off.width = Math.round(d.bleedW * dpi300);
		off.height = Math.round(d.bleedH * dpi300);
		const ctx = off.getContext('2d');
		ctx.fillStyle = bgHex || '#FFFFFF';
		ctx.fillRect(0, 0, off.width, off.height);
		ctx.drawImage(imgObj, box.xMm * dpi300, box.yMm * dpi300, box.wMm * dpi300, box.hMm * dpi300);
		return off.toDataURL('image/png');
	}

	function exportTrimPreviewPng(side) {
		const prevSide = state.activeSide, prevView = state.viewMode, prevSel = state.selectedId, prevZoom = state.zoom;
		state.activeSide = side;
		state.viewMode = 'trimmed';
		state.selectedId = null;
		state.zoom = 1;
		renderStage();
		let dataUrl = '';
		try { if (stage) dataUrl = stage.toDataURL({ mimeType: 'image/png', pixelRatio: 2 }); } catch (e) { dataUrl = ''; }
		state.activeSide = prevSide;
		state.viewMode = prevView;
		state.selectedId = prevSel;
		state.zoom = prevZoom;
		renderStage();
		return dataUrl;
	}

	function prepareAndGoToProduct(targetMode) {
		if (!state.elementsFront.length && !fieldsData.company.trim()) {
			el.orderStatus.textContent = 'Dodaj przynajmniej nazwę firmy lub jedną linijkę tekstu przed przejściem dalej.';
			el.orderStatus.className = 'iz-cg-order-status is-error';
			return;
		}
		if (el.goStandardBtn) el.goStandardBtn.disabled = true;
		if (el.goExpressBtn) el.goExpressBtn.disabled = true;

		const label = targetMode === 'express' ? 'Wizytówki Express 24h' : 'Wizytówki Standard';
		el.orderStatus.textContent = 'Generuję produkcyjny plik PDF w krzywych (MediaBox + BleedBox + TrimBox + znaczniki cięcia) i przenoszę na ' + label + '...';
		el.orderStatus.className = 'iz-cg-order-status is-loading';

		const designPayload = {
			format: state.format,
			sides: state.sides,
			company: fieldsData.company,
			fullname: fieldsData.fullname,
			bgFront: state.bgColorFront,
			bgBack: state.bgColorBack,
			accent: state.accentFront,
			accentBarFront: state.accentBarFront,
			accentBarBack: state.accentBarBack,
			dividerYFront: state.dividerYFront,
			dividerYBack: state.dividerYBack,
			removeLogoBg: false,
			logoBackMode: state.logoBackMode,
			elementsFront: state.elementsFront,
			elementsBack: state.elementsBack,
			logoBoxFront: state.logoBoxFront,
			logoBoxBack: state.logoBoxBack,
			qrBoxFront: state.qrBoxFront,
			qrBoxBack: state.qrBoxBack
		};

		const fd = new FormData();
		fd.append('action', 'iz_card_prepare_files');
		fd.append('nonce', CFG.nonce);
		fd.append('target_mode', targetMode);
		fd.append('design', JSON.stringify(designPayload));
		if (state.logoPngData) fd.append('logo_png', state.logoPngData);
		if (state.logoBackMode === 'custom' && state.logoBackPngData) fd.append('logo_back_png', state.logoBackPngData);
		const expBgFront = renderCroppedBackgroundPng300('front') || state.bgImageFrontData;
		const expBgBack = renderCroppedBackgroundPng300('back') || state.bgImageBackData;
		if (expBgFront) fd.append('bg_front_png', expBgFront);
		if (expBgBack) fd.append('bg_back_png', expBgBack);
		const prevFront = exportTrimPreviewPng('front');
		if (prevFront) fd.append('preview_front_png', prevFront);
		if (state.sides === 'double') {
			const prevBack = exportTrimPreviewPng('back');
			if (prevBack) fd.append('preview_back_png', prevBack);
		}

		fetch(CFG.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd })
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

	if (el.goStandardBtn) el.goStandardBtn.addEventListener('click', function () { prepareAndGoToProduct('standard'); });
	if (el.goExpressBtn) el.goExpressBtn.addEventListener('click', function () { prepareAndGoToProduct('express'); });

	// Eksport walidatora do testów
	window.IZ_CARD_VALIDATOR = validateAndFixCardLayout;

	// Start: przywróć dane z localStorage, załaduj fonty bezszeryfowe i wyrenderuj Propozycję 1
	restoreFormFromStorage();
	preloadInitialFonts().then(function () {
		applyActiveProposal(false);
	});
})();
