<?php
/**
 * iZebra.pl — WooCommerce checkout field cleanup, labels, placeholders,
 * hidden country/state compatibility, and required shipping_phone handling.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'iz_checkout_default_address_fields' ) ) {
	/**
	 * Customize default WooCommerce address fields (shared by billing & shipping).
	 *
	 * Never unset `state` or `country` here because woocommerce-checkout-field-editor
	 * expects them to exist in $old_fields (prevents "Undefined array key billing_state").
	 *
	 * @param array $fields Default address fields.
	 * @return array
	 */
	function iz_checkout_default_address_fields( $fields ) {
		if ( ! is_array( $fields ) ) {
			return $fields;
		}

		// Remove redundant second address line.
		unset( $fields['address_2'] );

		if ( isset( $fields['state'] ) && is_array( $fields['state'] ) ) {
			$fields['state']['type']     = 'hidden';
			$fields['state']['required'] = false;
			$fields['state']['label']    = '';
			$fields['state']['default']  = '';
			$fields['state']['class']    = array( 'form-row-wide', 'iz-hidden-field' );
		}

		if ( isset( $fields['country'] ) && is_array( $fields['country'] ) ) {
			$fields['country']['required'] = false;
			$fields['country']['default']  = 'PL';
		}

		$updates = array(
			'first_name' => array(
				'label'       => 'Imię',
				'placeholder' => 'np. Jan',
			),
			'last_name'  => array(
				'label'       => 'Nazwisko',
				'placeholder' => 'np. Kowalski',
			),
			'company'    => array(
				'label'       => 'Nazwa firmy',
				'placeholder' => 'np. Studio Kreatywne Sp. z o.o. (opcjonalnie)',
				'required'    => false,
			),
			'address_1'  => array(
				'label'       => 'Ulica i numer domu / lokalu',
				'placeholder' => 'np. ul. Krakowska 15/4',
			),
			'postcode'   => array(
				'label'       => 'Kod pocztowy',
				'placeholder' => 'np. 30-001',
			),
			'city'       => array(
				'label'       => 'Miejscowość',
				'placeholder' => 'np. Kraków',
			),
		);

		foreach ( $updates as $key => $props ) {
			if ( isset( $fields[ $key ] ) && is_array( $fields[ $key ] ) ) {
				foreach ( $props as $prop => $val ) {
					$fields[ $key ][ $prop ] = $val;
				}
			}
		}

		return $fields;
	}
	add_filter( 'woocommerce_default_address_fields', 'iz_checkout_default_address_fields', 999 );
}

if ( ! function_exists( 'iz_checkout_pl_country_locale' ) ) {
	/**
	 * Keep PL locale rules aligned with our address labels/placeholders so
	 * WooCommerce address-i18n JS never reverts them on country change.
	 *
	 * @param array $locales Country locale definitions.
	 * @return array
	 */
	function iz_checkout_pl_country_locale( $locales ) {
		if ( ! is_array( $locales ) ) {
			return $locales;
		}

		if ( ! isset( $locales['PL'] ) || ! is_array( $locales['PL'] ) ) {
			$locales['PL'] = array();
		}

		$locales['PL']['address_1'] = array_merge(
			isset( $locales['PL']['address_1'] ) && is_array( $locales['PL']['address_1'] ) ? $locales['PL']['address_1'] : array(),
			array(
				'label'       => 'Ulica i numer domu / lokalu',
				'placeholder' => 'np. ul. Krakowska 15/4',
			)
		);

		$locales['PL']['address_2'] = array(
			'required' => false,
			'hidden'   => true,
		);

		$locales['PL']['postcode'] = array_merge(
			isset( $locales['PL']['postcode'] ) && is_array( $locales['PL']['postcode'] ) ? $locales['PL']['postcode'] : array(),
			array(
				'label'       => 'Kod pocztowy',
				'placeholder' => 'np. 30-001',
				'priority'    => 65,
			)
		);

		$locales['PL']['city'] = array_merge(
			isset( $locales['PL']['city'] ) && is_array( $locales['PL']['city'] ) ? $locales['PL']['city'] : array(),
			array(
				'label'       => 'Miejscowość',
				'placeholder' => 'np. Kraków',
				'priority'    => 70,
			)
		);

		$locales['PL']['state'] = array(
			'required' => false,
			'hidden'   => true,
		);

		return $locales;
	}
	add_filter( 'woocommerce_get_country_locale', 'iz_checkout_pl_country_locale', 999 );
}

if ( ! function_exists( 'iz_checkout_customize_fields' ) ) {
	/**
	 * Finalize checkout fields (billing, shipping, order) after Checkout Field Editor
	 * plugins (priority 1050 > plugin priority 1000 and WC locale defaults).
	 *
	 * @param array $fields Checkout field groups.
	 * @return array
	 */
	function iz_checkout_customize_fields( $fields ) {
		if ( ! is_array( $fields ) ) {
			return $fields;
		}

		// 1. Remove redundant second address line only; keep state/country keys hidden safely.
		unset(
			$fields['billing']['billing_address_2'],
			$fields['shipping']['shipping_address_2']
		);

		foreach ( array( 'billing', 'shipping' ) as $group ) {
			if ( empty( $fields[ $group ] ) || ! is_array( $fields[ $group ] ) ) {
				continue;
			}

			$state_key = $group . '_state';
			if ( isset( $fields[ $group ][ $state_key ] ) && is_array( $fields[ $group ][ $state_key ] ) ) {
				$fields[ $group ][ $state_key ]['type']     = 'hidden';
				$fields[ $group ][ $state_key ]['required'] = false;
				$fields[ $group ][ $state_key ]['label']    = '';
				$fields[ $group ][ $state_key ]['default']  = '';
				$fields[ $group ][ $state_key ]['class']    = array( 'form-row-wide', 'iz-hidden-field' );
			}

			$country_key = $group . '_country';
			if ( isset( $fields[ $group ][ $country_key ] ) && is_array( $fields[ $group ][ $country_key ] ) ) {
				$fields[ $group ][ $country_key ]['type']     = 'hidden';
				$fields[ $group ][ $country_key ]['required'] = false;
				$fields[ $group ][ $country_key ]['label']    = '';
				$fields[ $group ][ $country_key ]['default']  = 'PL';
				$fields[ $group ][ $country_key ]['class']    = array( 'form-row-wide', 'iz-hidden-field' );
			}

			$company_key = $group . '_company';
			if ( isset( $fields[ $group ][ $company_key ] ) && is_array( $fields[ $group ][ $company_key ] ) ) {
				$fields[ $group ][ $company_key ]['label']       = 'Nazwa firmy';
				$fields[ $group ][ $company_key ]['placeholder'] = 'np. Studio Kreatywne Sp. z o.o. (opcjonalnie)';
				$fields[ $group ][ $company_key ]['required']    = false;
				$fields[ $group ][ $company_key ]['class']       = array( 'form-row-wide' );
			}
		}

		// Ensure shipping postcode, city, hidden shipping_country, and required shipping_phone exist when shipping section is active.
		if ( isset( $fields['shipping'] ) && is_array( $fields['shipping'] ) && ! empty( $fields['shipping'] ) ) {
			if ( ! isset( $fields['shipping']['shipping_country'] ) ) {
				$fields['shipping']['shipping_country'] = array(
					'type'     => 'hidden',
					'label'    => '',
					'required' => false,
					'default'  => 'PL',
					'class'    => array( 'form-row-wide', 'iz-hidden-field' ),
					'priority' => 40,
				);
			}
			if ( ! isset( $fields['shipping']['shipping_postcode'] ) ) {
				$fields['shipping']['shipping_postcode'] = array(
					'type'         => 'text',
					'label'        => 'Kod pocztowy',
					'placeholder'  => 'np. 30-001',
					'required'     => true,
					'class'        => array( 'form-row-first', 'address-field' ),
					'validate'     => array( 'postcode' ),
					'autocomplete' => 'postal-code',
					'priority'     => 65,
				);
			}
			if ( ! isset( $fields['shipping']['shipping_city'] ) ) {
				$fields['shipping']['shipping_city'] = array(
					'type'         => 'text',
					'label'        => 'Miejscowość',
					'placeholder'  => 'np. Kraków',
					'required'     => true,
					'class'        => array( 'form-row-last', 'address-field' ),
					'autocomplete' => 'address-level2',
					'priority'     => 70,
				);
			}

			$fields['shipping']['shipping_phone'] = array_merge(
				isset( $fields['shipping']['shipping_phone'] ) && is_array( $fields['shipping']['shipping_phone'] ) ? $fields['shipping']['shipping_phone'] : array(),
				array(
					'type'         => 'tel',
					'label'        => 'Numer kontaktowy dla kuriera',
					'placeholder'  => 'np. 500 600 700 (numer kontaktowy dla kuriera)',
					'required'     => true,
					'class'        => array( 'form-row-wide' ),
					'validate'     => array( 'phone' ),
					'autocomplete' => 'tel',
					'priority'     => 100,
				)
			);
		}

		// 2. Apply clear Polish labels & placeholders to billing and shipping fields.
		$shared_map = array(
			'first_name' => array(
				'label'       => 'Imię',
				'placeholder' => 'np. Jan',
			),
			'last_name'  => array(
				'label'       => 'Nazwisko',
				'placeholder' => 'np. Kowalski',
			),
			'company'    => array(
				'label'       => 'Nazwa firmy',
				'placeholder' => 'np. Studio Kreatywne Sp. z o.o. (opcjonalnie)',
			),
			'address_1'  => array(
				'label'       => 'Ulica i numer domu / lokalu',
				'placeholder' => 'np. ul. Krakowska 15/4',
			),
			'postcode'   => array(
				'label'       => 'Kod pocztowy',
				'placeholder' => 'np. 30-001',
			),
			'city'       => array(
				'label'       => 'Miejscowość',
				'placeholder' => 'np. Kraków',
			),
			'email'      => array(
				'label'       => 'Adres e-mail',
				'placeholder' => 'np. jan.kowalski@firma.pl',
			),
		);

		foreach ( array( 'billing', 'shipping' ) as $group ) {
			if ( empty( $fields[ $group ] ) || ! is_array( $fields[ $group ] ) ) {
				continue;
			}

			foreach ( $shared_map as $suffix => $props ) {
				$key = $group . '_' . $suffix;
				if ( isset( $fields[ $group ][ $key ] ) && is_array( $fields[ $group ][ $key ] ) ) {
					$fields[ $group ][ $key ]['label']       = $props['label'];
					$fields[ $group ][ $key ]['placeholder'] = $props['placeholder'];
				}
			}

			// Add clear placeholder to any existing NIP / VAT field without duplicating it.
			foreach ( $fields[ $group ] as $key => &$field ) {
				if ( ! is_array( $field ) ) {
					continue;
				}
				if ( preg_match( '/(^|_)(nip|vat|vat_number|eu_vat|tax_id)($|_)/i', (string) $key ) ) {
					if ( empty( $field['label'] ) ) {
						$field['label'] = 'NIP';
					}
					$field['placeholder'] = 'np. 1234567890';
				}
			}
			unset( $field );
		}

		if ( isset( $fields['billing']['billing_phone'] ) && is_array( $fields['billing']['billing_phone'] ) ) {
			$fields['billing']['billing_phone']['label']       = 'Telefon';
			$fields['billing']['billing_phone']['placeholder'] = 'np. 500 600 700 (numer kontaktowy)';
		}

		// 3. Order notes & any additional NIP field in the order section.
		if ( ! empty( $fields['order'] ) && is_array( $fields['order'] ) ) {
			if ( isset( $fields['order']['order_comments'] ) && is_array( $fields['order']['order_comments'] ) ) {
				$fields['order']['order_comments']['label']       = 'Uwagi do zamówienia';
				$fields['order']['order_comments']['placeholder'] = 'np. uwagi dotyczące druku, plików lub dostawy (opcjonalnie)';
			}

			foreach ( $fields['order'] as $key => &$field ) {
				if ( ! is_array( $field ) ) {
					continue;
				}
				if ( preg_match( '/(^|_)(nip|vat|vat_number|eu_vat|tax_id)($|_)/i', (string) $key ) ) {
					if ( empty( $field['label'] ) ) {
						$field['label'] = 'NIP';
					}
					$field['placeholder'] = 'np. 1234567890';
				}
			}
			unset( $field );
		}

		return $fields;
	}
	add_filter( 'woocommerce_checkout_fields', 'iz_checkout_customize_fields', 1050 );
}

if ( ! function_exists( 'iz_checkout_optional_company_field_args' ) ) {
	/**
	 * Guarantee billing_company and shipping_company never carry validate-required
	 * class tokens from legacy Checkout Field Editor options.
	 *
	 * @param array  $args Field arguments.
	 * @param string $key  Field key.
	 * @return array
	 */
	function iz_checkout_optional_company_field_args( $args, $key ) {
		if ( ( 'billing_company' === $key || 'shipping_company' === $key ) && is_array( $args ) ) {
			$args['required'] = false;
			$classes          = is_array( $args['class'] ) ? $args['class'] : explode( ' ', (string) $args['class'] );
			$clean            = array();
			foreach ( $classes as $c ) {
				foreach ( preg_split( '/\s+/', trim( (string) $c ) ) as $token ) {
					if ( '' !== $token && 'validate-required' !== $token ) {
						$clean[] = $token;
					}
				}
			}
			$args['class'] = array_values( array_unique( $clean ) );
		}
		return $args;
	}
	add_filter( 'woocommerce_form_field_args', 'iz_checkout_optional_company_field_args', 999, 2 );
}

if ( ! function_exists( 'iz_checkout_force_pl_country_value' ) ) {
	/**
	 * Always default hidden billing_country and shipping_country to PL.
	 *
	 * @param mixed $value Current value.
	 * @return string
	 */
	function iz_checkout_force_pl_country_value( $value ) {
		return empty( $value ) ? 'PL' : $value;
	}
	add_filter( 'default_checkout_billing_country', 'iz_checkout_force_pl_country_value', 999 );
	add_filter( 'default_checkout_shipping_country', 'iz_checkout_force_pl_country_value', 999 );
}

if ( ! function_exists( 'iz_checkout_get_value_country_pl' ) ) {
	/**
	 * Ensure checkout field value lookup returns PL when user meta has no country.
	 *
	 * @param mixed  $value Current field value.
	 * @param string $input Field key.
	 * @return mixed
	 */
	function iz_checkout_get_value_country_pl( $value, $input ) {
		if ( ( 'billing_country' === $input || 'shipping_country' === $input ) && empty( $value ) ) {
			return 'PL';
		}
		return $value;
	}
	add_filter( 'woocommerce_checkout_get_value', 'iz_checkout_get_value_country_pl', 999, 2 );
}

if ( ! function_exists( 'iz_checkout_posted_data_defaults' ) ) {
	/**
	 * Guarantee PL country values in posted checkout data even if hidden inputs are empty.
	 *
	 * @param array $data Posted checkout data.
	 * @return array
	 */
	function iz_checkout_posted_data_defaults( $data ) {
		if ( is_array( $data ) ) {
			if ( empty( $data['billing_country'] ) ) {
				$data['billing_country'] = 'PL';
			}
			if ( empty( $data['shipping_country'] ) ) {
				$data['shipping_country'] = 'PL';
			}
		}
		return $data;
	}
	add_filter( 'woocommerce_checkout_posted_data', 'iz_checkout_posted_data_defaults', 10 );
}

if ( ! function_exists( 'iz_checkout_hidden_fields_css' ) ) {
	/**
	 * Hide country and state containers cleanly on the checkout page.
	 */
	function iz_checkout_hidden_fields_css() {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() ) {
			return;
		}
		?>
		<style id="iz-checkout-hidden-fields">
			#billing_state_field,
			#shipping_state_field,
			#billing_country_field,
			#shipping_country_field,
			.woocommerce-checkout .form-row.iz-hidden-field {
				display: none !important;
			}
		</style>
		<?php
	}
	add_action( 'wp_head', 'iz_checkout_hidden_fields_css', 99 );
}

if ( ! function_exists( 'iz_checkout_validate_shipping_phone' ) ) {
	/**
	 * Validate required shipping_phone only when "Wysłać na inny adres?" is checked.
	 *
	 * @param array    $data   Posted checkout data.
	 * @param WP_Error $errors Validation errors object.
	 */
	function iz_checkout_validate_shipping_phone( $data, $errors ) {
		if ( empty( $data['ship_to_different_address'] ) ) {
			return;
		}

		$ship_phone = isset( $data['shipping_phone'] )
			? trim( (string) $data['shipping_phone'] )
			: ( isset( $_POST['shipping_phone'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['shipping_phone'] ) ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing

		if ( '' === $ship_phone ) {
			if ( $errors && is_wp_error( $errors ) && empty( $errors->get_error_message( 'shipping_phone_required' ) ) ) {
				$errors->add(
					'shipping_phone_required',
					'<strong>Numer kontaktowy dla kuriera</strong> jest wymaganym polem przy wysyłce na inny adres.'
				);
			}
			return;
		}

		if ( class_exists( 'WC_Validation' ) && ! WC_Validation::is_phone( $ship_phone ) ) {
			if ( $errors && is_wp_error( $errors ) ) {
				$errors->add(
					'shipping_phone_validation',
					'<strong>Numer kontaktowy dla kuriera</strong> nie jest prawidłowym numerem telefonu.'
				);
			}
		}
	}
	add_action( 'woocommerce_after_checkout_validation', 'iz_checkout_validate_shipping_phone', 20, 2 );
}

if ( ! function_exists( 'iz_checkout_save_shipping_phone' ) ) {
	/**
	 * Persist shipping_phone on the order when shipping to a different address.
	 *
	 * @param WC_Order $order Order instance.
	 * @param array    $data  Posted checkout data.
	 */
	function iz_checkout_save_shipping_phone( $order, $data ) {
		if ( ! $order || ! is_object( $order ) || empty( $data['ship_to_different_address'] ) ) {
			return;
		}

		$ship_phone = isset( $data['shipping_phone'] )
			? trim( sanitize_text_field( (string) $data['shipping_phone'] ) )
			: ( isset( $_POST['shipping_phone'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['shipping_phone'] ) ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing

		if ( '' === $ship_phone ) {
			return;
		}

		if ( method_exists( $order, 'set_shipping_phone' ) ) {
			$order->set_shipping_phone( $ship_phone );
		}
		if ( method_exists( $order, 'update_meta_data' ) ) {
			$order->update_meta_data( '_shipping_phone', $ship_phone );
		}
	}
	add_action( 'woocommerce_checkout_create_order', 'iz_checkout_save_shipping_phone', 20, 2 );
}

if ( ! function_exists( 'iz_checkout_admin_display_shipping_phone' ) ) {
	/**
	 * Display shipping phone clearly in WooCommerce admin order details.
	 *
	 * @param WC_Order $order Order instance.
	 */
	function iz_checkout_admin_display_shipping_phone( $order ) {
		if ( ! $order || ! is_object( $order ) ) {
			return;
		}

		$ship_phone = method_exists( $order, 'get_shipping_phone' ) ? trim( (string) $order->get_shipping_phone() ) : '';
		if ( '' === $ship_phone && method_exists( $order, 'get_meta' ) ) {
			$ship_phone = trim( (string) $order->get_meta( '_shipping_phone' ) );
		}

		if ( '' !== $ship_phone ) {
			echo '<p class="iz-admin-shipping-phone"><strong>Numer kontaktowy dla kuriera:</strong> <a href="tel:' . esc_attr( preg_replace( '/[^0-9+]/', '', $ship_phone ) ) . '">' . esc_html( $ship_phone ) . '</a></p>';
		}
	}
	add_action( 'woocommerce_admin_order_data_after_shipping_address', 'iz_checkout_admin_display_shipping_phone', 10, 1 );
}
