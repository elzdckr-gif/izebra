<?php
/**
 * 3-Column Interactive Variable Product Form (Left Configurator 28% + Middle Naklad Table 46% + Right Order Summary & Help 26%).
 * Preserves ALL WooCommerce variation hooks and TM Extra Product Options fields.
 */
defined( 'ABSPATH' ) || exit;

global $product;

$slug            = $product->get_slug();
if ( in_array( $slug, array( 'wizytowka', 'wizytowki-expres' ), true ) && is_array( $attributes ) ) {
	$order_map = array( 'papier' => 1, 'zadruk' => 2, 'uszlachetnienie' => 3, 'naklad' => 4 );
	uksort( $attributes, function( $a, $b ) use ( $order_map ) {
		$ca = sanitize_title( preg_replace( '/^pa_/', '', (string) $a ) );
		$cb = sanitize_title( preg_replace( '/^pa_/', '', (string) $b ) );
		$pa = isset( $order_map[ $ca ] ) ? $order_map[ $ca ] : 99;
		$pb = isset( $order_map[ $cb ] ) ? $order_map[ $cb ] : 99;
		return $pa <=> $pb;
	} );
}
$attribute_keys  = array_keys( $attributes );
$variations_json = wp_json_encode( $available_variations );
$variations_attr = function_exists( 'wc_esc_json' ) ? wc_esc_json( $variations_json ) : _wp_specialchars( $variations_json, ENT_QUOTES, 'UTF-8', true );
$qty_attr_key    = function_exists( 'iz_child_detect_qty_attr_key' ) ? iz_child_detect_qty_attr_key( $attribute_keys ) : '';
$has_express     = function_exists( 'iz_child_product_has_express' ) && iz_child_product_has_express( $slug );
$thumb_id        = $product->get_image_id();

do_action( 'woocommerce_before_add_to_cart_form' );
?>
<form id="iz-vp-product-form" class="variations_form cart iz-vp-form-grid iz-vp-form-grid--3col" action="<?php echo esc_url( apply_filters( 'woocommerce_add_to_cart_form_action', $product->get_permalink() ) ); ?>" method="post" enctype="multipart/form-data" data-product_id="<?php echo absint( $product->get_id() ); ?>" data-product_variations="<?php echo $variations_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>">
	<?php do_action( 'woocommerce_before_variations_form' ); ?>

	<?php if ( empty( $available_variations ) && false !== $available_variations ) : ?>
		<p class="stock out-of-stock"><?php echo esc_html( apply_filters( 'woocommerce_out_of_stock_message', __( 'This product is currently out of stock and unavailable.', 'woocommerce' ) ) ); ?></p>
	<?php else : ?>
		<!-- LEFT COLUMN (28%): Configurator -->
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

			<div class="iz-vp-box iz-vp-config-box">
				<h2 class="iz-vp-box__title">1. Konfiguracja parametrów</h2>

				<table class="variations iz-vp-variations" cellspacing="0">
					<tbody>
						<?php foreach ( $attributes as $attribute_name => $options ) : ?>
							<?php
							$is_qty_attr = ( $qty_attr_key !== '' && $attribute_name === $qty_attr_key );
							$row_cls     = $is_qty_attr ? 'iz-vp-attr-row iz-vp-attr-row--hidden' : 'iz-vp-attr-row';
							$tooltip     = function_exists( 'iz_child_get_attr_tooltip' ) ? iz_child_get_attr_tooltip( $attribute_name ) : '';
							?>
							<tr class="<?php echo esc_attr( $row_cls ); ?>">
								<th class="label">
									<label for="<?php echo esc_attr( sanitize_title( $attribute_name ) ); ?>">
										<span><?php echo wc_attribute_label( $attribute_name ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
										<?php if ( $tooltip !== '' && ! $is_qty_attr ) : ?>
											<span class="iz-info-tip" tabindex="0" data-tip="<?php echo esc_attr( $tooltip ); ?>" aria-label="<?php echo esc_attr( $tooltip ); ?>">i</span>
										<?php endif; ?>
									</label>
								</th>
								<td class="value">
									<?php
									wc_dropdown_variation_attribute_options(
										array(
											'options'   => $options,
											'attribute' => $attribute_name,
											'product'   => $product,
										)
									);
									if ( end( $attribute_keys ) === $attribute_name ) {
										echo wp_kses_post( apply_filters( 'woocommerce_reset_variations_link', '<a class="reset_variations" href="#">' . esc_html__( 'Clear', 'woocommerce' ) . '</a>' ) );
									}
									?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>

				<?php do_action( 'woocommerce_after_variations_table' ); ?>

				<div class="single_variation_wrap iz-vp-variation-wrap">
					<?php
					/**
					 * woocommerce_single_variation fires variation price + woocommerce_before_add_to_cart_button (TM EPO)
					 * + quantity/button + woocommerce_after_add_to_cart_button (Google badge) exactly once.
					 */
					do_action( 'woocommerce_before_single_variation' );
					do_action( 'woocommerce_single_variation' );
					do_action( 'woocommerce_after_single_variation' );
					?>
				</div>
			</div>
		</div>

		<!-- MIDDLE COLUMN (46%): Interactive Viperprint Naklad Matrix -->
		<section class="iz-vp-col iz-vp-col--matrix" aria-label="Tabela nakładów i cen">
			<?php if ( in_array( $slug, array( 'wizytowka', 'wizytowki-expres' ), true ) || in_array( (int) $product->get_id(), array( 70675, 85992 ), true ) ) : ?>
				<a href="<?php echo esc_url( home_url( '/wygeneruj-projekt/' ) ); ?>" class="iz-vp-card-creator-btn">
					Darmowy kreator wizytówek
				</a>
			<?php endif; ?>
			<div class="iz-vp-box iz-vp-box--matrix">
				<div class="iz-vp-matrix-head">
					<h2 class="iz-vp-box__title">2. Wybierz nakład produktu i dodaj do koszyka</h2>
					<p class="iz-vp-matrix-sub">
						<?php if ( $has_express ) : ?>
							Kliknij cenę w kolumnie <strong>Standard</strong> (2–4 dni rob.) lub <strong>Express 24h</strong> (wysyłka tego samego dnia przy zamówieniu do 12:00), a następnie kliknij <strong>Dodaj do koszyka</strong>.
						<?php else : ?>
							Ceny aktualizują się na żywo na podstawie parametrów wybranych po lewej stronie. Kliknij nakład, aby wybrać wariant, a następnie kliknij <strong>Dodaj do koszyka</strong>.
						<?php endif; ?>
					</p>
				</div>

				<div id="iz-vp-selected-banner" class="iz-vp-selected-banner" hidden></div>

				<div id="iz-vp-matrix-body" class="iz-vp-matrix-body">
					<div class="iz-vp-matrix-loading">Ładowanie tabeli cenowej dla wybranych parametrów...</div>
				</div>
			</div>
		</section>

		<!-- RIGHT COLUMN (26%): Order Summary + Attachments + CTA, followed by Pomoc i makiety -->
		<aside class="iz-vp-col iz-vp-col--right" aria-label="Podsumowanie zamówienia i pomoc">
			<div class="iz-vp-box iz-vp-order-card" id="iz-vp-order-card">
				<div class="iz-vp-order-total">
					<span class="iz-vp-order-total__label">Razem do zapłaty:</span>
					<strong class="iz-vp-order-total__amount" id="iz-order-total-amount">—</strong>
				</div>
				<div class="iz-vp-order-card__cta" id="iz-vp-order-cta-slot"></div>
				<div class="iz-vp-cart-feedback" id="iz-vp-cart-feedback" role="status" aria-live="polite" hidden></div>
				<a href="<?php echo esc_url( function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : home_url( '/koszyk/' ) ); ?>" class="iz-vp-view-cart-btn" id="iz-vp-view-cart-btn">Pokaż koszyk</a>
			</div>

			<?php
			if ( function_exists( 'iz_child_render_help_card' ) ) {
				iz_child_render_help_card( $product );
			}
			?>
		</aside>
	<?php endif; ?>

	<?php do_action( 'woocommerce_after_variations_form' ); ?>
</form>
<?php
do_action( 'woocommerce_after_add_to_cart_form' );
