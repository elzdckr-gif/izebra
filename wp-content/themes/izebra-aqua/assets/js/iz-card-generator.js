/**
 * iZebra.pl — Generator wizytówek (62 szablony Canva + Konva.js Retina + walidator 6 mm + PDF CMYK w krzywych)
 */
(function () {
	'use strict';

	const root = document.getElementById('iz-cg-app');
	if (!root || typeof window.IZ_CARD_GEN === 'undefined' || typeof window.Konva === 'undefined') {
		return;
	}

	const CFG = window.IZ_CARD_GEN;
	const TEMPLATES = Array.isArray(window.IZ_CARD_TEMPLATES) ? window.IZ_CARD_TEMPLATES : [];
	const CATEGORIES = Array.isArray(window.IZ_CARD_CATEGORIES) ? window.IZ_CARD_CATEGORIES : [];
	const PT_TO_MM = 25.4 / 72;
	const BLEED_MM = 3;
	const SAFE_MARGIN_MM = 6;
	const OBSTACLE_BUFFER_MM = 4.0;
	const MIN_FONT_PT = 7.0;
	const BASE_PX_PER_MM = 5.2;
	const STORAGE_KEY = 'iz_cg_form_v4';

	window.Konva.pixelRatio = Math.min(2, Math.max(1.5, window.devicePixelRatio || 1));

	const SAMPLE_FIELDS = {
		company: 'Studio Urody Lumina',
		fullname: 'Anna Kowalska',
		role: 'Kosmetolog & Właścicielka',
		phone: '+48 504 444 498',
		email: 'kontakt@twoja-firma.pl',
		website: 'www.twoja-firma.pl',
		address: 'ul. Mokotowska 42, 00-543 Warszawa',
		extra: ''
	};

	const fieldsData = Object.assign({}, SAMPLE_FIELDS);

	const state = {
		format: '90x50',
		sides: 'single',
		activeSide: 'front',
		viewMode: 'trimmed',
		editMode: 'edit',
		zoom: 1,
		activeCat: 'all',
		activeStyle: 'all',
		activeTemplateId: TEMPLATES[0] ? TEMPLATES[0].id : 'split-contrast',
		backMode: 'center-brand',
		backHeadline: 'Nasza oferta',
		backOffer: '• Zabiegi pielęgnacyjne twarzy\n• Stylizacja brwi i rzęs\n• Konsultacje kosmetologiczne',
		selectedId: null,
		bgColorFront: '#FFFFFF',
		bgColorBack: '#14171F',
		accentFront: '#14171F',
		accentBack: '#14171F',
		bgShapeFront: 'split-left-42',
		bgShapeBack: 'solid',
		frameInsetMm: 0,
		vDividerXFront: 0,
		dividerYFront: 0,
		dividerYBack: 0,
		doubleDividerFront: false,
		accentBarFront: 'none',
		accentBarBack: 'none',
		bgImageFrontData: '',
		bgImageBackData: '',
		bgImageFrontObj: null,
		bgImageBackObj: null,
		bgPresetFront: '',
		bgPresetBack: '',
		bgCustomUploadFront: false,
		bgCustomUploadBack: false,
		bgCustomCroppedFront: false,
		bgCustomCroppedBack: false,
		bgBoxFront: null,
		bgBoxBack: null,
		bgFlipXFront: false,
		bgFlipXBack: false,
		logoBgMode: 'none',
		logoBgTol: 38,
		logoOrigImg: null,
		logoImg: null,
		logoPngData: '',
		logoIsSvg: false,
		logoScaleRatio: 1,
		logoBackMode: 'same',
		logoBackOrigImg: null,
		logoBackImg: null,
		logoBackPngData: '',
		logoBackIsSvg: false,
		logoBoxFront: { xMm: 62, yMm: 6, wMm: 22, hMm: 13 },
		logoBoxBack: { xMm: 33, yMm: 10, wMm: 24, hMm: 13 },
		qrEnabled: false,
		qrText: '',
		qrPlacement: 'front',
		qrColorMode: 'auto',
		qrSizeMm: 16,
		customLogoFront: false,
		customLogoBack: false,
		customQrFront: false,
		customQrBack: false,
		qrPosFront: null,
		qrPosBack: null,
		customAccentFront: false,
		customAccentBack: false,
		lastUsedTextColor: '#00A8B5',
		lastBulkIconStyle: 'line',
		fieldOverrides: { front: {}, back: {} },
		qrBoxFront: null,
		qrBoxBack: null,
		elementsFront: [],
		elementsBack: []
	};

	const el = {
		tplFilters: document.getElementById('iz-cg-tpl-filters'),
		catSelect: document.getElementById('iz-cg-cat-select'),
		styleSelect: document.getElementById('iz-cg-style-select'),
		templatesGrid: document.getElementById('iz-cg-templates-grid'),
		clearFieldsBtn: document.getElementById('iz-cg-clear-fields'),
		restoreFieldsBtn: document.getElementById('iz-cg-restore-fields'),
		toggleAllIconsBtn: document.getElementById('iz-cg-toggle-all-icons'),
		backFieldsWrap: document.getElementById('iz-cg-back-fields'),
		backMode: document.getElementById('iz-cg-back-mode'),
		backOfferFields: document.getElementById('iz-cg-back-offer-fields'),
		backHeadline: document.getElementById('iz-cg-back-headline'),
		backOffer: document.getElementById('iz-cg-back-offer'),
		logoInput: document.getElementById('iz-cg-logo'),
		logoClear: document.getElementById('iz-cg-logo-clear'),
		logoHint: document.getElementById('iz-cg-logo-hint'),
		logoDpiWarn: document.getElementById('iz-cg-logo-dpi-warn'),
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
		qrSize: document.getElementById('iz-cg-qr-size'),
		qrSizeVal: document.getElementById('iz-cg-qr-size-val'),
		bgUpload: document.getElementById('iz-cg-bg-upload'),
		bgColorInput: document.getElementById('iz-cg-bg-color'),
		accentColorWrap: document.getElementById('iz-cg-accent-color-wrap'),
		accentColorInput: document.getElementById('iz-cg-accent-color'),
		accentDots: document.getElementById('iz-cg-accent-dots'),
		bgTools: document.getElementById('iz-cg-bg-tools'),
		bgFitBtn: document.getElementById('iz-cg-bg-fit'),
		bgCenterBtn: document.getElementById('iz-cg-bg-center'),
		bgFlipBtn: document.getElementById('iz-cg-bg-flip'),
		bgClearBtn: document.getElementById('iz-cg-bg-clear'),
		tabBack: document.getElementById('iz-cg-tab-back'),
		undoBtn: document.getElementById('iz-cg-undo-btn'),
		resetPosBtn: document.getElementById('iz-cg-reset-pos'),
		centerHBtn: document.getElementById('iz-cg-center-h-btn'),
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
	let transformer = null;
	let bgTransformer = null;
	let hoverOutline = null;
	let hoveredId = null;
	let nodeMap = {};
	let stageMetrics = { pxPerMm: BASE_PX_PER_MM, oxMm: BLEED_MM, oyMm: BLEED_MM, stageW: 0, stageH: 0 };
	let saveStorageTimer = null;
	let galleryRendered = false;
	const presetImgCache = {};
	const undoStack = [];
	const MAX_UNDO_STEPS = 10;
	let isRestoringUndo = false;
	let isDraggingNode = false;
	let lastColorUndoTs = 0;
	let uidSeq = 1;

	function setEditMode(mode, shouldRender) {
		state.editMode = (mode === 'bg') ? 'bg' : 'edit';
		const isBg = (state.editMode === 'bg');
		root.querySelectorAll('.iz-cg-edit-mode-btn[data-edit-mode]').forEach(function (b) {
			const m = b.getAttribute('data-edit-mode');
			if (m === 'bg') {
				b.classList.toggle('is-active', isBg);
				b.setAttribute('aria-pressed', isBg ? 'true' : 'false');
				b.innerHTML = isBg ? '&#10003; Zakończ kadrowanie tła' : '&#128444; Kadruj tło';
			} else {
				const active = !isBg;
				b.classList.toggle('is-active', active);
				b.setAttribute('aria-pressed', active ? 'true' : 'false');
			}
		});
		if (bgLayer) {
			bgLayer.listening(isBg);
			bgLayer.hitGraphEnabled(isBg);
		}
		if (contentLayer) {
			contentLayer.listening(!isBg);
			contentLayer.hitGraphEnabled(!isBg);
		}
		if (guideLayer) {
			guideLayer.listening(false);
			guideLayer.hitGraphEnabled(false);
		}
		if (shouldRender && stage) {
			renderStage();
		} else {
			updateCenterHButton();
		}
	}

	function updateUndoButton() {
		if (el.undoBtn) el.undoBtn.disabled = undoStack.length === 0;
	}

	function captureUndoSnapshot() {
		return JSON.stringify({
			activeTemplateId: state.activeTemplateId,
			activeSide: state.activeSide,
			bgColorFront: state.bgColorFront,
			bgColorBack: state.bgColorBack,
			accentFront: state.accentFront,
			accentBack: state.accentBack,
			customAccentFront: state.customAccentFront,
			customAccentBack: state.customAccentBack,
			bgShapeFront: state.bgShapeFront,
			bgShapeBack: state.bgShapeBack,
			bgPresetFront: state.bgPresetFront,
			bgPresetBack: state.bgPresetBack,
			bgCustomUploadFront: state.bgCustomUploadFront,
			bgCustomUploadBack: state.bgCustomUploadBack,
			bgCustomCroppedFront: state.bgCustomCroppedFront,
			bgCustomCroppedBack: state.bgCustomCroppedBack,
			bgBoxFront: state.bgBoxFront,
			bgBoxBack: state.bgBoxBack,
			bgFlipXFront: !!state.bgFlipXFront,
			bgFlipXBack: !!state.bgFlipXBack,
			bgImageFrontData: state.bgCustomUploadFront ? state.bgImageFrontData : '',
			bgImageBackData: state.bgCustomUploadBack ? state.bgImageBackData : '',
			frameInsetMm: state.frameInsetMm,
			vDividerXFront: state.vDividerXFront,
			dividerYFront: state.dividerYFront,
			dividerYBack: state.dividerYBack,
			doubleDividerFront: state.doubleDividerFront,
			accentBarFront: state.accentBarFront,
			accentBarBack: state.accentBarBack,
			elementsFront: syncElementsWithOverrides('front', state.elementsFront),
			elementsBack: syncElementsWithOverrides('back', state.elementsBack),
			logoBoxFront: state.logoBoxFront,
			logoBoxBack: state.logoBoxBack,
			customLogoFront: state.customLogoFront,
			customLogoBack: state.customLogoBack,
			qrBoxFront: state.qrBoxFront,
			qrBoxBack: state.qrBoxBack,
			qrPosFront: state.qrPosFront,
			qrPosBack: state.qrPosBack,
			customQrFront: state.customQrFront,
			customQrBack: state.customQrBack,
			qrSizeMm: state.qrSizeMm,
			fieldOverrides: state.fieldOverrides,
			selectedId: state.selectedId
		});
	}

	function pushUndoSnapshot(isContinuousColor) {
		if (isRestoringUndo) return;
		if (isContinuousColor) {
			const now = Date.now();
			if (now - lastColorUndoTs < 650) return;
			lastColorUndoTs = now;
		}
		try {
			const snap = captureUndoSnapshot();
			if (undoStack.length && undoStack[undoStack.length - 1] === snap) return;
			undoStack.push(snap);
			if (undoStack.length > MAX_UNDO_STEPS) undoStack.shift();
			updateUndoButton();
		} catch (e) {}
	}

	function restoreBgImgFromUndo(side, presetName, isCustomUpload, dataUri) {
		if (isCustomUpload && dataUri) {
			const img = new Image();
			img.onload = function () {
				if (side === 'back') state.bgImageBackObj = img; else state.bgImageFrontObj = img;
				if (state.activeSide === side) {
					if (el.bgTools) el.bgTools.hidden = false;
					renderStage();
				}
			};
			img.src = dataUri;
			return;
		}
		if (presetName) {
			if (presetImgCache[presetName]) {
				if (side === 'back') state.bgImageBackObj = presetImgCache[presetName];
				else state.bgImageFrontObj = presetImgCache[presetName];
			} else {
				if (side === 'back') state.bgImageBackObj = null; else state.bgImageFrontObj = null;
				loadPresetBgImage(presetName, function (img) {
					if (!img) return;
					if (side === 'back' && state.bgPresetBack === presetName) {
						state.bgImageBackObj = img;
						if (state.activeSide === 'back') renderStage();
					} else if (side === 'front' && state.bgPresetFront === presetName) {
						state.bgImageFrontObj = img;
						if (state.activeSide === 'front') renderStage();
					}
				});
			}
		} else {
			if (side === 'back') state.bgImageBackObj = null; else state.bgImageFrontObj = null;
		}
	}

	function performUndo() {
		if (!undoStack.length) return;
		const raw = undoStack.pop();
		updateUndoButton();
		try {
			const s = JSON.parse(raw);
			isRestoringUndo = true;
			state.activeTemplateId = s.activeTemplateId;
			state.bgColorFront = s.bgColorFront;
			state.bgColorBack = s.bgColorBack;
			state.accentFront = s.accentFront;
			state.accentBack = s.accentBack;
			state.customAccentFront = !!s.customAccentFront;
			state.customAccentBack = !!s.customAccentBack;
			state.bgShapeFront = s.bgShapeFront;
			state.bgShapeBack = s.bgShapeBack;
			state.bgPresetFront = s.bgPresetFront || '';
			state.bgPresetBack = s.bgPresetBack || '';
			state.bgCustomUploadFront = !!s.bgCustomUploadFront;
			state.bgCustomUploadBack = !!s.bgCustomUploadBack;
			state.bgCustomCroppedFront = !!s.bgCustomCroppedFront;
			state.bgCustomCroppedBack = !!s.bgCustomCroppedBack;
			state.bgBoxFront = s.bgBoxFront || null;
			state.bgBoxBack = s.bgBoxBack || null;
			state.bgFlipXFront = !!s.bgFlipXFront;
			state.bgFlipXBack = !!s.bgFlipXBack;
			state.bgImageFrontData = s.bgImageFrontData || '';
			state.bgImageBackData = s.bgImageBackData || '';
			state.frameInsetMm = s.frameInsetMm || 0;
			state.vDividerXFront = s.vDividerXFront || 0;
			state.dividerYFront = s.dividerYFront || 0;
			state.dividerYBack = s.dividerYBack || 0;
			state.doubleDividerFront = !!s.doubleDividerFront;
			state.accentBarFront = s.accentBarFront || 'none';
			state.accentBarBack = s.accentBarBack || 'none';
			state.elementsFront = Array.isArray(s.elementsFront) ? s.elementsFront : [];
			state.elementsBack = Array.isArray(s.elementsBack) ? s.elementsBack : [];
			if (s.logoBoxFront) state.logoBoxFront = s.logoBoxFront;
			if (s.logoBoxBack) state.logoBoxBack = s.logoBoxBack;
			state.customLogoFront = !!s.customLogoFront;
			state.customLogoBack = !!s.customLogoBack;
			state.qrBoxFront = s.qrBoxFront || null;
			state.qrBoxBack = s.qrBoxBack || null;
			state.qrPosFront = s.qrPosFront || null;
			state.qrPosBack = s.qrPosBack || null;
			state.customQrFront = !!s.customQrFront;
			state.customQrBack = !!s.customQrBack;
			if (typeof s.qrSizeMm === 'number') state.qrSizeMm = s.qrSizeMm;
			state.fieldOverrides = s.fieldOverrides || { front: {}, back: {} };
			state.selectedId = s.selectedId || null;

			restoreBgImgFromUndo('front', state.bgPresetFront, state.bgCustomUploadFront, state.bgImageFrontData);
			restoreBgImgFromUndo('back', state.bgPresetBack, state.bgCustomUploadBack, state.bgImageBackData);

			if (el.bgColorInput) el.bgColorInput.value = state.activeSide === 'back' ? state.bgColorBack : state.bgColorFront;
			if (el.bgTools) el.bgTools.hidden = !getActiveBgObj();
			syncBgFlipButton();
			syncAccentColorControl();
			syncQrSizeSliderForActiveSide();
			updateTemplateGalleryActiveState();
			refreshFieldInlineControls();
			updateBulkIconsToggleBtn();
			updateLineEditorPanel();
			checkLogoDpiWarning();
			renderStage();
			debouncedSaveFormToStorage();
		} catch (e) {
		} finally {
			isRestoringUndo = false;
		}
	}

	function checkLogoDpiWarning() {
		if (!el.logoDpiWarn) return;
		const isBack = (state.activeSide === 'back');
		const useCustomBack = isBack && state.logoBackMode === 'custom';
		const isNoneBack = isBack && state.logoBackMode === 'none';
		const activeImg = isNoneBack ? null : (useCustomBack ? state.logoBackImg : state.logoImg);
		const isSvg = useCustomBack ? state.logoBackIsSvg : state.logoIsSvg;
		const lb = isBack ? state.logoBoxBack : state.logoBoxFront;
		if (!activeImg || isSvg || !lb || lb.wMm <= 0 || lb.hMm <= 0) {
			el.logoDpiWarn.hidden = true;
			el.logoDpiWarn.textContent = '';
			return;
		}
		const scaleRatio = useCustomBack ? 1 : (state.logoScaleRatio || 1);
		const effPxW = (activeImg.naturalWidth || activeImg.width || 0) / scaleRatio;
		const effPxH = (activeImg.naturalHeight || activeImg.height || 0) / scaleRatio;
		if (effPxW <= 0 || effPxH <= 0) {
			el.logoDpiWarn.hidden = true;
			return;
		}
		const dpiW = effPxW / (lb.wMm / 25.4);
		const dpiH = effPxH / (lb.hMm / 25.4);
		const effDpi = Math.round(Math.min(dpiW, dpiH));
		if (effDpi > 0 && effDpi < 250) {
			el.logoDpiWarn.textContent = 'Niska rozdzielczość logo (~' + effDpi + ' DPI) — wydruk może być lekko rozmyty. Zalecamy większy plik lub format wektorowy (SVG/PNG).';
			el.logoDpiWarn.hidden = false;
		} else {
			el.logoDpiWarn.hidden = true;
			el.logoDpiWarn.textContent = '';
		}
	}

	function updateCenterHButton() {
		if (!el.centerHBtn) return;
		const canCenter = state.editMode !== 'bg' && !!state.selectedId && !!nodeMap[state.selectedId];
		el.centerHBtn.disabled = !canCenter;
	}

	function centerSelectedHorizontally() {
		if (state.editMode === 'bg' || !state.selectedId) return;
		const d = getFormatDims();
		if (state.selectedId === '__qr__') {
			const qb = state.activeSide === 'back' ? state.qrBoxBack : state.qrBoxFront;
			if (!qb) return;
			pushUndoSnapshot();
			qb.xMm = +((d.trimW - qb.sizeMm) / 2).toFixed(2);
			saveQrBoxForActiveSide(qb);
			if (nodeMap['__qr__']) {
				nodeMap['__qr__'].x((stageMetrics.oxMm + qb.xMm) * stageMetrics.pxPerMm);
				if (transformer) transformer.forceUpdate();
				if (contentLayer) contentLayer.batchDraw();
			} else {
				renderStage();
			}
			debouncedSaveFormToStorage();
			return;
		}
		if (state.selectedId === '__logo__') {
			const lb = state.activeSide === 'back' ? state.logoBoxBack : state.logoBoxFront;
			if (!lb) return;
			pushUndoSnapshot();
			lb.xMm = +((d.trimW - lb.wMm) / 2).toFixed(2);
			if (state.activeSide === 'back') state.customLogoBack = true; else state.customLogoFront = true;
			if (nodeMap['__logo__']) {
				nodeMap['__logo__'].x((stageMetrics.oxMm + lb.xMm) * stageMetrics.pxPerMm);
				if (transformer) transformer.forceUpdate();
				if (contentLayer) contentLayer.batchDraw();
			} else {
				renderStage();
			}
			return;
		}
		const item = getSelectedElement();
		if (!item) return;
		pushUndoSnapshot();
		item.xMm = SAFE_MARGIN_MM;
		item.maxWMm = +(d.trimW - SAFE_MARGIN_MM * 2).toFixed(2);
		item.align = 'center';
		item.customPosition = true;
		if (item.key) {
			state.fieldOverrides[state.activeSide][item.key] = Object.assign(
				{},
				state.fieldOverrides[state.activeSide][item.key] || {},
				{ customPosition: true, xMm: item.xMm, yMm: item.yMm, align: 'center', maxWMm: item.maxWMm }
			);
		}
		updateLineEditorPanel();
		renderStage();
		debouncedSaveFormToStorage();
	}

	const BULK_CONTACT_KEYS = ['phone', 'email', 'website', 'address', 'extra'];
	const BULK_DEFAULT_ICONS = { phone: 'phone', email: 'email', website: 'website', address: 'address', extra: 'address' };

	function areAnyContactIconsVisible() {
		for (let i = 0; i < BULK_CONTACT_KEYS.length; i++) {
			const k = BULK_CONTACT_KEYS[i];
			const item = state.elementsFront.find(function (x) { return x.key === k; });
			if (item && item.iconType && item.iconType !== 'none' && item.iconStyle && item.iconStyle !== 'none') {
				return true;
			}
			const ov = state.fieldOverrides.front && state.fieldOverrides.front[k];
			if (!item && ov && ov.customIcon && ov.iconType && ov.iconType !== 'none' && ov.iconStyle && ov.iconStyle !== 'none') {
				return true;
			}
		}
		return false;
	}

	function updateBulkIconsToggleBtn() {
		if (!el.toggleAllIconsBtn) return;
		const anyVisible = areAnyContactIconsVisible();
		el.toggleAllIconsBtn.textContent = anyVisible ? 'Ukryj wszystkie ikony' : 'Pokaż wszystkie ikony';
		el.toggleAllIconsBtn.classList.toggle('is-icons-off', !anyVisible);
	}

	function toggleAllContactIcons() {
		pushUndoSnapshot();
		const hideAll = areAnyContactIconsVisible();
		if (hideAll) {
			for (let i = 0; i < BULK_CONTACT_KEYS.length; i++) {
				const it = state.elementsFront.find(function (x) { return x.key === BULK_CONTACT_KEYS[i]; });
				if (it && it.iconStyle && it.iconStyle !== 'none') {
					state.lastBulkIconStyle = it.iconStyle;
					break;
				}
			}
		}
		const targetStyle = hideAll ? 'none' : (state.lastBulkIconStyle === 'filled' ? 'filled' : 'line');
		BULK_CONTACT_KEYS.forEach(function (k) {
			const nextType = hideAll ? 'none' : BULK_DEFAULT_ICONS[k];
			const nextStyle = hideAll ? 'none' : targetStyle;
			state.fieldOverrides.front[k] = Object.assign({}, state.fieldOverrides.front[k] || {}, {
				customIcon: true, iconType: nextType, iconStyle: nextStyle
			});
			state.elementsFront.forEach(function (it) {
				if (it.key === k) {
					it.iconType = nextType;
					it.iconStyle = nextStyle;
					it.customIcon = true;
				}
			});
		});
		switchActiveSide('front');
		refreshFieldInlineControls();
		updateBulkIconsToggleBtn();
		updateLineEditorPanel();
		renderStage();
		debouncedSaveFormToStorage();
	}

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

	function mixHex(hex1, hex2, ratio) {
		const c1 = (hex1 || '#FFFFFF').replace('#', '');
		const c2 = (hex2 || '#000000').replace('#', '');
		const r1 = parseInt(c1.slice(0, 2), 16), g1 = parseInt(c1.slice(2, 4), 16), b1 = parseInt(c1.slice(4, 6), 16);
		const r2 = parseInt(c2.slice(0, 2), 16), g2 = parseInt(c2.slice(2, 4), 16), b2 = parseInt(c2.slice(4, 6), 16);
		const toHex = function (n) { return ('0' + Math.max(0, Math.min(255, Math.round(n))).toString(16)).slice(-2); };
		return '#' + toHex(r1 + (r2 - r1) * ratio) + toHex(g1 + (g2 - g1) * ratio) + toHex(b1 + (b2 - b1) * ratio);
	}

	function getActiveTemplate() {
		return TEMPLATES.find(function (t) { return t.id === state.activeTemplateId; }) || TEMPLATES[0];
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

	function getSavedIconOverrides() {
		const out = { front: {}, back: {} };
		['front', 'back'].forEach(function (side) {
			const src = (state.fieldOverrides && state.fieldOverrides[side]) ? state.fieldOverrides[side] : {};
			Object.keys(src).forEach(function (k) {
				if (src[k] && src[k].customIcon) {
					out[side][k] = {
						customIcon: true,
						iconType: src[k].iconType || 'none',
						iconStyle: src[k].iconStyle || 'none'
					};
				}
			});
		});
		return out;
	}

	function saveFormToStorage() {
		try {
			window.localStorage.setItem(STORAGE_KEY, JSON.stringify({
				format: state.format,
				sides: state.sides,
				activeTemplateId: state.activeTemplateId,
				backMode: state.backMode,
				backHeadline: state.backHeadline,
				backOffer: state.backOffer,
				qrEnabled: state.qrEnabled,
				qrText: state.qrText,
				qrPlacement: state.qrPlacement,
				qrColorMode: state.qrColorMode,
				qrSizeMm: state.qrSizeMm,
				customQrFront: state.customQrFront,
				customQrBack: state.customQrBack,
				qrPosFront: state.qrPosFront,
				qrPosBack: state.qrPosBack,
				iconOverrides: getSavedIconOverrides(),
				fields: fieldsData
			}));
		} catch (e) {}
	}

	function debouncedSaveFormToStorage(delayMs) {
		if (saveStorageTimer) clearTimeout(saveStorageTimer);
		saveStorageTimer = setTimeout(function () {
			saveStorageTimer = null;
			saveFormToStorage();
		}, typeof delayMs === 'number' ? delayMs : 260);
	}

	function restoreFormFromStorage() {
		try {
			const raw = window.localStorage.getItem(STORAGE_KEY);
			if (!raw) return;
			const d = JSON.parse(raw);
			if (!d || typeof d !== 'object') return;
			if (d.format === '85x55' || d.format === '90x50') state.format = d.format;
			if (d.sides === 'double' || d.sides === 'single') state.sides = d.sides;
			if (d.activeTemplateId && TEMPLATES.some(function (t) { return t.id === d.activeTemplateId; })) {
				state.activeTemplateId = d.activeTemplateId;
			}
			if (d.backMode === 'offer' || d.backMode === 'center-brand') state.backMode = d.backMode;
			if (typeof d.backHeadline === 'string') state.backHeadline = d.backHeadline;
			if (typeof d.backOffer === 'string') state.backOffer = d.backOffer;
			if (typeof d.qrEnabled === 'boolean') state.qrEnabled = d.qrEnabled;
			if (typeof d.qrText === 'string') state.qrText = d.qrText;
			if (d.qrPlacement) state.qrPlacement = d.qrPlacement;
			if (d.qrColorMode) state.qrColorMode = d.qrColorMode;
			if (typeof d.qrSizeMm === 'number' && d.qrSizeMm >= 10 && d.qrSizeMm <= 38) state.qrSizeMm = d.qrSizeMm;
			if (d.customQrFront && d.qrPosFront && typeof d.qrPosFront.xMm === 'number' && typeof d.qrPosFront.yMm === 'number') {
				state.customQrFront = true;
				state.qrPosFront = {
					xMm: d.qrPosFront.xMm,
					yMm: d.qrPosFront.yMm,
					sizeMm: (typeof d.qrPosFront.sizeMm === 'number' && d.qrPosFront.sizeMm >= 10 && d.qrPosFront.sizeMm <= 38) ? d.qrPosFront.sizeMm : state.qrSizeMm
				};
			}
			if (d.customQrBack && d.qrPosBack && typeof d.qrPosBack.xMm === 'number' && typeof d.qrPosBack.yMm === 'number') {
				state.customQrBack = true;
				state.qrPosBack = {
					xMm: d.qrPosBack.xMm,
					yMm: d.qrPosBack.yMm,
					sizeMm: (typeof d.qrPosBack.sizeMm === 'number' && d.qrPosBack.sizeMm >= 10 && d.qrPosBack.sizeMm <= 38) ? d.qrPosBack.sizeMm : state.qrSizeMm
				};
			}
			if (d.iconOverrides && typeof d.iconOverrides === 'object') {
				['front', 'back'].forEach(function (side) {
					const src = d.iconOverrides[side];
					if (src && typeof src === 'object') {
						Object.keys(src).forEach(function (k) {
							if (src[k] && src[k].customIcon) {
								state.fieldOverrides[side][k] = Object.assign({}, state.fieldOverrides[side][k] || {}, {
									customIcon: true,
									iconType: src[k].iconType || 'none',
									iconStyle: src[k].iconStyle || 'none'
								});
							}
						});
					}
				});
			}
			if (d.fields && typeof d.fields === 'object') {
				Object.keys(fieldsData).forEach(function (k) {
					if (typeof d.fields[k] === 'string') fieldsData[k] = d.fields[k];
				});
			}
			syncInputsFromState();
		} catch (e) {}
	}

	function autoResizeTextarea(ta) {
		if (!ta || ta.tagName !== 'TEXTAREA') return;
		ta.style.height = 'auto';
		ta.style.height = Math.max(38, ta.scrollHeight) + 'px';
	}

	function syncInputsFromState() {
		root.querySelectorAll('input[data-field], textarea[data-field]').forEach(function (inp) {
			const k = inp.getAttribute('data-field');
			if (typeof fieldsData[k] === 'string') {
				inp.value = fieldsData[k];
				autoResizeTextarea(inp);
			}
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
		if (el.qrSize) el.qrSize.value = state.qrSizeMm || 16;
		if (el.qrSizeVal) el.qrSizeVal.textContent = String(state.qrSizeMm || 16);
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
				for (let c = 0; c < n; c++) row += qr.isDark(r, c) ? '1' : '0';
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
			lineHeight: 1.25
		});
		return Math.max(fontSizePt * PT_TO_MM * 1.25, node.height() / testPxPerMm);
	}

	function measureImageSafeBoxLuminance(img, dims, bgBox) {
		if (!img || !img.width || !img.height) return null;
		try {
			const scale = 2;
			const w = Math.round(dims.bleedW * scale), h = Math.round(dims.bleedH * scale);
			const off = document.createElement('canvas');
			off.width = w; off.height = h;
			const ctx = off.getContext('2d');
			ctx.fillStyle = '#FFFFFF';
			ctx.fillRect(0, 0, w, h);
			if (bgBox) ctx.drawImage(img, bgBox.xMm * scale, bgBox.yMm * scale, bgBox.wMm * scale, bgBox.hMm * scale);
			else ctx.drawImage(img, 0, 0, w, h);
			const sx = Math.round((BLEED_MM + SAFE_MARGIN_MM) * scale);
			const sy = Math.round((BLEED_MM + SAFE_MARGIN_MM) * scale);
			const sw = Math.max(8, Math.round((dims.trimW - SAFE_MARGIN_MM * 2) * scale));
			const sh = Math.max(8, Math.round((dims.trimH - SAFE_MARGIN_MM * 2) * scale));
			const px = ctx.getImageData(sx, sy, sw, sh).data;
			let sum = 0, cnt = 0;
			for (let i = 0; i < px.length; i += 16) {
				sum += (0.299 * px[i] + 0.587 * px[i + 1] + 0.114 * px[i + 2]) / 255;
				cnt++;
			}
			return cnt > 0 ? (sum / cnt) : null;
		} catch (e) {
			return null;
		}
	}

	function resolveQrStyle(bgHex) {
		const dark = hexLuminance(bgHex) < 0.45;
		if (state.qrColorMode === 'white') {
			return dark
				? { color: '#FFFFFF', bgType: 'transparent' }
				: { color: '#000000', bgType: 'white' };
		}
		return { color: '#000000', bgType: 'white' };
	}

	// =========================================================================
	// WALIDATOR UKŁADU: Twarda strefa ochronna 4 mm wokół Logo & QR + SafeBox 6 mm
	// =========================================================================
	function validateAndFixCardLayout(tpl, side, dims) {
		const isBack = (side === 'back');
		const bgHex = isBack ? tpl.bgBack : tpl.bgFront;
		const accentHex = tpl.accent;
		const isCustomUpload = isBack ? state.bgCustomUploadBack : state.bgCustomUploadFront;
		const activeBgImg = isBack ? state.bgImageBackObj : state.bgImageFrontObj;
		const activeBgBox = isBack ? state.bgBoxBack : state.bgBoxFront;
		const explicitDark = isBack ? tpl.isDarkBack : tpl.isDarkFront;
		let isDark;
		if (!isCustomUpload && typeof explicitDark === 'boolean') {
			isDark = explicitDark;
		} else {
			const pxLum = activeBgImg ? measureImageSafeBoxLuminance(activeBgImg, dims, activeBgBox) : null;
			const effectiveLum = (pxLum !== null) ? pxLum : hexLuminance(bgHex);
			isDark = effectiveLum < 0.45;
		}

		const primaryHex = isDark ? '#FFFFFF' : (tpl.primary && hexLuminance(tpl.primary) < 0.45 ? tpl.primary : '#0F172A');
		const secondaryHex = isDark
			? (tpl.secondary && hexLuminance(tpl.secondary) > 0.62 ? tpl.secondary : '#E2E8F0')
			: (tpl.secondary && hexLuminance(tpl.secondary) < 0.55 ? tpl.secondary : '#475569');
		const companyHex = isDark
			? ((tpl.accent && hexLuminance(tpl.accent) > 0.42) ? tpl.accent : '#FFFFFF')
			: ((tpl.accent && hexLuminance(tpl.accent) < 0.52) ? tpl.accent : primaryHex);
		const fontHead = tpl.fontHead || 'Montserrat';
		const fontBody = tpl.fontBody || 'Roboto';

		const tz = (!isBack && tpl.textZone) ? tpl.textZone : null;
		const safeX = SAFE_MARGIN_MM;
		const safeY = SAFE_MARGIN_MM;
		const safeW = dims.trimW - SAFE_MARGIN_MM * 2;
		const safeH = dims.trimH - SAFE_MARGIN_MM * 2;
		const bottomClearMm = (tz && typeof tz.bottomMm === 'number') ? Math.max(4.0, tz.bottomMm) : SAFE_MARGIN_MM;
		const bottomLimitY = dims.trimH - bottomClearMm;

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

		// Rewers w trybie wycentrowanego logo/QR
		if (isBack && state.backMode === 'center-brand') {
			const qStyleBack = resolveQrStyle(bgHex);
			const reqQrSize = state.qrSizeMm || 16;
			if (hasLogo && hasQr) {
				logoBox = fitLogoBoxToAspect({ xMm: safeX + (safeW - 26) / 2, yMm: safeY + 2, wMm: 26, hMm: 14 }, logoImgRef);
				const qrSize = Math.min(reqQrSize, safeH - 17);
				qrBox = {
					text: state.qrText.trim(),
					xMm: +(safeX + (safeW - qrSize) / 2).toFixed(2),
					yMm: +(safeY + safeH - qrSize - 1).toFixed(2),
					sizeMm: qrSize,
					color: qStyleBack.color,
					bgType: qStyleBack.bgType,
					modules: qrModules
				};
			} else if (hasLogo) {
				logoBox = fitLogoBoxToAspect({ xMm: safeX + (safeW - 34) / 2, yMm: safeY + (safeH - 18) / 2 - 2, wMm: 34, hMm: 18 }, logoImgRef);
			} else if (hasQr) {
				const qrSize = Math.min(Math.max(reqQrSize, 18), safeH - 4);
				qrBox = {
					text: state.qrText.trim(),
					xMm: +(safeX + (safeW - qrSize) / 2).toFixed(2),
					yMm: +(safeY + (safeH - qrSize) / 2 - 2).toFixed(2),
					sizeMm: qrSize,
					color: qStyleBack.color,
					bgType: qStyleBack.bgType,
					modules: qrModules
				};
			}
			const backLines = [];
			if (fieldsData.company.trim() && !hasLogo) {
				backLines.push({
					id: 'line_' + (uidSeq++), key: 'company', text: fieldsData.company.trim(),
					xMm: safeX, yMm: +(safeY + (hasQr ? safeH - 6 : safeH / 2 - 4)).toFixed(2),
					maxWMm: safeW, fontFamily: fontHead, fontSizePt: 12.0, bold: true,
					align: 'center', color: primaryHex, iconType: 'none', iconStyle: 'none'
				});
			} else if (fieldsData.website.trim() && !hasQr) {
				backLines.push({
					id: 'line_' + (uidSeq++), key: 'website', text: fieldsData.website.trim(),
					xMm: safeX, yMm: +(safeY + safeH - 5.5).toFixed(2),
					maxWMm: safeW, fontFamily: fontBody, fontSizePt: 8.5, bold: false,
					align: 'center', color: isDark ? '#FFFFFF' : accentHex, iconType: 'none', iconStyle: 'none'
				});
			}
			return { bgColor: bgHex, accent: accentHex, elements: backLines, logoBox: logoBox, qrBox: qrBox, vDividerX: 0, dividerY: 0 };
		}

		// Przód (lub Tył z ofertą) — strefy dla konkretnego szablonu
		const zone = isBack ? 'left-standard' : tpl.layoutZone;
		let vDividerX = 0;
		let textX = safeX;
		let startY = safeY;
		let defaultMaxW = safeW;
		let textAlign = 'left';

		if (zone === 'right-of-left-panel' || zone === 'right-of-vdivider') {
			const splitRatio = (zone === 'right-of-left-panel') ? (tpl.vDividerRatio || 0.42) : (tpl.vDividerRatio || 0.36);
			const splitX = +(dims.trimW * splitRatio).toFixed(2);
			if (zone === 'right-of-vdivider' && !tpl.bgImageFront) vDividerX = splitX;
			const leftZoneW = Math.max(16, splitX - safeX - 3);
			if (hasLogo) {
				logoBox = fitLogoBoxToAspect({ xMm: safeX, yMm: safeY + 1, wMm: leftZoneW, hMm: 14 }, logoImgRef);
			}
			if (hasQr) {
				const qrSize = Math.min(state.qrSizeMm || 16, Math.round(leftZoneW + 2));
				const qBg = (zone === 'right-of-left-panel' && !tpl.bgImageFront) ? tpl.accent : bgHex;
				const qStyle = resolveQrStyle(qBg);
				qrBox = {
					text: state.qrText.trim(),
					xMm: +(safeX + (leftZoneW - qrSize) / 2).toFixed(2),
					yMm: +(bottomLimitY - qrSize).toFixed(2),
					sizeMm: qrSize,
					color: qStyle.color,
					bgType: qStyle.bgType,
					modules: qrModules
				};
			}
			textX = (tz && tz.xMm) ? Math.max(SAFE_MARGIN_MM, tz.xMm) : +(splitX + 4.0).toFixed(2);
			startY = (tz && tz.yMm) ? Math.max(SAFE_MARGIN_MM, tz.yMm) : safeY;
			defaultMaxW = +(dims.trimW - SAFE_MARGIN_MM - textX).toFixed(2);
			if (tz && tz.maxWMm) defaultMaxW = Math.min(defaultMaxW, tz.maxWMm);
		} else if (zone === 'top-banner-split') {
			const topRatio = (tz && tz.topBannerRatio) ? tz.topBannerRatio : 0.38;
			const topH = +(dims.trimH * topRatio).toFixed(2);
			const hScale = dims.trimH / 50;
			const bodyTopY = (tz && tz.yMm) ? +(tz.yMm * hScale).toFixed(2) : +(topH + 3.5).toFixed(2);
			if (hasLogo) {
				logoBox = fitLogoBoxToAspect({ xMm: safeX + safeW - 24, yMm: 3.5, wMm: 24, hMm: Math.max(8, topH - 6) }, logoImgRef);
			}
			if (hasQr) {
				const qrSize = Math.min(state.qrSizeMm || 16, Math.max(12, bottomLimitY - bodyTopY));
				const qStyle = resolveQrStyle(isDark ? '#111111' : bgHex);
				qrBox = {
					text: state.qrText.trim(),
					xMm: +(safeX + safeW - qrSize).toFixed(2),
					yMm: +(bottomLimitY - qrSize).toFixed(2),
					sizeMm: qrSize,
					color: qStyle.color,
					bgType: qStyle.bgType,
					modules: qrModules
				};
			}
			startY = bodyTopY;
		} else if (zone === 'left-pillar-offset') {
			textX = 13.5;
			defaultMaxW = +(dims.trimW - SAFE_MARGIN_MM - textX).toFixed(2);
			if (hasLogo) {
				logoBox = fitLogoBoxToAspect({ xMm: safeX + safeW - 22, yMm: safeY, wMm: 22, hMm: 13 }, logoImgRef);
			}
			if (hasQr) {
				const qrSize = state.qrSizeMm || 16;
				const qStyle = resolveQrStyle(bgHex);
				qrBox = {
					text: state.qrText.trim(),
					xMm: +(safeX + safeW - qrSize).toFixed(2),
					yMm: +(bottomLimitY - qrSize).toFixed(2),
					sizeMm: qrSize,
					color: qStyle.color,
					bgType: qStyle.bgType,
					modules: qrModules
				};
			}
		} else {
			// 'left-standard' lub 'center-safe' (z opcjonalną strefą textZone dla teł graficznych)
			if (tz) {
				textX = Math.max(SAFE_MARGIN_MM, tz.xMm || SAFE_MARGIN_MM);
				startY = Math.max(SAFE_MARGIN_MM, tz.yMm || SAFE_MARGIN_MM);
				defaultMaxW = +(dims.trimW - SAFE_MARGIN_MM - textX).toFixed(2);
				if (tz.maxWMm) defaultMaxW = Math.min(defaultMaxW, tz.maxWMm);
			}
			if (zone === 'center-safe' && !hasLogo && !hasQr) textAlign = 'center';
			if (hasLogo) {
				logoBox = fitLogoBoxToAspect({ xMm: safeX + safeW - 22, yMm: Math.max(safeY, startY), wMm: 22, hMm: 13 }, logoImgRef);
			}
			if (hasQr) {
				const qrSize = state.qrSizeMm || 16;
				const qStyle = resolveQrStyle(isDark ? '#111111' : bgHex);
				qrBox = {
					text: state.qrText.trim(),
					xMm: +(safeX + safeW - qrSize).toFixed(2),
					yMm: +(bottomLimitY - qrSize).toFixed(2),
					sizeMm: qrSize,
					color: qStyle.color,
					bgType: qStyle.bgType,
					modules: qrModules
				};
			}
		}

		// Lista przeszkód z 4 mm strefą ochronną
		const obstacles = [];
		if (logoBox) obstacles.push(logoBox);
		if (qrBox) obstacles.push({ xMm: qrBox.xMm, yMm: qrBox.yMm, wMm: qrBox.sizeMm, hMm: qrBox.sizeMm });

		function clampWidthAgainstObstacles(lineX, lineY, estH, nomMaxW) {
			let effW = nomMaxW;
			for (let i = 0; i < obstacles.length; i++) {
				const ob = obstacles[i];
				const obTop = ob.yMm - OBSTACLE_BUFFER_MM;
				const obBot = ob.yMm + ob.hMm + OBSTACLE_BUFFER_MM;
				if (obTop < (lineY + estH) && obBot > lineY) {
					const obLeftSafe = ob.xMm - OBSTACLE_BUFFER_MM;
					if (obLeftSafe > lineX + 18 && obLeftSafe < lineX + effW) {
						effW = Math.max(45, obLeftSafe - lineX);
					}
				}
			}
			return +Math.min(nomMaxW, effW).toFixed(2);
		}

		// Tryb jawnego układu wielokolumnowego / dzielonego (tz.fields) dla przodu wizytówki
		if (!isBack && tz && tz.fields && typeof tz.fields === 'object') {
			const wScaleF = dims.trimW / 90;
			const hScaleF = dims.trimH / 50;
			if (tz.qrBox && hasQr) {
				const qS = Math.min(state.qrSizeMm || tz.qrBox.sizeMm || 14, tz.qrBox.sizeMm || 16);
				const qStyleF = resolveQrStyle(tz.qrBox.bgHex || (isDark ? '#111111' : bgHex));
				qrBox = {
					text: state.qrText.trim(),
					xMm: +(tz.qrBox.xMm * wScaleF).toFixed(2),
					yMm: +(tz.qrBox.yMm * hScaleF).toFixed(2),
					sizeMm: +qS.toFixed(2),
					color: qStyleF.color,
					bgType: qStyleF.bgType,
					modules: qrModules
				};
			}
			const fieldDefs = [
				{ key: 'company', text: fieldsData.company.trim(), font: fontHead, sizePt: 11.5, bold: true, color: companyHex, iconType: 'none' },
				{ key: 'fullname', text: fieldsData.fullname.trim(), font: fontHead, sizePt: 12.0, bold: true, color: primaryHex, iconType: 'none' },
				{ key: 'role', text: fieldsData.role.trim(), font: fontBody, sizePt: 8.5, bold: false, color: secondaryHex, iconType: 'none' },
				{ key: 'phone', text: fieldsData.phone.trim(), font: fontBody, sizePt: 8.0, bold: false, color: primaryHex, iconType: 'phone' },
				{ key: 'email', text: fieldsData.email.trim(), font: fontBody, sizePt: 8.0, bold: false, color: primaryHex, iconType: 'email' },
				{ key: 'website', text: fieldsData.website.trim(), font: fontBody, sizePt: 8.0, bold: false, color: primaryHex, iconType: 'website' },
				{ key: 'address', text: fieldsData.address.trim(), font: fontBody, sizePt: 8.0, bold: false, color: secondaryHex, iconType: 'address' },
				{ key: 'extra', text: fieldsData.extra.trim(), font: fontBody, sizePt: 8.0, bold: false, color: secondaryHex, iconType: 'none' }
			];
			const placedF = [];
			fieldDefs.forEach(function (fd) {
				if (!fd.text) return;
				const fs = tz.fields[fd.key];
				if (!fs) return;
				const ov = (state.fieldOverrides[side] && state.fieldOverrides[side][fd.key]) ? state.fieldOverrides[side][fd.key] : null;
				const hasCP = !!(ov && ov.customPosition && typeof ov.xMm === 'number' && typeof ov.yMm === 'number');
				const effColor = (ov && ov.customColor && ov.color) ? ov.color : (fs.color || fd.color);
				const baseIconType = (typeof fs.iconType === 'string') ? fs.iconType : fd.iconType;
				const effIconType = (ov && ov.customIcon && ov.iconType) ? ov.iconType : baseIconType;
				const baseIconStyle = (typeof fs.iconStyle === 'string') ? fs.iconStyle : (baseIconType !== 'none' ? 'line' : 'none');
				const effIconStyle = (ov && ov.customIcon && ov.iconStyle) ? ov.iconStyle : baseIconStyle;
				const rawPt = (typeof fs.fontSizePt === 'number') ? fs.fontSizePt : fd.sizePt;
				const basePt = Math.max(MIN_FONT_PT, +rawPt.toFixed(2));
				const effPt = (hasCP && typeof ov.fontSizePt === 'number' && ov.fontSizePt >= 5) ? ov.fontSizePt : basePt;
				let effText = fd.text;
				if (fs.splitComma && effText.indexOf('\n') === -1 && effText.indexOf(', ') !== -1) {
					effText = effText.replace(', ', ',\n');
				}
				const effMaxW = (hasCP && typeof ov.maxWMm === 'number' && ov.maxWMm >= 16) ? ov.maxWMm : +((fs.maxWMm || safeW) * wScaleF).toFixed(2);
				const effAlign = (hasCP && (ov.align === 'left' || ov.align === 'center' || ov.align === 'right')) ? ov.align : (fs.align || 'left');
				placedF.push({
					id: 'line_' + (uidSeq++),
					key: fd.key,
					text: effText,
					xMm: hasCP ? ov.xMm : +((typeof fs.xMm === 'number' ? fs.xMm : safeX) * wScaleF).toFixed(2),
					yMm: hasCP ? ov.yMm : +((typeof fs.yMm === 'number' ? fs.yMm : safeY) * hScaleF).toFixed(2),
					maxWMm: effMaxW,
					fontFamily: fs.fontFamily || fd.font,
					fontSizePt: effPt,
					bold: (typeof fs.bold === 'boolean') ? fs.bold : fd.bold,
					align: effAlign,
					color: effColor,
					iconType: effIconType,
					iconStyle: effIconStyle,
					customPosition: hasCP,
					customColor: !!(ov && ov.customColor),
					customIcon: !!(ov && ov.customIcon)
				});
			});
			return { bgColor: bgHex, accent: accentHex, elements: placedF, logoBox: logoBox, qrBox: qrBox, vDividerX: 0, dividerY: 0 };
		}

		const topHeaderCount = (!isBack && zone === 'top-banner-split' && tz && typeof tz.headerLines === 'number') ? tz.headerLines : 1;
		const specs = [];
		if (isBack) {
			if (state.backHeadline.trim()) {
				specs.push({ key: 'backHeadline', text: state.backHeadline.trim(), sizePt: 11.5, bold: true, font: fontHead, color: primaryHex, isHeader: true, iconType: 'none' });
			}
			(state.backOffer || '').split(/\r?\n/).map(function (s) { return s.trim(); }).filter(Boolean).slice(0, 5).forEach(function (row) {
				specs.push({ key: 'backOffer', text: row, sizePt: 8.5, bold: false, font: fontBody, color: secondaryHex, isHeader: false, iconType: 'none' });
			});
		} else {
			if (zone === 'top-banner-split') {
				if (topHeaderCount < 2 && fieldsData.fullname.trim()) specs.push({ key: 'fullname', text: fieldsData.fullname.trim(), sizePt: 12.5, bold: true, font: fontHead, color: primaryHex, isHeader: true, iconType: 'none' });
				if (topHeaderCount < 3 && fieldsData.role.trim()) specs.push({ key: 'role', text: fieldsData.role.trim(), sizePt: 9.0, bold: false, font: fontBody, color: secondaryHex, isHeader: true, iconType: 'none' });
			} else {
				if (fieldsData.company.trim()) specs.push({ key: 'company', text: fieldsData.company.trim(), sizePt: 11.5, bold: true, font: fontHead, color: companyHex, isHeader: true, iconType: 'none' });
				if (fieldsData.fullname.trim()) specs.push({ key: 'fullname', text: fieldsData.fullname.trim(), sizePt: 12.5, bold: true, font: fontHead, color: primaryHex, isHeader: true, iconType: 'none' });
				if (fieldsData.role.trim()) specs.push({ key: 'role', text: fieldsData.role.trim(), sizePt: 9.0, bold: false, font: fontBody, color: secondaryHex, isHeader: true, iconType: 'none' });
			}
			if (fieldsData.phone.trim()) specs.push({ key: 'phone', text: fieldsData.phone.trim(), sizePt: 8.5, bold: false, font: fontBody, color: primaryHex, isHeader: false, iconType: 'phone' });
			if (fieldsData.email.trim()) specs.push({ key: 'email', text: fieldsData.email.trim(), sizePt: 8.5, bold: false, font: fontBody, color: primaryHex, isHeader: false, iconType: 'email' });
			if (fieldsData.website.trim()) specs.push({ key: 'website', text: fieldsData.website.trim(), sizePt: 8.5, bold: false, font: fontBody, color: primaryHex, isHeader: false, iconType: 'website' });
			if (fieldsData.address.trim() && !(tz && typeof tz.addressBelowLineY === 'number')) specs.push({ key: 'address', text: fieldsData.address.trim(), sizePt: 8.5, bold: false, font: fontBody, color: secondaryHex, isHeader: false, iconType: 'address' });
			if (fieldsData.extra.trim()) specs.push({ key: 'extra', text: fieldsData.extra.trim(), sizePt: 8.5, bold: false, font: fontBody, color: secondaryHex, isHeader: false, iconType: 'none' });
		}

		function runStack(gapY, sectionGap, fontScale) {
			let curY = startY;
			let prevWasHeader = true;
			const placed = [];

			if (!isBack && zone === 'top-banner-split') {
				const topRatio = (tz && tz.topBannerRatio) ? tz.topBannerRatio : 0.38;
				const topH = dims.trimH * topRatio;
				const hScale = dims.trimH / 50;
				const topMaxW = logoBox ? Math.max(40, logoBox.xMm - OBSTACLE_BUFFER_MM - safeX) : safeW;
				const topItems = [];
				if (fieldsData.company.trim()) {
					const compOv = (state.fieldOverrides[side] && state.fieldOverrides[side].company) ? state.fieldOverrides[side].company : null;
					const compColor = (compOv && compOv.customColor && compOv.color) ? compOv.color : ((tz && tz.companyColor) ? tz.companyColor : '#FFFFFF');
					topItems.push({ key: 'company', text: fieldsData.company.trim(), sizePt: 11.5, bold: true, font: fontHead, color: compColor, customColor: !!(compOv && compOv.customColor) });
				}
				if (topHeaderCount >= 2 && fieldsData.fullname.trim()) {
					const fnOv = (state.fieldOverrides[side] && state.fieldOverrides[side].fullname) ? state.fieldOverrides[side].fullname : null;
					const fnColor = (fnOv && fnOv.customColor && fnOv.color) ? fnOv.color : ((tz && tz.topPrimaryColor) ? tz.topPrimaryColor : '#FFFFFF');
					topItems.push({ key: 'fullname', text: fieldsData.fullname.trim(), sizePt: 11.5, bold: true, font: fontHead, color: fnColor, customColor: !!(fnOv && fnOv.customColor) });
				}
				if (topHeaderCount >= 3 && fieldsData.role.trim()) {
					const rlOv = (state.fieldOverrides[side] && state.fieldOverrides[side].role) ? state.fieldOverrides[side].role : null;
					const rlColor = (rlOv && rlOv.customColor && rlOv.color) ? rlOv.color : ((tz && tz.topSecondaryColor) ? tz.topSecondaryColor : '#475569');
					topItems.push({ key: 'role', text: fieldsData.role.trim(), sizePt: 8.5, bold: false, font: fontBody, color: rlColor, customColor: !!(rlOv && rlOv.customColor) });
				}
				let ty = (tz && tz.companyY) ? +(tz.companyY * hScale).toFixed(2) : Math.max(4.8, +((topH - 5.2) / 2).toFixed(2));
				topItems.forEach(function (ti) {
					const ovT = (state.fieldOverrides[side] && state.fieldOverrides[side][ti.key]) ? state.fieldOverrides[side][ti.key] : null;
					const hasCP = !!(ovT && ovT.customPosition && typeof ovT.xMm === 'number' && typeof ovT.yMm === 'number');
					const hT = measureWrappedHeightMm(ti.text, ti.font, ti.sizePt, ti.bold, topMaxW);
					placed.push({
						id: 'line_' + (uidSeq++), key: ti.key, text: ti.text,
						xMm: hasCP ? ovT.xMm : safeX, yMm: hasCP ? ovT.yMm : +ty.toFixed(2),
						maxWMm: hasCP && ovT.maxWMm >= 16 ? ovT.maxWMm : +topMaxW.toFixed(2),
						fontFamily: ti.font, fontSizePt: hasCP && ovT.fontSizePt >= 5 ? ovT.fontSizePt : ti.sizePt,
						bold: ti.bold, align: hasCP && ovT.align ? ovT.align : 'left',
						color: ti.color, customColor: ti.customColor, customPosition: hasCP,
						iconType: 'none', iconStyle: 'none'
					});
					ty += hT + 0.9;
				});
			}

			for (let i = 0; i < specs.length; i++) {
				const sp = specs[i];
				if (i > 0) {
					const stepGap = (!sp.isHeader && !prevWasHeader && tz && typeof tz.contactGapMm === 'number')
						? Math.min(gapY, tz.contactGapMm)
						: ((!sp.isHeader && prevWasHeader) ? sectionGap : gapY);
					curY += stepGap;
				}
				if (!sp.isHeader && prevWasHeader && tz && typeof tz.contactMinY === 'number') {
					const minContactY = +(tz.contactMinY * (dims.trimH / 50)).toFixed(2);
					if (curY < minContactY) curY = minContactY;
				}
				const ov = (sp.key && state.fieldOverrides[side] && state.fieldOverrides[side][sp.key]) ? state.fieldOverrides[side][sp.key] : null;
				const effColor = (ov && ov.customColor && ov.color) ? ov.color : sp.color;
				const effIconType = (ov && ov.customIcon && ov.iconType) ? ov.iconType : sp.iconType;
				const effIconStyle = (ov && ov.customIcon && ov.iconStyle) ? ov.iconStyle : (effIconType !== 'none' ? 'line' : 'none');
				const pt = Math.max(MIN_FONT_PT, +(sp.sizePt * fontScale).toFixed(2));
				const estH = Math.max(4.0, pt * PT_TO_MM * 2.0);
				const lineMaxW = clampWidthAgainstObstacles(textX, curY, estH, defaultMaxW);
				const iconPad = (effIconType !== 'none' && effIconStyle !== 'none') ? pt * PT_TO_MM * 1.45 : 0;
				const hMm = measureWrappedHeightMm(sp.text, sp.font, pt, sp.bold, lineMaxW - iconPad);
				const hasCustomPos = !!(ov && ov.customPosition && typeof ov.xMm === 'number' && typeof ov.yMm === 'number');
				const effPt = (ov && ov.customPosition && typeof ov.fontSizePt === 'number' && ov.fontSizePt >= 5) ? ov.fontSizePt : pt;
				const effMaxW = (ov && ov.customPosition && typeof ov.maxWMm === 'number' && ov.maxWMm >= 16) ? ov.maxWMm : lineMaxW;
				const effAlign = (ov && ov.customPosition && (ov.align === 'left' || ov.align === 'center' || ov.align === 'right')) ? ov.align : textAlign;
				placed.push({
					id: 'line_' + (uidSeq++),
					key: sp.key,
					text: sp.text,
					xMm: hasCustomPos ? ov.xMm : textX,
					yMm: hasCustomPos ? ov.yMm : +curY.toFixed(2),
					maxWMm: effMaxW,
					fontFamily: sp.font,
					fontSizePt: effPt,
					bold: sp.bold,
					align: effAlign,
					color: effColor,
					iconType: effIconType,
					iconStyle: effIconStyle,
					customPosition: hasCustomPos,
					customColor: !!(ov && ov.customColor),
					customIcon: !!(ov && ov.customIcon)
				});
				curY += hMm;
				prevWasHeader = sp.isHeader;
			}
			return { placed: placed, bottomY: curY };
		}

		let res = runStack(1.5, 3.0, 1.0);
		if (res.bottomY > bottomLimitY) res = runStack(1.0, 2.0, 1.0);
		if (res.bottomY > bottomLimitY) res = runStack(0.85, 1.6, 1.0);
		let scale = 0.94;
		while (res.bottomY > bottomLimitY && scale >= 0.80) {
			res = runStack(0.60, 1.1, scale);
			scale -= 0.04;
		}
		if (res.bottomY > bottomLimitY) {
			res = runStack(0.45, 0.85, 0.80);
		}
		if (tz && tz.centerVertically && res.bottomY > startY) {
			const availH = bottomLimitY - startY;
			const stackH = res.bottomY - startY;
			if (availH > stackH + 0.4) {
				const dy = +((availH - stackH) / 2).toFixed(2);
				res.placed.forEach(function (p) {
					const isTopBannerItem = (zone === 'top-banner-split' && (
						p.key === 'company' ||
						(topHeaderCount >= 2 && p.key === 'fullname') ||
						(topHeaderCount >= 3 && p.key === 'role')
					));
					if (!p.customPosition && !isTopBannerItem) {
						p.yMm = +(p.yMm + dy).toFixed(2);
					}
				});
			}
		}

		// Opcjonalna linia adresu poniżej ozdobnej linii poziomej (np. Kolorowe Spirale)
		if (!isBack && tz && typeof tz.addressBelowLineY === 'number' && fieldsData.address.trim()) {
			const hScaleA = dims.trimH / 50;
			const aOv = (state.fieldOverrides[side] && state.fieldOverrides[side].address) ? state.fieldOverrides[side].address : null;
			const hasACP = !!(aOv && aOv.customPosition && typeof aOv.xMm === 'number' && typeof aOv.yMm === 'number');
			const aColor = (aOv && aOv.customColor && aOv.color) ? aOv.color : secondaryHex;
			const aIconType = (aOv && aOv.customIcon && aOv.iconType) ? aOv.iconType : 'address';
			const aIconStyle = (aOv && aOv.customIcon && aOv.iconStyle) ? aOv.iconStyle : (aIconType !== 'none' ? 'line' : 'none');
			const refContact = res.placed.find(function (p) { return p.key === 'website' || p.key === 'email' || p.key === 'phone'; });
			const aPt = Math.max(MIN_FONT_PT, (tz.addressBelowLinePt) ? tz.addressBelowLinePt : (refContact ? refContact.fontSizePt : 7.5));
			res.placed.push({
				id: 'line_' + (uidSeq++), key: 'address', text: fieldsData.address.trim(),
				xMm: hasACP ? aOv.xMm : safeX,
				yMm: hasACP ? aOv.yMm : +(tz.addressBelowLineY * hScaleA).toFixed(2),
				maxWMm: hasACP && aOv.maxWMm >= 16 ? aOv.maxWMm : safeW,
				fontFamily: fontBody, fontSizePt: hasACP && aOv.fontSizePt >= 5 ? aOv.fontSizePt : aPt,
				bold: false, align: hasACP && aOv.align ? aOv.align : 'left',
				color: aColor, iconType: aIconType, iconStyle: aIconStyle,
				customPosition: hasACP, customColor: !!(aOv && aOv.customColor), customIcon: !!(aOv && aOv.customIcon)
			});
		}

		let dividerY = 0;
		if (!isBack && (tpl.hasDividerLine || tpl.doubleDivider)) {
			const firstContact = res.placed.find(function (p) { return p.key === 'phone' || p.key === 'email' || p.key === 'address'; });
			if (firstContact && firstContact.yMm > startY + 6) {
				dividerY = +(firstContact.yMm - 1.8).toFixed(2);
			}
		}

		return {
			bgColor: bgHex,
			accent: accentHex,
			elements: res.placed,
			logoBox: logoBox,
			qrBox: qrBox,
			vDividerX: vDividerX,
			dividerY: dividerY
		};
	}

	function mergeElementsPreservingCustom(prevList, nextList) {
		const prevByKey = {};
		(prevList || []).forEach(function (item) {
			if (item && item.key) {
				prevByKey[item.key] = item;
			}
		});
		const merged = (nextList || []).map(function (nextItem) {
			if (nextItem.key && prevByKey[nextItem.key]) {
				const prev = prevByKey[nextItem.key];
				if (prev.customPosition) {
					return Object.assign({}, prev, {
						text: nextItem.text,
						id: prev.id,
						color: nextItem.customColor ? nextItem.color : prev.color,
						iconType: nextItem.customIcon ? nextItem.iconType : prev.iconType,
						iconStyle: nextItem.customIcon ? nextItem.iconStyle : prev.iconStyle
					});
				}
				return Object.assign({}, nextItem, {
					id: prev.id,
					color: prev.customColor ? prev.color : nextItem.color,
					customColor: !!prev.customColor,
					iconType: prev.customIcon ? prev.iconType : nextItem.iconType,
					iconStyle: prev.customIcon ? prev.iconStyle : nextItem.iconStyle,
					customIcon: !!prev.customIcon
				});
			}
			return nextItem;
		});
		// Zachowaj ręcznie dodane linijki użytkownika (bez key)
		(prevList || []).forEach(function (item) {
			if (item && !item.key && item.customAdded) merged.push(item);
		});
		return merged;
	}

	function loadPresetBgImage(filename, onReady) {
		if (!filename || !CFG.bgBaseUrl) {
			if (onReady) onReady(null);
			return;
		}
		if (presetImgCache[filename] && presetImgCache[filename].complete && presetImgCache[filename].naturalWidth > 0) {
			if (onReady) onReady(presetImgCache[filename]);
			return;
		}
		const img = new Image();
		img.crossOrigin = 'anonymous';
		img.onload = function () {
			presetImgCache[filename] = img;
			if (onReady) onReady(img);
		};
		img.onerror = function () {
			if (onReady) onReady(null);
		};
		img.src = CFG.bgBaseUrl + filename + (CFG.bgVer ? ('?v=' + encodeURIComponent(CFG.bgVer)) : '');
	}

	function syncQrSizeSliderForActiveSide() {
		const qb = state.activeSide === 'back' ? state.qrBoxBack : state.qrBoxFront;
		const sz = (qb && typeof qb.sizeMm === 'number') ? Math.max(12, Math.min(35, Math.round(qb.sizeMm * 2) / 2)) : (state.qrSizeMm || 16);
		if (el.qrSize) el.qrSize.value = sz;
		if (el.qrSizeVal) el.qrSizeVal.textContent = String(sz);
	}

	function applyActiveTemplate(preserveManualBg, preserveCustom, keepCustomIcons) {
		const tpl = getActiveTemplate();
		if (!tpl) return;
		const dims = getFormatDims();

		if (!preserveCustom) {
			const preservedIcons = keepCustomIcons ? getSavedIconOverrides() : { front: {}, back: {} };
			state.customLogoFront = false;
			state.customLogoBack = false;
			state.customQrFront = false;
			state.customQrBack = false;
			state.qrPosFront = null;
			state.qrPosBack = null;
			state.customAccentFront = false;
			state.customAccentBack = false;
			state.fieldOverrides = preservedIcons;
		}

		if (!preserveManualBg) {
			state.bgCustomUploadFront = false;
			state.bgCustomUploadBack = false;
			state.bgCustomCroppedFront = false;
			state.bgCustomCroppedBack = false;
			state.bgFlipXFront = false;
			state.bgFlipXBack = false;
			state.bgPresetFront = tpl.bgImageFront || '';
			state.bgPresetBack = tpl.bgImageBack || '';
			state.bgImageFrontData = '';
			state.bgImageBackData = '';
			state.bgImageFrontObj = (state.bgPresetFront && presetImgCache[state.bgPresetFront]) ? presetImgCache[state.bgPresetFront] : null;
			state.bgBoxFront = state.bgImageFrontObj ? fitBgBoxCover(state.bgImageFrontObj) : null;
			state.bgImageBackObj = (state.bgPresetBack && presetImgCache[state.bgPresetBack]) ? presetImgCache[state.bgPresetBack] : null;
			state.bgBoxBack = state.bgImageBackObj ? fitBgBoxCover(state.bgImageBackObj) : null;
			if (el.bgTools) el.bgTools.hidden = !getActiveBgObj();
			syncBgFlipButton();
			if (state.bgPresetFront && !state.bgImageFrontObj) {
				const reqFront = state.bgPresetFront;
				loadPresetBgImage(reqFront, function (img) {
					if (!img || state.bgPresetFront !== reqFront || state.bgCustomUploadFront) return;
					state.bgImageFrontObj = img;
					state.bgBoxFront = fitBgBoxCover(img);
					if (state.activeSide === 'front' && el.bgTools) el.bgTools.hidden = false;
					if (state.activeSide === 'front') renderStage();
				});
			}
			if (state.bgPresetBack && !state.bgImageBackObj) {
				const reqBack = state.bgPresetBack;
				loadPresetBgImage(reqBack, function (img) {
					if (!img || state.bgPresetBack !== reqBack || state.bgCustomUploadBack) return;
					state.bgImageBackObj = img;
					state.bgBoxBack = fitBgBoxCover(img);
					if (state.activeSide === 'back' && el.bgTools) el.bgTools.hidden = false;
					if (state.activeSide === 'back') renderStage();
				});
			}
		}

		const frontRes = validateAndFixCardLayout(tpl, 'front', dims);
		const backRes = validateAndFixCardLayout(tpl, 'back', dims);

		state.bgColorFront = frontRes.bgColor;
		if (!(preserveCustom && state.customAccentFront)) state.accentFront = tpl.accent;
		state.bgShapeFront = tpl.bgShapeFront || 'solid';
		state.frameInsetMm = tpl.frameInsetMm || 0;
		state.vDividerXFront = frontRes.vDividerX || 0;
		state.dividerYFront = frontRes.dividerY || 0;
		state.doubleDividerFront = !!tpl.doubleDivider;
		state.accentBarFront = 'none';
		state.elementsFront = preserveCustom ? mergeElementsPreservingCustom(state.elementsFront, frontRes.elements) : frontRes.elements;
		if (frontRes.logoBox && !(preserveCustom && state.customLogoFront)) state.logoBoxFront = frontRes.logoBox;
		if (preserveCustom && state.customQrFront && frontRes.qrBox) {
			const savedF = state.qrPosFront || state.qrBoxFront;
			if (savedF && typeof savedF.xMm === 'number' && typeof savedF.yMm === 'number') {
				state.qrBoxFront = Object.assign({}, frontRes.qrBox, {
					xMm: savedF.xMm, yMm: savedF.yMm, sizeMm: savedF.sizeMm || frontRes.qrBox.sizeMm
				});
			} else {
				state.qrBoxFront = frontRes.qrBox;
			}
		} else {
			state.qrBoxFront = frontRes.qrBox;
		}

		state.bgColorBack = backRes.bgColor;
		if (!(preserveCustom && state.customAccentBack)) state.accentBack = tpl.accent;
		state.bgShapeBack = tpl.bgShapeBack || 'solid';
		state.dividerYBack = backRes.dividerY || 0;
		state.accentBarBack = (tpl.bgShapeBack === 'bottom-strip') ? 'bottom-strip' : 'none';
		state.elementsBack = preserveCustom ? mergeElementsPreservingCustom(state.elementsBack, backRes.elements) : backRes.elements;
		if (backRes.logoBox && !(preserveCustom && state.customLogoBack)) state.logoBoxBack = backRes.logoBox;
		if (preserveCustom && state.customQrBack && backRes.qrBox) {
			const savedB = state.qrPosBack || state.qrBoxBack;
			if (savedB && typeof savedB.xMm === 'number' && typeof savedB.yMm === 'number') {
				state.qrBoxBack = Object.assign({}, backRes.qrBox, {
					xMm: savedB.xMm, yMm: savedB.yMm, sizeMm: savedB.sizeMm || backRes.qrBox.sizeMm
				});
			} else {
				state.qrBoxBack = backRes.qrBox;
			}
		} else {
			state.qrBoxBack = backRes.qrBox;
		}

		if (el.bgColorInput) el.bgColorInput.value = state.activeSide === 'back' ? state.bgColorBack : state.bgColorFront;
		syncAccentColorControl();
		syncQrSizeSliderForActiveSide();
		if (!preserveCustom) state.selectedId = null;
		if (!galleryRendered) {
			renderTemplateFilters();
			renderTemplateGallery();
			galleryRendered = true;
		} else {
			updateTemplateGalleryActiveState();
		}
		refreshFieldInlineControls();
		updateBulkIconsToggleBtn();
		updateLineEditorPanel();
		checkLogoDpiWarning();
		renderStage();
	}

	function syncAccentColorControl() {
		if (!el.accentColorWrap) return;
		const isBack = state.activeSide === 'back';
		const sh = isBack ? state.bgShapeBack : state.bgShapeFront;
		const ab = isBack ? state.accentBarBack : state.accentBarFront;
		const divY = isBack ? state.dividerYBack : state.dividerYFront;
		const hasDeco = (sh && sh !== 'solid' && sh !== 'none') || (ab && ab !== 'none') || state.frameInsetMm >= 2 || (!isBack && state.vDividerXFront > 0) || divY > 0;
		el.accentColorWrap.hidden = !hasDeco;
		if (el.accentColorInput) el.accentColorInput.value = isBack ? state.accentBack : state.accentFront;
	}

	// =========================================================================
	// GALERIA SZABLONÓW Z MINIATURAMI (OBRAZY TEŁ + SVG)
	// =========================================================================
	function buildTemplateThumbSvg(tpl) {
		if (tpl.bgImageFront && CFG.bgBaseUrl) {
			return '<img class="iz-cg-tpl-img" src="' + CFG.bgBaseUrl + 'thumbs/' + tpl.bgImageFront + (CFG.bgVer ? ('?v=' + encodeURIComponent(CFG.bgVer)) : '') + '" alt="" loading="lazy" width="54" height="30">';
		}
		let shape = '';
		const sh = tpl.bgShapeFront || 'solid';
		if (sh === 'split-left-42' || sh === 'split-left') {
			shape = '<rect x="0" y="0" width="23" height="30" fill="' + tpl.accent + '"/>';
		} else if (sh === 'split-right') {
			shape = '<rect x="32" y="0" width="22" height="30" fill="' + tpl.accent + '"/>';
		} else if (sh === 'two-tone-card') {
			shape = '<rect x="27" y="0" width="27" height="30" fill="' + tpl.accent + '"/>';
		} else if (sh === 'split-top-38' || sh === 'split-top') {
			shape = '<rect x="0" y="0" width="54" height="12" fill="' + tpl.accent + '"/>';
		} else if (sh === 'split-bottom') {
			shape = '<rect x="0" y="19" width="54" height="11" fill="' + tpl.accent + '"/>';
		} else if (sh === 'geo-corner') {
			shape = '<polygon points="36,0 54,0 54,12 42,12" fill="' + tpl.accent + '"/>';
		} else if (sh === 'diagonal-split') {
			shape = '<polygon points="38,0 54,0 54,30 26,30" fill="' + tpl.accent + '"/>';
		} else if (sh === 'chevron-side') {
			shape = '<polygon points="41,0 54,0 54,30 41,30 34,15" fill="' + tpl.accent + '"/>';
		} else if (sh === 'ribbon-corner') {
			shape = '<polygon points="38,0 46,0 54,7 54,14" fill="' + tpl.accent + '"/>';
		} else if (sh === 'side-arc') {
			shape = '<circle cx="56" cy="15" r="18" fill="' + mixHex(tpl.bgFront, tpl.accent, 0.25) + '"/>';
		} else if (sh === 'corner-circle') {
			shape = '<circle cx="48" cy="4" r="13" fill="' + mixHex(tpl.bgFront, tpl.accent, 0.28) + '"/>';
		} else if (sh === 'center-badge') {
			shape = '<circle cx="27" cy="15" r="10" fill="' + mixHex(tpl.bgFront, tpl.accent, 0.22) + '"/>';
		} else if (sh === 'accent-pill') {
			shape = '<rect x="31" y="4" width="19" height="22" rx="3" fill="' + mixHex(tpl.bgFront, tpl.accent, 0.2) + '"/>';
		} else if (sh === 'soft-pill') {
			shape = '<rect x="33" y="8" width="21" height="22" fill="' + mixHex(tpl.bgFront, tpl.accent, 0.22) + '"/>';
		} else if (sh === 'left-pillar' || sh === 'left-strip') {
			shape = '<rect x="0" y="0" width="' + (sh === 'left-pillar' ? 7 : 3.5) + '" height="30" fill="' + tpl.accent + '"/>';
		} else if (sh === 'right-strip') {
			shape = '<rect x="50.5" y="0" width="3.5" height="30" fill="' + tpl.accent + '"/>';
		} else if (sh === 'top-strip') {
			shape = '<rect x="0" y="0" width="54" height="4" fill="' + tpl.accent + '"/>';
		} else if (sh === 'bottom-strip') {
			shape = '<rect x="0" y="26" width="54" height="4" fill="' + tpl.accent + '"/>';
		} else if (sh === 'double-frame') {
			shape = '<rect x="2.5" y="2.5" width="49" height="25" fill="none" stroke="' + tpl.accent + '" stroke-width="1"/><rect x="4" y="4" width="46" height="22" fill="none" stroke="' + tpl.accent + '" stroke-width="0.6"/>';
		} else if (sh === 'corner-brackets') {
			shape = '<path d="M3,8 L3,3 L8,3 M46,3 L51,3 L51,8 M3,22 L3,27 L8,27 M46,27 L51,27 L51,22" fill="none" stroke="' + tpl.accent + '" stroke-width="1.2"/>';
		}
		if (tpl.frameInsetMm > 0 && sh !== 'double-frame' && sh !== 'corner-brackets') {
			shape += '<rect x="3" y="3" width="48" height="24" fill="none" stroke="' + tpl.accent + '" stroke-width="1.2"/>';
		}
		if (tpl.vDividerRatio > 0) {
			shape += '<line x1="20" y1="4" x2="20" y2="26" stroke="' + tpl.accent + '" stroke-width="1"/>';
		}
		if (tpl.doubleDivider) {
			shape += '<line x1="5" y1="15" x2="49" y2="15" stroke="' + tpl.accent + '" stroke-width="0.9"/><line x1="5" y1="17" x2="49" y2="17" stroke="' + tpl.accent + '" stroke-width="0.6"/>';
		} else if (tpl.hasDividerLine) {
			shape += '<line x1="5" y1="16" x2="49" y2="16" stroke="' + tpl.accent + '" stroke-width="0.8"/>';
		}
		return '<svg class="iz-cg-tpl-svg" viewBox="0 0 54 30" xmlns="http://www.w3.org/2000/svg">' +
			'<rect x="0" y="0" width="54" height="30" fill="' + tpl.bgFront + '"/>' + shape + '</svg>';
	}

	function updateTemplateGalleryActiveState() {
		if (!el.templatesGrid) return;
		el.templatesGrid.querySelectorAll('.iz-cg-tpl-card').forEach(function (card) {
			card.classList.toggle('is-active', card.getAttribute('data-tpl-id') === state.activeTemplateId);
		});
	}

	function matchesStyleFilter(tpl, styleVal) {
		if (!styleVal || styleVal === 'all') return true;
		if (styleVal === 'photo') return !!tpl.bgImageFront;
		const isDark = (typeof tpl.isDarkFront === 'boolean') ? tpl.isDarkFront : (hexLuminance(tpl.bgFront) < 0.45);
		if (styleVal === 'dark') return isDark;
		if (styleVal === 'light') return !isDark;
		return true;
	}

	function renderTemplateFilters() {
		if (!el.catSelect || !CATEGORIES.length) return;
		el.catSelect.innerHTML = '';
		const styled = TEMPLATES.filter(function (t) { return matchesStyleFilter(t, state.activeStyle); });
		CATEGORIES.forEach(function (cat) {
			const cnt = cat.id === 'all' ? styled.length : styled.filter(function (t) { return t.cat === cat.id; }).length;
			const opt = document.createElement('option');
			opt.value = cat.id;
			opt.textContent = cat.label + ' (' + cnt + ')';
			el.catSelect.appendChild(opt);
		});
		el.catSelect.value = state.activeCat;
		if (el.styleSelect) el.styleSelect.value = state.activeStyle;
	}

	function renderTemplateGallery() {
		if (!el.templatesGrid) return;
		el.templatesGrid.innerHTML = '';
		const filtered = TEMPLATES.filter(function (t) {
			return (state.activeCat === 'all' || t.cat === state.activeCat) && matchesStyleFilter(t, state.activeStyle);
		});
		if (!filtered.length) {
			const empty = document.createElement('div');
			empty.className = 'iz-cg-tpl-empty';
			empty.textContent = 'Brak szablonów dla wybranego filtra — zmień kategorię lub styl.';
			el.templatesGrid.appendChild(empty);
			return;
		}
		filtered.forEach(function (tpl) {
			const btn = document.createElement('button');
			btn.type = 'button';
			btn.className = 'iz-cg-tpl-card' + (tpl.id === state.activeTemplateId ? ' is-active' : '');
			btn.setAttribute('data-tpl-id', tpl.id);
			btn.innerHTML = buildTemplateThumbSvg(tpl) +
				'<span class="iz-cg-tpl-meta"><strong></strong><span></span></span>';
			btn.querySelector('strong').textContent = tpl.name;
			btn.querySelector('.iz-cg-tpl-meta span').textContent = tpl.desc;
			btn.addEventListener('click', function () {
				pushUndoSnapshot();
				state.activeTemplateId = tpl.id;
				debouncedSaveFormToStorage();
				Promise.all([loadFontFamily(tpl.fontHead), loadFontFamily(tpl.fontBody)]).then(function () {
					applyActiveTemplate(false, false, true);
				});
			});
			el.templatesGrid.appendChild(btn);
		});
	}

	// =========================================================================
	// TŁO 2D + LOGO (USUWANIE BIAŁEGO / CZARNEGO TŁA)
	// =========================================================================
	function getActiveBgObj() { return state.activeSide === 'back' ? state.bgImageBackObj : state.bgImageFrontObj; }
	function getActiveBgBox() { return state.activeSide === 'back' ? state.bgBoxBack : state.bgBoxFront; }
	function setActiveBgBox(box) { if (state.activeSide === 'back') state.bgBoxBack = box; else state.bgBoxFront = box; }
	function syncBgFlipButton() {
		if (!el.bgFlipBtn) return;
		const flipped = state.activeSide === 'back' ? !!state.bgFlipXBack : !!state.bgFlipXFront;
		el.bgFlipBtn.classList.toggle('is-active', flipped);
		el.bgFlipBtn.setAttribute('aria-pressed', flipped ? 'true' : 'false');
	}
	function fitBgBoxCover(img) {
		const d = getFormatDims();
		if (!img || !img.width || !img.height) return { xMm: 0, yMm: 0, wMm: d.bleedW, hMm: d.bleedH };
		const s = Math.max(d.bleedW / img.width, d.bleedH / img.height);
		const wMm = +(img.width * s).toFixed(2), hMm = +(img.height * s).toFixed(2);
		return { xMm: +((d.bleedW - wMm) / 2).toFixed(2), yMm: +((d.bleedH - hMm) / 2).toFixed(2), wMm: wMm, hMm: hMm };
	}

	function rebuildProcessedLogo() {
		if (!state.logoOrigImg) {
			state.logoImg = null;
			state.logoPngData = '';
			state.logoScaleRatio = 1;
			checkLogoDpiWarning();
			return;
		}
		const img = state.logoOrigImg;
		const maxDim = 750;
		const ratio = Math.min(1, maxDim / Math.max(img.width || 1, img.height || 1));
		state.logoScaleRatio = ratio;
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
				const dist = (state.logoBgMode === 'white') ? Math.max(255 - r, 255 - g, 255 - b) : Math.max(r, g, b);
				if (dist <= tol) d[i + 3] = 0;
				else if (dist <= tol + 18) d[i + 3] = Math.round(d[i + 3] * ((dist - tol) / 18));
			}
			ctx.putImageData(imgData, 0, 0);
		}
		// Przytnij puste przezroczyste marginesy wokół znaku graficznego
		let outCanvas = off;
		try {
			const scan = ctx.getImageData(0, 0, off.width, off.height).data;
			let minX = off.width, minY = off.height, maxX = -1, maxY = -1;
			for (let y = 0; y < off.height; y++) {
				for (let x = 0; x < off.width; x++) {
					if (scan[(y * off.width + x) * 4 + 3] > 8) {
						if (x < minX) minX = x;
						if (x > maxX) maxX = x;
						if (y < minY) minY = y;
						if (y > maxY) maxY = y;
					}
				}
			}
			if (maxX >= minX && maxY >= minY && (minX > 1 || minY > 1 || maxX < off.width - 2 || maxY < off.height - 2)) {
				const cw = Math.max(1, maxX - minX + 1);
				const ch = Math.max(1, maxY - minY + 1);
				const trimmed = document.createElement('canvas');
				trimmed.width = cw; trimmed.height = ch;
				trimmed.getContext('2d').drawImage(off, minX, minY, cw, ch, 0, 0, cw, ch);
				outCanvas = trimmed;
			}
		} catch (e) {}
		const dataUrl = outCanvas.toDataURL('image/png');
		const outImg = new Image();
		outImg.onload = function () {
			state.logoImg = outImg;
			state.logoPngData = dataUrl;
			applyActiveTemplate(true, true);
		};
		outImg.src = dataUrl;
	}

	function createKonvaIconGroup(type, style, cx, cy, halfPx, color, bgHex, isListening) {
		const listenFlag = !!isListening;
		const grp = new Konva.Group({ x: cx, y: cy, listening: listenFlag });
		const r = Math.max(3, halfPx), lw = Math.max(1.0, r * 0.28), filled = (style === 'filled');
		const baseOpt = { listening: listenFlag, hitStrokeWidth: 8, perfectDrawEnabled: false, shadowForStrokeEnabled: false };
		const iconLum = hexLuminance(color);
		const bgLum = hexLuminance(bgHex);
		const cutoutHex = (Math.abs(iconLum - bgLum) < 0.26) ? (iconLum < 0.5 ? '#FFFFFF' : '#0F172A') : bgHex;

		if (type === 'phone') {
			const handsetData = 'M -0.45 -0.78 C -0.66 -0.78 -0.82 -0.58 -0.82 -0.34 C -0.82 0.24 -0.24 0.82 0.34 0.82 C 0.58 0.82 0.78 0.66 0.78 0.45 L 0.78 0.24 C 0.78 0.15 0.70 0.08 0.61 0.08 L 0.33 0.08 C 0.24 0.08 0.17 0.15 0.15 0.24 L 0.11 0.37 C -0.12 0.27 -0.27 0.12 -0.37 -0.11 L -0.24 -0.15 C -0.15 -0.17 -0.08 -0.24 -0.08 -0.33 L -0.08 -0.61 C -0.08 -0.70 -0.15 -0.78 -0.24 -0.78 Z';
			if (filled) {
				grp.add(new Konva.Circle(Object.assign({ x: 0, y: 0, radius: r * 1.15, fill: color }, baseOpt)));
				grp.add(new Konva.Path(Object.assign({ data: handsetData, scaleX: r * 0.76, scaleY: r * 0.76, fill: cutoutHex }, baseOpt)));
			} else {
				grp.add(new Konva.Path(Object.assign({ data: handsetData, scaleX: r * 0.96, scaleY: r * 0.96, stroke: color, strokeWidth: Math.max(1.1, r * 0.24) / (r * 0.96), lineJoin: 'round', lineCap: 'round' }, baseOpt)));
			}
		} else if (type === 'email') {
			if (filled) {
				const ew = r * 1.24, eh = r * 0.86;
				grp.add(new Konva.Circle(Object.assign({ x: 0, y: 0, radius: r * 1.15, fill: color }, baseOpt)));
				grp.add(new Konva.Line(Object.assign({ points: [-ew / 2, -eh / 2, ew / 2, -eh / 2, ew / 2, eh / 2, -ew / 2, eh / 2], closed: true, stroke: cutoutHex, strokeWidth: lw * 0.95, lineJoin: 'round' }, baseOpt)));
				grp.add(new Konva.Line(Object.assign({ points: [-ew / 2, -eh / 2, 0, eh * 0.12, ew / 2, -eh / 2], stroke: cutoutHex, strokeWidth: lw * 0.95, lineJoin: 'round', lineCap: 'round' }, baseOpt)));
			} else {
				grp.add(new Konva.Line(Object.assign({ points: [-r, -r * 0.68, r, -r * 0.68, r, r * 0.68, -r, r * 0.68], closed: true, stroke: color, strokeWidth: lw, lineJoin: 'round' }, baseOpt)));
				grp.add(new Konva.Line(Object.assign({ points: [-r * 0.92, -r * 0.58, 0, r * 0.16, r * 0.92, -r * 0.58], stroke: color, strokeWidth: lw, lineJoin: 'round', lineCap: 'round' }, baseOpt)));
			}
		} else if (type === 'website') {
			if (filled) {
				const gr = r * 0.72;
				grp.add(new Konva.Circle(Object.assign({ x: 0, y: 0, radius: r * 1.15, fill: color }, baseOpt)));
				grp.add(new Konva.Circle(Object.assign({ x: 0, y: 0, radius: gr, stroke: cutoutHex, strokeWidth: lw * 0.85 }, baseOpt)));
				grp.add(new Konva.Ellipse(Object.assign({ x: 0, y: 0, radiusX: gr * 0.46, radiusY: gr, stroke: cutoutHex, strokeWidth: lw * 0.8 }, baseOpt)));
				grp.add(new Konva.Line(Object.assign({ points: [-gr, 0, gr, 0], stroke: cutoutHex, strokeWidth: lw * 0.8 }, baseOpt)));
			} else {
				grp.add(new Konva.Circle(Object.assign({ x: 0, y: 0, radius: r * 0.92, stroke: color, strokeWidth: lw }, baseOpt)));
				grp.add(new Konva.Ellipse(Object.assign({ x: 0, y: 0, radiusX: r * 0.44, radiusY: r * 0.92, stroke: color, strokeWidth: lw * 0.85 }, baseOpt)));
				grp.add(new Konva.Line(Object.assign({ points: [-r * 0.92, 0, r * 0.92, 0], stroke: color, strokeWidth: lw * 0.85 }, baseOpt)));
			}
		} else if (type === 'address') {
			if (filled) {
				grp.add(new Konva.Circle(Object.assign({ x: 0, y: 0, radius: r * 1.15, fill: color }, baseOpt)));
				grp.add(new Konva.Circle(Object.assign({ x: 0, y: -r * 0.18, radius: r * 0.48, fill: cutoutHex }, baseOpt)));
				grp.add(new Konva.Line(Object.assign({ points: [-r * 0.40, r * 0.02, 0, r * 0.72, r * 0.40, r * 0.02], closed: true, fill: cutoutHex }, baseOpt)));
				grp.add(new Konva.Circle(Object.assign({ x: 0, y: -r * 0.18, radius: r * 0.18, fill: color }, baseOpt)));
			} else {
				grp.add(new Konva.Circle(Object.assign({ x: 0, y: -r * 0.22, radius: r * 0.58, stroke: color, strokeWidth: lw }, baseOpt)));
				grp.add(new Konva.Line(Object.assign({ points: [-r * 0.45, r * 0.1, 0, r * 0.92, r * 0.45, r * 0.1], closed: true, stroke: color, strokeWidth: lw }, baseOpt)));
			}
		} else if (type === 'social') {
			grp.add(new Konva.Circle(Object.assign({ x: -r * 0.55, y: 0, radius: r * 0.26, fill: color }, baseOpt)));
			grp.add(new Konva.Circle(Object.assign({ x: r * 0.45, y: -r * 0.52, radius: r * 0.26, fill: color }, baseOpt)));
			grp.add(new Konva.Circle(Object.assign({ x: r * 0.45, y: r * 0.52, radius: r * 0.26, fill: color }, baseOpt)));
			grp.add(new Konva.Line(Object.assign({ points: [r * 0.45, -r * 0.52, -r * 0.55, 0, r * 0.45, r * 0.52], stroke: color, strokeWidth: lw }, baseOpt)));
		}
		return grp;
	}

	function setStageCursor(cursor) {
		if (!stage) return;
		const c = stage.container();
		if (c) c.style.cursor = cursor;
		if (stage.content) stage.content.style.cursor = cursor;
	}

	function hideHoverOutline() {
		if (!hoverOutline) {
			hoveredId = null;
			return;
		}
		const wasVisible = hoverOutline.visible();
		hoveredId = null;
		hoverOutline.visible(false);
		if (wasVisible && contentLayer) contentLayer.batchDraw();
	}

	function showHoverOutline(id, box) {
		if (!hoverOutline || !box || state.editMode === 'bg' || isDraggingNode) return;
		if (state.selectedId === id) {
			hideHoverOutline();
			return;
		}
		const changed = (hoveredId !== id || !hoverOutline.visible());
		hoveredId = id;
		hoverOutline.setAttrs({
			x: box.x,
			y: box.y,
			width: Math.max(10, box.width),
			height: Math.max(10, box.height),
			visible: true
		});
		hoverOutline.moveToTop();
		if (transformer && transformer.visible()) transformer.moveToTop();
		if (changed && contentLayer) contentLayer.batchDraw();
	}

	function bindInteractiveNode(node, nodeId, getHoverBox) {
		node._izNodeId = nodeId;
		node._izGetHoverBox = getHoverBox;
		node.on('mouseenter', function () {
			if (state.editMode === 'bg' || isDraggingNode) return;
			setStageCursor('grab');
			showHoverOutline(nodeId, getHoverBox());
		});
		node.on('mouseleave', function () {
			if (isDraggingNode) return;
			setStageCursor('default');
			if (hoveredId === nodeId) hideHoverOutline();
		});
		node.on('mousedown touchstart', function (e) {
			if (state.editMode === 'bg') return;
			e.cancelBubble = true;
			hideHoverOutline();
			setStageCursor('grabbing');
			node.moveToTop();
			selectNodeInPlace(nodeId, nodeId !== '__logo__' && nodeId !== '__qr__');
		});
		node.on('mouseup touchend', function () {
			if (state.editMode !== 'bg' && !isDraggingNode) {
				setStageCursor('grab');
				showHoverOutline(nodeId, getHoverBox());
			}
		});
		node.on('click tap', function (e) {
			if (state.editMode === 'bg') return;
			e.cancelBubble = true;
			node.moveToTop();
			selectNodeInPlace(nodeId, false);
		});
		node.on('dragstart', function (e) {
			if (state.editMode === 'bg') return;
			e.cancelBubble = true;
			isDraggingNode = true;
			hideHoverOutline();
			pushUndoSnapshot();
			node.moveToTop();
			if (state.selectedId !== nodeId) selectNodeInPlace(nodeId, true);
			else if (transformer) transformer.moveToTop();
			setStageCursor('grabbing');
		});
	}

	function installLayerHitFallback(layer, getTransformer) {
		if (!layer || layer._izFallbackInstalled) return;
		layer._izFallbackInstalled = true;
		const origGetIntersection = layer.getIntersection.bind(layer);
		layer.getIntersection = function (pos) {
			if (!this.listening() || !this.isVisible() || !pos) return null;
			const tr = typeof getTransformer === 'function' ? getTransformer() : null;
			if (tr && tr.visible() && tr.listening()) {
				const anchors = tr.find('._anchor');
				for (let a = 0; a < anchors.length; a++) {
					const anc = anchors[a];
					if (!anc.visible() || !anc.listening()) continue;
					const ar = anc.getClientRect({ skipStroke: false });
					if (pos.x >= ar.x - 3 && pos.x <= ar.x + ar.width + 3 && pos.y >= ar.y - 3 && pos.y <= ar.y + ar.height + 3) {
						return anc;
					}
				}
			}
			const children = this.getChildren();
			for (let i = children.length - 1; i >= 0; i--) {
				const child = children[i];
				if (!child || !child.visible() || !child.listening()) continue;
				if (typeof child.getClassName === 'function' && child.getClassName() === 'Transformer') {
					const back = child.findOne('.back');
					if (back && back.listening()) {
						const trRect = child.getClientRect({ skipShadow: true });
						if (pos.x >= trRect.x && pos.x <= trRect.x + trRect.width && pos.y >= trRect.y && pos.y <= trRect.y + trRect.height) {
							return back;
						}
					}
					continue;
				}
				const box = child._izHitBox ? child._izHitBox() : child.getClientRect({ skipStroke: false, skipShadow: true });
				if (box && pos.x >= box.x && pos.x <= box.x + box.width && pos.y >= box.y && pos.y <= box.y + box.height) {
					if (typeof child.getChildren === 'function') {
						const hitShape = child.findOne('.iz-text-hit') || child.findOne('Rect') || child.findOne('Text');
						if (hitShape && hitShape.listening()) return hitShape;
					}
					return child;
				}
			}
			return origGetIntersection(pos);
		};
	}

	function ensureStage(stageW, stageH) {
		if (!stage) {
			stage = new Konva.Stage({ container: 'iz-cg-konva-mount', width: stageW, height: stageH, listening: true });
			bgLayer = new Konva.Layer({ listening: false });
			bgLayer.hitGraphEnabled(false);
			contentLayer = new Konva.Layer({ listening: true });
			contentLayer.hitGraphEnabled(true);
			guideLayer = new Konva.Layer({ listening: false });
			guideLayer.hitGraphEnabled(false);
			installLayerHitFallback(contentLayer, function () { return transformer; });
			installLayerHitFallback(bgLayer, function () { return bgTransformer; });
			stage.add(bgLayer);
			stage.add(contentLayer);
			stage.add(guideLayer);
			stage.on('mousedown touchstart', function (e) {
				if (state.editMode !== 'bg' && e.target === stage && state.selectedId !== null) {
					selectNodeInPlace(null);
				}
			});
			stage.on('mousemove', function (e) {
				if (isDraggingNode || state.editMode === 'bg') return;
				const t = e.target;
				if (!t || t === stage) {
					setStageCursor('default');
					hideHoverOutline();
					return;
				}
				let cur = t;
				let isDraggableTarget = false;
				let matchedNode = null;
				while (cur && cur !== stage) {
					if (typeof cur.getClassName === 'function' && cur.getClassName() === 'Transformer') {
						const tName = typeof t.name === 'function' ? (t.name() || '') : '';
						if (tName.indexOf('_anchor') === -1) {
							setStageCursor('grab');
							hideHoverOutline();
						}
						return;
					}
					if (typeof cur.draggable === 'function' && cur.draggable()) {
						isDraggableTarget = true;
						matchedNode = cur;
						break;
					}
					cur = typeof cur.getParent === 'function' ? cur.getParent() : null;
				}
				if (isDraggableTarget) {
					setStageCursor('grab');
					if (matchedNode && matchedNode._izNodeId && matchedNode._izGetHoverBox) {
						showHoverOutline(matchedNode._izNodeId, matchedNode._izGetHoverBox());
					}
				} else {
					setStageCursor('default');
					hideHoverOutline();
				}
			});
			stage.on('mouseup touchend', function () {
				if (!isDraggingNode && state.editMode !== 'bg' && contentLayer) {
					const pos = stage.getPointerPosition();
					const hit = pos ? contentLayer.getIntersection(pos) : null;
					setStageCursor(hit ? 'grab' : 'default');
				}
			});
			stage.on('mouseleave', function () {
				if (!isDraggingNode) {
					setStageCursor('default');
					hideHoverOutline();
				}
			});
		} else {
			if (stage.width() !== stageW || stage.height() !== stageH) {
				stage.width(stageW);
				stage.height(stageH);
			}
			stage.listening(true);
			bgLayer.destroyChildren();
			contentLayer.destroyChildren();
			guideLayer.destroyChildren();
		}
		transformer = null;
		bgTransformer = null;
		hoverOutline = null;
		hoveredId = null;
		isDraggingNode = false;
		nodeMap = {};
	}

	function applySelectionToTransformer(id) {
		if (!transformer || !contentLayer || state.editMode === 'bg') return;
		if (id && hoveredId === id) hideHoverOutline();
		const target = id ? nodeMap[id] : null;
		if (!target) {
			transformer.nodes([]);
			transformer.visible(false);
			transformer.listening(false);
			return;
		}
		const isBoxNode = (id === '__qr__' || id === '__logo__');
		transformer.visible(true);
		transformer.listening(true);
		if (isBoxNode) {
			transformer.enabledAnchors(['top-left', 'top-right', 'bottom-left', 'bottom-right']);
			transformer.shouldOverdrawWholeArea(true);
			transformer.anchorSize(9);
		} else {
			transformer.enabledAnchors(['top-left', 'top-right', 'bottom-left', 'bottom-right', 'middle-left', 'middle-right']);
			transformer.shouldOverdrawWholeArea(false);
			transformer.anchorSize(7);
		}
		target.moveToTop();
		transformer.nodes([target]);
		const backShape = transformer.findOne('.back');
		if (backShape) {
			backShape.listening(isBoxNode);
		}
		transformer.moveToTop();
	}

	function selectNodeInPlace(id, skipPanelUpdate) {
		state.selectedId = id || null;
		applySelectionToTransformer(state.selectedId);
		if (contentLayer) contentLayer.batchDraw();
		updateCenterHButton();
		if (!skipPanelUpdate) {
			updateLineEditorPanel();
			const selItem = getSelectedElement();
			if (selItem && selItem.key) {
				const fieldEl = root.querySelector('[data-field="' + selItem.key + '"]');
				if (fieldEl) setActiveFieldBox(fieldEl.closest('.iz-cg-field'));
			}
		}
	}

	function saveQrBoxForActiveSide(qb) {
		if (!qb) return;
		const pos = { xMm: qb.xMm, yMm: qb.yMm, sizeMm: qb.sizeMm };
		if (state.activeSide === 'back') {
			state.qrBoxBack = qb;
			state.qrPosBack = pos;
			state.customQrBack = true;
		} else {
			state.qrBoxFront = qb;
			state.qrPosFront = pos;
			state.customQrFront = true;
		}
	}

	// =========================================================================
	// RENDEROWANIE PŁÓTNA KONVA.JS (1:1 Z PDF, STAŁA SCENA BEZ REBUILDÓW NA DRAG)
	// =========================================================================
	function renderStage(forceDesktopScale) {
		if (!el.konvaMount) return;
		if (state.editMode !== 'bg') state.editMode = 'edit';
		const d = getFormatDims();
		const isWork = (state.viewMode === 'work');
		const isBgMode = (state.editMode === 'bg');
		const oxMm = isWork ? BLEED_MM : 0;
		const oyMm = isWork ? BLEED_MM : 0;
		const stageWMm = isWork ? d.bleedW : d.trimW;
		const stageHMm = isWork ? d.bleedH : d.trimH;
		let pxPerMm = getPxPerMm();
		if (!forceDesktopScale) {
			const scrollEl = el.konvaMount.parentElement;
			if (window.innerWidth <= 960) {
				const availW = Math.max(220, Math.min(390, (scrollEl ? scrollEl.clientWidth : window.innerWidth - 40) - 10));
				pxPerMm = Math.min(availW / stageWMm, 168 / stageHMm);
			} else if (state.zoom <= 1 && scrollEl && scrollEl.clientWidth > 120) {
				const availDesktopW = Math.max(260, scrollEl.clientWidth - 38);
				pxPerMm = Math.min(pxPerMm, availDesktopW / stageWMm);
			}
		}
		const stageW = Math.round(stageWMm * pxPerMm);
		const stageH = Math.round(stageHMm * pxPerMm);
		stageMetrics = { pxPerMm: pxPerMm, oxMm: oxMm, oyMm: oyMm, stageW: stageW, stageH: stageH };

		if (el.dimBleed) el.dimBleed.textContent = d.bleedW + '×' + d.bleedH + ' mm';
		if (el.dimTrim) el.dimTrim.textContent = d.trimW + '×' + d.trimH + ' mm';
		if (el.legend) el.legend.hidden = !isWork;

		ensureStage(stageW, stageH);
		// Warstwa tła i kształtów dekoracyjnych nie przechwytuje zdarzeń myszy w trybie edycji elementów
		bgLayer.listening(isBgMode);
		bgLayer.hitGraphEnabled(isBgMode);
		contentLayer.listening(!isBgMode);
		contentLayer.hitGraphEnabled(!isBgMode);
		// Warstwa linii cięcia (TrimBox) i bezpiecznego marginesu 6 mm ZAWSZE nieprzechwytująca
		guideLayer.listening(false);
		guideLayer.hitGraphEnabled(false);

		const bgColor = state.activeSide === 'back' ? state.bgColorBack : state.bgColorFront;
		const accentColor = state.activeSide === 'back' ? state.accentBack : state.accentFront;
		const bgShape = state.activeSide === 'back' ? state.bgShapeBack : state.bgShapeFront;
		const accentBar = state.activeSide === 'back' ? state.accentBarBack : state.accentBarFront;
		const bgImgObj = getActiveBgObj();
		let bgBox = getActiveBgBox();
		if (bgImgObj && !bgBox) { bgBox = fitBgBoxCover(bgImgObj); setActiveBgBox(bgBox); }

		const bgFillRect = new Konva.Rect({
			x: 0, y: 0, width: stageW, height: stageH, fill: bgColor,
			listening: false, perfectDrawEnabled: false, shadowForStrokeEnabled: false
		});
		bgLayer.add(bgFillRect);

		// Kształty wektorowe szablonów (ze spadem 3 mm)
		if (!bgImgObj) {
			const vOpt = { listening: false, perfectDrawEnabled: false, shadowForStrokeEnabled: false };
			if (bgShape === 'split-left-42' || bgShape === 'split-left') {
				bgLayer.add(new Konva.Rect(Object.assign({ x: 0, y: 0, width: (oxMm + d.trimW * 0.42) * pxPerMm, height: stageH, fill: accentColor }, vOpt)));
			} else if (bgShape === 'split-right') {
				const sx0 = (oxMm + d.trimW * 0.60) * pxPerMm;
				bgLayer.add(new Konva.Rect(Object.assign({ x: sx0, y: 0, width: stageW - sx0, height: stageH, fill: accentColor }, vOpt)));
			} else if (bgShape === 'two-tone-card') {
				const sx0 = (oxMm + d.trimW * 0.50) * pxPerMm;
				bgLayer.add(new Konva.Rect(Object.assign({ x: sx0, y: 0, width: stageW - sx0, height: stageH, fill: accentColor }, vOpt)));
			} else if (bgShape === 'split-top-38' || bgShape === 'split-top') {
				bgLayer.add(new Konva.Rect(Object.assign({ x: 0, y: 0, width: stageW, height: (oyMm + d.trimH * 0.38) * pxPerMm, fill: accentColor }, vOpt)));
			} else if (bgShape === 'split-bottom') {
				const by0 = (oyMm + d.trimH * 0.64) * pxPerMm;
				bgLayer.add(new Konva.Rect(Object.assign({ x: 0, y: by0, width: stageW, height: stageH - by0, fill: accentColor }, vOpt)));
			} else if (bgShape === 'geo-corner') {
				const gx0 = (oxMm + d.trimW * 0.68) * pxPerMm;
				const gyBot = (oyMm + d.trimH * 0.38) * pxPerMm;
				bgLayer.add(new Konva.Line(Object.assign({ points: [gx0, 0, stageW, 0, stageW, gyBot, gx0 + 10 * pxPerMm, gyBot], closed: true, fill: accentColor }, vOpt)));
			} else if (bgShape === 'diagonal-split') {
				const dx0 = (oxMm + d.trimW * 0.72) * pxPerMm;
				const dx1 = (oxMm + d.trimW * 0.48) * pxPerMm;
				bgLayer.add(new Konva.Line(Object.assign({ points: [dx0, 0, stageW, 0, stageW, stageH, dx1, stageH], closed: true, fill: accentColor }, vOpt)));
			} else if (bgShape === 'chevron-side') {
				const cx0 = (oxMm + d.trimW * 0.76) * pxPerMm;
				const cx1 = (oxMm + d.trimW * 0.64) * pxPerMm;
				bgLayer.add(new Konva.Line(Object.assign({ points: [cx0, 0, stageW, 0, stageW, stageH, cx0, stageH, cx1, stageH * 0.5], closed: true, fill: accentColor }, vOpt)));
			} else if (bgShape === 'ribbon-corner') {
				const rx0 = (oxMm + d.trimW * 0.70) * pxPerMm;
				const rx1 = (oxMm + d.trimW * 0.84) * pxPerMm;
				const ry0 = (oyMm + d.trimH * 0.44) * pxPerMm;
				const ry1 = (oyMm + d.trimH * 0.22) * pxPerMm;
				bgLayer.add(new Konva.Line(Object.assign({ points: [rx0, 0, rx1, 0, stageW, ry1, stageW, ry0], closed: true, fill: accentColor }, vOpt)));
			} else if (bgShape === 'side-arc') {
				bgLayer.add(new Konva.Circle(Object.assign({ x: (oxMm + d.trimW + 4) * pxPerMm, y: (oyMm + d.trimH * 0.5) * pxPerMm, radius: 34 * pxPerMm, fill: mixHex(bgColor, accentColor, 0.24) }, vOpt)));
			} else if (bgShape === 'corner-circle') {
				bgLayer.add(new Konva.Circle(Object.assign({ x: (oxMm + d.trimW - 6) * pxPerMm, y: (oyMm + 6) * pxPerMm, radius: 22 * pxPerMm, fill: mixHex(bgColor, accentColor, 0.28) }, vOpt)));
			} else if (bgShape === 'center-badge') {
				bgLayer.add(new Konva.Circle(Object.assign({ x: (oxMm + d.trimW * 0.5) * pxPerMm, y: (oyMm + d.trimH * 0.5) * pxPerMm, radius: 18 * pxPerMm, fill: mixHex(bgColor, accentColor, 0.18) }, vOpt)));
			} else if (bgShape === 'accent-pill') {
				bgLayer.add(new Konva.Rect(Object.assign({ x: (oxMm + d.trimW * 0.58) * pxPerMm, y: (oyMm + 6) * pxPerMm, width: (d.trimW * 0.36) * pxPerMm, height: (d.trimH - 12) * pxPerMm, cornerRadius: 6 * pxPerMm, fill: mixHex(bgColor, accentColor, 0.18) }, vOpt)));
			} else if (bgShape === 'soft-pill') {
				const px0 = (oxMm + d.trimW * 0.62) * pxPerMm;
				const pyTop = (oyMm + d.trimH * 0.25) * pxPerMm;
				bgLayer.add(new Konva.Rect(Object.assign({ x: px0, y: pyTop, width: stageW - px0, height: stageH - pyTop, fill: mixHex(bgColor, accentColor, 0.16) }, vOpt)));
			} else if (bgShape === 'left-pillar' || bgShape === 'left-strip') {
				bgLayer.add(new Konva.Rect(Object.assign({ x: 0, y: 0, width: (oxMm + (bgShape === 'left-pillar' ? 10.0 : 4.2)) * pxPerMm, height: stageH, fill: accentColor }, vOpt)));
			} else if (bgShape === 'right-strip') {
				const rx0 = (oxMm + d.trimW - 4.2) * pxPerMm;
				bgLayer.add(new Konva.Rect(Object.assign({ x: rx0, y: 0, width: stageW - rx0, height: stageH, fill: accentColor }, vOpt)));
			} else if (bgShape === 'top-strip') {
				bgLayer.add(new Konva.Rect(Object.assign({ x: 0, y: 0, width: stageW, height: (oyMm + 6.0) * pxPerMm, fill: accentColor }, vOpt)));
			} else if (bgShape === 'bottom-strip' || accentBar === 'bottom-strip') {
				bgLayer.add(new Konva.Rect(Object.assign({ x: 0, y: stageH - (oyMm + 3.8) * pxPerMm, width: stageW, height: (oyMm + 3.8) * pxPerMm, fill: accentColor }, vOpt)));
			} else if (bgShape === 'double-frame') {
				bgLayer.add(new Konva.Rect(Object.assign({ x: (oxMm + 4) * pxPerMm, y: (oyMm + 4) * pxPerMm, width: (d.trimW - 8) * pxPerMm, height: (d.trimH - 8) * pxPerMm, stroke: accentColor, strokeWidth: 1.3 }, vOpt)));
				bgLayer.add(new Konva.Rect(Object.assign({ x: (oxMm + 5.3) * pxPerMm, y: (oyMm + 5.3) * pxPerMm, width: (d.trimW - 10.6) * pxPerMm, height: (d.trimH - 10.6) * pxPerMm, stroke: accentColor, strokeWidth: 0.8 }, vOpt)));
			} else if (bgShape === 'corner-brackets') {
				const xL = (oxMm + 4) * pxPerMm, xR = (oxMm + d.trimW - 4) * pxPerMm;
				const yT = (oyMm + 4) * pxPerMm, yB = (oyMm + d.trimH - 4) * pxPerMm, bl = 7.5 * pxPerMm;
				bgLayer.add(new Konva.Line(Object.assign({ points: [xL, yT + bl, xL, yT, xL + bl, yT], stroke: accentColor, strokeWidth: 1.4 }, vOpt)));
				bgLayer.add(new Konva.Line(Object.assign({ points: [xR - bl, yT, xR, yT, xR, yT + bl], stroke: accentColor, strokeWidth: 1.4 }, vOpt)));
				bgLayer.add(new Konva.Line(Object.assign({ points: [xL, yB - bl, xL, yB, xL + bl, yB], stroke: accentColor, strokeWidth: 1.4 }, vOpt)));
				bgLayer.add(new Konva.Line(Object.assign({ points: [xR - bl, yB, xR, yB, xR, yB - bl], stroke: accentColor, strokeWidth: 1.4 }, vOpt)));
			}
		}

		if (state.frameInsetMm >= 2) {
			const fi = state.frameInsetMm;
			bgLayer.add(new Konva.Rect({
				x: (oxMm + fi) * pxPerMm, y: (oyMm + fi) * pxPerMm,
				width: (d.trimW - 2 * fi) * pxPerMm, height: (d.trimH - 2 * fi) * pxPerMm,
				stroke: accentColor, strokeWidth: 1.2, listening: false, perfectDrawEnabled: false
			}));
		}

		if (state.activeSide === 'front' && state.vDividerXFront > 0) {
			const vx = (oxMm + state.vDividerXFront) * pxPerMm;
			bgLayer.add(new Konva.Line({
				points: [vx, (oyMm + SAFE_MARGIN_MM) * pxPerMm, vx, stageH - (oyMm + SAFE_MARGIN_MM) * pxPerMm],
				stroke: accentColor, strokeWidth: 1, listening: false, perfectDrawEnabled: false
			}));
		}

		const dividerY = state.activeSide === 'back' ? state.dividerYBack : state.dividerYFront;
		if (dividerY > 0) {
			const x0 = (oxMm + SAFE_MARGIN_MM) * pxPerMm, x1 = stageW - (oxMm + SAFE_MARGIN_MM) * pxPerMm;
			const dy = (oyMm + dividerY) * pxPerMm;
			bgLayer.add(new Konva.Line({ points: [x0, dy, x1, dy], stroke: accentColor, strokeWidth: 1, listening: false, perfectDrawEnabled: false }));
			if (state.activeSide === 'front' && state.doubleDividerFront) {
				bgLayer.add(new Konva.Line({ points: [x0, dy + 1 * pxPerMm, x1, dy + 1 * pxPerMm], stroke: accentColor, strokeWidth: 0.7, listening: false, perfectDrawEnabled: false }));
			}
		}

		if (bgImgObj && bgBox) {
			const xOff = (oxMm - BLEED_MM) * pxPerMm, yOff = (oyMm - BLEED_MM) * pxPerMm;
			const isBgFlipped = state.activeSide === 'back' ? !!state.bgFlipXBack : !!state.bgFlipXFront;
			const bgWPx = bgBox.wMm * pxPerMm, bgHPx = bgBox.hMm * pxPerMm;
			const bgNode = new Konva.Image({
				x: xOff + bgBox.xMm * pxPerMm, y: yOff + bgBox.yMm * pxPerMm,
				width: bgWPx, height: bgHPx,
				offsetX: isBgFlipped ? bgWPx : 0,
				scaleX: isBgFlipped ? -1 : 1,
				image: bgImgObj, draggable: isBgMode, listening: isBgMode, perfectDrawEnabled: false
			});
			if (isBgMode) {
				const syncBgBox = function () {
					const sx = Math.abs(bgNode.scaleX()), sy = Math.abs(bgNode.scaleY());
					bgBox.xMm = +((bgNode.x() - xOff) / pxPerMm).toFixed(2);
					bgBox.yMm = +((bgNode.y() - yOff) / pxPerMm).toFixed(2);
					bgBox.wMm = +(Math.max(10, (bgNode.width() * sx) / pxPerMm)).toFixed(2);
					bgBox.hMm = +(Math.max(10, (bgNode.height() * sy) / pxPerMm)).toFixed(2);
					const nw = bgBox.wMm * pxPerMm, nh = bgBox.hMm * pxPerMm;
					bgNode.width(nw); bgNode.height(nh);
					bgNode.offsetX(isBgFlipped ? nw : 0);
					bgNode.scaleX(isBgFlipped ? -1 : 1); bgNode.scaleY(1);
					if (state.activeSide === 'back') state.bgCustomCroppedBack = true; else state.bgCustomCroppedFront = true;
				};
				bgNode.on('mouseenter', function () { if (!isDraggingNode) setStageCursor('grab'); });
				bgNode.on('mouseleave', function () { if (!isDraggingNode) setStageCursor('default'); });
				bgNode.on('dragstart', function () { isDraggingNode = true; setStageCursor('grabbing'); pushUndoSnapshot(); });
				bgNode.on('transformstart', function () { pushUndoSnapshot(); });
				bgNode.on('dragmove', function () { bgLayer.batchDraw(); });
				bgNode.on('dragend', function () { isDraggingNode = false; setStageCursor('grab'); syncBgBox(); bgLayer.batchDraw(); });
				bgNode.on('transformend', function () { syncBgBox(); bgLayer.batchDraw(); });
			}
			bgLayer.add(bgNode);
			if (isBgMode) {
				bgTransformer = new Konva.Transformer({
					nodes: [bgNode], keepRatio: true, rotateEnabled: false, flipEnabled: false,
					borderStroke: '#00A8B5', anchorStroke: '#00A8B5', anchorFill: '#FFFFFF', anchorSize: 9
				});
				bgLayer.add(bgTransformer);
			}
		}

		// 1. Teksty (warstwa bazowa elementów — bez przebudowy sceny podczas dragmove/dragend)
		getActiveElements().forEach(function (item) {
			const txtStr = (item.text || '').trim();
			if (!txtStr) return;
			const fontPx = item.fontSizePt * PT_TO_MM * pxPerMm;
			const boxW = item.maxWMm * pxPerMm;
			const hasIcon = (item.iconType && item.iconType !== 'none' && item.iconStyle && item.iconStyle !== 'none');
			const iconSizePx = fontPx * 0.82;
			const gapPx = 1.6 * pxPerMm;
			const iconGap = hasIcon ? (iconSizePx + gapPx) : 0;

			const grp = new Konva.Group({
				x: (oxMm + item.xMm) * pxPerMm,
				y: (oyMm + item.yMm) * pxPerMm,
				draggable: !isBgMode,
				listening: !isBgMode,
				name: 'iz-text-group'
			});

			const availTextW = Math.max(14, boxW - iconGap);
			const textNode = new Konva.Text({
				text: txtStr, fontFamily: item.fontFamily || 'Montserrat', fontSize: fontPx,
				fontStyle: item.bold ? 'bold' : 'normal', fill: item.color || '#0F172A',
				width: availTextW, wrap: 'word', lineHeight: 1.25, align: item.align || 'left',
				listening: !isBgMode, perfectDrawEnabled: false, shadowForStrokeEnabled: false
			});
			let measuredLineW = 0;
			if (Array.isArray(textNode.textArr) && textNode.textArr.length) {
				measuredLineW = textNode.textArr.reduce(function (mx, ln) { return Math.max(mx, ln.width || 0); }, 0);
			}
			if ((!measuredLineW || measuredLineW < 8) && typeof textNode.getTextWidth === 'function') {
				measuredLineW = textNode.getTextWidth() || 0;
			}
			if (!measuredLineW || measuredLineW < 8) {
				measuredLineW = availTextW;
			}
			measuredLineW = Math.min(availTextW, Math.max(8, measuredLineW));

			const tightTextW = Math.min(availTextW, Math.max(14, Math.ceil(measuredLineW + 4)));
			let textX = iconGap;
			let iconCx = iconSizePx * 0.5;
			if (hasIcon) {
				if (item.align === 'center') {
					const startX = Math.max(0, (boxW - (iconGap + measuredLineW)) / 2);
					iconCx = startX + iconSizePx * 0.5;
					textX = startX + iconGap;
					textNode.align('left');
				} else if (item.align === 'right') {
					const startX = Math.max(0, boxW - measuredLineW - iconGap);
					iconCx = startX + iconSizePx * 0.5;
					textX = Math.max(iconGap, boxW - measuredLineW);
					textNode.align('left');
				}
			} else if (item.align === 'right') {
				textX = Math.max(0, boxW - measuredLineW);
				textNode.align('left');
			} else if (item.align === 'center') {
				textX = Math.max(0, (boxW - measuredLineW) / 2);
				textNode.align('left');
			}
			textNode.width(tightTextW);
			textNode.x(textX);
			textNode.y(0);

			const visOffsetX = hasIcon ? Math.min(textX - iconGap, iconCx - Math.max(iconSizePx * 0.58, fontPx * 0.45)) : textX;
			const visW = Math.max(18, (textX + tightTextW) - visOffsetX);
			const visH = Math.max(12, textNode.height(), fontPx * 1.25);

			const textHitBox = new Konva.Rect({
				x: visOffsetX,
				y: 0,
				width: visW,
				height: visH,
				fill: 'rgba(255,255,255,0.01)',
				listening: !isBgMode,
				perfectDrawEnabled: false,
				shadowForStrokeEnabled: false,
				name: 'iz-text-hit'
			});
			grp.add(textHitBox);
			if (hasIcon) grp.add(createKonvaIconGroup(item.iconType, item.iconStyle, iconCx, fontPx * 0.52, fontPx * 0.36, item.color || '#0F172A', bgColor, !isBgMode));
			grp.add(textNode);
			contentLayer.add(grp);

			grp._izHitBox = function () {
				return {
					x: grp.x() + visOffsetX * grp.scaleX(),
					y: grp.y(),
					width: visW * grp.scaleX(),
					height: visH * grp.scaleY()
				};
			};
			bindInteractiveNode(grp, item.id, function () {
				return {
					x: grp.x() + visOffsetX - 2,
					y: grp.y() - 2,
					width: visW + 4,
					height: visH + 4
				};
			});
			grp.on('transformstart', function () { pushUndoSnapshot(); });
			grp.on('dragmove', function () {
				contentLayer.batchDraw();
			});
			grp.on('dragend', function () {
				isDraggingNode = false;
				setStageCursor('grab');
				if (item.align !== 'left') {
					item.xMm = +(((grp.x() + visOffsetX) / pxPerMm) - oxMm).toFixed(2);
					item.maxWMm = Math.max(20, Math.min(d.trimW - 4, +((visW / pxPerMm) + 2).toFixed(2)));
					item.align = 'left';
				} else {
					item.xMm = +((grp.x() / pxPerMm) - oxMm).toFixed(2);
				}
				item.yMm = +((grp.y() / pxPerMm) - oyMm).toFixed(2);
				item.customPosition = true;
				if (item.key) {
					state.fieldOverrides[state.activeSide][item.key] = Object.assign(
						{},
						state.fieldOverrides[state.activeSide][item.key] || {},
						{ customPosition: true, xMm: item.xMm, yMm: item.yMm, align: item.align, maxWMm: item.maxWMm }
					);
				}
				updateLineEditorPanel();
				const selFieldEl = item.key ? root.querySelector('[data-field="' + item.key + '"]') : null;
				if (selFieldEl) setActiveFieldBox(selFieldEl.closest('.iz-cg-field'));
				contentLayer.batchDraw();
				debouncedSaveFormToStorage();
			});
			grp.on('transformend', function () {
				const sx = grp.scaleX(), sy = grp.scaleY();
				if (item.align !== 'left') {
					item.xMm = +(((grp.x() + visOffsetX * sx) / pxPerMm) - oxMm).toFixed(2);
					item.align = 'left';
					item.maxWMm = Math.max(16, Math.min(84, +((visW * sx) / pxPerMm + 2).toFixed(2)));
				} else {
					item.xMm = +((grp.x() / pxPerMm) - oxMm).toFixed(2);
					item.maxWMm = Math.max(16, Math.min(84, +(item.maxWMm * sx).toFixed(2)));
				}
				item.yMm = +((grp.y() / pxPerMm) - oyMm).toFixed(2);
				if (Math.abs(sy - 1) > 0.02) {
					item.fontSizePt = Math.max(5, Math.min(32, +(item.fontSizePt * sy).toFixed(1)));
				}
				item.customPosition = true;
				if (item.key) {
					state.fieldOverrides[state.activeSide][item.key] = Object.assign(
						{},
						state.fieldOverrides[state.activeSide][item.key] || {},
						{ customPosition: true, xMm: item.xMm, yMm: item.yMm, align: item.align, maxWMm: item.maxWMm, fontSizePt: item.fontSizePt }
					);
				}
				grp.scaleX(1); grp.scaleY(1);
				updateLineEditorPanel();
				renderStage();
				debouncedSaveFormToStorage();
			});
			nodeMap[item.id] = grp;
		});

		// 2. Logo (ponad tekstami)
		const activeLogoImg = (state.activeSide === 'back')
			? (state.logoBackMode === 'none' ? null : (state.logoBackMode === 'custom' ? state.logoBackImg : state.logoImg))
			: state.logoImg;
		if (activeLogoImg) {
			const lb = state.activeSide === 'back' ? state.logoBoxBack : state.logoBoxFront;
			const logoNode = new Konva.Image({
				x: (oxMm + lb.xMm) * pxPerMm, y: (oyMm + lb.yMm) * pxPerMm,
				width: lb.wMm * pxPerMm, height: lb.hMm * pxPerMm,
				image: activeLogoImg, draggable: !isBgMode, listening: !isBgMode, perfectDrawEnabled: false
			});
			logoNode._izHitBox = function () {
				return {
					x: logoNode.x(),
					y: logoNode.y(),
					width: logoNode.width() * logoNode.scaleX(),
					height: logoNode.height() * logoNode.scaleY()
				};
			};
			bindInteractiveNode(logoNode, '__logo__', function () {
				return {
					x: logoNode.x() - 2,
					y: logoNode.y() - 2,
					width: logoNode.width() + 4,
					height: logoNode.height() + 4
				};
			});
			logoNode.on('transformstart', function () { pushUndoSnapshot(); });
			const syncLogoBox = function () {
				const sx = logoNode.scaleX(), sy = logoNode.scaleY();
				lb.xMm = +((logoNode.x() / pxPerMm) - oxMm).toFixed(2);
				lb.yMm = +((logoNode.y() / pxPerMm) - oyMm).toFixed(2);
				lb.wMm = +(Math.max(4, (logoNode.width() * sx) / pxPerMm)).toFixed(2);
				lb.hMm = +(Math.max(4, (logoNode.height() * sy) / pxPerMm)).toFixed(2);
				logoNode.width(lb.wMm * pxPerMm); logoNode.height(lb.hMm * pxPerMm);
				logoNode.scaleX(1); logoNode.scaleY(1);
			};
			logoNode.on('dragmove', function () { contentLayer.batchDraw(); });
			logoNode.on('dragend', function () {
				isDraggingNode = false;
				setStageCursor('grab');
				syncLogoBox();
				if (state.activeSide === 'back') state.customLogoBack = true; else state.customLogoFront = true;
				updateLineEditorPanel();
				contentLayer.batchDraw();
			});
			logoNode.on('transformend', function () {
				syncLogoBox();
				if (state.activeSide === 'back') state.customLogoBack = true; else state.customLogoFront = true;
				checkLogoDpiWarning();
				contentLayer.batchDraw();
			});
			contentLayer.add(logoNode);
			nodeMap['__logo__'] = logoNode;
		}

		// 3. Kod QR — ZAWSZE powyżej tła i tekstów, a bezpośrednio pod Konva.Transformer (1 lekki Shape + prostokąt tła/trafienia)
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
				draggable: !isBgMode,
				listening: !isBgMode,
				name: 'iz-qr-group'
			});

			const qrBgHitRect = new Konva.Rect({
				x: 0, y: 0, width: qrPx, height: qrPx,
				fill: qb.bgType === 'white' ? '#FFFFFF' : 'rgba(255,255,255,0.01)',
				listening: !isBgMode,
				perfectDrawEnabled: false,
				shadowForStrokeEnabled: false,
				name: 'iz-qr-hit'
			});
			qrGrp.add(qrBgHitRect);

			const qrModulesShape = new Konva.Shape({
				x: 0, y: 0, width: qrPx, height: qrPx,
				listening: false,
				perfectDrawEnabled: false,
				shadowForStrokeEnabled: false,
				sceneFunc: function (ctx) {
					ctx.fillStyle = qb.color || '#000000';
					ctx.beginPath();
					for (let r = 0; r < nMod; r++) {
						const rowStr = qb.modules[r] || '';
						let c = 0;
						while (c < nMod) {
							if (rowStr[c] === '1') {
								let run = 1;
								while (c + run < nMod && rowStr[c + run] === '1') run++;
								ctx.rect((quiet + c) * cellPx, (quiet + r) * cellPx, run * cellPx + 0.12, cellPx + 0.12);
								c += run;
							} else {
								c++;
							}
						}
					}
					ctx.fill();
				}
			});
			qrGrp.add(qrModulesShape);

			qrGrp._izHitBox = function () {
				return {
					x: qrGrp.x(),
					y: qrGrp.y(),
					width: qrPx * qrGrp.scaleX(),
					height: qrPx * qrGrp.scaleY()
				};
			};
			bindInteractiveNode(qrGrp, '__qr__', function () {
				return {
					x: qrGrp.x() - 2,
					y: qrGrp.y() - 2,
					width: qrPx + 4,
					height: qrPx + 4
				};
			});
			qrGrp.on('transformstart', function () { pushUndoSnapshot(); });
			qrGrp.on('dragmove', function () {
				contentLayer.batchDraw();
			});
			qrGrp.on('dragend', function () {
				isDraggingNode = false;
				setStageCursor('grab');
				qb.xMm = +((qrGrp.x() / pxPerMm) - oxMm).toFixed(2);
				qb.yMm = +((qrGrp.y() / pxPerMm) - oyMm).toFixed(2);
				saveQrBoxForActiveSide(qb);
				updateLineEditorPanel();
				contentLayer.batchDraw();
				debouncedSaveFormToStorage();
			});
			qrGrp.on('transformend', function () {
				const avgScale = (Math.abs(qrGrp.scaleX()) + Math.abs(qrGrp.scaleY())) / 2;
				qb.xMm = +((qrGrp.x() / pxPerMm) - oxMm).toFixed(2);
				qb.yMm = +((qrGrp.y() / pxPerMm) - oyMm).toFixed(2);
				qb.sizeMm = +(Math.max(10, Math.min(38, qb.sizeMm * avgScale))).toFixed(2);
				state.qrSizeMm = Math.max(12, Math.min(35, Math.round(qb.sizeMm * 2) / 2));
				syncQrSizeSliderForActiveSide();
				saveQrBoxForActiveSide(qb);
				qrGrp.scaleX(1); qrGrp.scaleY(1);
				renderStage();
				debouncedSaveFormToStorage();
			});

			contentLayer.add(qrGrp);
			nodeMap['__qr__'] = qrGrp;
		}

		const hoverStroke = (Math.abs(hexLuminance(bgColor) - hexLuminance('#00A8B5')) < 0.14) ? '#FFFFFF' : '#00A8B5';
		hoverOutline = new Konva.Rect({
			x: 0,
			y: 0,
			width: 10,
			height: 10,
			stroke: hoverStroke,
			strokeWidth: 1.25,
			dash: [4, 3],
			cornerRadius: 2,
			opacity: 0.92,
			visible: false,
			listening: false,
			perfectDrawEnabled: false,
			shadowForStrokeEnabled: false
		});
		contentLayer.add(hoverOutline);

		// 4. Pojedynczy wspólny Transformer na samym szczycie contentLayer (domyślnie ukryty i nieprzechwytujący)
		transformer = new Konva.Transformer({
			nodes: [],
			visible: false,
			listening: false,
			shouldOverdrawWholeArea: false,
			keepRatio: true,
			rotateEnabled: false,
			borderStroke: '#00A8B5',
			anchorStroke: '#00A8B5',
			anchorFill: '#FFFFFF',
			anchorSize: 8,
			ignoreStroke: true,
			padding: 0
		});
		contentLayer.add(transformer);
		if (!isBgMode && state.selectedId && nodeMap[state.selectedId]) {
			applySelectionToTransformer(state.selectedId);
		}

		if (isWork) {
			guideLayer.add(new Konva.Rect({ x: BLEED_MM * pxPerMm, y: BLEED_MM * pxPerMm, width: d.trimW * pxPerMm, height: d.trimH * pxPerMm, stroke: '#EF4444', strokeWidth: 1, listening: false, perfectDrawEnabled: false }));
		}

		bgLayer.setZIndex(0);
		contentLayer.setZIndex(1);
		guideLayer.setZIndex(2);

		if (guideLayer && guideLayer.getCanvas && guideLayer.getCanvas()._canvas) {
			guideLayer.getCanvas()._canvas.style.pointerEvents = 'none';
		}
		if (bgLayer && bgLayer.getCanvas && bgLayer.getCanvas()._canvas) {
			bgLayer.getCanvas()._canvas.style.pointerEvents = isBgMode ? 'auto' : 'none';
		}
		if (contentLayer && contentLayer.getCanvas && contentLayer.getCanvas()._canvas) {
			contentLayer.getCanvas()._canvas.style.pointerEvents = isBgMode ? 'none' : 'auto';
		}

		if (stage.container()) stage.container().style.pointerEvents = 'auto';
		if (stage.content) stage.content.style.pointerEvents = 'auto';

		bgLayer.draw();
		contentLayer.draw();
		if (!isBgMode) {
			contentLayer.drawHit();
			contentLayer.batchDraw();
		}
		guideLayer.draw();
		updateCenterHButton();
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
		return Promise.race([Promise.all(jobs), new Promise(function (resolve) { setTimeout(resolve, 1200); })]);
	}

	// =========================================================================
	// ZDARZENIA FORMULARZA
	// =========================================================================
	if (el.catSelect) el.catSelect.addEventListener('change', function () {
		state.activeCat = el.catSelect.value || 'all';
		renderTemplateGallery();
	});
	if (el.styleSelect) el.styleSelect.addEventListener('change', function () {
		state.activeStyle = el.styleSelect.value || 'all';
		renderTemplateFilters();
		renderTemplateGallery();
	});
	if (el.toggleAllIconsBtn) el.toggleAllIconsBtn.addEventListener('click', toggleAllContactIcons);
	if (el.undoBtn) el.undoBtn.addEventListener('click', performUndo);
	if (el.centerHBtn) el.centerHBtn.addEventListener('click', centerSelectedHorizontally);
	document.addEventListener('keydown', function (ev) {
		if (!(ev.ctrlKey || ev.metaKey) || ev.shiftKey || ev.altKey) return;
		if (String(ev.key || '').toLowerCase() !== 'z') return;
		const tag = ev.target && ev.target.tagName ? ev.target.tagName.toUpperCase() : '';
		if (tag === 'INPUT' || tag === 'TEXTAREA' || (ev.target && ev.target.isContentEditable)) return;
		if (undoStack.length > 0) {
			ev.preventDefault();
			performUndo();
		}
	});

	root.querySelectorAll('input[name="iz_cg_format"]').forEach(function (radio) {
		radio.addEventListener('change', function () {
			state.format = radio.value === '85x55' ? '85x55' : '90x50';
			root.querySelectorAll('input[name="iz_cg_format"]').forEach(function (r) { r.closest('.iz-cg-radio-pill').classList.toggle('is-active', r.checked); });
			if (state.bgImageFrontObj) state.bgBoxFront = fitBgBoxCover(state.bgImageFrontObj);
			if (state.bgImageBackObj) state.bgBoxBack = fitBgBoxCover(state.bgImageBackObj);
			saveFormToStorage();
			applyActiveTemplate(true);
		});
	});

	root.querySelectorAll('input[name="iz_cg_sides"]').forEach(function (radio) {
		radio.addEventListener('change', function () {
			state.sides = radio.value === 'double' ? 'double' : 'single';
			root.querySelectorAll('input[name="iz_cg_sides"]').forEach(function (r) { r.closest('.iz-cg-radio-pill').classList.toggle('is-active', r.checked); });
			if (el.backFieldsWrap) el.backFieldsWrap.hidden = (state.sides !== 'double');
			if (el.tabBack) el.tabBack.hidden = (state.sides !== 'double');
			if (state.sides === 'single' && state.activeSide === 'back') {
				state.activeSide = 'front';
				root.querySelectorAll('.iz-cg-side-tab').forEach(function (t) { t.classList.toggle('is-active', t.getAttribute('data-side') === 'front'); });
			}
			syncBackLogoControls();
			debouncedSaveFormToStorage();
			applyActiveTemplate(true, true);
		});
	});

	function switchActiveSide(side) {
		const target = (side === 'back' && state.sides === 'double') ? 'back' : 'front';
		if (state.activeSide !== target) {
			state.activeSide = target;
			root.querySelectorAll('.iz-cg-side-tab').forEach(function (t) { t.classList.toggle('is-active', t.getAttribute('data-side') === target); });
			if (el.bgColorInput) el.bgColorInput.value = target === 'back' ? state.bgColorBack : state.bgColorFront;
			if (el.bgTools) el.bgTools.hidden = !getActiveBgObj();
			syncBgFlipButton();
			syncAccentColorControl();
			syncQrSizeSliderForActiveSide();
			checkLogoDpiWarning();
			return true;
		}
		return false;
	}

	function selectFieldOnCanvas(fieldKey) {
		const sideChanged = switchActiveSide('front');
		const found = state.elementsFront.find(function (x) { return x.key === fieldKey; });
		const nextId = found ? found.id : null;
		if (sideChanged) {
			state.selectedId = nextId;
			updateLineEditorPanel();
			renderStage();
		} else {
			selectNodeInPlace(nextId);
		}
	}

	root.querySelectorAll('input[data-field], textarea[data-field]').forEach(function (inp) {
		const fieldKey = inp.getAttribute('data-field');
		inp.addEventListener('focus', function () {
			// Kliknięcie w pole z nietkniętym tekstem przykładowym czyści je automatycznie
			const sampleVal = String(SAMPLE_FIELDS[fieldKey] || '').trim();
			if (sampleVal !== '' && String(inp.value || '').trim() === sampleVal) {
				inp.setAttribute('data-iz-prev-sample', sampleVal);
				inp.value = '';
				fieldsData[fieldKey] = '';
				autoResizeTextarea(inp);
				switchActiveSide('front');
				debouncedSaveFormToStorage();
				applyActiveTemplate(true, true);
				return;
			}
			selectFieldOnCanvas(fieldKey);
		});
		inp.addEventListener('input', function () {
			fieldsData[fieldKey] = inp.value;
			autoResizeTextarea(inp);
			switchActiveSide('front');
			debouncedSaveFormToStorage();
			const existing = state.elementsFront.find(function (x) { return x.key === fieldKey; });
			if (existing) state.selectedId = existing.id;
			applyActiveTemplate(true, true);
			const found = state.elementsFront.find(function (x) { return x.key === fieldKey; });
			if (found && state.selectedId !== found.id) {
				selectNodeInPlace(found.id);
			}
		});
	});

	let activeConfirmPopover = null;
	let activeConfirmAnchor = null;

	function closeConfirmPopover() {
		if (activeConfirmPopover && activeConfirmPopover.parentNode) {
			activeConfirmPopover.parentNode.removeChild(activeConfirmPopover);
		}
		activeConfirmPopover = null;
		activeConfirmAnchor = null;
		document.removeEventListener('mousedown', onPopoverOutsidePointer, true);
		document.removeEventListener('keydown', onPopoverKeydown, true);
	}

	function onPopoverOutsidePointer(ev) {
		if (!activeConfirmPopover) return;
		if (activeConfirmPopover.contains(ev.target)) return;
		if (activeConfirmAnchor && activeConfirmAnchor.contains(ev.target)) return;
		closeConfirmPopover();
	}

	function onPopoverKeydown(ev) {
		if (ev.key === 'Escape') {
			ev.preventDefault();
			closeConfirmPopover();
		}
	}

	function showConfirmPopover(anchorBtn, message, confirmLabel, onConfirm) {
		if (!anchorBtn) {
			if (typeof onConfirm === 'function') onConfirm();
			return;
		}
		if (activeConfirmPopover && activeConfirmAnchor === anchorBtn) {
			closeConfirmPopover();
			return;
		}
		closeConfirmPopover();

		const pop = document.createElement('div');
		pop.className = 'iz-cg-confirm-popover';
		pop.setAttribute('role', 'dialog');
		pop.setAttribute('aria-modal', 'false');

		const msgEl = document.createElement('div');
		msgEl.className = 'iz-cg-confirm-popover__msg';
		msgEl.textContent = message;

		const actionsEl = document.createElement('div');
		actionsEl.className = 'iz-cg-confirm-popover__actions';

		const yesBtn = document.createElement('button');
		yesBtn.type = 'button';
		yesBtn.className = 'iz-cg-confirm-popover__btn iz-cg-confirm-popover__btn--confirm';
		yesBtn.textContent = confirmLabel;
		yesBtn.addEventListener('click', function () {
			closeConfirmPopover();
			if (typeof onConfirm === 'function') onConfirm();
		});

		const cancelBtn = document.createElement('button');
		cancelBtn.type = 'button';
		cancelBtn.className = 'iz-cg-confirm-popover__btn iz-cg-confirm-popover__btn--cancel';
		cancelBtn.textContent = 'Anuluj';
		cancelBtn.addEventListener('click', closeConfirmPopover);

		actionsEl.appendChild(yesBtn);
		actionsEl.appendChild(cancelBtn);
		pop.appendChild(msgEl);
		pop.appendChild(actionsEl);

		pop.style.visibility = 'hidden';
		root.appendChild(pop);

		const rootRect = root.getBoundingClientRect();
		const btnRect = anchorBtn.getBoundingClientRect();
		const popW = pop.offsetWidth || 220;
		const popH = pop.offsetHeight || 76;
		const btnCenterX = (btnRect.left - rootRect.left) + (btnRect.width / 2);
		const maxLeft = Math.max(8, (root.clientWidth || rootRect.width) - popW - 8);
		const left = Math.max(8, Math.min(maxLeft, btnCenterX - (popW / 2)));
		const arrowX = Math.max(14, Math.min(popW - 14, btnCenterX - left));

		const openAbove = (btnRect.bottom + popH + 14 > window.innerHeight) && (btnRect.top - popH - 14 > 0);
		const top = openAbove
			? ((btnRect.top - rootRect.top) - popH - 8)
			: ((btnRect.bottom - rootRect.top) + 8);

		pop.classList.toggle('is-above', openAbove);
		pop.style.left = Math.round(left) + 'px';
		pop.style.top = Math.round(top) + 'px';
		pop.style.setProperty('--iz-pop-arrow-x', Math.round(arrowX) + 'px');
		pop.style.visibility = 'visible';

		activeConfirmPopover = pop;
		activeConfirmAnchor = anchorBtn;
		document.addEventListener('mousedown', onPopoverOutsidePointer, true);
		document.addEventListener('keydown', onPopoverKeydown, true);
	}

	function hasCustomTextData() {
		const keys = Object.keys(SAMPLE_FIELDS);
		for (let i = 0; i < keys.length; i++) {
			const k = keys[i];
			const inp = root.querySelector('[data-field="' + k + '"]');
			const cur = String(inp ? inp.value : (fieldsData[k] || '')).trim();
			const def = String(SAMPLE_FIELDS[k] || '').trim();
			if (cur !== '' && cur !== def) return true;
		}
		if (state.sides === 'double') {
			const bh = String(el.backHeadline ? el.backHeadline.value : (state.backHeadline || '')).trim();
			if (bh !== '' && bh !== 'Nasza oferta') return true;
		}
		if (state.elementsFront.some(function (it) { return it && it.customAdded && String(it.text || '').trim() !== ''; })) return true;
		return false;
	}

	if (el.clearFieldsBtn) el.clearFieldsBtn.addEventListener('click', function () {
		const doClear = function () {
			Object.keys(fieldsData).forEach(function (k) { fieldsData[k] = ''; });
			syncInputsFromState(); saveFormToStorage(); applyActiveTemplate(true);
		};
		if (!hasCustomTextData()) {
			doClear();
			return;
		}
		showConfirmPopover(el.clearFieldsBtn, 'Usunąć wpisane dane?', 'Tak, usuń', doClear);
	});
	if (el.restoreFieldsBtn) el.restoreFieldsBtn.addEventListener('click', function () {
		const doRestore = function () {
			Object.assign(fieldsData, SAMPLE_FIELDS);
			syncInputsFromState(); saveFormToStorage(); applyActiveTemplate(true);
		};
		if (!hasCustomTextData()) {
			doRestore();
			return;
		}
		showConfirmPopover(el.restoreFieldsBtn, 'Nadpisać wpisane dane?', 'Tak, przywróć', doRestore);
	});
	if (el.backMode) el.backMode.addEventListener('change', function () {
		state.backMode = el.backMode.value === 'offer' ? 'offer' : 'center-brand';
		if (el.backOfferFields) el.backOfferFields.hidden = (state.backMode !== 'offer');
		saveFormToStorage(); applyActiveTemplate(true);
	});
	if (el.backHeadline) {
		el.backHeadline.addEventListener('focus', function () { if (switchActiveSide('back')) renderStage(); });
		el.backHeadline.addEventListener('input', function () { state.backHeadline = el.backHeadline.value; switchActiveSide('back'); debouncedSaveFormToStorage(); applyActiveTemplate(true, true); });
	}
	if (el.backOffer) {
		el.backOffer.addEventListener('focus', function () { if (switchActiveSide('back')) renderStage(); });
		el.backOffer.addEventListener('input', function () { state.backOffer = el.backOffer.value; switchActiveSide('back'); debouncedSaveFormToStorage(); applyActiveTemplate(true, true); });
	}

	if (el.logoInput) {
		el.logoInput.addEventListener('change', function () {
			const file = el.logoInput.files && el.logoInput.files[0];
			if (!file || file.size > 6 * 1024 * 1024) return;
			const isSvgFile = (file.type === 'image/svg+xml' || /\.svg$/i.test(file.name || ''));
			const reader = new FileReader();
			reader.onload = function (ev) {
				const img = new Image();
				img.onload = function () {
					state.logoOrigImg = img;
					state.logoIsSvg = isSvgFile;
					if (el.logoClear) el.logoClear.hidden = false;
					if (el.logoBgTools) el.logoBgTools.hidden = false;
					if (el.logoHint) el.logoHint.textContent = 'Wgrano logo: ' + file.name;
					syncBackLogoControls();
					state.selectedId = '__logo__';
					rebuildProcessedLogo();
				};
				img.src = ev.target.result;
			};
			reader.readAsDataURL(file);
		});
	}
	if (el.logoClear) el.logoClear.addEventListener('click', function () {
		state.logoOrigImg = null; state.logoImg = null; state.logoPngData = ''; state.logoBgMode = 'none'; state.logoIsSvg = false; state.logoScaleRatio = 1;
		if (el.logoInput) el.logoInput.value = '';
		el.logoClear.hidden = true; if (el.logoBgTools) el.logoBgTools.hidden = true;
		el.logoHint.textContent = 'Maks. 6 MB. Logo dopasuje się proporcjonalnie, a teksty automatycznie zawiną się z zachowaniem 4 mm odstępu.';
		checkLogoDpiWarning();
		syncBackLogoControls(); applyActiveTemplate(true, true);
	});
	root.querySelectorAll('.iz-cg-logo-bg-btn').forEach(function (btn) {
		btn.addEventListener('click', function () {
			state.logoBgMode = btn.getAttribute('data-bg-mode') || 'none';
			root.querySelectorAll('.iz-cg-logo-bg-btn').forEach(function (b) { b.classList.toggle('is-active', b === btn); });
			rebuildProcessedLogo();
		});
	});
	if (el.logoTol) el.logoTol.addEventListener('input', function () {
		state.logoBgTol = parseInt(el.logoTol.value, 10) || 38;
		if (el.logoTolVal) el.logoTolVal.textContent = String(state.logoBgTol);
		if (state.logoBgMode !== 'none') rebuildProcessedLogo();
	});
	root.querySelectorAll('input[name="iz_cg_logo_back_mode"]').forEach(function (radio) {
		radio.addEventListener('change', function () { state.logoBackMode = radio.value || 'same'; syncBackLogoControls(); applyActiveTemplate(true, true); });
	});
	if (el.logoBackInput) el.logoBackInput.addEventListener('change', function () {
		const file = el.logoBackInput.files && el.logoBackInput.files[0];
		if (!file || file.size > 2 * 1024 * 1024) return;
		const isSvgBack = (file.type === 'image/svg+xml' || /\.svg$/i.test(file.name || ''));
		const reader = new FileReader();
		reader.onload = function (ev) {
			const img = new Image();
			img.onload = function () {
				state.logoBackOrigImg = img; state.logoBackImg = img; state.logoBackIsSvg = isSvgBack;
				const off = document.createElement('canvas');
				off.width = Math.min(750, img.width || 300);
				off.height = Math.round(off.width * ((img.height || 300) / (img.width || 300)));
				off.getContext('2d').drawImage(img, 0, 0, off.width, off.height);
				state.logoBackPngData = off.toDataURL('image/png');
				syncBackLogoControls(); applyActiveTemplate(true, true);
			};
			img.src = ev.target.result;
		};
		reader.readAsDataURL(file);
	});
	if (el.logoBackClear) el.logoBackClear.addEventListener('click', function () {
		state.logoBackOrigImg = null; state.logoBackImg = null; state.logoBackPngData = ''; state.logoBackIsSvg = false;
		if (el.logoBackInput) el.logoBackInput.value = '';
		checkLogoDpiWarning();
		syncBackLogoControls(); applyActiveTemplate(true, true);
	});

	if (el.qrEnable) el.qrEnable.addEventListener('change', function () {
		state.qrEnabled = !!el.qrEnable.checked;
		if (el.qrFields) el.qrFields.hidden = !state.qrEnabled;
		if (state.qrEnabled && !state.qrText && fieldsData.website.trim()) {
			state.qrText = 'https://' + fieldsData.website.trim().replace(/^https?:\/\//i, '');
			if (el.qrText) el.qrText.value = state.qrText;
		}
		if (state.qrEnabled) {
			switchActiveSide(state.qrPlacement === 'back' ? 'back' : 'front');
			state.selectedId = '__qr__';
		} else if (state.selectedId === '__qr__') {
			state.selectedId = null;
		}
		saveFormToStorage(); applyActiveTemplate(true, true);
	});
	if (el.qrText) {
		el.qrText.addEventListener('focus', function () {
			if (state.qrEnabled) {
				const sideChanged = switchActiveSide(state.qrPlacement === 'back' ? 'back' : 'front');
				if (sideChanged) { state.selectedId = '__qr__'; renderStage(); }
				else selectNodeInPlace('__qr__');
			}
		});
		el.qrText.addEventListener('input', function () {
			state.qrText = el.qrText.value;
			if (state.qrEnabled) { switchActiveSide(state.qrPlacement === 'back' ? 'back' : 'front'); state.selectedId = '__qr__'; }
			debouncedSaveFormToStorage(); applyActiveTemplate(true, true);
		});
	}
	if (el.qrPlacement) el.qrPlacement.addEventListener('change', function () {
		state.qrPlacement = el.qrPlacement.value;
		switchActiveSide(state.qrPlacement === 'back' ? 'back' : 'front');
		state.selectedId = state.qrEnabled ? '__qr__' : null;
		debouncedSaveFormToStorage(); applyActiveTemplate(true, true);
	});
	if (el.qrColorMode) el.qrColorMode.addEventListener('change', function () {
		state.qrColorMode = el.qrColorMode.value;
		if (state.qrEnabled) { switchActiveSide(state.qrPlacement === 'back' ? 'back' : 'front'); state.selectedId = '__qr__'; }
		debouncedSaveFormToStorage(); applyActiveTemplate(true, true);
	});
	if (el.qrSize) el.qrSize.addEventListener('input', function () {
		state.qrSizeMm = Math.max(12, Math.min(35, parseFloat(el.qrSize.value) || 16));
		if (el.qrSizeVal) el.qrSizeVal.textContent = String(state.qrSizeMm);
		if (state.qrEnabled) {
			if (state.qrPlacement === 'front' || state.qrPlacement === 'back') {
				switchActiveSide(state.qrPlacement);
			}
			state.selectedId = '__qr__';
			const activeQb = state.activeSide === 'back' ? state.qrBoxBack : state.qrBoxFront;
			if (activeQb) {
				activeQb.sizeMm = state.qrSizeMm;
				saveQrBoxForActiveSide(activeQb);
				renderStage();
				debouncedSaveFormToStorage();
			} else {
				applyActiveTemplate(true, true);
			}
		}
	});

	root.querySelectorAll('.iz-cg-side-tab').forEach(function (tab) {
		tab.addEventListener('click', function () {
			state.activeSide = tab.getAttribute('data-side') === 'back' ? 'back' : 'front';
			root.querySelectorAll('.iz-cg-side-tab').forEach(function (t) { t.classList.toggle('is-active', t === tab); });
			state.selectedId = null;
			if (el.bgColorInput) el.bgColorInput.value = state.activeSide === 'back' ? state.bgColorBack : state.bgColorFront;
			if (el.bgTools) el.bgTools.hidden = !getActiveBgObj();
			syncBgFlipButton();
			syncAccentColorControl();
			syncQrSizeSliderForActiveSide();
			checkLogoDpiWarning();
			updateLineEditorPanel(); renderStage();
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
	root.querySelectorAll('.iz-cg-edit-mode-btn[data-edit-mode]').forEach(function (btn) {
		btn.addEventListener('click', function () {
			if (btn.getAttribute('data-edit-mode') === 'bg') {
				setEditMode(state.editMode === 'bg' ? 'edit' : 'bg', true);
			} else {
				setEditMode('edit', true);
			}
		});
	});
	if (el.resetPosBtn) el.resetPosBtn.addEventListener('click', function () {
		const doReset = function () {
			pushUndoSnapshot();
			applyActiveTemplate(true, false);
		};
		if (state.elementsFront.some(function (it) { return it && it.customAdded && String(it.text || '').trim() !== ''; })) {
			showConfirmPopover(el.resetPosBtn, 'Zresetować układ i dodane linijki?', 'Tak, resetuj', doReset);
			return;
		}
		doReset();
	});

	if (el.bgUpload) el.bgUpload.addEventListener('change', function () {
		const file = el.bgUpload.files && el.bgUpload.files[0];
		if (!file || file.size > 6 * 1024 * 1024) return;
		const reader = new FileReader();
		reader.onload = function (ev) {
			const img = new Image();
			img.onload = function () {
				pushUndoSnapshot();
				const box = fitBgBoxCover(img);
				if (state.activeSide === 'back') {
					state.bgImageBackObj = img; state.bgImageBackData = ev.target.result; state.bgBoxBack = box;
					state.bgPresetBack = ''; state.bgCustomUploadBack = true; state.bgCustomCroppedBack = false;
				} else {
					state.bgImageFrontObj = img; state.bgImageFrontData = ev.target.result; state.bgBoxFront = box;
					state.bgPresetFront = ''; state.bgCustomUploadFront = true; state.bgCustomCroppedFront = false;
				}
				if (el.bgTools) el.bgTools.hidden = false;
				el.bgUpload.value = '';
				applyActiveTemplate(true, true);
			};
			img.src = ev.target.result;
		};
		reader.readAsDataURL(file);
	});
	if (el.bgFitBtn) el.bgFitBtn.addEventListener('click', function () {
		if (getActiveBgObj()) {
			pushUndoSnapshot();
			setActiveBgBox(fitBgBoxCover(getActiveBgObj()));
			if (state.activeSide === 'back') state.bgCustomCroppedBack = false; else state.bgCustomCroppedFront = false;
			renderStage();
		}
	});
	if (el.bgCenterBtn) el.bgCenterBtn.addEventListener('click', function () {
		const b = getActiveBgBox(), d = getFormatDims();
		if (b) {
			pushUndoSnapshot();
			b.xMm = +((d.bleedW - b.wMm) / 2).toFixed(2);
			b.yMm = +((d.bleedH - b.hMm) / 2).toFixed(2);
			if (state.activeSide === 'back') state.bgCustomCroppedBack = true; else state.bgCustomCroppedFront = true;
			renderStage();
		}
	});
	if (el.bgFlipBtn) el.bgFlipBtn.addEventListener('click', function () {
		if (!getActiveBgObj()) return;
		pushUndoSnapshot();
		if (state.activeSide === 'back') state.bgFlipXBack = !state.bgFlipXBack;
		else state.bgFlipXFront = !state.bgFlipXFront;
		syncBgFlipButton();
		renderStage();
	});
	if (el.bgClearBtn) el.bgClearBtn.addEventListener('click', function () {
		pushUndoSnapshot();
		if (state.activeSide === 'back') {
			state.bgImageBackData = ''; state.bgImageBackObj = null; state.bgBoxBack = null;
			state.bgPresetBack = ''; state.bgCustomUploadBack = false; state.bgCustomCroppedBack = false; state.bgFlipXBack = false;
		} else {
			state.bgImageFrontData = ''; state.bgImageFrontObj = null; state.bgBoxFront = null;
			state.bgPresetFront = ''; state.bgCustomUploadFront = false; state.bgCustomCroppedFront = false; state.bgFlipXFront = false;
		}
		if (el.bgTools) el.bgTools.hidden = true;
		syncBgFlipButton();
		applyActiveTemplate(true, true);
	});
	if (el.bgColorInput) el.bgColorInput.addEventListener('input', function () {
		pushUndoSnapshot(true);
		if (state.activeSide === 'back') state.bgColorBack = el.bgColorInput.value;
		else state.bgColorFront = el.bgColorInput.value;
		renderStage();
	});
	function setActiveSideAccentColor(hex, isContinuous) {
		pushUndoSnapshot(!!isContinuous);
		if (state.activeSide === 'back') {
			state.accentBack = hex;
			state.customAccentBack = true;
		} else {
			state.accentFront = hex;
			state.customAccentFront = true;
		}
		if (el.accentColorInput) el.accentColorInput.value = hex;
		renderStage();
	}
	if (el.accentColorInput) el.accentColorInput.addEventListener('input', function () {
		setActiveSideAccentColor(el.accentColorInput.value, true);
	});
	if (el.accentDots) el.accentDots.querySelectorAll('.iz-cg-color-dot').forEach(function (dot) {
		dot.addEventListener('click', function () {
			const c = dot.getAttribute('data-accent');
			if (c) setActiveSideAccentColor(c);
		});
	});

	if (el.addLineBtn) el.addLineBtn.addEventListener('click', function () {
		pushUndoSnapshot();
		const list = getActiveElements();
		const bg = state.activeSide === 'back' ? state.bgColorBack : state.bgColorFront;
		const newItem = {
			id: 'line_' + (uidSeq++), key: '', text: 'Dodatkowy tekst',
			xMm: 6, yMm: Math.min(38, 8 + list.length * 4.5), maxWMm: 72,
			fontFamily: 'Montserrat', fontSizePt: 8.5, bold: false, align: 'left',
			color: hexLuminance(bg) < 0.45 ? '#FFFFFF' : '#0F172A', iconType: 'none', iconStyle: 'none',
			customPosition: true, customAdded: true
		};
		list.push(newItem); state.selectedId = newItem.id; updateLineEditorPanel(); renderStage();
	});
	if (el.elText) el.elText.addEventListener('input', function () {
		const it = getSelectedElement();
		if (!it) return;
		it.text = el.elText.value;
		if (it.key && typeof fieldsData[it.key] === 'string') {
			fieldsData[it.key] = it.text;
			const linked = root.querySelector('[data-field="' + it.key + '"]');
			if (linked) {
				if (linked.tagName === 'TEXTAREA') {
					linked.value = it.text;
					autoResizeTextarea(linked);
				} else {
					linked.value = it.text.replace(/\r?\n/g, ' ');
				}
			}
		}
		renderStage();
	});
	if (el.elFont) el.elFont.addEventListener('change', function () {
		const it = getSelectedElement();
		if (!it) return;
		pushUndoSnapshot();
		it.fontFamily = el.elFont.value;
		loadFontFamily(it.fontFamily).then(function () { if (contentLayer) contentLayer.batchDraw(); renderStage(); });
	});
	if (el.elSize) el.elSize.addEventListener('input', function () { const it = getSelectedElement(); if (it) { pushUndoSnapshot(true); it.fontSizePt = Math.max(5, Math.min(36, parseFloat(el.elSize.value) || 8.5)); renderStage(); } });
	if (el.elBold) el.elBold.addEventListener('click', function () { const it = getSelectedElement(); if (it) { pushUndoSnapshot(); it.bold = !it.bold; updateLineEditorPanel(); renderStage(); } });
	if (el.elColor) el.elColor.addEventListener('input', function () {
		const it = getSelectedElement();
		if (it) {
			pushUndoSnapshot(true);
			it.color = el.elColor.value;
			it.customColor = true;
			setLastUsedColor(it.color);
			if (it.key) {
				state.fieldOverrides[state.activeSide][it.key] = Object.assign({}, state.fieldOverrides[state.activeSide][it.key] || {}, { customColor: true, color: it.color });
			}
			refreshFieldInlineControls();
			renderStage();
		}
	});
	if (el.elIconType) el.elIconType.addEventListener('change', function () {
		const it = getSelectedElement();
		if (it) {
			pushUndoSnapshot();
			it.iconType = el.elIconType.value;
			if (it.iconType === 'none') {
				it.iconStyle = 'none';
			} else if (!it.iconStyle || it.iconStyle === 'none') {
				it.iconStyle = 'line';
			}
			it.customIcon = true;
			if (it.key) {
				state.fieldOverrides[state.activeSide][it.key] = Object.assign({}, state.fieldOverrides[state.activeSide][it.key] || {}, { customIcon: true, iconType: it.iconType, iconStyle: it.iconStyle });
				refreshFieldInlineControls();
			}
			updateBulkIconsToggleBtn();
			updateLineEditorPanel(); renderStage(); debouncedSaveFormToStorage();
		}
	});
	if (el.elIconStyle) el.elIconStyle.addEventListener('change', function () {
		const it = getSelectedElement();
		if (it) {
			pushUndoSnapshot();
			it.iconStyle = el.elIconStyle.value;
			if (it.iconStyle === 'none') {
				it.iconType = 'none';
			} else if (!it.iconType || it.iconType === 'none') {
				it.iconType = (it.key === 'phone' || it.key === 'email' || it.key === 'website' || it.key === 'address') ? it.key : 'address';
			}
			it.customIcon = true;
			if (it.key) {
				state.fieldOverrides[state.activeSide][it.key] = Object.assign({}, state.fieldOverrides[state.activeSide][it.key] || {}, { customIcon: true, iconType: it.iconType, iconStyle: it.iconStyle });
				refreshFieldInlineControls();
			}
			updateBulkIconsToggleBtn();
			updateLineEditorPanel(); renderStage(); debouncedSaveFormToStorage();
		}
	});
	root.querySelectorAll('.iz-cg-align-group .iz-cg-tool-btn').forEach(function (b) {
		b.addEventListener('click', function () { const it = getSelectedElement(); if (it) { pushUndoSnapshot(); it.align = b.getAttribute('data-align') || 'left'; updateLineEditorPanel(); renderStage(); } });
	});
	if (el.elDelete) el.elDelete.addEventListener('click', function () {
		const list = getActiveElements();
		const idx = list.findIndex(function (x) { return x.id === state.selectedId; });
		if (idx >= 0) { pushUndoSnapshot(); list.splice(idx, 1); state.selectedId = null; updateLineEditorPanel(); renderStage(); }
	});

	// =========================================================================
	// EKSPORT DO WEKTOROWEGO PDF W KRZYWYCH + MINIATURKI sRGB DO KOSZYKA
	// =========================================================================
	function renderCroppedBackgroundPng300(side) {
		const imgObj = side === 'back' ? state.bgImageBackObj : state.bgImageFrontObj;
		const box = side === 'back' ? state.bgBoxBack : state.bgBoxFront;
		const bgHex = side === 'back' ? state.bgColorBack : state.bgColorFront;
		const isFlipped = side === 'back' ? !!state.bgFlipXBack : !!state.bgFlipXFront;
		if (!imgObj || !box) return '';
		const d = getFormatDims(), dpi300 = 300 / 25.4;
		const off = document.createElement('canvas');
		off.width = Math.round(d.bleedW * dpi300); off.height = Math.round(d.bleedH * dpi300);
		const ctx = off.getContext('2d');
		ctx.fillStyle = bgHex || '#FFFFFF'; ctx.fillRect(0, 0, off.width, off.height);
		if (isFlipped) {
			ctx.save();
			ctx.translate((box.xMm + box.wMm) * dpi300, box.yMm * dpi300);
			ctx.scale(-1, 1);
			ctx.drawImage(imgObj, 0, 0, box.wMm * dpi300, box.hMm * dpi300);
			ctx.restore();
		} else {
			ctx.drawImage(imgObj, box.xMm * dpi300, box.yMm * dpi300, box.wMm * dpi300, box.hMm * dpi300);
		}
		return off.toDataURL('image/png');
	}

	function exportTrimPreviewPng(side) {
		const prevSide = state.activeSide, prevView = state.viewMode, prevSel = state.selectedId, prevZoom = state.zoom;
		state.activeSide = side; state.viewMode = 'trimmed'; state.selectedId = null; state.zoom = 1;
		renderStage(true);
		let dataUrl = '';
		try { if (stage) dataUrl = stage.toDataURL({ mimeType: 'image/png', pixelRatio: 2 }); } catch (e) { dataUrl = ''; }
		state.activeSide = prevSide; state.viewMode = prevView; state.selectedId = prevSel; state.zoom = prevZoom;
		renderStage();
		return dataUrl;
	}

	function syncElementsWithOverrides(side, list) {
		const ovMap = (state.fieldOverrides && state.fieldOverrides[side]) ? state.fieldOverrides[side] : {};
		return (list || []).map(function (it) {
			const ov = (it && it.key && ovMap[it.key]) ? ovMap[it.key] : null;
			if (!ov || !ov.customPosition) return it;
			return Object.assign({}, it, {
				xMm: (typeof ov.xMm === 'number') ? ov.xMm : it.xMm,
				yMm: (typeof ov.yMm === 'number') ? ov.yMm : it.yMm,
				maxWMm: (typeof ov.maxWMm === 'number') ? ov.maxWMm : it.maxWMm,
				fontSizePt: (typeof ov.fontSizePt === 'number') ? ov.fontSizePt : it.fontSizePt,
				align: ov.align || it.align,
				customPosition: true
			});
		});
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

		const useServerPresetFront = !!(state.bgPresetFront && !state.bgCustomUploadFront && !state.bgCustomCroppedFront);
		const useServerPresetBack = !!(state.bgPresetBack && !state.bgCustomUploadBack && !state.bgCustomCroppedBack);

		const designPayload = {
			konvaMode: true,
			format: state.format,
			sides: state.sides,
			company: fieldsData.company,
			fullname: fieldsData.fullname,
			bgFront: state.bgColorFront,
			bgBack: state.bgColorBack,
			bgPresetFront: useServerPresetFront ? state.bgPresetFront : '',
			bgPresetBack: useServerPresetBack ? state.bgPresetBack : '',
			bgFlipXFront: !!(useServerPresetFront && state.bgFlipXFront),
			bgFlipXBack: !!(useServerPresetBack && state.bgFlipXBack),
			accent: state.accentFront,
			accentBack: state.accentBack,
			bgShapeFront: state.bgShapeFront,
			bgShapeBack: state.bgShapeBack,
			frameInsetMm: state.frameInsetMm,
			vDividerXFront: state.vDividerXFront,
			doubleDividerFront: state.doubleDividerFront,
			accentBarFront: state.accentBarFront,
			accentBarBack: state.accentBarBack,
			dividerYFront: state.dividerYFront,
			dividerYBack: state.dividerYBack,
			removeLogoBg: false,
			logoBackMode: state.logoBackMode,
			elementsFront: syncElementsWithOverrides('front', state.elementsFront),
			elementsBack: syncElementsWithOverrides('back', state.elementsBack),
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
		if (!useServerPresetFront) {
			const expBgFront = renderCroppedBackgroundPng300('front') || state.bgImageFrontData;
			if (expBgFront) fd.append('bg_front_png', expBgFront);
		}
		if (!useServerPresetBack) {
			const expBgBack = renderCroppedBackgroundPng300('back') || state.bgImageBackData;
			if (expBgBack) fd.append('bg_back_png', expBgBack);
		}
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

	const fieldToolWidgets = [];
	const LAST_COLOR_KEY = 'iz_cg_last_color_v1';

	try {
		const savedLastColor = window.localStorage.getItem(LAST_COLOR_KEY);
		if (savedLastColor && /^#[0-9a-fA-F]{6}$/.test(savedLastColor)) {
			state.lastUsedTextColor = savedLastColor.toUpperCase();
		}
	} catch (e) {}

	function setLastUsedColor(hex) {
		if (!hex || !/^#[0-9a-fA-F]{6}$/.test(hex)) return;
		state.lastUsedTextColor = hex.toUpperCase();
		try { window.localStorage.setItem(LAST_COLOR_KEY, state.lastUsedTextColor); } catch (e) {}
	}

	function setActiveFieldBox(box) {
		root.querySelectorAll('.iz-cg-field.is-field-active').forEach(function (elBox) {
			if (elBox !== box) elBox.classList.remove('is-field-active');
		});
		if (box) box.classList.add('is-field-active');
	}

	function applyInlineFieldColor(side, fieldKey, hex, isContinuous) {
		pushUndoSnapshot(!!isContinuous);
		switchActiveSide(side);
		setLastUsedColor(hex);
		state.fieldOverrides[side][fieldKey] = Object.assign({}, state.fieldOverrides[side][fieldKey] || {}, {
			customColor: true, color: hex
		});
		const list = side === 'back' ? state.elementsBack : state.elementsFront;
		let firstId = null;
		list.forEach(function (it) {
			if (it.key === fieldKey) {
				it.color = hex;
				it.customColor = true;
				if (!firstId) firstId = it.id;
			}
		});
		if (firstId) state.selectedId = firstId;
		refreshFieldInlineControls();
		updateLineEditorPanel();
		renderStage();
	}

	function applyInlineFieldIcon(side, fieldKey, iconType, iconStyle) {
		pushUndoSnapshot();
		switchActiveSide(side);
		const normType = (iconType && iconType !== 'none' && iconStyle !== 'none') ? iconType : 'none';
		const normStyle = (normType === 'none') ? 'none' : (iconStyle === 'filled' ? 'filled' : 'line');
		if (normStyle !== 'none') state.lastBulkIconStyle = normStyle;
		state.fieldOverrides[side][fieldKey] = Object.assign({}, state.fieldOverrides[side][fieldKey] || {}, {
			customIcon: true, iconType: normType, iconStyle: normStyle
		});
		const list = side === 'back' ? state.elementsBack : state.elementsFront;
		let firstId = null;
		list.forEach(function (it) {
			if (it.key === fieldKey) {
				it.iconType = normType;
				it.iconStyle = normStyle;
				it.customIcon = true;
				if (!firstId) firstId = it.id;
			}
		});
		if (firstId) state.selectedId = firstId;
		refreshFieldInlineControls();
		updateBulkIconsToggleBtn();
		updateLineEditorPanel();
		renderStage();
		debouncedSaveFormToStorage();
	}

	function buildUniqueCmykDots(tplPrimary, tplAccent, lastColor) {
		const isBlackLike = function (hex) {
			const h = (hex || '').toUpperCase();
			if (h === '#000000' || h === '#0F172A' || h === '#111827' || h === '#14171F' || h === '#1C1917' || h === '#1F2937') return true;
			return hexLuminance(h) < 0.04;
		};
		const used = {};
		const out = [];
		const tryPush = function (hex, label, isLast) {
			if (!hex || !/^#[0-9a-fA-F]{6}$/.test(hex)) return;
			const up = hex.toUpperCase();
			const norm = isBlackLike(up) ? '#000000' : up;
			if (used[norm]) return;
			used[norm] = true;
			out.push({ color: norm, label: label, isLast: !!isLast });
		};
		if (lastColor && !isBlackLike(lastColor) && lastColor.toUpperCase() !== '#FFFFFF') {
			tryPush(lastColor, 'Ostatnio użyty kolor tekstu', true);
		}
		tryPush('#000000', 'Czysta czerń drukarska (0/0/0/100 K)', false);
		tryPush('#FFFFFF', 'Biel (0/0/0/0 CMYK)', false);
		tryPush(isBlackLike(tplPrimary) ? '#1E3A8A' : tplPrimary, isBlackLike(tplPrimary) ? 'Granat firmowy CMYK' : 'Główny kolor szablonu', false);
		tryPush(isBlackLike(tplAccent) ? '#B45309' : tplAccent, isBlackLike(tplAccent) ? 'Złoto / miedź CMYK' : 'Kolor akcentu szablonu', false);
		tryPush('#B91C1C', 'Czerwień drukarska (0/95/95/15 CMYK)', false);
		tryPush('#0F766E', 'Morski turkus (85/15/45/10 CMYK)', false);
		tryPush('#334155', 'Stalowy grafit CMYK', false);
		return out.slice(0, 6);
	}

	function refreshFieldInlineControls() {
		const tpl = getActiveTemplate();
		const tplPrimary = (tpl && tpl.primary) ? tpl.primary : '#1E3A8A';
		const tplAccent = (tpl && tpl.accent) ? tpl.accent : '#B45309';
		const dotsPalette = buildUniqueCmykDots(tplPrimary, tplAccent, state.lastUsedTextColor);

		fieldToolWidgets.forEach(function (w) {
			const list = w.side === 'back' ? state.elementsBack : state.elementsFront;
			const item = list.find(function (x) { return x.key === w.key; });
			const curColor = ((item && item.color) ? item.color : '#000000').toUpperCase();
			if (w.colorInput) w.colorInput.value = curColor;
			w.dots.forEach(function (dot, idx) {
				const entry = dotsPalette[idx];
				if (!entry) { dot.hidden = true; return; }
				dot.hidden = false;
				dot.style.backgroundColor = entry.color;
				dot.setAttribute('data-color', entry.color);
				dot.title = entry.label;
				dot.classList.toggle('iz-cg-color-dot--last', !!entry.isLast);
				dot.classList.toggle('is-active', entry.color === curColor);
			});
			const ov = (state.fieldOverrides[w.side] && state.fieldOverrides[w.side][w.key]) ? state.fieldOverrides[w.side][w.key] : null;
			const effIcon = (item && item.iconType) ? item.iconType : ((ov && ov.customIcon && ov.iconType) ? ov.iconType : 'none');
			const effStyle = (effIcon === 'none')
				? 'none'
				: ((item && item.iconStyle && item.iconStyle !== 'none')
					? item.iconStyle
					: ((ov && ov.customIcon && ov.iconStyle) ? ov.iconStyle : 'line'));
			if (w.iconSelect) {
				w.iconSelect.value = (effStyle === 'none') ? 'none' : effIcon;
			}
			if (w.styleBtns && w.styleBtns.length) {
				w.styleBtns.forEach(function (btn) {
					btn.classList.toggle('is-active', btn.getAttribute('data-style') === effStyle);
				});
			}
		});
	}

	function initFieldInlineControls() {
		const contactKeys = { phone: true, email: true, website: true, address: true, extra: true };
		const targets = [];
		root.querySelectorAll('[data-field]').forEach(function (inp) {
			targets.push({ el: inp, side: 'front', key: inp.getAttribute('data-field') });
		});
		if (el.backHeadline) targets.push({ el: el.backHeadline, side: 'back', key: 'backHeadline' });
		if (el.backOffer) targets.push({ el: el.backOffer, side: 'back', key: 'backOffer' });

		targets.forEach(function (t) {
			const fieldBox = t.el.closest('.iz-cg-field');
			if (!fieldBox || fieldBox.querySelector('.iz-cg-field-tools')) return;

			const bar = document.createElement('div');
			bar.className = 'iz-cg-field-tools';
			t.el.addEventListener('focus', function () { setActiveFieldBox(fieldBox); });
			t.el.addEventListener('click', function () { setActiveFieldBox(fieldBox); });
			fieldBox.addEventListener('mousedown', function () { setActiveFieldBox(fieldBox); });

			const colorInput = document.createElement('input');
			colorInput.type = 'color';
			colorInput.className = 'iz-cg-color-mini';
			colorInput.title = 'Kolor tekstu';
			colorInput.value = '#000000';
			colorInput.addEventListener('input', function () {
				applyInlineFieldColor(t.side, t.key, colorInput.value, true);
			});
			bar.appendChild(colorInput);

			const dotsWrap = document.createElement('div');
			dotsWrap.className = 'iz-cg-color-dots';
			const dots = [];
			for (let i = 0; i < 6; i++) {
				const d = document.createElement('button');
				d.type = 'button';
				d.className = 'iz-cg-color-dot';
				d.addEventListener('click', function () {
					applyInlineFieldColor(t.side, t.key, d.getAttribute('data-color') || '#000000');
				});
				dots.push(d);
				dotsWrap.appendChild(d);
			}
			bar.appendChild(dotsWrap);

			let iconSelect = null;
			const styleBtns = [];
			if (contactKeys[t.key]) {
				const iconRow = document.createElement('div');
				iconRow.className = 'iz-cg-field-tools__icons';

				iconSelect = document.createElement('select');
				iconSelect.className = 'iz-cg-icon-mini-select';
				iconSelect.title = 'Symbol ikony przy polu';
				iconSelect.setAttribute('aria-label', 'Symbol ikony przy polu');
				iconSelect.innerHTML =
					'<option value="none">Brak ikony</option>' +
					'<option value="phone">Telefon</option>' +
					'<option value="email">E-mail</option>' +
					'<option value="website">Globus</option>' +
					'<option value="address">Pinezka</option>';
				iconSelect.addEventListener('change', function () {
					const list = t.side === 'back' ? state.elementsBack : state.elementsFront;
					const curItem = list.find(function (x) { return x.key === t.key; });
					const ov = state.fieldOverrides[t.side][t.key] || {};
					const curStyle = (ov.iconStyle && ov.iconStyle !== 'none')
						? ov.iconStyle
						: ((curItem && curItem.iconStyle && curItem.iconStyle !== 'none') ? curItem.iconStyle : 'line');
					applyInlineFieldIcon(t.side, t.key, iconSelect.value, iconSelect.value === 'none' ? 'none' : curStyle);
					setActiveFieldBox(fieldBox);
				});
				iconRow.appendChild(iconSelect);

				const stWrap = document.createElement('div');
				stWrap.className = 'iz-cg-icon-style-toggle';
				stWrap.setAttribute('role', 'group');
				stWrap.setAttribute('aria-label', 'Styl ikony');
				[
					['filled', 'W kółku', 'Pełne koło z wyciętym symbolem w środku'],
					['line', 'Liniowa', 'Bez kółka / Liniowa (sam obrys wektorowy)'],
					['none', 'Brak', 'Ukryj ikonę przy tej rubryce']
				].forEach(function (entry) {
					const b = document.createElement('button');
					b.type = 'button';
					b.className = 'iz-cg-icon-style-btn';
					b.setAttribute('data-style', entry[0]);
					b.textContent = entry[1];
					b.title = entry[2];
					b.addEventListener('click', function () {
						if (entry[0] === 'none') {
							iconSelect.value = 'none';
							applyInlineFieldIcon(t.side, t.key, 'none', 'none');
						} else {
							const curIcon = iconSelect.value !== 'none' ? iconSelect.value : (t.key === 'extra' ? 'address' : t.key);
							iconSelect.value = curIcon;
							applyInlineFieldIcon(t.side, t.key, curIcon, entry[0]);
						}
						setActiveFieldBox(fieldBox);
					});
					styleBtns.push(b);
					stWrap.appendChild(b);
				});
				iconRow.appendChild(stWrap);
				bar.appendChild(iconRow);
			}

			fieldBox.appendChild(bar);
			fieldToolWidgets.push({ side: t.side, key: t.key, colorInput: colorInput, dots: dots, iconSelect: iconSelect, styleBtns: styleBtns });
		});
		document.addEventListener('click', function (ev) {
			const targetEl = ev.target && ev.target.closest ? ev.target : null;
			if (targetEl && targetEl.closest('#iz-cg-konva-mount')) return;
			const targetField = targetEl ? targetEl.closest('.iz-cg-field') : null;
			if (!targetField || !root.contains(targetField)) setActiveFieldBox(null);
		});
	}

	function initStickyPreviewSync() {
		// Natywny CSS position:sticky wewnątrz .iz-cg-workspace zatrzymuje podgląd dokładnie na dolnej krawędzi formularza,
		// bez nachodzenia na dolną sekcję SEO/FAQ. Na mobile (<= 960px) przelicza kompaktową skalę po resize.
		const previewCol = root.querySelector('.iz-cg-panel--preview');
		if (previewCol) previewCol.style.transform = '';
		let wasMobile = window.innerWidth <= 960;
		window.addEventListener('resize', function () {
			closeConfirmPopover();
			const isMobile = window.innerWidth <= 960;
			if (isMobile || wasMobile !== isMobile) {
				wasMobile = isMobile;
				renderStage();
			}
		}, { passive: true });
		const scrollEl = el.konvaMount ? el.konvaMount.parentElement : null;
		if (scrollEl && typeof window.ResizeObserver === 'function') {
			let lastScrollW = scrollEl.clientWidth || 0;
			const ro = new window.ResizeObserver(function () {
				const curW = scrollEl.clientWidth || 0;
				if (curW > 120 && Math.abs(curW - lastScrollW) >= 2 && stage && !isDraggingNode) {
					lastScrollW = curW;
					renderStage();
				}
			});
			ro.observe(scrollEl);
		}
	}

	window.IZ_CARD_VALIDATOR = validateAndFixCardLayout;

	let asyncRefreshRaf = 0;
	function schedulePostInitRefresh(recomputeLayout) {
		if (asyncRefreshRaf) return;
		const raf = window.requestAnimationFrame || function (cb) { return setTimeout(cb, 16); };
		asyncRefreshRaf = raf(function () {
			asyncRefreshRaf = 0;
			if (isDraggingNode) return;
			if (recomputeLayout && undoStack.length === 0) {
				applyActiveTemplate(true, true);
			} else if (stage) {
				renderStage();
			}
		});
	}

	function bootstrapCardGenerator() {
		setEditMode('edit', false);
		root.querySelectorAll('.iz-cg-mode-btn').forEach(function (b) {
			b.classList.toggle('is-active', b.getAttribute('data-mode') === state.viewMode);
		});
		restoreFormFromStorage();
		initFieldInlineControls();
		initStickyPreviewSync();
		applyActiveTemplate(false, true);

		const raf = window.requestAnimationFrame || function (cb) { return setTimeout(cb, 16); };
		raf(function () {
			if (!isDraggingNode && stage) renderStage();
		});

		preloadInitialFonts().then(function () {
			schedulePostInitRefresh(true);
		});
		if (document.fonts && document.fonts.ready && typeof document.fonts.ready.then === 'function') {
			document.fonts.ready.then(function () {
				schedulePostInitRefresh(true);
			});
		}
		if (document.fonts && typeof document.fonts.addEventListener === 'function') {
			document.fonts.addEventListener('loadingdone', function () {
				schedulePostInitRefresh(true);
			});
		}
		if (document.readyState !== 'complete') {
			window.addEventListener('load', function () {
				schedulePostInitRefresh(true);
			}, { once: true });
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', bootstrapCardGenerator, { once: true });
	} else {
		bootstrapCardGenerator();
	}
})();
