/**
 * iZebra.pl — 100 dwustronnych szablonów wizytówek w stylu Canva (100% CMYK-ready, bezszeryfowy start)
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
		// === MINIMALISTYCZNE & CZYSTE (16) ===
		['pure-white-text', 'minimal', 'Czysta Biel (Tylko Tekst)', 'Śnieżnobiałe tło, czerń 100% K, zero ramek i pasków', '#FFFFFF', '#FFFFFF', '#000000', '#000000', '#000000', 'none', 'none', 'center-safe', 'Montserrat', 'Roboto', {}],
		['clean-studio', 'minimal', 'Clean Studio', 'Minimalistyczna biel + szałwiowy rewers', '#FFFFFF', '#6B8E78', '#6B8E78', '#0F172A', '#475569', 'none', 'center-badge', 'left-standard', 'Montserrat', 'Roboto', { hasDividerLine: true }],
		['mono-corners', 'minimal', 'Mono Narożniki', 'Czysta biel + otwarte narożniki 4 mm', '#FFFFFF', '#111827', '#111827', '#111827', '#4B5563', 'corner-brackets', 'corner-brackets', 'center-safe', 'Montserrat', 'Lato', {}],
		['ivory-editorial', 'minimal', 'Ivory Editorial', 'Kremowy papier + pionowy separator', '#FAF6F0', '#292524', '#8C6D46', '#1C1917', '#57534E', 'none', 'double-frame', 'right-of-vdivider', 'Montserrat', 'Roboto', { vDividerRatio: 0.36 }],
		['nordic-stone', 'minimal', 'Nordic Stone', 'Chłodny kamień + podwójna linia', '#F1F5F9', '#0F172A', '#475569', '#0F172A', '#475569', 'none', 'none', 'left-standard', 'Lato', 'Open Sans', { doubleDivider: true }],
		['noir-gold-clean', 'minimal', 'Czerń & Złoto', 'Głęboki grafit + złota ramka 4 mm', '#14171F', '#14171F', '#D4AF37', '#FFFFFF', '#E2E8F0', 'double-frame', 'center-badge', 'center-safe', 'Montserrat', 'Roboto', {}],
		['split-contrast', 'minimal', 'Split Contrast', '42% grafit + 58% biel', '#FFFFFF', '#14171F', '#14171F', '#0F172A', '#475569', 'split-left-42', 'none', 'right-of-left-panel', 'Montserrat', 'Roboto', {}],
		['two-tone-mono', 'minimal', 'Two-Tone Mono', '50/50 biel i głęboka czerń', '#FFFFFF', '#0F172A', '#0F172A', '#0F172A', '#334155', 'two-tone-card', 'split-left-42', 'left-standard', 'Roboto', 'Roboto', {}],
		['swiss-grid', 'minimal', 'Swiss Grid', 'Szwajcarska typografia + cienka linia', '#FFFFFF', '#DC2626', '#DC2626', '#000000', '#374151', 'none', 'none', 'left-standard', 'Montserrat', 'Roboto', { hasDividerLine: true }],
		['graphite-arc', 'minimal', 'Graphite Arc', 'Jasny popiel + miękki łuk z boku', '#F8FAFC', '#1E293B', '#334155', '#0F172A', '#475569', 'side-arc', 'side-arc', 'left-standard', 'Lato', 'Lato', {}],
		['champagne-frame', 'minimal', 'Champagne Frame', 'Biel + szampańska ramka wewnętrzna', '#FFFFFF', '#EFE7DA', '#B89B6A', '#1F2937', '#6B7280', 'none', 'none', 'center-safe', 'Montserrat', 'Open Sans', { frameInsetMm: 4 }],
		['silver-capsule', 'minimal', 'Silver Capsule', 'Biel + kapsuła pod logo po prawej', '#FFFFFF', '#334155', '#64748B', '#0F172A', '#475569', 'accent-pill', 'center-badge', 'left-standard', 'Roboto', 'Lato', {}],
		['slate-ribbon', 'minimal', 'Slate Ribbon', 'Biel + narożna wstęga w graficie', '#FFFFFF', '#1E293B', '#1E293B', '#0F172A', '#475569', 'ribbon-corner', 'ribbon-corner', 'left-standard', 'Montserrat', 'Roboto', {}],
		['sand-minimal', 'minimal', 'Sand Minimal', 'Piaskowy beż + czarny akcent dolny', '#F5EFE6', '#1C1917', '#1C1917', '#1C1917', '#57534E', 'bottom-strip', 'corner-brackets', 'left-standard', 'Lato', 'Roboto', {}],
		['pure-obsidian', 'minimal', 'Pure Obsidian', 'Matowa czerń + otwarte złote narożniki', '#111827', '#111827', '#C9A24D', '#FFFFFF', '#D1D5DB', 'corner-brackets', 'none', 'center-safe', 'Montserrat', 'Lato', {}],
		['ice-circle', 'minimal', 'Ice Circle', 'Biel + delikatne koło w narożniku', '#FFFFFF', '#0F172A', '#94A3B8', '#0F172A', '#475569', 'corner-circle', 'center-badge', 'left-standard', 'Open Sans', 'Roboto', {}],

		// === BIZNES, PRAWO & FINANSE (14) ===
		['royal-frame', 'business', 'Royal Frame', 'Granat + złota ramka wewnętrzna 4 mm', '#0F1E36', '#0F1E36', '#D4AF37', '#FFFFFF', '#E2E8F0', 'none', 'center-badge', 'center-safe', 'Montserrat', 'Roboto', { frameInsetMm: 4 }],
		['executive-split', 'business', 'Executive Split', 'Górne 38% granat + białe dane', '#FFFFFF', '#0F3460', '#0F3460', '#0F172A', '#475569', 'split-top-38', 'none', 'top-banner-split', 'Montserrat', 'Roboto', {}],
		['corporate-pillar', 'business', 'Corporate Pillar', 'Butelkowa zieleń — pas boczny', '#FFFFFF', '#1B4332', '#1B4332', '#0F172A', '#475569', 'left-pillar', 'double-frame', 'left-pillar-offset', 'Montserrat', 'Lato', {}],
		['legal-burgundy', 'business', 'Kancelaria Bordo', 'Krem + podwójna ramka w bordo', '#FCFBF7', '#581C1C', '#7F1D1D', '#1C1917', '#57534E', 'double-frame', 'center-badge', 'center-safe', 'Montserrat', 'Roboto', {}],
		['advocate-chevron', 'business', 'Adwokat Szewron', 'Biel + granatowy klin z boku', '#FFFFFF', '#1E3A5F', '#1E3A5F', '#0F172A', '#475569', 'chevron-side', 'chevron-side', 'left-standard', 'Montserrat', 'Lato', {}],
		['finance-emerald', 'business', 'Finanse Szmaragd', 'Ciemny szmaragd + złota linia', '#064E3B', '#064E3B', '#D4AF37', '#FFFFFF', '#D1FAE5', 'corner-brackets', 'bottom-strip', 'left-standard', 'Montserrat', 'Roboto', {}],
		['notary-navy', 'business', 'Notariusz Granat', '42% granat + 58% kość słoniowa', '#FAF8F5', '#0F2544', '#0F2544', '#0F172A', '#475569', 'split-left-42', 'double-frame', 'right-of-left-panel', 'Lato', 'Roboto', {}],
		['audit-steel', 'business', 'Audyt & Podatki', 'Stalowy błękit + dolny blok', '#FFFFFF', '#1E3A8A', '#1E3A8A', '#0F172A', '#475569', 'split-bottom', 'none', 'left-standard', 'Roboto', 'Open Sans', {}],
		['consulting-charcoal', 'business', 'Consulting Antracyt', 'Antracyt + miedziana wstęga', '#1F2937', '#111827', '#B45309', '#FFFFFF', '#E5E7EB', 'ribbon-corner', 'corner-brackets', 'left-standard', 'Montserrat', 'Roboto', {}],
		['broker-gold', 'business', 'Broker Premium', 'Biel + prawa strefa grafitowa', '#FFFFFF', '#1E293B', '#1E293B', '#0F172A', '#475569', 'split-right', 'center-badge', 'left-standard', 'Montserrat', 'Lato', {}],
		['wealth-classic', 'business', 'Wealth Classic', 'Biel + separator pionowy w granacie', '#FFFFFF', '#172554', '#172554', '#0F172A', '#475569', 'none', 'none', 'right-of-vdivider', 'Montserrat', 'Roboto', { vDividerRatio: 0.36 }],
		['insure-cobalt', 'business', 'Ubezpieczenia Kobalt', 'Biel + geometryczny narożnik kobaltowy', '#FFFFFF', '#1D4ED8', '#1D4ED8', '#0F172A', '#475569', 'geo-corner', 'side-arc', 'left-standard', 'Lato', 'Roboto', {}],
		['director-onyx', 'business', 'Dyrektor Onyx', 'Ciemny onyks + srebrna ramka', '#111827', '#1F2937', '#94A3B8', '#FFFFFF', '#CBD5E1', 'none', 'double-frame', 'center-safe', 'Montserrat', 'Open Sans', { frameInsetMm: 4 }],
		['partner-olive', 'business', 'Partner Oliwka', 'Ciepły papier + oliwkowy pas górny', '#FAF9F6', '#3F6212', '#3F6212', '#1C1917', '#57534E', 'top-strip', 'corner-brackets', 'left-standard', 'Montserrat', 'Roboto', {}],

		// === BEAUTY, FRYZJER & KOSMETOLOGIA (14) ===
		['soft-editorial', 'beauty', 'Soft Editorial', 'Ciepły krem + pionowy separator', '#FAF5EE', '#8C6D53', '#8C6D53', '#2D241E', '#6B5B4D', 'none', 'center-badge', 'right-of-vdivider', 'Montserrat', 'Lato', { vDividerRatio: 0.36 }],
		['botanical-kraft', 'beauty', 'Botanical Kaszmir', 'Kaszmir + podwójna linia terakoty', '#F4ECE4', '#A65D43', '#A65D43', '#2B1F1A', '#6D5246', 'none', 'side-arc', 'left-standard', 'Montserrat', 'Lato', { doubleDivider: true }],
		['rose-arc', 'beauty', 'Pudrowy Łuk', 'Pudrowy róż + miękki łuk z boku', '#FDF2F4', '#BE185D', '#DB2777', '#3B0764', '#6B21A8', 'side-arc', 'center-badge', 'left-standard', 'Montserrat', 'Open Sans', {}],
		['salon-champagne', 'beauty', 'Salon Szampan', 'Krem szampański + złote narożniki', '#FBF8F3', '#3D2E22', '#C59B5F', '#2B2118', '#6E5A48', 'corner-brackets', 'double-frame', 'center-safe', 'Montserrat', 'Lato', {}],
		['lash-nude', 'beauty', 'Stylizacja Rzęs Nude', 'Beż nude + koło w narożniku', '#F7EFEA', '#7C5D52', '#B08978', '#2C1E18', '#6B5046', 'corner-circle', 'center-badge', 'left-standard', 'Lato', 'Roboto', {}],
		['hair-gold-black', 'beauty', 'Fryzjer Czerń & Złoto', 'Głęboka czerń + złota wstęga', '#18181B', '#18181B', '#D4AF37', '#FFFFFF', '#E4E4E7', 'ribbon-corner', 'double-frame', 'left-standard', 'Montserrat', 'Roboto', {}],
		['spa-sage', 'beauty', 'SPA Szałwia', 'Miękka szałwia + kremowa kapsuła', '#F2F7F4', '#3F6251', '#52796F', '#1B2E26', '#4A6358', 'accent-pill', 'side-arc', 'left-standard', 'Lato', 'Open Sans', {}],
		['nails-lilac', 'beauty', 'Manicure Liliowy', 'Jasny liliowy + fioletowy łuk', '#FAF5FF', '#6B21A8', '#9333EA', '#2E1065', '#6B21A8', 'side-arc', 'corner-circle', 'left-standard', 'Montserrat', 'Lato', {}],
		['makeup-peach', 'beauty', 'Makijaż Brzoskwinia', 'Delikatna brzoskwinia + podwójna ramka', '#FFF7F2', '#9A3412', '#EA580C', '#431407', '#7C2D12', 'double-frame', 'center-badge', 'center-safe', 'Montserrat', 'Roboto', {}],
		['cosmo-pearl', 'beauty', 'Kosmetologia Perła', 'Perłowa biel + prawy pas różu', '#FFFFFF', '#9D174D', '#BE185D', '#1F2937', '#6B7280', 'right-strip', 'side-arc', 'left-standard', 'Lato', 'Open Sans', {}],
		['barber-vintage', 'beauty', 'Barber Shop Classic', 'Ciemny brąz + kremowa ramka', '#271E19', '#271E19', '#D6B37C', '#FFFFFF', '#E7D8C5', 'double-frame', 'corner-brackets', 'center-safe', 'Montserrat', 'Roboto', {}],
		['brow-espresso', 'beauty', 'Brwi Espresso', 'Ciepły beż + espresso po lewej', '#F9F4EF', '#4A3228', '#4A3228', '#291B15', '#5C4237', 'split-left-42', 'center-badge', 'right-of-left-panel', 'Montserrat', 'Lato', {}],
		['wellness-lotus', 'beauty', 'Wellness Lotos', 'Biel + pastelowa strefa dolna', '#FFFFFF', '#831843', '#DB2777', '#1F2937', '#6B7280', 'soft-pill', 'center-badge', 'left-standard', 'Open Sans', 'Lato', {}],
		['esthetic-marble', 'beauty', 'Estetyka Marmur', 'Biel + subtelna ramka złoto-beżowa', '#FFFFFF', '#785A40', '#C2A382', '#1F2937', '#6B7280', 'none', 'side-arc', 'center-safe', 'Montserrat', 'Roboto', { frameInsetMm: 4 }],

		// === MEDYCYNA, STOMATOLOGIA & FIZJOTERAPIA (12) ===
		['medical-care', 'medical', 'Medical & Care', 'Jasna mięta + miękki blok akcentu', '#F4FBFA', '#0F766E', '#0D9488', '#0F172A', '#334155', 'soft-pill', 'side-arc', 'left-standard', 'Montserrat', 'Roboto', {}],
		['dental-aqua', 'medical', 'Stomatologia Aqua', 'Świeży błękit + koło w narożniku', '#F0F9FF', '#0369A1', '#0284C7', '#0F172A', '#475569', 'corner-circle', 'center-badge', 'left-standard', 'Montserrat', 'Open Sans', {}],
		['physio-teal', 'medical', 'Fizjoterapia Turkus', '42% turkus + 58% czysta biel', '#FFFFFF', '#0F766E', '#0F766E', '#0F172A', '#475569', 'split-left-42', 'none', 'right-of-left-panel', 'Montserrat', 'Roboto', {}],
		['clinic-clean', 'medical', 'Klinika Czystość', 'Biel + cienka niebieska ramka', '#FFFFFF', '#1D4ED8', '#2563EB', '#0F172A', '#475569', 'none', 'corner-brackets', 'center-safe', 'Roboto', 'Open Sans', { frameInsetMm: 4 }],
		['ortho-navy', 'medical', 'Ortopedia Granat', 'Biel + górny pas medyczny', '#FFFFFF', '#1E40AF', '#1E40AF', '#0F172A', '#475569', 'split-top-38', 'center-badge', 'top-banner-split', 'Montserrat', 'Roboto', {}],
		['vet-mint', 'medical', 'Weterynaria Mięta', 'Miętowa biel + łuk po prawej', '#F0FDF4', '#15803D', '#16A34A', '#0F172A', '#374151', 'side-arc', 'side-arc', 'left-standard', 'Lato', 'Roboto', {}],
		['psycho-warm', 'medical', 'Psychoterapia Spokój', 'Ciepły krem + szałwiowa kapsuła', '#FAF9F5', '#4D7C5F', '#6B9080', '#1F2937', '#4B5563', 'accent-pill', 'center-badge', 'left-standard', 'Lato', 'Open Sans', {}],
		['optik-cobalt', 'medical', 'Optyka Kobalt', 'Biel + geometryczny narożnik', '#FFFFFF', '#1E3A8A', '#2563EB', '#0F172A', '#475569', 'geo-corner', 'diagonal-split', 'left-standard', 'Montserrat', 'Roboto', {}],
		['diet-lime', 'medical', 'Dietetyka Świeżość', 'Biel + świeża zieleń po lewej', '#FFFFFF', '#166534', '#22C55E', '#0F172A', '#475569', 'left-pillar', 'side-arc', 'left-pillar-offset', 'Montserrat', 'Lato', {}],
		['cardio-crimson', 'medical', 'Kardiologia Czysta', 'Biel + dyskretny pasek koralowy', '#FFFFFF', '#9F1239', '#E11D48', '#0F172A', '#475569', 'bottom-strip', 'center-badge', 'left-standard', 'Roboto', 'Roboto', {}],
		['rehab-sky', 'medical', 'Rehabilitacja Błękit', 'Jasny błękit + szewron boczny', '#F8FAFC', '#0284C7', '#0284C7', '#0F172A', '#475569', 'chevron-side', 'chevron-side', 'left-standard', 'Montserrat', 'Open Sans', {}],
		['lab-sterile', 'medical', 'Diagnostyka Lab', 'Biel + otwarte narożniki turkusowe', '#FFFFFF', '#0E7490', '#0891B2', '#0F172A', '#475569', 'corner-brackets', 'corner-brackets', 'center-safe', 'Montserrat', 'Roboto', {}],

		// === BUDOWLANKA, ARCHITEKTURA & NIERUCHOMOŚCI (14) ===
		['arch-blueprint', 'construction', 'Architektura Blueprint', 'Granat kreślarski + białe narożniki', '#0F2942', '#0F2942', '#38BDF8', '#FFFFFF', '#BAE6FD', 'corner-brackets', 'double-frame', 'left-standard', 'Montserrat', 'Roboto', {}],
		['realty-gold', 'construction', 'Nieruchomości Złoto', 'Grafit + złoty blok po prawej', '#1E293B', '#0F172A', '#D4AF37', '#FFFFFF', '#E2E8F0', 'split-right', 'double-frame', 'left-standard', 'Montserrat', 'Lato', {}],
		['build-amber', 'construction', 'Budowlanka Bursztyn', 'Antracyt + bursztynowy ukośnik', '#1F2937', '#1F2937', '#D97706', '#FFFFFF', '#E5E7EB', 'diagonal-split', 'diagonal-split', 'left-standard', 'Montserrat', 'Roboto', {}],
		['interior-taupe', 'construction', 'Wnętrza Taupe', 'Ciepły taupe + kremowa kapsuła', '#F5F2ED', '#57534E', '#78716C', '#1C1917', '#57534E', 'accent-pill', 'center-badge', 'left-standard', 'Lato', 'Roboto', {}],
		['developer-slate', 'construction', 'Deweloper Slate', 'Biel + górny panel grafitowy', '#FFFFFF', '#334155', '#334155', '#0F172A', '#475569', 'split-top-38', 'none', 'top-banner-split', 'Montserrat', 'Roboto', {}],
		['carpentry-oak', 'construction', 'Stolarstwo Dąb', 'Krem + brązowy pas boczny', '#FAF6F0', '#5C3A21', '#784B2A', '#291B12', '#5C4332', 'left-pillar', 'corner-brackets', 'left-pillar-offset', 'Montserrat', 'Lato', {}],
		['roof-terracotta', 'construction', 'Dachy Terakota', 'Biel + ceglany narożnik geometryczny', '#FFFFFF', '#9A3412', '#C2410C', '#0F172A', '#475569', 'geo-corner', 'chevron-side', 'left-standard', 'Roboto', 'Roboto', {}],
		['elec-cobalt', 'construction', 'Instalacje & Elektryka', 'Biel + kobaltowy szewron', '#FFFFFF', '#1E3A8A', '#2563EB', '#0F172A', '#475569', 'chevron-side', 'bottom-strip', 'left-standard', 'Montserrat', 'Open Sans', {}],
		['garden-moss', 'construction', 'Ogrody & Krajobraz', 'Biel + mech i leśny łuk', '#F7FAF7', '#14532D', '#15803D', '#0F172A', '#374151', 'side-arc', 'center-badge', 'left-standard', 'Lato', 'Roboto', {}],
		['surveyor-orange', 'construction', 'Geodezja & Pomiary', 'Biel + pomarańczowa wstęga', '#FFFFFF', '#1E293B', '#EA580C', '#0F172A', '#475569', 'ribbon-corner', 'corner-brackets', 'left-standard', 'Montserrat', 'Roboto', {}],
		['steel-concrete', 'construction', 'Beton & Stal', 'Jasny beton + ciemna dolna strefa', '#E2E8F0', '#1E293B', '#0F172A', '#0F172A', '#334155', 'split-bottom', 'none', 'left-standard', 'Montserrat', 'Roboto', {}],
		['estate-emerald', 'construction', 'Estate Szmaragd', 'Ciemna zieleń + złota ramka', '#064E3B', '#064E3B', '#D4AF37', '#FFFFFF', '#D1FAE5', 'none', 'center-badge', 'center-safe', 'Montserrat', 'Lato', { frameInsetMm: 4 }],
		['renovation-duo', 'construction', 'Remonty 50/50', '50% biel + 50% ciemny granat', '#FFFFFF', '#1E293B', '#1E293B', '#0F172A', '#475569', 'two-tone-card', 'split-left-42', 'left-standard', 'Roboto', 'Open Sans', {}],
		['hvac-cyan', 'construction', 'Klimatyzacja & OZE', 'Biel + błękitna fala/koło', '#FFFFFF', '#0369A1', '#0EA5E9', '#0F172A', '#475569', 'corner-circle', 'side-arc', 'left-standard', 'Montserrat', 'Roboto', {}],

		// === MOTORYZACJA, TRANSPORT & SERWIS (10) ===
		['diagonal-dynamic', 'auto', 'Diagonal Dynamic', 'Antracyt + czerwony ukośny podział', '#1E242E', '#1E242E', '#D9381E', '#FFFFFF', '#E2E8F0', 'diagonal-split', 'bottom-strip', 'left-standard', 'Montserrat', 'Roboto', {}],
		['detailing-black', 'auto', 'Auto Detailing Pro', 'Czerń + pomarańczowy szewron', '#111827', '#111827', '#F97316', '#FFFFFF', '#D1D5DB', 'chevron-side', 'corner-brackets', 'left-standard', 'Montserrat', 'Roboto', {}],
		['logistics-blue', 'auto', 'Transport & Spedycja', 'Biel + granatowy ukośny blok', '#FFFFFF', '#0F3460', '#1D4ED8', '#0F172A', '#475569', 'diagonal-split', 'split-top-38', 'left-standard', 'Montserrat', 'Open Sans', {}],
		['mechanic-steel', 'auto', 'Mechanika Pojazdowa', 'Ciemny grafit + czerwony pas lewy', '#1F2937', '#111827', '#DC2626', '#FFFFFF', '#E5E7EB', 'left-pillar', 'diagonal-split', 'left-pillar-offset', 'Roboto', 'Roboto', {}],
		['vulcan-yellow', 'auto', 'Wulkanizacja & Opony', 'Grafit + żółty narożnik', '#18181B', '#18181B', '#EAB308', '#FFFFFF', '#E4E4E7', 'geo-corner', 'chevron-side', 'left-standard', 'Montserrat', 'Roboto', {}],
		['towing-red', 'auto', 'Pomoc Drogowa 24h', 'Biel + czerwony blok górny', '#FFFFFF', '#991B1B', '#DC2626', '#0F172A', '#475569', 'split-top-38', 'none', 'top-banner-split', 'Montserrat', 'Roboto', {}],
		['fleet-silver', 'auto', 'Flota & Leasing', 'Biel + stalowy prawy blok', '#FFFFFF', '#1E293B', '#334155', '#0F172A', '#475569', 'split-right', 'double-frame', 'left-standard', 'Lato', 'Roboto', {}],
		['moto-carbon', 'auto', 'Moto Carbon', 'Czerń + srebrna wstęga narożna', '#0F172A', '#0F172A', '#94A3B8', '#FFFFFF', '#CBD5E1', 'ribbon-corner', 'center-badge', 'left-standard', 'Montserrat', 'Open Sans', {}],
		['cargo-teal', 'auto', 'Cargo Express', 'Biel + 42% ciemny turkus', '#FFFFFF', '#115E59', '#0F766E', '#0F172A', '#475569', 'split-left-42', 'none', 'right-of-left-panel', 'Montserrat', 'Roboto', {}],
		['parts-crimson', 'auto', 'Części & Diagnostyka', 'Biel + dolny czerwony akcent', '#FFFFFF', '#7F1D1D', '#B91C1C', '#0F172A', '#475569', 'bottom-strip', 'corner-brackets', 'left-standard', 'Roboto', 'Lato', {}],

		// === IT, MARKETING & KREATYWNE (10) ===
		['geometric-tech', 'it', 'Geometric Tech', 'Biel + geometryczny narożnik turkusowy', '#FFFFFF', '#0D9488', '#00A8B5', '#0F172A', '#475569', 'geo-corner', 'none', 'left-standard', 'Montserrat', 'Roboto', {}],
		['cyber-dark', 'it', 'Cyber Dark Dev', 'Ciemny granat + cyjanowe narożniki', '#0B1120', '#0B1120', '#06B6D4', '#FFFFFF', '#94A3B8', 'corner-brackets', 'center-badge', 'left-standard', 'Montserrat', 'Roboto', {}],
		['agency-violet', 'it', 'Agencja Kreatywna', 'Biel + fioletowy łuk po prawej', '#FFFFFF', '#4C1D95', '#7C3AED', '#0F172A', '#475569', 'side-arc', 'side-arc', 'left-standard', 'Montserrat', 'Open Sans', {}],
		['saas-indigo', 'it', 'SaaS & Product', 'Biel + indygo 42% z lewej', '#FFFFFF', '#312E81', '#4338CA', '#0F172A', '#475569', 'split-left-42', 'center-badge', 'right-of-left-panel', 'Roboto', 'Roboto', {}],
		['studio-coral', 'it', 'Studio Koral', 'Krem + koralowy blok górny', '#FFFBF7', '#9F1239', '#F43F5E', '#1F2937', '#4B5563', 'split-top-38', 'none', 'top-banner-split', 'Montserrat', 'Lato', {}],
		['ux-mint', 'it', 'UX/UI Design', 'Biel + miękkie koło w narożniku', '#FFFFFF', '#0F766E', '#14B8A6', '#0F172A', '#475569', 'corner-circle', 'corner-circle', 'left-standard', 'Lato', 'Open Sans', {}],
		['media-magenta', 'it', 'Social Media Pro', 'Ciemny fiolet + różowy szewron', '#1E1B4B', '#1E1B4B', '#EC4899', '#FFFFFF', '#E0E7FF', 'chevron-side', 'diagonal-split', 'left-standard', 'Montserrat', 'Roboto', {}],
		['photo-mono', 'it', 'Fotografia & Wideo', 'Matowa czerń + biała ramka', '#141414', '#141414', '#FFFFFF', '#FFFFFF', '#A3A3A3', 'none', 'center-badge', 'center-safe', 'Montserrat', 'Lato', { frameInsetMm: 4 }],
		['print-cmyk', 'it', 'Druk & Grafika DTP', 'Biel + turkusowa wstęga', '#FFFFFF', '#0F172A', '#00A8B5', '#0F172A', '#475569', 'ribbon-corner', 'two-tone-card', 'left-standard', 'Montserrat', 'Roboto', {}],
		['cloud-blue', 'it', 'Cloud & Security', 'Chłodna biel + granatowy dolny blok', '#F8FAFC', '#0F172A', '#2563EB', '#0F172A', '#475569', 'split-bottom', 'corner-brackets', 'left-standard', 'Roboto', 'Open Sans', {}],

		// === GASTRONOMIA, RZEMIOSŁO & USŁUGI (10) ===
		['bistro-olive', 'gastro', 'Bistro Oliwka', 'Krem + oliwkowy łuk po prawej', '#FAF7F0', '#365314', '#4D7C0F', '#1C1917', '#57534E', 'side-arc', 'center-badge', 'left-standard', 'Lato', 'Roboto', {}],
		['coffee-roast', 'gastro', 'Palarnia Kawy', 'Ciepły beż + podwójna ramka brąz', '#F5EDE4', '#3E2723', '#5D4037', '#261714', '#5D4037', 'double-frame', 'center-badge', 'center-safe', 'Montserrat', 'Lato', {}],
		['bakery-wheat', 'gastro', 'Piekarnia Rzemieślnicza', 'Krem + złocista kapsuła', '#FFFBEB', '#78350F', '#D97706', '#451A03', '#78350F', 'accent-pill', 'side-arc', 'left-standard', 'Lato', 'Open Sans', {}],
		['catering-wine', 'gastro', 'Catering & Bankiety', 'Biel + bordowy blok z lewej', '#FFFFFF', '#7F1D1D', '#991B1B', '#0F172A', '#475569', 'split-left-42', 'double-frame', 'right-of-left-panel', 'Montserrat', 'Roboto', {}],
		['florist-sage', 'gastro', 'Kwiaciarnia Botaniczna', 'Szałwiowa biel + koło w rogu', '#F4F8F5', '#166534', '#22C55E', '#14532D', '#4B5563', 'corner-circle', 'center-badge', 'left-standard', 'Lato', 'Lato', {}],
		['tailor-navy', 'gastro', 'Krawiectwo Miarowe', 'Granat + złote otwarte narożniki', '#0F1E36', '#0F1E36', '#D4AF37', '#FFFFFF', '#E2E8F0', 'corner-brackets', 'double-frame', 'center-safe', 'Montserrat', 'Roboto', {}],
		['cleaning-sky', 'gastro', 'Serwis Sprzątający', 'Biel + błękitny górny pas', '#FFFFFF', '#0369A1', '#0284C7', '#0F172A', '#475569', 'split-top-38', 'none', 'top-banner-split', 'Montserrat', 'Open Sans', {}],
		['craft-leather', 'gastro', 'Rękodzieło & Skóra', 'Karmel + ciemny brąz dolny', '#F6EDE4', '#4A2C18', '#7C3E1D', '#29170B', '#5E3A24', 'split-bottom', 'corner-brackets', 'left-standard', 'Montserrat', 'Lato', {}],
		['event-gold', 'gastro', 'Eventy & Wedding', 'Biel + cienka złota ramka', '#FFFFFF', '#3F3426', '#C5A059', '#1F2937', '#6B7280', 'none', 'center-badge', 'center-safe', 'Montserrat', 'Open Sans', { frameInsetMm: 4 }],
		['jeweler-obsidian', 'gastro', 'Jubiler & Złotnik', 'Głęboka czerń + diamentowa wstęga', '#111827', '#111827', '#E5C158', '#FFFFFF', '#D1D5DB', 'ribbon-corner', 'center-badge', 'left-standard', 'Montserrat', 'Roboto', {}]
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
			doubleDivider: !!o.doubleDivider
		};
	});
})();
