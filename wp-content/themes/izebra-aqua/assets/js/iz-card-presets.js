/**
 * iZebra.pl — Baza 30 czystych układów typograficznych (bez ramek przy krawędziach)
 * Wszystkie współrzędne (xMm, yMm, maxWMm) są podane w mm względem formatu netto (TrimBox 90x50 mm;
 * dla formatu 85x55 mm edytor automatycznie skaluje układ z zachowaniem bezpiecznego marginesu 6 mm).
 */
(function (win) {
	'use strict';

	// Szablony pozycji (archetypy typograficzne bez ramek przy krawędziach)
	function buildArchetype(arch, p) {
		var fH = p.fontHead || 'Montserrat';
		var fB = p.fontBody || 'Lato';
		var c1 = p.primary || '#14171F';
		var c2 = p.muted || '#5C6675';
		var ca = p.accent || '#0F766E';
		var ic = p.iconStyle || 'line';

		if (arch === 'left-clean') {
			return {
				front: [
					{ key: 'company', xMm: 7, yMm: 7.5, maxWMm: 54, fontFamily: fH, fontSizePt: 10.5, bold: true, align: 'left', color: ca, iconType: 'none', iconStyle: 'none' },
					{ key: 'fullname', xMm: 7, yMm: 13.5, maxWMm: 54, fontFamily: fH, fontSizePt: 12.5, bold: true, align: 'left', color: c1, iconType: 'none', iconStyle: 'none' },
					{ key: 'role', xMm: 7, yMm: 19.0, maxWMm: 54, fontFamily: fB, fontSizePt: 8.0, bold: false, align: 'left', color: c2, iconType: 'none', iconStyle: 'none' },
					{ key: 'phone', xMm: 7, yMm: 27.5, maxWMm: 76, fontFamily: fB, fontSizePt: 8.5, bold: false, align: 'left', color: c1, iconType: 'phone', iconStyle: ic },
					{ key: 'email', xMm: 7, yMm: 32.0, maxWMm: 76, fontFamily: fB, fontSizePt: 8.5, bold: false, align: 'left', color: c1, iconType: 'email', iconStyle: ic },
					{ key: 'website', xMm: 7, yMm: 36.5, maxWMm: 76, fontFamily: fB, fontSizePt: 8.5, bold: false, align: 'left', color: c1, iconType: 'website', iconStyle: ic },
					{ key: 'address', xMm: 7, yMm: 41.0, maxWMm: 76, fontFamily: fB, fontSizePt: 8.0, bold: false, align: 'left', color: c2, iconType: 'address', iconStyle: ic }
				],
				logo: { xMm: 63, yMm: 7.5, wMm: 20, hMm: 12 }
			};
		}

		if (arch === 'center-classic') {
			return {
				front: [
					{ key: 'company', xMm: 8, yMm: 7.5, maxWMm: 74, fontFamily: fH, fontSizePt: 11.0, bold: true, align: 'center', color: ca, iconType: 'none', iconStyle: 'none' },
					{ key: 'fullname', xMm: 8, yMm: 14.0, maxWMm: 74, fontFamily: fH, fontSizePt: 13.0, bold: true, align: 'center', color: c1, iconType: 'none', iconStyle: 'none' },
					{ key: 'role', xMm: 8, yMm: 19.8, maxWMm: 74, fontFamily: fB, fontSizePt: 8.0, bold: false, align: 'center', color: c2, iconType: 'none', iconStyle: 'none' },
					{ key: 'phone', xMm: 8, yMm: 28.0, maxWMm: 74, fontFamily: fB, fontSizePt: 8.5, bold: false, align: 'center', color: c1, iconType: 'phone', iconStyle: ic },
					{ key: 'email', xMm: 8, yMm: 32.5, maxWMm: 74, fontFamily: fB, fontSizePt: 8.5, bold: false, align: 'center', color: c1, iconType: 'email', iconStyle: ic },
					{ key: 'website', xMm: 8, yMm: 37.0, maxWMm: 74, fontFamily: fB, fontSizePt: 8.5, bold: false, align: 'center', color: ca, iconType: 'website', iconStyle: ic },
					{ key: 'address', xMm: 8, yMm: 41.3, maxWMm: 74, fontFamily: fB, fontSizePt: 7.8, bold: false, align: 'center', color: c2, iconType: 'address', iconStyle: ic }
				],
				logo: { xMm: 35, yMm: 6.5, wMm: 20, hMm: 9 }
			};
		}

		if (arch === 'two-col') {
			return {
				front: [
					{ key: 'company', xMm: 7, yMm: 8.0, maxWMm: 76, fontFamily: fH, fontSizePt: 11.5, bold: true, align: 'left', color: ca, iconType: 'none', iconStyle: 'none' },
					{ key: 'fullname', xMm: 7, yMm: 19.0, maxWMm: 36, fontFamily: fH, fontSizePt: 12.0, bold: true, align: 'left', color: c1, iconType: 'none', iconStyle: 'none' },
					{ key: 'role', xMm: 7, yMm: 24.8, maxWMm: 36, fontFamily: fB, fontSizePt: 8.0, bold: false, align: 'left', color: c2, iconType: 'none', iconStyle: 'none' },
					{ key: 'extra', xMm: 7, yMm: 38.0, maxWMm: 36, fontFamily: fB, fontSizePt: 7.8, bold: false, align: 'left', color: c2, iconType: 'none', iconStyle: 'none' },
					{ key: 'phone', xMm: 46, yMm: 19.5, maxWMm: 37, fontFamily: fB, fontSizePt: 8.5, bold: false, align: 'left', color: c1, iconType: 'phone', iconStyle: ic },
					{ key: 'email', xMm: 46, yMm: 24.5, maxWMm: 37, fontFamily: fB, fontSizePt: 8.5, bold: false, align: 'left', color: c1, iconType: 'email', iconStyle: ic },
					{ key: 'website', xMm: 46, yMm: 29.5, maxWMm: 37, fontFamily: fB, fontSizePt: 8.5, bold: false, align: 'left', color: c1, iconType: 'website', iconStyle: ic },
					{ key: 'address', xMm: 46, yMm: 34.5, maxWMm: 37, fontFamily: fB, fontSizePt: 8.0, bold: false, align: 'left', color: c2, iconType: 'address', iconStyle: ic }
				],
				logo: { xMm: 63, yMm: 7.0, wMm: 20, hMm: 10 }
			};
		}

		if (arch === 'right-aligned') {
			return {
				front: [
					{ key: 'company', xMm: 28, yMm: 7.5, maxWMm: 55, fontFamily: fH, fontSizePt: 10.5, bold: true, align: 'right', color: ca, iconType: 'none', iconStyle: 'none' },
					{ key: 'fullname', xMm: 28, yMm: 13.5, maxWMm: 55, fontFamily: fH, fontSizePt: 12.5, bold: true, align: 'right', color: c1, iconType: 'none', iconStyle: 'none' },
					{ key: 'role', xMm: 28, yMm: 19.0, maxWMm: 55, fontFamily: fB, fontSizePt: 8.0, bold: false, align: 'right', color: c2, iconType: 'none', iconStyle: 'none' },
					{ key: 'phone', xMm: 12, yMm: 27.5, maxWMm: 71, fontFamily: fB, fontSizePt: 8.5, bold: false, align: 'right', color: c1, iconType: 'phone', iconStyle: ic },
					{ key: 'email', xMm: 12, yMm: 32.0, maxWMm: 71, fontFamily: fB, fontSizePt: 8.5, bold: false, align: 'right', color: c1, iconType: 'email', iconStyle: ic },
					{ key: 'website', xMm: 12, yMm: 36.5, maxWMm: 71, fontFamily: fB, fontSizePt: 8.5, bold: false, align: 'right', color: c1, iconType: 'website', iconStyle: ic },
					{ key: 'address', xMm: 12, yMm: 41.0, maxWMm: 71, fontFamily: fB, fontSizePt: 8.0, bold: false, align: 'right', color: c2, iconType: 'address', iconStyle: ic }
				],
				logo: { xMm: 7, yMm: 7.5, wMm: 20, hMm: 12 }
			};
		}

		if (arch === 'bottom-grid') {
			return {
				front: [
					{ key: 'company', xMm: 7, yMm: 7.5, maxWMm: 54, fontFamily: fH, fontSizePt: 11.5, bold: true, align: 'left', color: ca, iconType: 'none', iconStyle: 'none' },
					{ key: 'fullname', xMm: 7, yMm: 14.5, maxWMm: 54, fontFamily: fH, fontSizePt: 13.0, bold: true, align: 'left', color: c1, iconType: 'none', iconStyle: 'none' },
					{ key: 'role', xMm: 7, yMm: 20.5, maxWMm: 54, fontFamily: fB, fontSizePt: 8.2, bold: false, align: 'left', color: c2, iconType: 'none', iconStyle: 'none' },
					{ key: 'phone', xMm: 7, yMm: 32.0, maxWMm: 37, fontFamily: fB, fontSizePt: 8.2, bold: false, align: 'left', color: c1, iconType: 'phone', iconStyle: ic },
					{ key: 'email', xMm: 7, yMm: 37.0, maxWMm: 37, fontFamily: fB, fontSizePt: 8.2, bold: false, align: 'left', color: c1, iconType: 'email', iconStyle: ic },
					{ key: 'website', xMm: 46, yMm: 32.0, maxWMm: 37, fontFamily: fB, fontSizePt: 8.2, bold: false, align: 'left', color: c1, iconType: 'website', iconStyle: ic },
					{ key: 'address', xMm: 46, yMm: 37.0, maxWMm: 37, fontFamily: fB, fontSizePt: 8.0, bold: false, align: 'left', color: c2, iconType: 'address', iconStyle: ic }
				],
				logo: { xMm: 63, yMm: 7.5, wMm: 20, hMm: 12 }
			};
		}

		// 'editorial-airy'
		return {
			front: [
				{ key: 'fullname', xMm: 7, yMm: 8.0, maxWMm: 54, fontFamily: fH, fontSizePt: 13.5, bold: true, align: 'left', color: c1, iconType: 'none', iconStyle: 'none' },
				{ key: 'role', xMm: 7, yMm: 14.0, maxWMm: 54, fontFamily: fB, fontSizePt: 8.0, bold: false, align: 'left', color: ca, iconType: 'none', iconStyle: 'none' },
				{ key: 'company', xMm: 7, yMm: 19.2, maxWMm: 54, fontFamily: fB, fontSizePt: 8.5, bold: true, align: 'left', color: c2, iconType: 'none', iconStyle: 'none' },
				{ key: 'phone', xMm: 7, yMm: 29.0, maxWMm: 76, fontFamily: fB, fontSizePt: 8.5, bold: false, align: 'left', color: c1, iconType: 'phone', iconStyle: ic },
				{ key: 'email', xMm: 7, yMm: 33.5, maxWMm: 76, fontFamily: fB, fontSizePt: 8.5, bold: false, align: 'left', color: c1, iconType: 'email', iconStyle: ic },
				{ key: 'website', xMm: 7, yMm: 38.0, maxWMm: 76, fontFamily: fB, fontSizePt: 8.5, bold: false, align: 'left', color: c1, iconType: 'website', iconStyle: ic },
				{ key: 'address', xMm: 7, yMm: 42.2, maxWMm: 76, fontFamily: fB, fontSizePt: 7.8, bold: false, align: 'left', color: c2, iconType: 'address', iconStyle: ic }
			],
			logo: { xMm: 63, yMm: 8.0, wMm: 20, hMm: 12 }
		};
	}

	var specs = [
		// MINIMAL (5)
		{ id: 'min-01', name: 'Studio Biel & Petrol', cat: 'minimal', arch: 'left-clean', bgFront: '#FFFFFF', bgBack: '#14171F', primary: '#14171F', muted: '#5C6675', accent: '#0F766E', fontHead: 'Montserrat', fontBody: 'Lato', iconStyle: 'line' },
		{ id: 'min-02', name: 'Nordic Papyrus', cat: 'minimal', arch: 'editorial-airy', bgFront: '#FAF9F6', bgBack: '#1E242B', primary: '#1E242B', muted: '#64748B', accent: '#00A8B5', fontHead: 'Lato', fontBody: 'Open Sans', iconStyle: 'line' },
		{ id: 'min-03', name: 'Monochromatyczny Środek', cat: 'minimal', arch: 'center-classic', bgFront: '#FFFFFF', bgBack: '#111827', primary: '#111827', muted: '#6B7280', accent: '#111827', fontHead: 'Montserrat', fontBody: 'Roboto', iconStyle: 'none' },
		{ id: 'min-04', name: 'Asymetria Prawa', cat: 'minimal', arch: 'right-aligned', bgFront: '#F8FAFC', bgBack: '#0F172A', primary: '#0F172A', muted: '#475569', accent: '#0284C7', fontHead: 'Roboto', fontBody: 'Open Sans', iconStyle: 'line' },
		{ id: 'min-05', name: 'Obsidian Minimal', cat: 'minimal', arch: 'editorial-airy', bgFront: '#14171F', bgBack: '#FAF9F6', primary: '#F8FAFC', muted: '#94A3B8', accent: '#26C6DA', fontHead: 'Montserrat', fontBody: 'Lato', iconStyle: 'line' },

		// DWUKOLUMNOWE (5)
		{ id: 'col-01', name: 'Podział 50/50 B2B', cat: 'columns', arch: 'two-col', bgFront: '#FFFFFF', bgBack: '#141A24', primary: '#14171F', muted: '#5C6675', accent: '#0F766E', fontHead: 'Montserrat', fontBody: 'Lato', iconStyle: 'filled' },
		{ id: 'col-02', name: 'Dół Dwukolumnowy', cat: 'columns', arch: 'bottom-grid', bgFront: '#FAF9F6', bgBack: '#1E293B', primary: '#0F172A', muted: '#475569', accent: '#008B99', fontHead: 'Lato', fontBody: 'Open Sans', iconStyle: 'line' },
		{ id: 'col-03', name: 'Ciemny Dwukolumnowy', cat: 'columns', arch: 'two-col', bgFront: '#161A22', bgBack: '#10141B', primary: '#F8FAFC', muted: '#94A3B8', accent: '#C6A364', fontHead: 'Montserrat', fontBody: 'Lato', iconStyle: 'line' },
		{ id: 'col-04', name: 'Siwy & Grafit Grid', cat: 'columns', arch: 'bottom-grid', bgFront: '#F3F4F6', bgBack: '#1F2937', primary: '#111827', muted: '#4B5563', accent: '#374151', fontHead: 'Roboto', fontBody: 'Roboto', iconStyle: 'filled' },
		{ id: 'col-05', name: 'Błękitny Podział', cat: 'columns', arch: 'two-col', bgFront: '#FFFFFF', bgBack: '#0C4A6E', primary: '#0F172A', muted: '#64748B', accent: '#0369A1', fontHead: 'Open Sans', fontBody: 'Lato', iconStyle: 'line' },

		// PRAWO / FINANSE (4)
		{ id: 'law-01', name: 'Kancelaria Granat & Złoto', cat: 'law', arch: 'center-classic', bgFront: '#101D30', bgBack: '#0B1524', primary: '#F8FAFC', muted: '#B7C4D6', accent: '#C6A364', fontHead: 'Playfair Display', fontBody: 'Lato', iconStyle: 'line' },
		{ id: 'law-02', name: 'Kość Słoniowa & Mosiądz', cat: 'law', arch: 'editorial-airy', bgFront: '#F9F7F2', bgBack: '#132238', primary: '#132238', muted: '#546175', accent: '#A68346', fontHead: 'Playfair Display', fontBody: 'Open Sans', iconStyle: 'line' },
		{ id: 'law-03', name: 'Notariat Klasyczny', cat: 'law', arch: 'two-col', bgFront: '#FFFFFF', bgBack: '#1E293B', primary: '#1E293B', muted: '#64748B', accent: '#8F2D36', fontHead: 'Playfair Display', fontBody: 'Lato', iconStyle: 'filled' },
		{ id: 'law-04', name: 'Finanse & Doradztwo', cat: 'law', arch: 'bottom-grid', bgFront: '#14171F', bgBack: '#10141B', primary: '#F8FAFC', muted: '#9CA3AF', accent: '#D4AF37', fontHead: 'Montserrat', fontBody: 'Lato', iconStyle: 'line' },

		// MEDYCYNA / ZDROWIE (4)
		{ id: 'med-01', name: 'Klinika Aqua', cat: 'medical', arch: 'left-clean', bgFront: '#FFFFFF', bgBack: '#0E7490', primary: '#0F252C', muted: '#56707A', accent: '#00A8B5', fontHead: 'Lato', fontBody: 'Open Sans', iconStyle: 'filled' },
		{ id: 'med-02', name: 'Stomatologia Mięta', cat: 'medical', arch: 'bottom-grid', bgFront: '#F2FBF9', bgBack: '#134E4A', primary: '#134E4A', muted: '#4B6B67', accent: '#0D9488', fontHead: 'Montserrat', fontBody: 'Lato', iconStyle: 'line' },
		{ id: 'med-03', name: 'Fizjoterapia Błękit', cat: 'medical', arch: 'two-col', bgFront: '#FFFFFF', bgBack: '#0369A1', primary: '#0C4A6E', muted: '#475569', accent: '#0284C7', fontHead: 'Open Sans', fontBody: 'Roboto', iconStyle: 'filled' },
		{ id: 'med-04', name: 'Gabinet Spokój', cat: 'medical', arch: 'center-classic', bgFront: '#F8FAFC', bgBack: '#1E3A4C', primary: '#1E3A4C', muted: '#64748B', accent: '#2F7D6D', fontHead: 'Lato', fontBody: 'Lato', iconStyle: 'line' },

		// BEAUTY / WELLNESS (4)
		{ id: 'bea-01', name: 'Kaszmir & Złoto', cat: 'beauty', arch: 'center-classic', bgFront: '#FAF5EE', bgBack: '#2A231E', primary: '#29211C', muted: '#786A60', accent: '#B58D54', fontHead: 'Playfair Display', fontBody: 'Lato', iconStyle: 'line' },
		{ id: 'bea-02', name: 'Pudrowy Minimal', cat: 'beauty', arch: 'editorial-airy', bgFront: '#FDF8F6', bgBack: '#3B2D2A', primary: '#2B201D', muted: '#7C6762', accent: '#B36A5E', fontHead: 'Playfair Display', fontBody: 'Open Sans', iconStyle: 'none' },
		{ id: 'bea-03', name: 'Glamour Czerń & Szampan', cat: 'beauty', arch: 'right-aligned', bgFront: '#1C1817', bgBack: '#141110', primary: '#F8F4EE', muted: '#C6BBAE', accent: '#C9A769', fontHead: 'Playfair Display', fontBody: 'Lato', iconStyle: 'line' },
		{ id: 'bea-04', name: 'Botaniczne SPA', cat: 'beauty', arch: 'left-clean', bgFront: '#F5F7F2', bgBack: '#1F3A2E', primary: '#1E3228', muted: '#5B7064', accent: '#3F6A52', fontHead: 'Playfair Display', fontBody: 'Lato', iconStyle: 'line' },

		// ARCHITEKTURA / BUDOWLANKA (4)
		{ id: 'arc-01', name: 'Architektura Brutalist', cat: 'arch', arch: 'two-col', bgFront: '#F7F6F3', bgBack: '#1F2429', primary: '#1B1F24', muted: '#5B626B', accent: '#B5623D', fontHead: 'Montserrat', fontBody: 'Roboto', iconStyle: 'filled' },
		{ id: 'arc-02', name: 'Inżynieria Stal & Bursztyn', cat: 'arch', arch: 'bottom-grid', bgFront: '#191B1F', bgBack: '#111316', primary: '#F6F7F9', muted: '#AEB5C0', accent: '#D97706', fontHead: 'Montserrat', fontBody: 'Roboto', iconStyle: 'filled' },
		{ id: 'arc-03', name: 'Deweloper Modern', cat: 'arch', arch: 'left-clean', bgFront: '#FFFFFF', bgBack: '#27272A', primary: '#18181B', muted: '#52525B', accent: '#EA580C', fontHead: 'Montserrat', fontBody: 'Open Sans', iconStyle: 'line' },
		{ id: 'arc-04', name: 'Pracownia Wnętrz', cat: 'arch', arch: 'right-aligned', bgFront: '#FAF8F5', bgBack: '#292524', primary: '#1C1917', muted: '#57534E', accent: '#78716C', fontHead: 'Lato', fontBody: 'Lato', iconStyle: 'line' },

		// IT / USŁUGI (4)
		{ id: 'it-01', name: 'Cyber Indigo', cat: 'it', arch: 'left-clean', bgFront: '#0F1623', bgBack: '#0B101A', primary: '#F8FAFC', muted: '#94A3B8', accent: '#06B6D4', fontHead: 'Montserrat', fontBody: 'Roboto', iconStyle: 'line' },
		{ id: 'it-02', name: 'SaaS Clean Indigo', cat: 'it', arch: 'bottom-grid', bgFront: '#FFFFFF', bgBack: '#1E1B4B', primary: '#0F172A', muted: '#475569', accent: '#4F46E5', fontHead: 'Montserrat', fontBody: 'Open Sans', iconStyle: 'filled' },
		{ id: 'it-03', name: 'Agencja Kreatywna', cat: 'it', arch: 'editorial-airy', bgFront: '#F8FAFC', bgBack: '#111827', primary: '#0F172A', muted: '#64748B', accent: '#DB2777', fontHead: 'Montserrat', fontBody: 'Lato', iconStyle: 'line' },
		{ id: 'it-04', name: 'Tech Violet Dark', cat: 'it', arch: 'two-col', bgFront: '#13111C', bgBack: '#0D0B14', primary: '#F8FAFC', muted: '#A5B4FC', accent: '#8B5CF6', fontHead: 'Roboto', fontBody: 'Open Sans', iconStyle: 'filled' }
	];

	win.IZ_CARD_PRESETS = specs.map(function (s) {
		var built = buildArchetype(s.arch, s);
		var backTextCol = s.bgBack && (parseInt(s.bgBack.slice(1, 3), 16) * 0.299 + parseInt(s.bgBack.slice(3, 5), 16) * 0.587 + parseInt(s.bgBack.slice(5, 7), 16) * 0.114) < 135 ? '#F8FAFC' : '#14171F';
		return {
			id: s.id,
			name: s.name,
			cat: s.cat,
			bgFront: s.bgFront,
			bgBack: s.bgBack,
			accent: s.accent,
			primary: s.primary,
			fontHead: s.fontHead,
			fontBody: s.fontBody,
			front: built.front,
			logo: built.logo,
			back: [
				{ key: 'company', xMm: 8, yMm: 22.0, maxWMm: 74, fontFamily: s.fontHead, fontSizePt: 12.5, bold: true, align: 'center', color: backTextCol, iconType: 'none', iconStyle: 'none' },
				{ key: 'website', xMm: 8, yMm: 35.0, maxWMm: 74, fontFamily: s.fontBody, fontSizePt: 9.0, bold: false, align: 'center', color: s.accent, iconType: 'none', iconStyle: 'none' }
			],
			backLogo: { xMm: 33, yMm: 8.5, wMm: 24, hMm: 12 }
		};
	});
})(window);
