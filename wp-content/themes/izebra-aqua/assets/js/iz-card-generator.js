/**
 * iZebra.pl — Interaktywny edytor wizytówek (Konva.js Retina + Zoom + 30 układów + ikony SVG + tło AI 2D)
 */
(function () {
	'use strict';

	const root = document.getElementById('iz-cg-app');
	if (!root || typeof window.IZ_CARD_GEN === 'undefined' || typeof window.Konva === 'undefined') {
		return;
	}

	const CFG = window.IZ_CARD_GEN;
	const PRESETS = Array.isArray(window.IZ_CARD_PRESETS) ? window.IZ_CARD_PRESETS : [];
	const PT_TO_MM = 25.4 / 72;
	const BLEED_MM = 3;
	const SAFE_MARGIN_MM = 6;
	const BASE_PX_PER_MM = 5.4; // ~518 px szerokości przy Zoom 100%

	// Ostre renderowanie Retina (minimum 2.5x)
	window.Konva.pixelRatio = Math.max(2.5, window.devicePixelRatio || 1);

	const fieldsData = {
		company: 'Studio Urody Lumina',
		fullname: 'Anna Kowalska',
		role: 'Kosmetolog & Właścicielka',
		phone: '+48 504 444 498',
		email: 'kontakt@lumina-studio.pl',
		website: 'www.lumina-studio.pl',
		address: 'ul. Mokotowska 42, 00-543 Warszawa',
		extra: ''
	};

	const state = {
		format: '90x50',
		sides: 'single',
		activeSide: 'front',
		viewMode: 'work', // 'work' | 'trimmed'
		editMode: 'text', // 'text' | 'bg'
		zoom: 1,
		activePresetId: PRESETS[0] ? PRESETS[0].id : 'min-01',
		activeCat: 'all',
		selectedId: null,
		bgColorFront: '#FFFFFF',
		bgColorBack: '#14171F',
		bgImageFrontData: '',
		bgImageBackData: '',
		bgImageFrontObj: null,
		bgImageBackObj: null,
		bgBoxFront: null, // { xMm, yMm, wMm, hMm } względem BleedBox (0,0)
		bgBoxBack: null,
		logoBgMode: 'none', // 'none' | 'white' | 'black'
		logoBgTol: 38,
		logoOrigImg: null,
		logoImg: null,
		logoPngData: '',
		logoBackMode: 'same', // 'same' | 'custom' | 'none'
		logoBackOrigImg: null,
		logoBackImg: null,
		logoBackPngData: '',
		logoBoxFront: { xMm: 63, yMm: 7.5, wMm: 20, hMm: 12 },
		logoBoxBack: { xMm: 33, yMm: 8.5, wMm: 24, hMm: 12 },
		qrBoxFront: null, // { text, xMm, yMm, sizeMm, color, bgType, modules }
		qrBoxBack: null,
		elementsFront: [],
		elementsBack: []
	};

	const el = {
		presetFilters: document.getElementById('iz-cg-preset-filters'),
		presetsGrid: document.getElementById('iz-cg-presets-grid'),
		aiPrompt: document.getElementById('iz-cg-ai-prompt'),
		aiBtn: document.getElementById('iz-cg-ai-btn'),
		bgUpload: document.getElementById('iz-cg-bg-upload'),
		bgTools: document.getElementById('iz-cg-bg-tools'),
		bgFitBtn: document.getElementById('iz-cg-bg-fit'),
		bgCenterBtn: document.getElementById('iz-cg-bg-center'),
		bgClearBtn: document.getElementById('iz-cg-bg-clear'),
		bgColorInput: document.getElementById('iz-cg-bg-color'),
		aiQuota: document.getElementById('iz-cg-ai-quota'),
		aiStatus: document.getElementById('iz-cg-ai-status'),
		addLineBtn: document.getElementById('iz-cg-add-line'),
		logoInput: document.getElementById('iz-cg-logo'),
		logoClear: document.getElementById('iz-cg-logo-clear'),
		logoHint: document.getElementById('iz-cg-logo-hint'),
		logoBgTools: document.getElementById('iz-cg-logo-bg-tools'),
		logoTol: document.getElementById('iz-cg-logo-tol'),
		logoTolVal: document.getElementById('iz-cg-logo-tol-val'),
		logoBackWrap: document.getElementById('iz-cg-logo-back-wrap'),
		logoBackUploadRow: document.getElementById('iz-cg-logo-back-upload-row'),
		logoBackInput: document.getElementById('iz-cg-logo-back'),
		logoBackClear: document.getElementById('iz-cg-logo-back-clear'),
		qrSideBadge: document.getElementById('iz-cg-qr-side-badge'),
		qrText: document.getElementById('iz-cg-qr-text'),
		qrColor: document.getElementById('iz-cg-qr-color'),
		qrBg: document.getElementById('iz-cg-qr-bg'),
		qrApply: document.getElementById('iz-cg-qr-apply'),
		qrRemove: document.getElementById('iz-cg-qr-remove'),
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
		tabBack: document.getElementById('iz-cg-tab-back'),
		resetPosBtn: document.getElementById('iz-cg-reset-pos'),
		konvaMount: document.getElementById('iz-cg-konva-mount'),
		legend: document.getElementById('iz-cg-legend'),
		dimBleed: document.getElementById('iz-cg-dim-bleed'),
		dimTrim: document.getElementById('iz-cg-dim-trim'),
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

	function getActiveElements() {
		return state.activeSide === 'back' ? state.elementsBack : state.elementsFront;
	}

	function setActiveElements(arr) {
		if (state.activeSide === 'back') {
			state.elementsBack = arr;
		} else {
			state.elementsFront = arr;
		}
	}

	function getSelectedElement() {
		const list = getActiveElements();
		for (let i = 0; i < list.length; i++) {
			if (list[i].id === state.selectedId) {
				return list[i];
			}
		}
		return null;
	}

	function clonePresetLine(tpl, scaleX, scaleY) {
		const id = 'line_' + (uidSeq++);
		const txt = tpl.key && typeof fieldsData[tpl.key] === 'string' ? fieldsData[tpl.key] : (tpl.text || '');
		return {
			id: id,
			key: tpl.key || '',
			text: txt,
			xMm: +(tpl.xMm * scaleX).toFixed(2),
			yMm: +(tpl.yMm * scaleY).toFixed(2),
			maxWMm: +(tpl.maxWMm * scaleX).toFixed(2),
			fontFamily: tpl.fontFamily || 'Montserrat',
			fontSizePt: tpl.fontSizePt || 9,
			bold: !!tpl.bold,
			align: tpl.align || 'left',
			color: tpl.color || '#14171F',
			iconType: tpl.iconType || 'none',
			iconStyle: tpl.iconStyle || 'none'
		};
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

	function getActiveLogoImg() {
		if (state.activeSide === 'back') {
			if (state.logoBackMode === 'none') return null;
			if (state.logoBackMode === 'custom') return state.logoBackImg;
		}
		return state.logoImg;
	}

	function applyPreset(preset, preserveBgImage) {
		if (!preset) return;
		state.activePresetId = preset.id;
		const d = getFormatDims();
		const sx = d.trimW / 90;
		const sy = d.trimH / 50;

		state.bgColorFront = preset.bgFront || '#FFFFFF';
		state.bgColorBack = preset.bgBack || '#14171F';

		if (!preserveBgImage) {
			state.bgImageFrontData = '';
			state.bgImageBackData = '';
			state.bgImageFrontObj = null;
			state.bgImageBackObj = null;
			state.bgBoxFront = null;
			state.bgBoxBack = null;
		}

		state.elementsFront = (preset.front || []).map(function (t) { return clonePresetLine(t, sx, sy); });
		state.elementsBack = (preset.back || []).map(function (t) { return clonePresetLine(t, sx, sy); });

		if (preset.logo) {
			const boxF = {
				xMm: +(preset.logo.xMm * sx).toFixed(2),
				yMm: +(preset.logo.yMm * sy).toFixed(2),
				wMm: +(preset.logo.wMm * sx).toFixed(2),
				hMm: +(preset.logo.hMm * sy).toFixed(2)
			};
			state.logoBoxFront = fitLogoBoxToAspect(boxF, state.logoImg || state.logoOrigImg);
		}
		if (preset.backLogo) {
			const boxB = {
				xMm: +(preset.backLogo.xMm * sx).toFixed(2),
				yMm: +(preset.backLogo.yMm * sy).toFixed(2),
				wMm: +(preset.backLogo.wMm * sx).toFixed(2),
				hMm: +(preset.backLogo.hMm * sy).toFixed(2)
			};
			const backImg = state.logoBackMode === 'custom' ? (state.logoBackImg || state.logoBackOrigImg) : (state.logoImg || state.logoOrigImg);
			state.logoBoxBack = fitLogoBoxToAspect(boxB, backImg);
		}

		state.selectedId = state.elementsFront[0] ? state.elementsFront[0].id : null;
		syncBgColorControl();
		syncBackLogoControls();
		syncQrControls();
		updateLineEditorPanel();
		renderPresetCards();
		renderStage();
	}

	// =========================================================================
	// WGRYWANIE I OBRÓBKA LOGO (USUWANIE CZARNEGO / BIAŁEGO TŁA + PRZYWRACANIE)
	// =========================================================================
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
		const octx = off.getContext('2d');
		octx.clearRect(0, 0, off.width, off.height);
		octx.drawImage(img, 0, 0, off.width, off.height);

		const tol = Math.max(10, Math.min(120, parseInt(state.logoBgTol, 10) || 38));

		if (state.logoBgMode === 'white' || state.logoBgMode === 'black') {
			try {
				const imgData = octx.getImageData(0, 0, off.width, off.height);
				const d = imgData.data;
				for (let i = 0; i < d.length; i += 4) {
					const r = d[i];
					const g = d[i + 1];
					const b = d[i + 2];
					const a = d[i + 3];
					if (a === 0) continue;

					if (state.logoBgMode === 'white') {
						const hi = 255 - tol;
						const lo = Math.max(0, hi - 18);
						const minC = Math.min(r, g, b);
						if (minC >= hi) {
							d[i + 3] = 0;
						} else if (minC > lo) {
							const fade = (minC - lo) / (hi - lo);
							d[i + 3] = Math.round(a * (1 - fade));
						}
					} else {
						const lo = tol;
						const hi = Math.min(255, lo + 18);
						const maxC = Math.max(r, g, b);
						if (maxC <= lo) {
							d[i + 3] = 0;
						} else if (maxC < hi) {
							const fade = (hi - maxC) / (hi - lo);
							d[i + 3] = Math.round(a * (1 - fade));
						}
					}
				}
				octx.putImageData(imgData, 0, 0);
			} catch (err) {}
		}

		state.logoImg = off;
		try {
			state.logoPngData = off.toDataURL('image/png');
		} catch (err) {
			state.logoPngData = '';
		}
	}

	function buildQrModules(text) {
		if (typeof window.qrcode !== 'function' || !text) return null;
		try {
			const qr = window.qrcode(0, 'M');
			qr.addData(text, 'Byte');
			qr.make();
			const n = qr.getModuleCount();
			const rows = [];
			for (let r = 0; r < n; r++) {
				let rowStr = '';
				for (let c = 0; c < n; c++) {
					rowStr += qr.isDark(r, c) ? '1' : '0';
				}
				rows.push(rowStr);
			}
			return rows;
		} catch (err) {
			return null;
		}
	}

	function getActiveQrBox() {
		return state.activeSide === 'back' ? state.qrBoxBack : state.qrBoxFront;
	}

	function setActiveQrBox(box) {
		if (state.activeSide === 'back') {
			state.qrBoxBack = box;
		} else {
			state.qrBoxFront = box;
		}
	}

	function syncQrControls() {
		if (el.qrSideBadge) {
			el.qrSideBadge.textContent = state.activeSide === 'back' ? 'Tył' : 'Przód';
		}
		const qb = getActiveQrBox();
		if (el.qrRemove) el.qrRemove.hidden = !qb;
		if (el.qrText) el.qrText.value = qb ? (qb.text || '') : '';
		if (qb) {
			if (el.qrColor) el.qrColor.value = qb.color || '#000000';
			if (el.qrBg) el.qrBg.value = qb.bgType || 'white';
		}
	}

	// =========================================================================
	// RYSOWANIE IKON WEKTOROWYCH SVG NA PŁÓTNIE KONVA (1:1 Z PDF)
	// =========================================================================
	function createKonvaIconGroup(type, style, cx, cy, halfPx, color, bgHex) {
		const grp = new Konva.Group({ x: cx, y: cy, listening: false });
		const r = Math.max(3, halfPx);
		const lw = Math.max(0.9, r * 0.28);
		const filled = (style === 'filled');

		if (type === 'phone') {
			if (filled) {
				grp.add(new Konva.Circle({ x: 0, y: 0, radius: r * 1.15, fill: color }));
			}
			const fg = filled ? bgHex : color;
			grp.add(new Konva.Circle({ x: -r * 0.45, y: -r * 0.52, radius: r * 0.30, fill: fg }));
			grp.add(new Konva.Circle({ x: r * 0.50, y: r * 0.45, radius: r * 0.30, fill: fg }));
			grp.add(new Konva.Path({
				data: 'M ' + (-r * 0.45) + ' ' + (-r * 0.42) + ' C ' + (-r * 0.50) + ' ' + (r * 0.18) + ' ' + (-r * 0.06) + ' ' + (r * 0.52) + ' ' + (r * 0.45) + ' ' + (r * 0.45),
				stroke: fg,
				strokeWidth: lw,
				lineCap: 'round'
			}));
		} else if (type === 'email') {
			const w = r * 1.9;
			const h = r * 1.28;
			grp.add(new Konva.Rect({
				x: -w / 2,
				y: -h / 2,
				width: w,
				height: h,
				fill: filled ? color : undefined,
				stroke: filled ? undefined : color,
				strokeWidth: lw
			}));
			grp.add(new Konva.Line({
				points: [-w / 2, -h / 2, 0, h * 0.08, w / 2, -h / 2],
				stroke: filled ? bgHex : color,
				strokeWidth: lw,
				lineCap: 'round',
				lineJoin: 'round'
			}));
		} else if (type === 'website') {
			if (filled) {
				grp.add(new Konva.Circle({ x: 0, y: 0, radius: r * 0.95, fill: color }));
			} else {
				grp.add(new Konva.Circle({ x: 0, y: 0, radius: r * 0.92, stroke: color, strokeWidth: lw }));
			}
			const fg = filled ? bgHex : color;
			grp.add(new Konva.Ellipse({ x: 0, y: 0, radiusX: r * 0.42, radiusY: r * 0.92, stroke: fg, strokeWidth: lw }));
			grp.add(new Konva.Line({ points: [-r * 0.92, 0, r * 0.92, 0], stroke: fg, strokeWidth: lw }));
		} else if (type === 'address') {
			if (filled) {
				grp.add(new Konva.Circle({ x: 0, y: -r * 0.30, radius: r * 0.72, fill: color }));
				grp.add(new Konva.Line({
					points: [-r * 0.62, -r * 0.05, r * 0.62, -r * 0.05, 0, r * 1.02],
					closed: true,
					fill: color
				}));
				grp.add(new Konva.Circle({ x: 0, y: -r * 0.30, radius: r * 0.27, fill: bgHex }));
			} else {
				grp.add(new Konva.Circle({ x: 0, y: -r * 0.28, radius: r * 0.68, stroke: color, strokeWidth: lw }));
				grp.add(new Konva.Line({
					points: [-r * 0.56, r * 0.08, 0, r * 0.98, r * 0.56, r * 0.08],
					stroke: color,
					strokeWidth: lw,
					lineJoin: 'round'
				}));
				grp.add(new Konva.Circle({ x: 0, y: -r * 0.28, radius: r * 0.20, fill: color }));
			}
		} else if (type === 'social') {
			if (filled) {
				grp.add(new Konva.Circle({ x: 0, y: 0, radius: r * 0.92, fill: color }));
				grp.add(new Konva.Circle({ x: 0, y: 0, radius: r * 0.38, stroke: bgHex, strokeWidth: lw }));
			} else {
				grp.add(new Konva.Circle({ x: 0, y: 0, radius: r * 0.88, stroke: color, strokeWidth: lw }));
				grp.add(new Konva.Circle({ x: 0, y: 0, radius: r * 0.38, stroke: color, strokeWidth: lw }));
			}
		}
		return grp;
	}

	// =========================================================================
	// POMOCNIKI TŁA (DOPASOWANIE DO SPADU, CENTROWANIE, EKSPORT 300 DPI)
	// =========================================================================
	function getActiveBgObj() {
		return state.activeSide === 'back' ? state.bgImageBackObj : state.bgImageFrontObj;
	}

	function getActiveBgBox() {
		return state.activeSide === 'back' ? state.bgBoxBack : state.bgBoxFront;
	}

	function setActiveBgBox(box) {
		if (state.activeSide === 'back') {
			state.bgBoxBack = box;
		} else {
			state.bgBoxFront = box;
		}
	}

	function fitBgBoxCover(imgObj) {
		if (!imgObj) return null;
		const d = getFormatDims();
		const iw = imgObj.width || d.bleedW;
		const ih = imgObj.height || d.bleedH;
		const scale = Math.max(d.bleedW / iw, d.bleedH / ih);
		const wMm = +(iw * scale).toFixed(2);
		const hMm = +(ih * scale).toFixed(2);
		return {
			xMm: +((d.bleedW - wMm) / 2).toFixed(2),
			yMm: +((d.bleedH - hMm) / 2).toFixed(2),
			wMm: wMm,
			hMm: hMm
		};
	}

	function syncBgToolsVisibility() {
		if (el.bgTools) {
			el.bgTools.hidden = !getActiveBgObj();
		}
	}

	function setEditMode(mode) {
		state.editMode = (mode === 'bg') ? 'bg' : 'text';
		root.querySelectorAll('.iz-cg-edit-mode-btn').forEach(function (b) {
			b.classList.toggle('is-active', b.getAttribute('data-edit-mode') === state.editMode);
		});
		renderStage();
	}

	function renderCroppedBackgroundPng300(side) {
		const imgObj = side === 'back' ? state.bgImageBackObj : state.bgImageFrontObj;
		if (!imgObj) return '';
		const d = getFormatDims();
		const wPx = state.format === '85x55' ? 1075 : 1134;
		const hPx = state.format === '85x55' ? 720 : 661;
		const kx = wPx / d.bleedW;
		const ky = hPx / d.bleedH;
		const box = (side === 'back' ? state.bgBoxBack : state.bgBoxFront) || fitBgBoxCover(imgObj);
		const bgCol = side === 'back' ? state.bgColorBack : state.bgColorFront;

		const off = document.createElement('canvas');
		off.width = wPx;
		off.height = hPx;
		const ctx = off.getContext('2d');
		ctx.fillStyle = bgCol;
		ctx.fillRect(0, 0, wPx, hPx);
		ctx.drawImage(imgObj, box.xMm * kx, box.yMm * ky, box.wMm * kx, box.hMm * ky);
		try {
			return off.toDataURL('image/png');
		} catch (err) {
			return '';
		}
	}

	// =========================================================================
	// RENDEROWANIE PŁÓTNA KONVA.JS (RETINA + ZOOM + KADROWANIE TŁA + PROWADNICE 6 MM)
	// =========================================================================
	function renderStage() {
		if (!el.konvaMount) return;

		syncBgToolsVisibility();
		const d = getFormatDims();
		const pxPerMm = getPxPerMm();
		const isWork = (state.viewMode === 'work');
		const isBgMode = (state.editMode === 'bg');
		const stageWMm = isWork ? d.bleedW : d.trimW;
		const stageHMm = isWork ? d.bleedH : d.trimH;
		const oxMm = isWork ? BLEED_MM : 0;
		const oyMm = isWork ? BLEED_MM : 0;

		const stageW = Math.round(stageWMm * pxPerMm);
		const stageH = Math.round(stageHMm * pxPerMm);

		if (el.dimBleed) el.dimBleed.textContent = d.bleedW + '×' + d.bleedH + ' mm';
		if (el.dimTrim) el.dimTrim.textContent = d.trimW + '×' + d.trimH + ' mm';
		if (el.legend) el.legend.hidden = !isWork;

		if (stage) {
			stage.destroy();
		}

		stage = new Konva.Stage({
			container: 'iz-cg-konva-mount',
			width: stageW,
			height: stageH
		});

		bgLayer = new Konva.Layer();
		contentLayer = new Konva.Layer({ listening: !isBgMode });
		guideLayer = new Konva.Layer({ listening: false });

		const bgColor = state.activeSide === 'back' ? state.bgColorBack : state.bgColorFront;
		const bgImgObj = getActiveBgObj();
		let bgBox = getActiveBgBox();
		if (bgImgObj && !bgBox) {
			bgBox = fitBgBoxCover(bgImgObj);
			setActiveBgBox(bgBox);
		}

		// 1. Kolor bazowy tła + kadrowalne zdjęcie/tło
		bgLayer.add(new Konva.Rect({
			x: 0,
			y: 0,
			width: stageW,
			height: stageH,
			fill: bgColor
		}));

		if (bgImgObj && bgBox) {
			const offX = isWork ? 0 : -BLEED_MM;
			const offY = isWork ? 0 : -BLEED_MM;
			const bgNode = new Konva.Image({
				x: (offX + bgBox.xMm) * pxPerMm,
				y: (offY + bgBox.yMm) * pxPerMm,
				width: bgBox.wMm * pxPerMm,
				height: bgBox.hMm * pxPerMm,
				image: bgImgObj,
				draggable: isBgMode,
				listening: isBgMode
			});

			bgLayer.add(bgNode);

			if (isBgMode) {
				bgNode.on('mouseenter', function () { stage.container().style.cursor = 'move'; });
				bgNode.on('mouseleave', function () { stage.container().style.cursor = 'default'; });
				const syncBgBoxFromNode = function () {
					const sx = bgNode.scaleX();
					const sy = bgNode.scaleY();
					bgBox.xMm = +((bgNode.x() / pxPerMm) - offX).toFixed(2);
					bgBox.yMm = +((bgNode.y() / pxPerMm) - offY).toFixed(2);
					bgBox.wMm = +(Math.max(5, (bgNode.width() * sx) / pxPerMm)).toFixed(2);
					bgBox.hMm = +(Math.max(5, (bgNode.height() * sy) / pxPerMm)).toFixed(2);
					bgNode.width(bgBox.wMm * pxPerMm);
					bgNode.height(bgBox.hMm * pxPerMm);
					bgNode.scaleX(1);
					bgNode.scaleY(1);
				};
				bgNode.on('dragend', syncBgBoxFromNode);
				bgNode.on('transformend', syncBgBoxFromNode);

				const tr = new Konva.Transformer({
					nodes: [bgNode],
					keepRatio: true,
					rotateEnabled: false,
					enabledAnchors: ['top-left', 'top-right', 'bottom-left', 'bottom-right'],
					borderStroke: '#00A8B5',
					anchorStroke: '#00A8B5',
					anchorFill: '#FFFFFF',
					anchorSize: 9
				});
				bgLayer.add(tr);
			}
		}

		bgLayer.on('click tap', function () {
			if (!isBgMode) {
				state.selectedId = null;
				updateLineEditorPanel();
				renderStage();
			}
		});

		// 2. Logo (swobodne przesuwanie + proporcjonalne skalowanie za 4 narożne uchwyty)
		const activeLogoImg = getActiveLogoImg();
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
				const sx = logoNode.scaleX();
				const sy = logoNode.scaleY();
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
			logoNode.on('dragend', function () {
				syncLogoBox();
				renderStage();
			});
			logoNode.on('transformend', function () {
				syncLogoBox();
				renderStage();
			});
			contentLayer.add(logoNode);

			if (!isBgMode && state.selectedId === '__logo__') {
				const logoTr = new Konva.Transformer({
					nodes: [logoNode],
					keepRatio: true,
					rotateEnabled: false,
					enabledAnchors: ['top-left', 'top-right', 'bottom-left', 'bottom-right'],
					borderStroke: '#00A8B5',
					anchorStroke: '#00A8B5',
					anchorFill: '#FFFFFF',
					anchorSize: 9
				});
				contentLayer.add(logoTr);
			}
		}

		// 2b. Kod QR (swobodne przesuwanie + proporcjonalne skalowanie za 4 narożne uchwyty)
		const qb = getActiveQrBox();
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

			if (qb.bgType === 'white') {
				qrGrp.add(new Konva.Rect({ x: 0, y: 0, width: qrPx, height: qrPx, fill: '#FFFFFF' }));
			} else {
				qrGrp.add(new Konva.Rect({ x: 0, y: 0, width: qrPx, height: qrPx, fill: 'rgba(0,0,0,0.001)' }));
			}

			for (let r = 0; r < nMod; r++) {
				const rowStr = qb.modules[r] || '';
				let c = 0;
				while (c < nMod) {
					if (rowStr[c] === '1') {
						let run = 1;
						while (c + run < nMod && rowStr[c + run] === '1') {
							run++;
						}
						qrGrp.add(new Konva.Rect({
							x: (quiet + c) * cellPx,
							y: (quiet + r) * cellPx,
							width: run * cellPx + 0.15,
							height: cellPx + 0.15,
							fill: qb.color || '#000000',
							listening: false
						}));
						c += run;
					} else {
						c++;
					}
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
				const qrTr = new Konva.Transformer({
					nodes: [qrGrp],
					keepRatio: true,
					rotateEnabled: false,
					enabledAnchors: ['top-left', 'top-right', 'bottom-left', 'bottom-right'],
					borderStroke: '#00A8B5',
					anchorStroke: '#00A8B5',
					anchorFill: '#FFFFFF',
					anchorSize: 9
				});
				contentLayer.add(qrTr);
			}
		}

		// 3. Niezależne linijki tekstu + ikony SVG (z automatycznym zawijaniem przed logo/QR)
		const list = getActiveElements();
		const activeLogoBox = activeLogoImg ? (state.activeSide === 'back' ? state.logoBoxBack : state.logoBoxFront) : null;
		const obstacles = [];
		if (activeLogoBox) {
			obstacles.push({ xMm: activeLogoBox.xMm, yMm: activeLogoBox.yMm, wMm: activeLogoBox.wMm, hMm: activeLogoBox.hMm });
		}
		if (qb) {
			obstacles.push({ xMm: qb.xMm, yMm: qb.yMm, wMm: qb.sizeMm, hMm: qb.sizeMm });
		}

		list.forEach(function (item) {
			const txtStr = (item.text || '').trim();
			if (!txtStr) return;

			const fontPx = item.fontSizePt * PT_TO_MM * pxPerMm;
			let effXMm = item.xMm;
			let effMaxWMm = item.maxWMm;
			const gapMm = 3.5;
			const estLineH = Math.max(4.5, item.fontSizePt * PT_TO_MM * 2.2);
			for (let oi = 0; oi < obstacles.length; oi++) {
				const ob = obstacles[oi];
				if (ob.yMm < (item.yMm + estLineH) && (ob.yMm + ob.hMm + gapMm) > item.yMm) {
					if (item.align === 'right') {
						if ((ob.xMm + ob.wMm) < (effXMm + effMaxWMm - 8) && (ob.xMm + ob.wMm + gapMm) > effXMm) {
							const newX = ob.xMm + ob.wMm + gapMm;
							effMaxWMm = Math.max(14, (effXMm + effMaxWMm) - newX);
							effXMm = newX;
						}
					} else if (ob.xMm > effXMm + 8 && (ob.xMm - gapMm) < (effXMm + effMaxWMm)) {
						effMaxWMm = Math.max(14, ob.xMm - gapMm - effXMm);
					}
				}
			}

			const boxW = effMaxWMm * pxPerMm;
			const hasIcon = (item.iconType && item.iconType !== 'none' && item.iconStyle && item.iconStyle !== 'none');
			const iconGap = hasIcon ? fontPx * 1.45 : 0;
			const isSelected = (!isBgMode && item.id === state.selectedId);

			const grp = new Konva.Group({
				x: (oxMm + effXMm) * pxPerMm,
				y: (oyMm + item.yMm) * pxPerMm,
				draggable: !isBgMode
			});

			const availTextW = Math.max(14, boxW - iconGap);
			const textMeasureNode = new Konva.Text({
				text: txtStr,
				fontFamily: item.fontFamily || 'Montserrat',
				fontSize: fontPx,
				fontStyle: item.bold ? 'bold' : 'normal',
				fill: item.color || '#14171F',
				width: availTextW,
				wrap: 'word',
				lineHeight: 1.22,
				align: item.align || 'left'
			});

			const drawFontPx = fontPx;
			const measuredW = Math.min(availTextW, textMeasureNode.width());
			const measuredH = Math.max(drawFontPx * 1.22, textMeasureNode.height());

			let textX = 0;
			let iconCx = fontPx * 0.45;
			if (item.align === 'center') {
				textX = iconGap;
				iconCx = fontPx * 0.45;
			} else if (item.align === 'right') {
				textX = boxW - availTextW;
				iconCx = Math.max(fontPx * 0.45, boxW - measuredW - iconGap + fontPx * 0.45);
			} else {
				textX = iconGap;
				iconCx = fontPx * 0.45;
			}

			textMeasureNode.x(textX);
			textMeasureNode.y(0);

			const hitLeft = hasIcon ? Math.min(textX - iconGap, iconCx - drawFontPx * 0.5) : textX;
			const hitW = Math.max(24, (textX + availTextW) - hitLeft + 6);
			const hitH = Math.max(14, measuredH + 4);
			grp.add(new Konva.Rect({
				x: hitLeft - 3,
				y: -2,
				width: hitW,
				height: hitH,
				fill: 'rgba(0,0,0,0.001)'
			}));

			if (hasIcon) {
				grp.add(createKonvaIconGroup(item.iconType, item.iconStyle, iconCx, drawFontPx * 0.52, drawFontPx * 0.36, item.color || '#14171F', bgColor));
			}
			grp.add(textMeasureNode);

			if (isSelected) {
				grp.add(new Konva.Rect({
					x: hitLeft - 3,
					y: -2,
					width: hitW,
					height: hitH,
					stroke: '#00A8B5',
					strokeWidth: 1.1,
					dash: [4, 3],
					listening: false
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

		// 4. Prowadnice prepress (tylko w Trybie roboczym)
		if (isWork) {
			guideLayer.add(new Konva.Rect({
				x: BLEED_MM * pxPerMm,
				y: BLEED_MM * pxPerMm,
				width: d.trimW * pxPerMm,
				height: d.trimH * pxPerMm,
				stroke: '#EF4444',
				strokeWidth: 1,
				dash: [5, 4]
			}));
			guideLayer.add(new Konva.Rect({
				x: (BLEED_MM + SAFE_MARGIN_MM) * pxPerMm,
				y: (BLEED_MM + SAFE_MARGIN_MM) * pxPerMm,
				width: (d.trimW - SAFE_MARGIN_MM * 2) * pxPerMm,
				height: (d.trimH - SAFE_MARGIN_MM * 2) * pxPerMm,
				stroke: '#10B981',
				strokeWidth: 1,
				dash: [4, 4]
			}));
		}

		stage.add(bgLayer);
		stage.add(contentLayer);
		stage.add(guideLayer);
	}

	// =========================================================================
	// SELEKTOR 30 UKŁADÓW + PANEL EDYCJI ZAZNACZONEJ LINIJKI
	// =========================================================================
	function renderPresetCards() {
		if (!el.presetsGrid) return;
		el.presetsGrid.innerHTML = '';
		const filtered = PRESETS.filter(function (p) {
			return state.activeCat === 'all' || p.cat === state.activeCat;
		});
		filtered.forEach(function (preset) {
			const btn = document.createElement('button');
			btn.type = 'button';
			btn.className = 'iz-cg-preset-card' + (preset.id === state.activePresetId ? ' is-selected' : '');
			btn.innerHTML =
				'<span class="iz-cg-preset-swatch" style="background:' + preset.bgFront + ';border-color:' + preset.accent + '">' +
				'<i style="background:' + preset.accent + '"></i>' +
				'<i style="background:' + preset.primary + '"></i>' +
				'</span>' +
				'<span class="iz-cg-preset-name"></span>';
			btn.querySelector('.iz-cg-preset-name').textContent = preset.name;
			btn.addEventListener('click', function () {
				applyPreset(preset, false);
			});
			el.presetsGrid.appendChild(btn);
		});
	}

	function syncBgColorControl() {
		if (!el.bgColorInput) return;
		el.bgColorInput.value = state.activeSide === 'back' ? state.bgColorBack : state.bgColorFront;
	}

	function syncBackLogoControls() {
		if (el.logoBackWrap) {
			el.logoBackWrap.hidden = !(state.sides === 'double' && state.activeSide === 'back');
		}
		if (el.logoBackUploadRow) {
			el.logoBackUploadRow.hidden = (state.logoBackMode !== 'custom');
		}
		if (el.logoBackClear) {
			el.logoBackClear.hidden = !state.logoBackImg;
		}
	}

	function updateLineEditorPanel() {
		const item = getSelectedElement();
		if (!item) {
			if (el.selectedLabel) el.selectedLabel.textContent = 'Brak zaznaczenia';
			if (el.lineEmptyHint) el.lineEmptyHint.hidden = false;
			if (el.lineControls) el.lineControls.hidden = true;
			return;
		}
		if (el.selectedLabel) el.selectedLabel.textContent = (item.text || 'Nowa linijka').slice(0, 24);
		if (el.lineEmptyHint) el.lineEmptyHint.hidden = true;
		if (el.lineControls) el.lineControls.hidden = false;

		if (el.elText) el.elText.value = item.text || '';
		if (el.elFont) el.elFont.value = item.fontFamily || 'Lato';
		if (el.elSize) el.elSize.value = item.fontSizePt || 9;
		if (el.elColor) el.elColor.value = item.color || '#14171F';
		if (el.elBold) el.elBold.classList.toggle('is-active', !!item.bold);
		if (el.elIconType) el.elIconType.value = item.iconType || 'none';
		if (el.elIconStyle) el.elIconStyle.value = item.iconStyle || 'none';

		root.querySelectorAll('.iz-cg-align-group .iz-cg-tool-btn').forEach(function (b) {
			b.classList.toggle('is-active', b.getAttribute('data-align') === (item.align || 'left'));
		});
	}

	// Powiązania pól formularza z linijkami na płótnie
	root.querySelectorAll('input[data-field]').forEach(function (inp) {
		const key = inp.getAttribute('data-field');
		inp.addEventListener('input', function () {
			fieldsData[key] = inp.value;
			[state.elementsFront, state.elementsBack].forEach(function (list) {
				list.forEach(function (it) {
					if (it.key === key) {
						it.text = inp.value;
					}
				});
			});
			const sel = getSelectedElement();
			if (sel && sel.key === key && el.elText) {
				el.elText.value = inp.value;
			}
			renderStage();
		});
	});

	if (el.addLineBtn) {
		el.addLineBtn.addEventListener('click', function () {
			const list = getActiveElements();
			const bg = state.activeSide === 'back' ? state.bgColorBack : state.bgColorFront;
			const lum = (parseInt(bg.slice(1, 3), 16) * 0.299 + parseInt(bg.slice(3, 5), 16) * 0.587 + parseInt(bg.slice(5, 7), 16) * 0.114);
			const newItem = {
				id: 'line_' + (uidSeq++),
				key: '',
				text: 'Nowa linijka tekstu',
				xMm: 7,
				yMm: Math.min(40, 8 + list.length * 4.5),
				maxWMm: 72,
				fontFamily: 'Montserrat',
				fontSizePt: 8.5,
				bold: false,
				align: 'left',
				color: lum < 135 ? '#F8FAFC' : '#14171F',
				iconType: 'none',
				iconStyle: 'none'
			};
			list.push(newItem);
			state.selectedId = newItem.id;
			updateLineEditorPanel();
			renderStage();
		});
	}

	// Zdarzenia panelu edycji zaznaczonej linijki
	if (el.elText) {
		el.elText.addEventListener('input', function () {
			const it = getSelectedElement();
			if (!it) return;
			it.text = el.elText.value;
			if (it.key) {
				fieldsData[it.key] = it.text;
				const linked = root.querySelector('input[data-field="' + it.key + '"]');
				if (linked) linked.value = it.text;
			}
			renderStage();
		});
	}
	if (el.elFont) {
		el.elFont.addEventListener('change', function () {
			const it = getSelectedElement();
			if (!it) return;
			it.fontFamily = el.elFont.value;
			loadFontFamily(el.elFont.value).then(function () {
				if (contentLayer) contentLayer.batchDraw();
				renderStage();
			});
		});
	}
	if (el.elSize) {
		el.elSize.addEventListener('input', function () {
			const it = getSelectedElement();
			if (!it) return;
			it.fontSizePt = Math.max(5, Math.min(36, parseFloat(el.elSize.value) || 9));
			renderStage();
		});
	}
	if (el.elBold) {
		el.elBold.addEventListener('click', function () {
			const it = getSelectedElement();
			if (!it) return;
			it.bold = !it.bold;
			el.elBold.classList.toggle('is-active', it.bold);
			renderStage();
		});
	}
	root.querySelectorAll('.iz-cg-align-group .iz-cg-tool-btn').forEach(function (b) {
		b.addEventListener('click', function () {
			const it = getSelectedElement();
			if (!it) return;
			it.align = b.getAttribute('data-align') || 'left';
			updateLineEditorPanel();
			renderStage();
		});
	});
	if (el.elColor) {
		el.elColor.addEventListener('input', function () {
			const it = getSelectedElement();
			if (!it) return;
			it.color = el.elColor.value;
			renderStage();
		});
	}
	if (el.elIconType) {
		el.elIconType.addEventListener('change', function () {
			const it = getSelectedElement();
			if (!it) return;
			it.iconType = el.elIconType.value;
			if (it.iconType !== 'none' && it.iconStyle === 'none') {
				it.iconStyle = 'line';
				if (el.elIconStyle) el.elIconStyle.value = 'line';
			}
			renderStage();
		});
	}
	if (el.elIconStyle) {
		el.elIconStyle.addEventListener('change', function () {
			const it = getSelectedElement();
			if (!it) return;
			it.iconStyle = el.elIconStyle.value;
			renderStage();
		});
	}
	if (el.elDelete) {
		el.elDelete.addEventListener('click', function () {
			const it = getSelectedElement();
			if (!it) return;
			setActiveElements(getActiveElements().filter(function (x) { return x.id !== it.id; }));
			state.selectedId = null;
			updateLineEditorPanel();
			renderStage();
		});
	}

	// Filtry kategorii układów
	if (el.presetFilters) {
		el.presetFilters.addEventListener('click', function (e) {
			const pill = e.target.closest('.iz-cg-filter-pill');
			if (!pill) return;
			state.activeCat = pill.getAttribute('data-cat') || 'all';
			el.presetFilters.querySelectorAll('.iz-cg-filter-pill').forEach(function (p) {
				p.classList.toggle('is-active', p === pill);
			});
			renderPresetCards();
		});
	}

	// Format, strony, zakładki, zoom i tryb widoku
	root.querySelectorAll('input[name="iz_cg_format"]').forEach(function (r) {
		r.addEventListener('change', function () {
			state.format = r.value === '85x55' ? '85x55' : '90x50';
			root.querySelectorAll('input[name="iz_cg_format"]').forEach(function (x) {
				if (x.parentElement) x.parentElement.classList.toggle('is-active', x.checked);
			});
			const preset = PRESETS.find(function (p) { return p.id === state.activePresetId; }) || PRESETS[0];
			applyPreset(preset, true);
		});
	});

	root.querySelectorAll('input[name="iz_cg_sides"]').forEach(function (r) {
		r.addEventListener('change', function () {
			state.sides = r.value === 'double' ? 'double' : 'single';
			root.querySelectorAll('input[name="iz_cg_sides"]').forEach(function (x) {
				if (x.parentElement) x.parentElement.classList.toggle('is-active', x.checked);
			});
			if (el.tabBack) el.tabBack.hidden = (state.sides !== 'double');
			if (state.sides !== 'double' && state.activeSide === 'back') {
				state.activeSide = 'front';
				root.querySelectorAll('.iz-cg-side-tab').forEach(function (t) {
					t.classList.toggle('is-active', t.getAttribute('data-side') === 'front');
				});
			}
			state.selectedId = null;
			syncBgColorControl();
			syncBgColorControl();
			syncBackLogoControls();
			syncQrControls();
			updateLineEditorPanel();
			renderStage();
		});
	});

	root.querySelectorAll('.iz-cg-side-tab').forEach(function (tab) {
		tab.addEventListener('click', function () {
			state.activeSide = tab.getAttribute('data-side') === 'back' ? 'back' : 'front';
			root.querySelectorAll('.iz-cg-side-tab').forEach(function (t) {
				t.classList.toggle('is-active', t === tab);
			});
			state.selectedId = null;
			syncBgColorControl();
			syncBackLogoControls();
			syncQrControls();
			updateLineEditorPanel();
			renderStage();
		});
	});

	root.querySelectorAll('.iz-cg-zoom-btn').forEach(function (btn) {
		btn.addEventListener('click', function () {
			state.zoom = parseFloat(btn.getAttribute('data-zoom')) || 1;
			root.querySelectorAll('.iz-cg-zoom-btn').forEach(function (b) {
				b.classList.toggle('is-active', b === btn);
			});
			renderStage();
		});
	});

	root.querySelectorAll('.iz-cg-mode-btn').forEach(function (btn) {
		btn.addEventListener('click', function () {
			state.viewMode = btn.getAttribute('data-mode') === 'trimmed' ? 'trimmed' : 'work';
			root.querySelectorAll('.iz-cg-mode-btn').forEach(function (b) {
				b.classList.toggle('is-active', b === btn);
			});
			renderStage();
		});
	});

	root.querySelectorAll('.iz-cg-edit-mode-btn').forEach(function (btn) {
		btn.addEventListener('click', function () {
			setEditMode(btn.getAttribute('data-edit-mode'));
		});
	});

	if (el.bgFitBtn) {
		el.bgFitBtn.addEventListener('click', function () {
			const obj = getActiveBgObj();
			if (!obj) return;
			setActiveBgBox(fitBgBoxCover(obj));
			renderStage();
		});
	}

	if (el.bgCenterBtn) {
		el.bgCenterBtn.addEventListener('click', function () {
			const box = getActiveBgBox();
			if (!box) return;
			const d = getFormatDims();
			box.xMm = +((d.bleedW - box.wMm) / 2).toFixed(2);
			box.yMm = +((d.bleedH - box.hMm) / 2).toFixed(2);
			renderStage();
		});
	}

	if (el.bgUpload) {
		el.bgUpload.addEventListener('change', function () {
			const file = el.bgUpload.files && el.bgUpload.files[0];
			if (!file) return;
			if (file.size > 6 * 1024 * 1024) {
				el.aiStatus.textContent = 'Plik tła jest za duży (maks. 6 MB).';
				el.aiStatus.className = 'iz-cg-ai-status is-error';
				el.bgUpload.value = '';
				return;
			}
			const reader = new FileReader();
			reader.onload = function (ev) {
				const img = new Image();
				img.onload = function () {
					const box = fitBgBoxCover(img);
					if (state.activeSide === 'back') {
						state.bgImageBackObj = img;
						state.bgImageBackData = ev.target.result;
						state.bgBoxBack = box;
					} else {
						state.bgImageFrontObj = img;
						state.bgImageFrontData = ev.target.result;
						state.bgBoxFront = box;
					}
					el.bgUpload.value = '';
					setEditMode('bg');
					if (el.aiStatus) {
						el.aiStatus.textContent = 'Wgrano własne tło! Przesuwaj je lub skaluj za narożniki na podglądzie.';
						el.aiStatus.className = 'iz-cg-ai-status is-success';
					}
				};
				img.src = ev.target.result;
			};
			reader.readAsDataURL(file);
		});
	}

	if (el.resetPosBtn) {
		el.resetPosBtn.addEventListener('click', function () {
			const preset = PRESETS.find(function (p) { return p.id === state.activePresetId; }) || PRESETS[0];
			applyPreset(preset, true);
		});
	}

	if (el.bgColorInput) {
		el.bgColorInput.addEventListener('input', function () {
			if (state.activeSide === 'back') {
				state.bgColorBack = el.bgColorInput.value;
			} else {
				state.bgColorFront = el.bgColorInput.value;
			}
			renderStage();
		});
	}

	if (el.bgClearBtn) {
		el.bgClearBtn.addEventListener('click', function () {
			if (state.activeSide === 'back') {
				state.bgImageBackData = '';
				state.bgImageBackObj = null;
				state.bgBoxBack = null;
			} else {
				state.bgImageFrontData = '';
				state.bgImageFrontObj = null;
				state.bgBoxFront = null;
			}
			if (el.aiStatus) {
				el.aiStatus.textContent = 'Usunięto tło graficzne — aktywny jednolity kolor tła.';
				el.aiStatus.className = 'iz-cg-ai-status is-success';
			}
			setEditMode('text');
		});
	}

	// =========================================================================
	// LOGO UPLOAD + USUWANIE CZARNEGO / BIAŁEGO TŁA
	// =========================================================================
	root.querySelectorAll('.iz-cg-logo-bg-btn').forEach(function (btn) {
		btn.addEventListener('click', function () {
			state.logoBgMode = btn.getAttribute('data-bg-mode') || 'none';
			root.querySelectorAll('.iz-cg-logo-bg-btn').forEach(function (b) {
				b.classList.toggle('is-active', b === btn);
			});
			rebuildProcessedLogo();
			renderStage();
		});
	});

	if (el.logoTol) {
		el.logoTol.addEventListener('input', function () {
			state.logoBgTol = parseInt(el.logoTol.value, 10) || 38;
			if (el.logoTolVal) el.logoTolVal.textContent = String(state.logoBgTol);
			if (state.logoBgMode !== 'none') {
				rebuildProcessedLogo();
				renderStage();
			}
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
					state.logoBoxFront = fitLogoBoxToAspect(state.logoBoxFront, img);
					if (state.logoBackMode === 'same') {
						state.logoBoxBack = fitLogoBoxToAspect(state.logoBoxBack, img);
					}
					rebuildProcessedLogo();
					el.logoHint.textContent = 'Wgrano logo: ' + file.name;
					if (el.logoClear) el.logoClear.hidden = false;
					if (el.logoBgTools) el.logoBgTools.hidden = false;
					state.selectedId = '__logo__';
					renderStage();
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
			state.logoBgMode = 'none';
			if (el.logoInput) el.logoInput.value = '';
			el.logoClear.hidden = true;
			if (el.logoBgTools) el.logoBgTools.hidden = true;
			el.logoHint.textContent = 'Maks. 2 MB. Logo możesz przesuwać i proporcjonalnie skalować na podglądzie.';
			renderStage();
		});
	}

	root.querySelectorAll('input[name="iz_cg_logo_back_mode"]').forEach(function (radio) {
		radio.addEventListener('change', function () {
			state.logoBackMode = radio.value || 'same';
			syncBackLogoControls();
			renderStage();
		});
	});

	if (el.logoBackInput) {
		el.logoBackInput.addEventListener('change', function () {
			const file = el.logoBackInput.files && el.logoBackInput.files[0];
			if (!file) return;
			if (file.size > 2 * 1024 * 1024) {
				el.logoBackInput.value = '';
				return;
			}
			const reader = new FileReader();
			reader.onload = function (ev) {
				const img = new Image();
				img.onload = function () {
					state.logoBackOrigImg = img;
					const maxDim = 750;
					const ratio = Math.min(1, maxDim / Math.max(img.width || 1, img.height || 1));
					const off = document.createElement('canvas');
					off.width = Math.max(1, Math.round((img.width || 300) * ratio));
					off.height = Math.max(1, Math.round((img.height || 300) * ratio));
					const ctx = off.getContext('2d');
					ctx.drawImage(img, 0, 0, off.width, off.height);
					const dataUrl = off.toDataURL('image/png');
					const processed = new Image();
					processed.onload = function () {
						state.logoBackImg = processed;
						state.logoBackPngData = dataUrl;
						state.logoBoxBack = fitLogoBoxToAspect(state.logoBoxBack, processed);
						syncBackLogoControls();
						state.selectedId = '__logo__';
						renderStage();
					};
					processed.src = dataUrl;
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
			renderStage();
		});
	}

	// =========================================================================
	// GENERATOR KODU QR (WEKTOROWY W PDF)
	// =========================================================================
	if (el.qrApply) {
		el.qrApply.addEventListener('click', function () {
			const txt = (el.qrText ? el.qrText.value : '').trim();
			if (!txt) {
				if (el.qrText) el.qrText.focus();
				return;
			}
			const mods = buildQrModules(txt);
			if (!mods) return;
			const d = getFormatDims();
			const existing = getActiveQrBox();
			const qrBox = {
				text: txt,
				xMm: existing ? existing.xMm : +(d.trimW - 23).toFixed(2),
				yMm: existing ? existing.yMm : +(d.trimH - 23).toFixed(2),
				sizeMm: existing ? existing.sizeMm : 16,
				color: el.qrColor ? el.qrColor.value : '#000000',
				bgType: (el.qrBg && el.qrBg.value === 'transparent') ? 'transparent' : 'white',
				modules: mods
			};
			setActiveQrBox(qrBox);
			state.selectedId = '__qr__';
			syncQrControls();
			setEditMode('text');
		});
	}

	if (el.qrRemove) {
		el.qrRemove.addEventListener('click', function () {
			setActiveQrBox(null);
			if (state.selectedId === '__qr__') state.selectedId = null;
			syncQrControls();
			renderStage();
		});
	}

	[el.qrColor, el.qrBg].forEach(function (ctrl) {
		if (!ctrl) return;
		ctrl.addEventListener('change', function () {
			const qb = getActiveQrBox();
			if (!qb) return;
			if (el.qrColor) qb.color = el.qrColor.value;
			if (el.qrBg) qb.bgType = el.qrBg.value === 'transparent' ? 'transparent' : 'white';
			renderStage();
		});
	});

	// =========================================================================
	// GENERATOR TŁA 2D AI (BEZ TEKSTU)
	// =========================================================================
	if (el.aiBtn) {
		el.aiBtn.addEventListener('click', function () {
			const promptText = (el.aiPrompt ? el.aiPrompt.value : '').trim();
			if (!promptText) {
				el.aiStatus.textContent = 'Opisz oczekiwane tło (np. „jasny papier bawełniany” lub „ciemny granat ze złotym akcentem”).';
				el.aiStatus.className = 'iz-cg-ai-status is-error';
				if (el.aiPrompt) el.aiPrompt.focus();
				return;
			}

			el.aiBtn.disabled = true;
			el.aiStatus.textContent = 'Generuję płaskie tło 2D ze spadami 3 mm...';
			el.aiStatus.className = 'iz-cg-ai-status is-loading';

			const fd = new FormData();
			fd.append('action', 'iz_card_ai_propose');
			fd.append('nonce', CFG.nonce);
			fd.append('prompt', promptText);
			fd.append('format', state.format);

			fetch(CFG.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd })
				.then(function (r) { return r.json(); })
				.then(function (res) {
					if (res && res.success && res.data && res.data.bgDataUrl) {
						const rem = typeof res.data.remaining === 'number' ? res.data.remaining : 0;
						if (el.aiQuota) {
							el.aiQuota.innerHTML = 'Pozostało dzisiaj: <strong>' + rem + '/' + CFG.aiLimit + '</strong>';
						}
						const img = new Image();
						img.onload = function () {
							const box = fitBgBoxCover(img);
							if (state.activeSide === 'back') {
								state.bgImageBackData = res.data.bgDataUrl;
								state.bgImageBackObj = img;
								state.bgBoxBack = box;
								if (res.data.bgColor) state.bgColorBack = res.data.bgColor;
							} else {
								state.bgImageFrontData = res.data.bgDataUrl;
								state.bgImageFrontObj = img;
								state.bgBoxFront = box;
								if (res.data.bgColor) state.bgColorFront = res.data.bgColor;
							}
							syncBgColorControl();
							renderStage();
							el.aiStatus.textContent = 'Gotowe! Płaskie tło 2D zostało nałożone na cały format ze spadami 3 mm.';
							el.aiStatus.className = 'iz-cg-ai-status is-success';
						};
						img.src = res.data.bgDataUrl;
					} else {
						const msg = (res && res.data && res.data.message) ? res.data.message : 'Nie udało się wygenerować tła AI.';
						el.aiStatus.textContent = msg;
						el.aiStatus.className = 'iz-cg-ai-status is-error';
					}
				})
				.catch(function () {
					el.aiStatus.textContent = 'Błąd połączenia z serwerem podczas generowania tła.';
					el.aiStatus.className = 'iz-cg-ai-status is-error';
				})
				.finally(function () {
					el.aiBtn.disabled = false;
				});
		});
	}

	// =========================================================================
	// EKSPORT DO WEKTOROWEGO PDF W KRZYWYCH + PRZEKIEROWANIE NA KARTĘ PRODUKTU
	// =========================================================================
	function exportTrimPreviewPng(side) {
		const prevSide = state.activeSide;
		const prevView = state.viewMode;
		const prevSel = state.selectedId;
		const prevZoom = state.zoom;
		state.activeSide = side;
		state.viewMode = 'trimmed';
		state.selectedId = null;
		state.zoom = 1;
		renderStage();
		let dataUrl = '';
		try {
			if (stage) {
				dataUrl = stage.toDataURL({ mimeType: 'image/png', pixelRatio: 2 });
			}
		} catch (e) {
			dataUrl = '';
		}
		state.activeSide = prevSide;
		state.viewMode = prevView;
		state.selectedId = prevSel;
		state.zoom = prevZoom;
		renderStage();
		return dataUrl;
	}

	function prepareAndGoToProduct(targetMode) {
		if (!state.elementsFront.length && !fieldsData.company.trim()) {
			el.orderStatus.textContent = 'Dodaj przynajmniej jedną linijkę tekstu przed przejściem dalej.';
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

	if (el.goStandardBtn) {
		el.goStandardBtn.addEventListener('click', function () { prepareAndGoToProduct('standard'); });
	}
	if (el.goExpressBtn) {
		el.goExpressBtn.addEventListener('click', function () { prepareAndGoToProduct('express'); });
	}

	function loadFontFamily(family) {
		if (!document.fonts || typeof document.fonts.load !== 'function') {
			return Promise.resolve();
		}
		const fam = family.indexOf(' ') >= 0 ? '"' + family + '"' : family;
		return Promise.all([
			document.fonts.load('400 14px ' + fam).catch(function () {}),
			document.fonts.load('700 14px ' + fam).catch(function () {})
		]);
	}

	function preloadInitialFonts() {
		if (!document.fonts || typeof document.fonts.load !== 'function') {
			return Promise.resolve();
		}
		const jobs = ['Montserrat', 'Roboto', 'Lato', 'Open Sans', 'Inter'].map(loadFontFamily);
		const timeout = new Promise(function (resolve) { setTimeout(resolve, 1200); });
		return Promise.race([Promise.all(jobs), timeout]);
	}

	// Inicjalizacja pierwszego układu z bazy 30 presetów dopiero po załadowaniu bezszeryfowych fontów
	preloadInitialFonts().then(function () {
		if (PRESETS.length > 0) {
			applyPreset(PRESETS[0], false);
		} else {
			renderStage();
		}
	});

	if (document.fonts && document.fonts.ready) {
		document.fonts.ready.then(function () {
			if (contentLayer) contentLayer.batchDraw();
			renderStage();
		});
	}
})();
