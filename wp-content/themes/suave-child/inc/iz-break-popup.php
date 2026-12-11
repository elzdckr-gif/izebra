<?php
/**
 * Lightweight built-in Announcement / Break Pop-up Modal for iZebra.pl.
 * Managed in WordPress Admin: Wygląd -> Komunikat / Pop-up.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Default settings for the break pop-up (disabled by default after deployment).
 */
function iz_child_break_popup_defaults() {
	return array(
		'enabled'     => '0',
		'title'       => 'Informacja o przerwie w pracy drukarni',
		'body'        => '',
		'button_text' => 'Rozumiem, zamknij',
	);
}

/**
 * Retrieve merged break pop-up settings.
 */
function iz_child_get_break_popup_settings() {
	$saved = get_option( 'iz_break_popup_settings', array() );
	if ( ! is_array( $saved ) ) {
		$saved = array();
	}
	return wp_parse_args( $saved, iz_child_break_popup_defaults() );
}

/**
 * Sanitize callback for Settings API.
 */
function iz_child_sanitize_break_popup_settings( $input ) {
	$defaults = iz_child_break_popup_defaults();
	$input    = is_array( $input ) ? $input : array();

	$title = isset( $input['title'] ) ? sanitize_text_field( wp_unslash( $input['title'] ) ) : $defaults['title'];
	if ( '' === trim( $title ) ) {
		$title = $defaults['title'];
	}

	$btn = isset( $input['button_text'] ) ? sanitize_text_field( wp_unslash( $input['button_text'] ) ) : $defaults['button_text'];
	if ( '' === trim( $btn ) ) {
		$btn = $defaults['button_text'];
	}

	return array(
		'enabled'     => ! empty( $input['enabled'] ) ? '1' : '0',
		'title'       => $title,
		'body'        => isset( $input['body'] ) ? wp_kses_post( wp_unslash( $input['body'] ) ) : '',
		'button_text' => $btn,
	);
}

add_action( 'admin_init', function() {
	register_setting(
		'iz_break_popup_group',
		'iz_break_popup_settings',
		array(
			'type'              => 'array',
			'sanitize_callback' => 'iz_child_sanitize_break_popup_settings',
			'default'           => iz_child_break_popup_defaults(),
		)
	);
} );

add_action( 'admin_menu', function() {
	add_theme_page(
		'Komunikat / Pop-up',
		'Komunikat / Pop-up',
		'manage_options',
		'iz-break-popup',
		'iz_child_render_break_popup_settings_page'
	);
} );

/**
 * Render the WP Admin settings page under Wygląd -> Komunikat / Pop-up.
 */
function iz_child_render_break_popup_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$opts    = iz_child_get_break_popup_settings();
	$enabled = ( '1' === (string) $opts['enabled'] );
	?>
	<div class="wrap">
		<h1>Komunikat / Pop-up (przerwa w pracy drukarni)</h1>
		<p>
			Status obecny:
			<?php if ( $enabled ) : ?>
				<span style="display:inline-block;padding:2px 10px;border-radius:999px;background:#E6F8FA;color:#007C89;font-weight:700;border:1px solid #00A8B5;">WŁĄCZONY</span>
			<?php else : ?>
				<span style="display:inline-block;padding:2px 10px;border-radius:999px;background:#F3F4F6;color:#4B5563;font-weight:700;border:1px solid #D1D5DB;">WYŁĄCZONY</span>
			<?php endif; ?>
		</p>

		<?php settings_errors( 'iz_break_popup_settings' ); ?>

		<form method="post" action="options.php" style="max-width:740px;background:#fff;padding:20px 24px;border:1px solid #dcdcde;border-radius:8px;margin-top:16px;">
			<?php settings_fields( 'iz_break_popup_group' ); ?>
			<table class="form-table" role="presentation">
				<tbody>
					<tr>
						<th scope="row">Włącz / Wyłącz komunikat</th>
						<td>
							<label for="iz-break-popup-enabled">
								<input
									type="checkbox"
									id="iz-break-popup-enabled"
									name="iz_break_popup_settings[enabled]"
									value="1"
									<?php checked( $enabled ); ?>
								/>
								<strong>Wyświetlaj okno z komunikatem po wejściu na stronę</strong>
							</label>
							<p class="description">Po zamknięciu przez użytkownika komunikat nie pojawi się ponownie w trakcie tej samej sesji przeglądarki (<code>sessionStorage</code>).</p>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="iz-break-popup-title">Nagłówek komunikatu</label>
						</th>
						<td>
							<input
								type="text"
								id="iz-break-popup-title"
								name="iz_break_popup_settings[title]"
								value="<?php echo esc_attr( $opts['title'] ); ?>"
								class="regular-text"
								style="width:100%;max-width:520px;"
							/>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="iz-break-popup-body">Treść komunikatu</label>
						</th>
						<td>
							<textarea
								id="iz-break-popup-body"
								name="iz_break_popup_settings[body]"
								rows="6"
								class="large-text"
								placeholder="Np. Informujemy, że w dniach ... drukarnia będzie nieczynna. Zamówienia złożone w tym czasie zrealizujemy od ..."
							><?php echo esc_textarea( $opts['body'] ); ?></textarea>
							<p class="description">Możesz wpisać daty przerwy, godziny pracy oraz informacje o terminach realizacji. Puste linie tworzą nowe akapity.</p>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="iz-break-popup-btn">Tekst przycisku zamknięcia</label>
						</th>
						<td>
							<input
								type="text"
								id="iz-break-popup-btn"
								name="iz_break_popup_settings[button_text]"
								value="<?php echo esc_attr( $opts['button_text'] ); ?>"
								class="regular-text"
								style="width:100%;max-width:320px;"
							/>
						</td>
					</tr>
				</tbody>
			</table>
			<?php submit_button( 'Zapisz ustawienia komunikatu' ); ?>
		</form>
	</div>
	<?php
}

/**
 * Render the centered white-turquoise modal in wp_footer when enabled.
 */
add_action( 'wp_footer', function() {
	if ( is_admin() ) {
		return;
	}
	$opts = iz_child_get_break_popup_settings();
	if ( '1' !== (string) $opts['enabled'] ) {
		return;
	}

	$title       = trim( (string) $opts['title'] );
	$body        = trim( (string) $opts['body'] );
	$button_text = trim( (string) $opts['button_text'] );
	if ( '' === $title && '' === $body ) {
		return;
	}
	if ( '' === $button_text ) {
		$button_text = 'Rozumiem, zamknij';
	}

	$storage_key = 'iz_break_popup_dismissed_' . substr( md5( $title . '|' . $body ), 0, 8 );
	?>
	<div
		id="iz-break-popup"
		class="iz-break-popup"
		role="dialog"
		aria-modal="true"
		aria-labelledby="iz-break-popup-title"
		data-storage-key="<?php echo esc_attr( $storage_key ); ?>"
		hidden
	>
		<div class="iz-break-popup__dialog" role="document">
			<button type="button" class="iz-break-popup__close-x" data-iz-popup-close aria-label="Zamknij komunikat">&times;</button>
			<div class="iz-break-popup__icon" aria-hidden="true">i</div>
			<?php if ( '' !== $title ) : ?>
				<h2 id="iz-break-popup-title" class="iz-break-popup__title"><?php echo esc_html( $title ); ?></h2>
			<?php endif; ?>
			<?php if ( '' !== $body ) : ?>
				<div class="iz-break-popup__body">
					<?php echo wp_kses_post( wpautop( $body ) ); ?>
				</div>
			<?php endif; ?>
			<button type="button" class="iz-break-popup__btn" data-iz-popup-close><?php echo esc_html( $button_text ); ?></button>
		</div>
	</div>
	<?php
}, 95 );
