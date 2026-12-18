/**
 * iZebra.pl — 65 dwustronnych szablonów wizytówek (46 nowych teł graficznych + 19 czystych układów wektorowych)
 * 100% CMYK-ready, wysoki kontrast, bezpieczny margines min. 6 mm, zero nachodzenia tekstu na grafiki.
 */
(function () {
	'use strict';

	window.IZ_CARD_CATEGORIES = [
		{ id: 'all', label: 'Wszystkie' },
		{ id: 'minimal', label: 'Minimalistyczne & Czyste' },
		{ id: 'business', label: 'Biznes, Prawo & Finanse' },
		{ id: 'beauty', label: 'Beauty, Fryzjer & Kosmetologia' },
		{ id: 'medical', label: 'Medycyna, Stomatologia & Fizjoterapia' },
		{ id: 'construction', label: 'Budowlanka, Architektura & Nieruchomości' },
		{ id: 'auto', label: 'Motoryzacja, Transport & Serwis' },
		{ id: 'it', label: 'IT, Marketing & Kreatywne' },
		{ id: 'gastro', label: 'Gastronomia, Rzemiosło & Usługi' }
	];

	// [id, cat, name, desc, bgFront, bgBack, accent, primary, secondary, bgShapeFront, bgShapeBack, layoutZone, fontHead, fontBody, opts]
	const RAW_TEMPLATES = [
		// === MINIMALISTYCZNE & CZYSTE (12) ===
		['pure-white-text', 'minimal', 'Czysta Biel (Tylko Tekst)', 'Śnieżnobiałe tło, czerń 100% K, zero ozdobników', '#FFFFFF', '#FFFFFF', '#000000', '#000000', '#000000', 'none', 'none', 'center-safe', 'Montserrat', 'Roboto', {}],
		['bg-gold-brush', 'minimal', 'Czerń & Złoty Pędzel', 'Matowa czerń ze złotymi akcentami w narożnikach', '#141011', '#141011', '#E5C158', '#FFFFFF', '#E2E8F0', 'none', 'none', 'left-standard', 'Montserrat', 'Roboto', { bgImageFront: 'bg-01.jpg', bgImageBack: 'bg-01.jpg', isDarkFront: true, isDarkBack: true, textZone: { xMm: 9, yMm: 7 } }],
		['bg-white-marble', 'minimal', 'Biały Marmur & Złoto', 'Szlachetny jasny marmur ze złotym żyłkowaniem', '#F5F1EC', '#1C1917', '#B89347', '#111827', '#4B5563', 'none', 'none', 'left-standard', 'Montserrat', 'Lato', { bgImageFront: 'bg-38.jpg', bgImageBack: 'bg-38.jpg', isDarkFront: false, isDarkBack: false }],
		['bg-wave-lines', 'minimal', 'Minimal Fala Linii', 'Czysta biel z delikatną falą linii po prawej', '#FFFFFF', '#1E293B', '#334155', '#0F172A', '#475569', 'none', 'none', 'left-standard', 'Montserrat', 'Roboto', { bgImageFront: 'bg-42.jpg', isDarkFront: false, isDarkBack: true, textZone: { maxWMm: 58 } }],
		['bg-beige-watercolor', 'minimal', 'Akwarela Beż', 'Czysta biel z subtelną beżową akwarelą na brzegach', '#FDFCF9', '#292524', '#8C6D46', '#1C1917', '#57534E', 'none', 'none', 'left-standard', 'Lato', 'Roboto', { bgImageFront: 'bg-34.jpg', bgImageBack: 'bg-34.jpg', isDarkFront: false, isDarkBack: false, textZone: { xMm: 9, maxWMm: 68 } }],
		['bg-tricolor-line', 'minimal', 'Minimal Trzy Kolory', 'Biel z nowoczesną cienką linią akcentową u dołu', '#FFFFFF', '#0F172A', '#2563EB', '#0F172A', '#475569', 'none', 'none', 'left-standard', 'Montserrat', 'Open Sans', { bgImageFront: 'bg-33.jpg', isDarkFront: false, isDarkBack: true, textZone: { bottomMm: 10 } }],
		['clean-studio', 'minimal', 'Clean Studio', 'Minimalistyczna biel + linia podziału + szałwiowy rewers', '#FFFFFF', '#6B8E78', '#6B8E78', '#0F172A', '#475569', 'none', 'none', 'left-standard', 'Montserrat', 'Roboto', { hasDividerLine: true }],
		['ivory-editorial', 'minimal', 'Ivory Editorial', 'Kremowy papier + pionowy separator', '#FAF6F0', '#292524', '#8C6D46', '#1C1917', '#57534E', 'none', 'none', 'right-of-vdivider', 'Montserrat', 'Roboto', { vDividerRatio: 0.36 }],
		['nordic-stone', 'minimal', 'Nordic Stone', 'Chłodny kamień + podwójna linia podziału', '#F1F5F9', '#0F172A', '#475569', '#0F172A', '#475569', 'none', 'none', 'left-standard', 'Lato', 'Open Sans', { doubleDivider: true }],
		['split-contrast', 'minimal', 'Split Contrast', '42% grafit po lewej + 58% czysta biel', '#FFFFFF', '#14171F', '#14171F', '#0F172A', '#475569', 'split-left-42', 'none', 'right-of-left-panel', 'Montserrat', 'Roboto', {}],
		['swiss-grid', 'minimal', 'Swiss Grid', 'Szwajcarska typografia + cienka linia czerwieni', '#FFFFFF', '#B91C1C', '#DC2626', '#000000', '#374151', 'none', 'none', 'left-standard', 'Montserrat', 'Roboto', { hasDividerLine: true }],
		['sand-minimal', 'minimal', 'Sand Minimal', 'Piaskowy beż + czarny akcent dolny', '#F5EFE6', '#1C1917', '#1C1917', '#1C1917', '#57534E', 'bottom-strip', 'none', 'left-standard', 'Lato', 'Roboto', { textZone: { bottomMm: 8 } }],

		// === BIZNES, PRAWO & FINANSE (11) ===
		['bg-navy-world', 'business', 'Granat Mapa Świata', 'Głęboki granat z dyskretną mapą świata', '#232842', '#232842', '#93C5FD', '#FFFFFF', '#CBD5E1', 'none', 'none', 'left-standard', 'Montserrat', 'Roboto', { bgImageFront: 'bg-06.jpg', bgImageBack: 'bg-06.jpg', isDarkFront: true, isDarkBack: true }],
		['bg-emerald-bar', 'business', 'Krem & Szmaragdowy Pasek', 'Papier fakturowany ze szmaragdowo-złotym pasem u dołu', '#F3F1ED', '#144332', '#1B4D3E', '#111827', '#4B5563', 'none', 'none', 'left-standard', 'Montserrat', 'Lato', { bgImageFront: 'bg-26.jpg', isDarkFront: false, isDarkBack: true, textZone: { bottomMm: 10 } }],
		['bg-onyx-wire', 'business', 'Onyks Złota Geometria', 'Ciemna czerń ze złotą siatką geometryczną', '#181415', '#181415', '#D4AF37', '#FFFFFF', '#E2E8F0', 'none', 'none', 'left-standard', 'Montserrat', 'Roboto', { bgImageFront: 'bg-02.jpg', bgImageBack: 'bg-02.jpg', isDarkFront: true, isDarkBack: true, textZone: { yMm: 7 } }],
		['bg-black-gold-wave', 'business', 'Czerń & Złota Fala', 'Głęboka czerń ze świetlistą złotą falą', '#18120E', '#18120E', '#F5C451', '#FFFFFF', '#FDE68A', 'none', 'none', 'left-standard', 'Montserrat', 'Lato', { bgImageFront: 'bg-25.jpg', bgImageBack: 'bg-25.jpg', isDarkFront: true, isDarkBack: true, textZone: { maxWMm: 58 } }],
		['bg-forest-shadow', 'business', 'Butelkowa Zieleń', 'Szlachetna ciemna zieleń z miękkim światłocieniem', '#1B4E37', '#1B4E37', '#D4AF37', '#FFFFFF', '#D1FAE5', 'none', 'none', 'left-standard', 'Montserrat', 'Roboto', { bgImageFront: 'bg-22.jpg', bgImageBack: 'bg-22.jpg', isDarkFront: true, isDarkBack: true }],
		['bg-world-dots', 'business', 'Biel Mapa Kropkowa', 'Jasna biznesowa biel z beżową mapą punktową', '#FDF9F4', '#292524', '#8C6D46', '#0F172A', '#475569', 'none', 'none', 'left-standard', 'Lato', 'Roboto', { bgImageFront: 'bg-11.jpg', bgImageBack: 'bg-11.jpg', isDarkFront: false, isDarkBack: false }],
		['bg-blue-wave-top', 'business', 'Błękitna Fala Góra', 'Korporacyjny granatowy pas u góry + czysta biel', '#FFFFFF', '#1E4E8C', '#1E4E8C', '#0F172A', '#475569', 'none', 'none', 'top-banner-split', 'Montserrat', 'Roboto', { bgImageFront: 'bg-20.jpg', isDarkFront: false, isDarkBack: true, textZone: { topBannerRatio: 0.36 } }],
		['bg-steel-blue', 'business', 'Stalowy Błękit Mat', 'Nowoczesny matowy błękit z białą typografią', '#4686AC', '#4686AC', '#FFFFFF', '#FFFFFF', '#E0F2FE', 'none', 'none', 'left-standard', 'Montserrat', 'Open Sans', { bgImageFront: 'bg-17.jpg', bgImageBack: 'bg-17.jpg', isDarkFront: true, isDarkBack: true }],
		['executive-split', 'business', 'Executive Split', 'Górne 38% granat + białe dane na dole', '#FFFFFF', '#0F3460', '#0F3460', '#0F172A', '#475569', 'split-top-38', 'none', 'top-banner-split', 'Montserrat', 'Roboto', {}],
		['corporate-pillar', 'business', 'Corporate Pillar', 'Butelkowa zieleń — wyraźny lewy pas boczny', '#FFFFFF', '#1B4332', '#1B4332', '#0F172A', '#475569', 'left-pillar', 'none', 'left-pillar-offset', 'Montserrat', 'Lato', {}],
		['notary-navy', 'business', 'Notariusz Granat', '42% granat po lewej + 58% kość słoniowa', '#FAF8F5', '#0F2544', '#0F2544', '#0F172A', '#475569', 'split-left-42', 'none', 'right-of-left-panel', 'Lato', 'Roboto', {}],

		// === BEAUTY, FRYZJER & KOSMETOLOGIA (11) ===
		['bg-blush-onyx', 'beauty', 'Różowy Onyks Marmur', 'Ciepły beżowo-różowy kamień o miękkiej fakturze', '#EAD6CA', '#3D2E27', '#8C5E4A', '#1F1715', '#5C463B', 'none', 'none', 'left-standard', 'Montserrat', 'Lato', { bgImageFront: 'bg-05.jpg', bgImageBack: 'bg-05.jpg', isDarkFront: false, isDarkBack: false }],
		['bg-cream-gold-swirl', 'beauty', 'Krem & Złote Fale', 'Jedwabisty krem ze złotymi akcentami w rogach', '#F6F0E2', '#3B2E22', '#B58D47', '#1C1917', '#57534E', 'none', 'none', 'left-standard', 'Montserrat', 'Lato', { bgImageFront: 'bg-07.jpg', bgImageBack: 'bg-07.jpg', isDarkFront: false, isDarkBack: false, textZone: { xMm: 9, yMm: 7, maxWMm: 66 } }],
		['bg-magenta-silk', 'beauty', 'Magenta Jedwabna Fala', 'Czysta biel po lewej + wyrazista fala magenta', '#FFFFFF', '#BE185D', '#DB2777', '#1F172A', '#4B5563', 'none', 'none', 'left-standard', 'Montserrat', 'Open Sans', { bgImageFront: 'bg-18.jpg', isDarkFront: false, isDarkBack: true, textZone: { maxWMm: 44 } }],
		['bg-lavender-roses', 'beauty', 'Lawendowe Róże Krem', 'Kremowy środek z akwarelowymi różami w narożnikach', '#FCF0DA', '#4C1D57', '#7E3F8F', '#2E1038', '#5B3A66', 'none', 'none', 'center-safe', 'Montserrat', 'Lato', { bgImageFront: 'bg-08.jpg', isDarkFront: false, isDarkBack: true, textZone: { xMm: 14, yMm: 8, maxWMm: 62, bottomMm: 8 } }],
		['bg-peach-flowers', 'beauty', 'Brzoskwiniowe Kwiaty', 'Śnieżna biel z delikatnymi kwiatami w rogach', '#FFFFFF', '#8C5B4A', '#C27D63', '#2B1F1A', '#6B5248', 'none', 'none', 'center-safe', 'Montserrat', 'Open Sans', { bgImageFront: 'bg-19.jpg', isDarkFront: false, isDarkBack: true, textZone: { xMm: 13, yMm: 8, maxWMm: 64, bottomMm: 8 } }],
		['bg-blush-minimal', 'beauty', 'Pudrowy Róż Minimal', 'Gładki pastelowy pudrowy róż o wysokiej czytelności', '#FFDFDB', '#3D2228', '#9D4456', '#2D1B22', '#66434E', 'none', 'none', 'left-standard', 'Montserrat', 'Lato', { bgImageFront: 'bg-14.jpg', bgImageBack: 'bg-14.jpg', isDarkFront: false, isDarkBack: false }],
		['bg-pink-mist', 'beauty', 'Różowa Mgła Dół', 'Czysta biel z pastelową różową falą u dołu', '#FFFFFF', '#9D174D', '#BE185D', '#1F2937', '#4B5563', 'none', 'none', 'left-standard', 'Lato', 'Open Sans', { bgImageFront: 'bg-27.jpg', isDarkFront: false, isDarkBack: true, textZone: { bottomMm: 10 } }],
		['bg-lilac-aqua', 'beauty', 'Liliowa Akwarela', 'Delikatna pastelowa faktura akwarelowa w liliach', '#D7BED8', '#3B1D4A', '#6B21A8', '#1E1035', '#4C2A63', 'none', 'none', 'left-standard', 'Montserrat', 'Lato', { bgImageFront: 'bg-39.jpg', bgImageBack: 'bg-39.jpg', isDarkFront: false, isDarkBack: false }],
		['bg-plum-bokeh', 'beauty', 'Głęboki Fiolet Bokeh', 'Ciemna śliwka z miękkim efektem bokeh w rogach', '#3C224D', '#3C224D', '#E879F9', '#FFFFFF', '#F3E8FF', 'none', 'none', 'left-standard', 'Montserrat', 'Roboto', { bgImageFront: 'bg-46.jpg', bgImageBack: 'bg-46.jpg', isDarkFront: true, isDarkBack: true }],
		['soft-editorial', 'beauty', 'Soft Editorial', 'Ciepły krem + elegancki pionowy separator', '#FAF5EE', '#8C6D53', '#8C6D53', '#2D241E', '#6B5B4D', 'none', 'none', 'right-of-vdivider', 'Montserrat', 'Lato', { vDividerRatio: 0.36 }],
		['botanical-kraft', 'beauty', 'Botanical Kaszmir', 'Kaszmir + podwójna linia terakoty', '#F4ECE4', '#A65D43', '#A65D43', '#2B1F1A', '#6D5246', 'none', 'none', 'left-standard', 'Montserrat', 'Lato', { doubleDivider: true }],

		// === MEDYCYNA, STOMATOLOGIA & FIZJOTERAPIA (7) ===
		['bg-blue-halftone', 'medical', 'Biel & Błękitny Raster', 'Czysta kliniczna biel z błękitnym rastrem w rogu', '#FFFFFF', '#0369A1', '#0284C7', '#0F172A', '#475569', 'none', 'none', 'left-standard', 'Montserrat', 'Open Sans', { bgImageFront: 'bg-49.jpg', isDarkFront: false, isDarkBack: true, textZone: { maxWMm: 58 } }],
		['bg-green-corners', 'medical', 'Biel & Zielone Narożniki', 'Czysta biel ze świeżymi zielonymi akcentami', '#FFFFFF', '#15803D', '#16A34A', '#0F172A', '#374151', 'none', 'none', 'left-standard', 'Montserrat', 'Roboto', { bgImageFront: 'bg-15.jpg', isDarkFront: false, isDarkBack: true, textZone: { xMm: 11, yMm: 7, maxWMm: 66 } }],
		['bg-botanical-vine', 'medical', 'Botaniczne Pnącza', 'Miętowo-kremowe tło z delikatną gałązką po prawej', '#F5EDD8', '#2F5D46', '#3F7D58', '#1B2E26', '#4A6358', 'none', 'none', 'left-standard', 'Lato', 'Open Sans', { bgImageFront: 'bg-24.jpg', isDarkFront: false, isDarkBack: true, textZone: { maxWMm: 54 } }],
		['bg-cubes-blue', 'medical', 'Błękitne Kąty 3D', 'Biała struktura 3D z błękitnym akcentem w rogu', '#F7F9F9', '#0284C7', '#0284C7', '#0F172A', '#475569', 'none', 'none', 'left-standard', 'Montserrat', 'Roboto', { bgImageFront: 'bg-12.jpg', isDarkFront: false, isDarkBack: true, textZone: { maxWMm: 58 } }],
		['bg-frost-wave', 'medical', 'Chłodnictwo & Świeżość', 'Błękitna fala u góry + czysta przestrzeń pod treść', '#FFFFFF', '#1E40AF', '#0284C7', '#0F172A', '#475569', 'none', 'none', 'left-standard', 'Montserrat', 'Open Sans', { bgImageFront: 'bg-48.jpg', isDarkFront: false, isDarkBack: true, textZone: { yMm: 18, bottomMm: 6 } }],
		['medical-care', 'medical', 'Medical & Care', 'Jasna mięta + miękki subtelny blok po prawej', '#F4FBFA', '#0F766E', '#0D9488', '#0F172A', '#334155', 'soft-pill', 'none', 'left-standard', 'Montserrat', 'Roboto', {}],
		['physio-teal', 'medical', 'Fizjoterapia Turkus', '42% turkus po lewej + 58% czysta biel', '#FFFFFF', '#0F766E', '#0F766E', '#0F172A', '#475569', 'split-left-42', 'none', 'right-of-left-panel', 'Montserrat', 'Roboto', {}],

		// === BUDOWLANKA, ARCHITEKTURA & NIERUCHOMOŚCI (6) ===
		['bg-oak-wood', 'construction', 'Naturalne Drewno Dąb', 'Ciepła faktura naturalnego jasnego dębu', '#D9C194', '#3E2718', '#5C3A21', '#1C120A', '#4A2F1D', 'none', 'none', 'left-standard', 'Montserrat', 'Lato', { bgImageFront: 'bg-29.jpg', bgImageBack: 'bg-29.jpg', isDarkFront: false, isDarkBack: false }],
		['bg-graphite-brick', 'construction', 'Grafit & Cegła Góra', 'Czysta biel z grafitowo-ceglanym pasem górnym', '#FFFFFF', '#272932', '#9A3412', '#0F172A', '#475569', 'none', 'none', 'left-standard', 'Montserrat', 'Roboto', { bgImageFront: 'bg-35.jpg', isDarkFront: false, isDarkBack: true, textZone: { yMm: 13 } }],
		['bg-terracotta-sun', 'construction', 'Terakota Słońce', 'Ciepły beż architektoniczny + koło terakoty', '#EFE9E3', '#9A3412', '#EA580C', '#1C1917', '#57534E', 'none', 'none', 'left-standard', 'Montserrat', 'Lato', { bgImageFront: 'bg-43.jpg', isDarkFront: false, isDarkBack: true, textZone: { maxWMm: 52 } }],
		['bg-red-header', 'construction', 'Czerwony Panel Góra', 'Mocny ceglany nagłówek + czysta biel pod kontakty', '#FFFFFF', '#C83B2B', '#C83B2B', '#0F172A', '#475569', 'none', 'none', 'top-banner-split', 'Montserrat', 'Roboto', { bgImageFront: 'bg-31.jpg', isDarkFront: false, isDarkBack: true, textZone: { topBannerRatio: 0.30 } }],
		['developer-slate', 'construction', 'Deweloper Slate', 'Biel + górny panel grafitowy 38%', '#FFFFFF', '#334155', '#334155', '#0F172A', '#475569', 'split-top-38', 'none', 'top-banner-split', 'Montserrat', 'Roboto', {}],
		['carpentry-oak', 'construction', 'Stolarstwo Dąb', 'Krem + brązowy pas boczny po lewej', '#FAF6F0', '#5C3A21', '#784B2A', '#291B12', '#5C4332', 'left-pillar', 'none', 'left-pillar-offset', 'Montserrat', 'Lato', {}],

		// === MOTORYZACJA, TRANSPORT & SERWIS (6) ===
		['bg-black-red-ribbon', 'auto', 'Czerń & Czerwona Wstęga', 'Dynamiczna czerwona wstęga + czarna strefa danych', '#141213', '#141213', '#EF4444', '#FFFFFF', '#E2E8F0', 'none', 'none', 'right-of-left-panel', 'Montserrat', 'Roboto', { bgImageFront: 'bg-52.jpg', isDarkFront: true, isDarkBack: true, vDividerRatio: 0.35, textZone: { xMm: 36, yMm: 7, maxWMm: 46, bottomMm: 7 } }],
		['bg-black-crimson-arc', 'auto', 'Czerń & Czerwony Łuk', 'Głęboka czerń z ognistym czerwonym łukiem', '#160B0C', '#160B0C', '#EF4444', '#FFFFFF', '#FECACA', 'none', 'none', 'left-standard', 'Montserrat', 'Roboto', { bgImageFront: 'bg-41.jpg', bgImageBack: 'bg-41.jpg', isDarkFront: true, isDarkBack: true, textZone: { maxWMm: 46 } }],
		['bg-mechanic-gears', 'auto', 'Mechanika Zębatki', 'Matowa czerń z miedzianymi kołami zębatymi u góry', '#150F12', '#150F12', '#EA580C', '#FFFFFF', '#FDBA74', 'none', 'none', 'left-standard', 'Montserrat', 'Roboto', { bgImageFront: 'bg-30.jpg', isDarkFront: true, isDarkBack: true, textZone: { yMm: 10 } }],
		['bg-blue-red-stripe', 'auto', 'Biel & Pasek Granat-Czerwień', 'Czysta biel z motoryzacyjnym paskiem u dołu', '#FFFFFF', '#0F2544', '#1D4ED8', '#0F172A', '#475569', 'none', 'none', 'left-standard', 'Montserrat', 'Open Sans', { bgImageFront: 'bg-09.jpg', isDarkFront: false, isDarkBack: true, textZone: { bottomMm: 10 } }],
		['bg-teal-ribbon', 'auto', 'Czerń & Turkus Wstęga', 'Głęboka czerń z wyrazistą turkusową wstęgą', '#0D1416', '#0D1416', '#00B8C4', '#FFFFFF', '#E2E8F0', 'none', 'none', 'left-standard', 'Montserrat', 'Roboto', { bgImageFront: 'bg-04.jpg', isDarkFront: true, isDarkBack: true, textZone: { yMm: 8 } }],
		['cargo-teal', 'auto', 'Cargo Express', '42% ciemny turkus po lewej + 58% biel', '#FFFFFF', '#115E59', '#0F766E', '#0F172A', '#475569', 'split-left-42', 'none', 'right-of-left-panel', 'Montserrat', 'Roboto', {}],

		// === IT, MARKETING & KREATYWNE (7) ===
		['bg-digital-wave', 'it', 'Cyfrowa Fala Granat', 'Biel + nowoczesna granatowa fala cyfrowa u dołu', '#FFFFFF', '#172554', '#2563EB', '#0F172A', '#475569', 'none', 'none', 'left-standard', 'Montserrat', 'Roboto', { bgImageFront: 'bg-40.jpg', isDarkFront: false, isDarkBack: true, textZone: { bottomMm: 13 } }],
		['bg-purple-mint', 'it', 'Fiolet & Miętowy Raster', 'Głęboki fiolet z miętowym rastrem w górnym rogu', '#332352', '#332352', '#6EE7B7', '#FFFFFF', '#DDD6FE', 'none', 'none', 'left-standard', 'Montserrat', 'Roboto', { bgImageFront: 'bg-45.jpg', bgImageBack: 'bg-45.jpg', isDarkFront: true, isDarkBack: true }],
		['bg-obsidian-glow', 'it', 'Onyks & Fioletowy Blask', 'Głęboka czerń z subtelną fioletową poświatą', '#1C141C', '#1C141C', '#C084FC', '#FFFFFF', '#E2E8F0', 'none', 'none', 'left-standard', 'Montserrat', 'Open Sans', { bgImageFront: 'bg-47.jpg', bgImageBack: 'bg-47.jpg', isDarkFront: true, isDarkBack: true }],
		['bg-coral-gradient', 'it', 'Koralowy Gradient', 'Energetyczny koralowo-pomarańczowy gradient', '#DF553D', '#DF553D', '#FFFFFF', '#FFFFFF', '#FFF1EC', 'none', 'none', 'left-standard', 'Montserrat', 'Roboto', { bgImageFront: 'bg-03.jpg', bgImageBack: 'bg-03.jpg', isDarkFront: true, isDarkBack: true }],
		['bg-navy-shards', 'it', 'Dynamiczny Granat & Fiolet', 'Biel po lewej + dynamiczny geometryczny róg', '#FFFFFF', '#1E1B4B', '#3730A3', '#0F172A', '#475569', 'none', 'none', 'left-standard', 'Montserrat', 'Roboto', { bgImageFront: 'bg-16.jpg', isDarkFront: false, isDarkBack: true, textZone: { yMm: 15, maxWMm: 50 } }],
		['bg-bauhaus-pastel', 'it', 'Bauhaus Pastel', 'Kremowe tło z nowoczesnymi kształtami Bauhaus', '#FCECD2', '#1E293B', '#EA580C', '#0F172A', '#475569', 'none', 'none', 'left-standard', 'Lato', 'Open Sans', { bgImageFront: 'bg-37.jpg', isDarkFront: false, isDarkBack: true, textZone: { xMm: 10, yMm: 8, maxWMm: 56 } }],
		['saas-indigo', 'it', 'SaaS & Product', '42% indygo po lewej + 58% czysta biel', '#FFFFFF', '#312E81', '#4338CA', '#0F172A', '#475569', 'split-left-42', 'none', 'right-of-left-panel', 'Roboto', 'Roboto', {}],

		// === GASTRONOMIA, RZEMIOSŁO & USŁUGI (5) ===
		['bg-embossed-leaves', 'gastro', 'Tłoczone Liście Krem', 'Ciepły papier z subtelnym tłoczeniem liści', '#F7EEDE', '#3D2E22', '#785A40', '#291B12', '#5C4636', 'none', 'none', 'left-standard', 'Montserrat', 'Lato', { bgImageFront: 'bg-23.jpg', bgImageBack: 'bg-23.jpg', isDarkFront: false, isDarkBack: false }],
		['bg-orient-waves', 'gastro', 'Złote Fale Orient', 'Ciepła biel ze złotymi falami w dolnym rogu', '#F9F4EF', '#78350F', '#D97706', '#1C1917', '#57534E', 'none', 'none', 'left-standard', 'Lato', 'Open Sans', { bgImageFront: 'bg-50.jpg', isDarkFront: false, isDarkBack: true, textZone: { maxWMm: 56 } }],
		['bg-peach-aqua', 'gastro', 'Brzoskwiniowa Akwarela', 'Rzemieślnicza ciepła akwarela w odcieniach brzoskwini', '#F4D4C4', '#5C2C1A', '#9A3412', '#29170B', '#5E3A24', 'none', 'none', 'left-standard', 'Montserrat', 'Lato', { bgImageFront: 'bg-44.jpg', bgImageBack: 'bg-44.jpg', isDarkFront: false, isDarkBack: false }],
		['bg-floral-frame', 'gastro', 'Kwiatowa Ramka', 'Kolorowa kwiatowa oprawa z czystym białym środkiem', '#FFFFFF', '#7E3F8F', '#BE185D', '#1F2937', '#4B5563', 'none', 'none', 'center-safe', 'Montserrat', 'Lato', { bgImageFront: 'bg-21.jpg', isDarkFront: false, isDarkBack: true, textZone: { xMm: 12, yMm: 9, maxWMm: 66, bottomMm: 9 } }],
		['catering-wine', 'gastro', 'Catering & Bankiety', '42% bordo po lewej + 58% czysta biel', '#FFFFFF', '#7F1D1D', '#991B1B', '#0F172A', '#475569', 'split-left-42', 'none', 'right-of-left-panel', 'Montserrat', 'Roboto', {}]
	];

	window.IZ_CARD_TEMPLATES = RAW_TEMPLATES.map(function (r) {
		const o = r[14] || {};
		return {
			id: r[0],
			cat: r[1],
			name: r[2],
			desc: r[3],
			bgFront: r[4],
			bgBack: r[5],
			accent: r[6],
			primary: r[7],
			secondary: r[8],
			bgShapeFront: r[9],
			bgShapeBack: r[10],
			layoutZone: r[11],
			fontHead: r[12] || 'Montserrat',
			fontBody: r[13] || 'Roboto',
			frameInsetMm: o.frameInsetMm || 0,
			vDividerRatio: o.vDividerRatio || 0,
			hasDividerLine: !!o.hasDividerLine,
			doubleDivider: !!o.doubleDivider,
			bgImageFront: o.bgImageFront || '',
			bgImageBack: o.bgImageBack || '',
			isDarkFront: typeof o.isDarkFront === 'boolean' ? o.isDarkFront : null,
			isDarkBack: typeof o.isDarkBack === 'boolean' ? o.isDarkBack : null,
			textZone: o.textZone || null
		};
	});
})();
