<?php
/**
 * 3-Column Viperprint-inspired Single Product template (28% Configurator / 46% Price Matrix / 26% Help & Makiety).
 * Preserves full SEO descriptions, WooCommerce tabs, Extra Product Options, Google 4.9/5 badge, and Schema markup.
 */
defined( 'ABSPATH' ) || exit;

global $product;
if ( empty( $product ) || ! is_a( $product, 'WC_Product' ) ) {
	return;
}

do_action( 'woocommerce_before_single_product' );

if ( post_password_required() ) {
	echo get_the_password_form(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	return;
}

$slug      = $product->get_slug();
$dtp_pack  = function_exists( 'iz_child_get_dtp_pack' ) ? iz_child_get_dtp_pack( $slug ) : array();
$has_exp   = function_exists( 'iz_child_product_has_express' ) && iz_child_product_has_express( $slug );
$min_price = $product->is_type( 'variable' ) ? (float) $product->get_variation_price( 'min', true ) : (float) $product->get_price();
$short_desc = trim( (string) $product->get_short_description() );
$thumb_id   = $product->get_image_id();
?>
<div id="product-<?php the_ID(); ?>" <?php wc_product_class( 'iz-vp-product', $product ); ?>>

	<!-- Product Top Header Bar -->
	<div class="iz-vp-head">
		<div class="iz-vp-breadcrumb">
			<?php
			if ( function_exists( 'woocommerce_breadcrumb' ) ) {
				woocommerce_breadcrumb( array(
					'delimiter'   => ' <span aria-hidden="true">/</span> ',
					'wrap_before' => '<nav class="woocommerce-breadcrumb" aria-label="Okruchy">',
					'wrap_after'  => '</nav>',
				) );
			}
			?>
		</div>
		<div class="iz-vp-title-row">
			<div class="iz-vp-title-row__left">
				<h1 class="product_title entry-title iz-vp-title"><?php the_title(); ?></h1>
				<?php if ( $has_exp ) : ?>
					<span class="iz-vp-pill iz-vp-pill--express">Dostawa Standard i EXPRESS 24h</span>
				<?php else : ?>
					<span class="iz-vp-pill">Wysyłka kurierem DPD / InPost</span>
				<?php endif; ?>
			</div>
			<div class="iz-vp-title-row__right">
				<?php if ( in_array( $slug, array( 'wizytowka', 'wizytowki-expres' ), true ) && $min_price > 0 ) : ?>
					<div class="iz-vp-from-price">Cena już od <strong><?php echo esc_html( number_format( $min_price, 2, ',', ' ' ) ); ?> zł / kompl.</strong> <small>(min. 2 kompl.)</small></div>
				<?php elseif ( $min_price > 0 ) : ?>
					<div class="iz-vp-from-price">Cena już od <strong><?php echo esc_html( number_format( $min_price, 2, ',', ' ' ) ); ?> zł</strong></div>
				<?php endif; ?>
				<?php woocommerce_template_single_rating(); ?>
			</div>
		</div>
		<?php if ( $short_desc !== '' ) : ?>
			<div class="iz-vp-shortdesc">
				<?php echo apply_filters( 'woocommerce_short_description', $short_desc ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</div>
		<?php endif; ?>
	</div>

	<!-- Main 3-Column Viperprint Shell (74% Left+Middle form | 26% Right Help & Makiety) -->
	<div class="iz-vp-shell">
		<div class="iz-vp-main-area">
			<?php if ( $product->is_type( 'variable' ) ) : ?>
				<?php
				// Calls suave-child/woocommerce/single-product/add-to-cart/variable.php which renders both Col 1 & Col 2 inside the single form.
				woocommerce_variable_add_to_cart();
				?>
			<?php else : ?>
				<!-- Simple / Custom Amount Product (e.g. Dopłata do wydruków i projektów) -->
				<div class="iz-vp-form-grid iz-vp-form-grid--simple">
					<div class="iz-vp-col iz-vp-col--config">
						<div class="iz-vp-thumb-card">
							<?php
							if ( $thumb_id ) {
								echo wp_get_attachment_image( $thumb_id, 'large', false, array( 'alt' => $product->get_name(), 'class' => 'iz-vp-thumb-img' ) );
							} else {
								echo '<img src="' . esc_url( wc_placeholder_img_src( 'medium' ) ) . '" alt="' . esc_attr( $product->get_name() ) . '">';
							}
							?>
						</div>
						<div class="iz-vp-box">
							<h2 class="iz-vp-box__title">Zamówienie indywidualne</h2>
							<p class="iz-vp-note">Produkt służy do realizacji indywidualnych zleceń poligraficznych oraz dopłat ustalonych wcześniej z działem obsługi lub grafikiem.</p>
							<ul class="iz-vp-simple-facts">
								<li>Natychmiastowa płatność online (Przelewy24)</li>
								<li>Możliwość dosłania plików na <strong>projekty@i-zebra.pl</strong></li>
								<li>Realizacja po zaksięgowaniu wpłaty</li>
							</ul>
						</div>
					</div>

					<div class="iz-vp-col iz-vp-col--matrix">
						<div class="iz-vp-box iz-vp-box--matrix">
							<div class="iz-vp-matrix-head">
								<h2 class="iz-vp-box__title">Wpisz ustaloną kwotę i dodaj do koszyka</h2>
								<p class="iz-vp-matrix-sub">Podaj kwotę ustaloną z naszym działem wycen lub grafikiem, a następnie kliknij przycisk poniżej.</p>
							</div>
							<div class="iz-vp-simple-cart-wrap">
								<?php woocommerce_template_single_add_to_cart(); ?>
							</div>
						</div>
					</div>
				</div>
			<?php endif; ?>
		</div>

		<!-- Right Column (26%): Pomoc i makiety -->
		<aside class="iz-vp-col iz-vp-col--help" aria-label="Pomoc i makiety">
			<div class="iz-vp-box iz-vp-help-card">
				<div class="iz-vp-help-card__head">
					<span class="iz-vp-help-card__icon" aria-hidden="true">
						<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
					</span>
					<h2 class="iz-vp-box__title">Pomoc i makiety</h2>
				</div>

				<?php if ( ! empty( $dtp_pack['makiety'] ) ) : ?>
					<div class="iz-vp-help-sub">
						<h3 class="iz-vp-help-sub__title">Makiety do pobrania (1:1)</h3>
						<p class="iz-vp-help-sub__desc">Pobierz gotowy szablon PDF ze spadami i linią bezpieczną dla formatu <strong><?php echo esc_html( $dtp_pack['title'] ); ?></strong>:</p>
						<div class="iz-vp-makiety-pills">
							<?php foreach ( $dtp_pack['makiety'] as $mk ) : ?>
								<a class="iz-makieta-pill" href="<?php echo esc_url( $mk['url'] ); ?>" target="_blank" rel="noopener">
									<span class="iz-makieta-pill__badge"><?php echo esc_html( $mk['badge'] ); ?></span>
									<span class="iz-makieta-pill__text"><?php echo esc_html( $mk['label'] ); ?></span>
									<span class="iz-makieta-pill__dl" aria-hidden="true">↓</span>
								</a>
							<?php endforeach; ?>
						</div>
					</div>
				<?php endif; ?>

				<div class="iz-vp-help-sub">
					<h3 class="iz-vp-help-sub__title">Przykładowe pliki i podpowiedzi DTP</h3>
					<?php if ( ! empty( $dtp_pack['tips'] ) ) : ?>
						<ul class="iz-vp-dtp-list">
							<?php foreach ( $dtp_pack['tips'] as $tip ) : ?>
								<li><?php echo esc_html( $tip ); ?></li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>

					<?php if ( ! empty( $dtp_pack['express_note'] ) ) : ?>
						<div class="iz-vp-express-tip">
							<strong>EXPRESS 24h:</strong> <?php echo esc_html( $dtp_pack['express_note'] ); ?>
						</div>
					<?php endif; ?>

					<?php if ( ! empty( $dtp_pack['guide']['url'] ) ) : ?>
						<a class="iz-makieta-pill iz-makieta-pill--guide" href="<?php echo esc_url( $dtp_pack['guide']['url'] ); ?>" target="_blank" rel="noopener">
							<span class="iz-makieta-pill__badge"><?php echo esc_html( $dtp_pack['guide']['badge'] ); ?></span>
							<span class="iz-makieta-pill__text"><?php echo esc_html( $dtp_pack['guide']['label'] ); ?></span>
							<span class="iz-makieta-pill__dl" aria-hidden="true">↓</span>
						</a>
					<?php endif; ?>
				</div>

				<div class="iz-vp-help-contact">
					<div>Masz pytania o plik lub spady?</div>
					<a href="mailto:projekty@i-zebra.pl">projekty@i-zebra.pl</a>
					<a href="tel:+48663244441">+48 663 244 441</a>
				</div>
			</div>
		</aside>
	</div>

	<?php
	if ( function_exists( 'iz_child_render_product_carousel' ) ) {
		iz_child_render_product_carousel( $product );
	}
	?>

	<!-- Full SEO Description, Product Tabs, Up-sells & Related Products -->
	<div class="iz-vp-below">
		<?php
		/**
		 * Hook: woocommerce_after_single_product_summary.
		 * Renders product data tabs (Opis, Przygotowanie plików, Dostawa, Opinie), upsells & related products.
		 */
		do_action( 'woocommerce_after_single_product_summary' );
		?>
	</div>

	<!-- Sticky Mobile Price & Add-to-Cart Bar (< 768px) -->
	<div id="iz-mobile-sticky-bar" class="iz-mobile-sticky-bar" aria-live="polite">
		<div class="iz-mobile-sticky-bar__info">
			<span id="iz-sticky-mode" class="iz-mobile-sticky-bar__mode"><?php echo $min_price > 0 ? 'Cena zestawu' : 'Wycena indywidualna'; ?></span>
			<strong id="iz-sticky-price" class="iz-mobile-sticky-bar__price"><?php echo $min_price > 0 ? esc_html( number_format( $min_price, 2, ',', ' ' ) . ' zł' ) : 'Wpisz kwotę'; ?></strong>
		</div>
		<button type="button" id="iz-mobile-sticky-add" class="iz-mobile-sticky-bar__btn">Dodaj do koszyka</button>
	</div>

</div>
<?php
do_action( 'woocommerce_after_single_product' );
if ( function_exists( 'WC' ) && WC()->structured_data && is_callable( array( WC()->structured_data, 'generate_product_data' ) ) ) {
	WC()->structured_data->generate_product_data();
}
