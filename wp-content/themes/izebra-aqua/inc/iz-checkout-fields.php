<?php
/**
 * iZebra.pl — WooCommerce checkout field cleanup, merged Polish fields with
 * background splitting (full name -> first/last, postcode+city -> postcode/city),
 * hidden country/state compatibility, required shipping_phone, visible coupon form,
 * and automatic WooCommerce coupons (darmowawysylka, rabat5).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'iz_checkout_split_full_name' ) ) {
	/**
	 * Split a combined "Imię i nazwisko" string into first_name and last_name.
	 *
	 * @param string $full_name Combined full name.
	 * @return array{first_name:string,last_name:string}
	 */
	function iz_checkout_split_full_name( $full_name ) {
		$clean = trim( preg_replace( '/\s+/u', ' ', (string) $full_name ) );
		if ( '' === $clean ) {
			return array(
				'first_name' => '',
				'last_name'  => '',
			);
		}
		$parts = explode( ' ', $clean, 2 );
		return array(
			'first_name' => trim( $parts[0] ),
			'last_name'  => isset( $parts[1] ) ? trim( $parts[1] ) : '',
		);
	}
}

if ( ! function_exists( 'iz_checkout_split_postcode_city' ) ) {
	/**
	 * Split a combined "Kod pocztowy i miejscowość" string into XX-XXX postcode and city.
	 *
	 * @param string $raw Combined postcode and city.
	 * @return array{postcode:string,city:string}
	 */
	function iz_checkout_split_postcode_city( $raw ) {
		$clean    = trim( preg_replace( '/\s+/u', ' ', (string) $raw ) );
		$postcode = '';
		$city     = $clean;

		if ( preg_match( '/\b(\d{2})[-\s]?(\d{3})\b/u', $clean, $m ) ) {
			$postcode = $m[1] . '-' . $m[2];
			$city     = preg_replace( '/\b\d{2}[-\s]?\d{3}\b/u', '', $clean, 1 );
			$city     = trim( preg_replace( '/^[\s,;\-]+|[\s,;\-]+$/u', '', preg_replace( '/\s+/u', ' ', (string) $city ) ) );
		} else {
			$city = '';
		}

		return array(
			'postcode' => $postcode,
			'city'     => $city,
		);
	}
}

if ( ! function_exists( 'iz_checkout_heading_gettext' ) ) {
	/**
	 * Translate checkout section headings and coupon prompt cleanly to Polish.
	 *
	 * @param string $translated Translated text.
	 * @param string $text       Original text.
	 * @param string $domain     Text domain.
	 * @return string
	 */
	function iz_checkout_heading_gettext( $translated, $text, $domain ) {
		if ( 'woocommerce' !== $domain ) {
			return $translated;
		}
		if ( 'Billing details' === $text || 'Billing &amp; Shipping' === $text || 'Billing & Shipping' === $text ) {
			return 'Twoje dane';
		}
		if ( 'Coupon code' === $text ) {
			return 'Wpisz kod kuponu';
		}
		if ( 'Apply coupon' === $text ) {
			return 'Zastosuj kupon';
		}
		return $translated;
	}
	add_filter( 'gettext', 'iz_checkout_heading_gettext', 99, 3 );
}

if ( ! function_exists( 'iz_checkout_default_address_fields' ) ) {
	/**
	 * Customize default WooCommerce address fields (shared by billing & shipping).
	 *
	 * Never unset `last_name`, `city`, `state`, or `country` here because
	 * woocommerce-checkout-field-editor expects those keys to exist in $old_fields.
	 *
	 * @param array $fields Default address fields.
	 * @return array
	 */
	function iz_checkout_default_address_fields( $fields ) {
		if ( ! is_array( $fields ) ) {
			return $fields;
		}

		// Remove redundant second address line only.
		unset( $fields['address_2'] );

		foreach ( array( 'last_name', 'city', 'state' ) as $hidden_key ) {
			if ( isset( $fields[ $hidden_key ] ) && is_array( $fields[ $hidden_key ] ) ) {
				$fields[ $hidden_key ]['type']     = 'hidden';
				$fields[ $hidden_key ]['required'] = false;
				$fields[ $hidden_key ]['label']    = '';
				$fields[ $hidden_key ]['default']  = '';
				$fields[ $hidden_key ]['class']    = array( 'form-row-wide', 'iz-hidden-field' );
			}
		}

		if ( isset( $fields['country'] ) && is_array( $fields['country'] ) ) {
			$fields['country']['type']     = 'hidden';
			$fields['country']['required'] = false;
			$fields['country']['label']    = '';
			$fields['country']['default']  = 'PL';
			$fields['country']['class']    = array( 'form-row-wide', 'iz-hidden-field' );
		}

		$updates = array(
			'first_name' => array(
				'type'         => 'text',
				'label'        => 'Imię i nazwisko',
				'placeholder'  => 'np. Jan Kowalski',
				'required'     => true,
				'class'        => array( 'form-row-wide' ),
				'autocomplete' => 'name',
				'priority'     => 10,
			),
			'company'    => array(
				'label'       => 'Dane firmy / NIP',
				'placeholder' => 'np. Studio Kreatywne Sp. z o.o., 1234567890',
				'required'    => false,
				'class'       => array( 'form-row-wide' ),
				'priority'    => 20,
			),
			'address_1'  => array(
				'label'       => 'Ulica i numer domu / lokalu',
				'placeholder' => 'np. ul. Krakowska 15/4',
				'required'    => true,
				'class'       => array( 'form-row-wide', 'address-field' ),
				'priority'    => 30,
			),
			'postcode'   => array(
				'type'         => 'text',
				'label'        => 'Kod pocztowy i miejscowość',
				'placeholder'  => 'np. 30-001 Kraków',
				'required'     => true,
				'class'        => array( 'form-row-wide', 'address-field' ),
				'validate'     => array(),
				'autocomplete' => 'postal-code',
				'priority'     => 40,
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
	 * Keep PL locale rules aligned with merged labels/placeholders so
	 * WooCommerce address-i18n JS never overwrites or unhides hidden fields.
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
				'priority'    => 30,
			)
		);

		$locales['PL']['address_2'] = array(
			'required' => false,
			'hidden'   => true,
		);

		$locales['PL']['postcode'] = array_merge(
			isset( $locales['PL']['postcode'] ) && is_array( $locales['PL']['postcode'] ) ? $locales['PL']['postcode'] : array(),
			array(
				'label'       => 'Kod pocztowy i miejscowość',
				'placeholder' => 'np. 30-001 Kraków',
				'priority'    => 40,
			)
		);

		$locales['PL']['city'] = array(
			'required' => false,
			'hidden'   => true,
			'priority' => 45,
		);

		$locales['PL']['state'] = array(
			'required' => false,
			'hidden'   => true,
		);

		$locales['PL']['company'] = array(
			'required' => false,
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

		// 1. Remove redundant second address line only; keep technical keys hidden safely.
		unset(
			$fields['billing']['billing_address_2'],
			$fields['shipping']['shipping_address_2']
		);

		// Ensure shipping section has required keys if legacy DB config omitted any of them.
		if ( isset( $fields['shipping'] ) && is_array( $fields['shipping'] ) && ! empty( $fields['shipping'] ) ) {
			if ( ! isset( $fields['shipping']['shipping_first_name'] ) ) {
				$fields['shipping']['shipping_first_name'] = array(
					'type'         => 'text',
					'label'        => 'Imię i nazwisko',
					'placeholder'  => 'np. Jan Kowalski',
					'required'     => true,
					'class'        => array( 'form-row-wide' ),
					'autocomplete' => 'name',
					'priority'     => 10,
				);
			}
			if ( ! isset( $fields['shipping']['shipping_last_name'] ) ) {
				$fields['shipping']['shipping_last_name'] = array(
					'type'     => 'hidden',
					'label'    => '',
					'required' => false,
					'default'  => '',
					'class'    => array( 'form-row-wide', 'iz-hidden-field' ),
					'priority' => 15,
				);
			}
			if ( ! isset( $fields['shipping']['shipping_country'] ) ) {
				$fields['shipping']['shipping_country'] = array(
					'type'     => 'hidden',
					'label'    => '',
					'required' => false,
					'default'  => 'PL',
					'class'    => array( 'form-row-wide', 'iz-hidden-field' ),
					'priority' => 25,
				);
			}
			if ( ! isset( $fields['shipping']['shipping_postcode'] ) ) {
				$fields['shipping']['shipping_postcode'] = array(
					'type'         => 'text',
					'label'        => 'Kod pocztowy i miejscowość',
					'placeholder'  => 'np. 30-001 Kraków',
					'required'     => true,
					'class'        => array( 'form-row-wide', 'address-field' ),
					'validate'     => array(),
					'autocomplete' => 'postal-code',
					'priority'     => 40,
				);
			}
			if ( ! isset( $fields['shipping']['shipping_city'] ) ) {
				$fields['shipping']['shipping_city'] = array(
					'type'     => 'hidden',
					'label'    => '',
					'required' => false,
					'default'  => '',
					'class'    => array( 'form-row-wide', 'iz-hidden-field' ),
					'priority' => 45,
				);
			}
			$fields['shipping']['shipping_phone'] = array_merge(
				isset( $fields['shipping']['shipping_phone'] ) && is_array( $fields['shipping']['shipping_phone'] ) ? $fields['shipping']['shipping_phone'] : array(),
				array(
					'type'         => 'tel',
					'label'        => 'Numer kontaktowy dla kuriera',
					'placeholder'  => 'np. 500 600 700',
					'required'     => true,
					'class'        => array( 'form-row-wide' ),
					'validate'     => array( 'phone' ),
					'autocomplete' => 'tel',
					'priority'     => 50,
				)
			);
		}

		// 2. Apply unified structure, Polish labels, and clean placeholders to billing & shipping.
		foreach ( array( 'billing', 'shipping' ) as $group ) {
			if ( empty( $fields[ $group ] ) || ! is_array( $fields[ $group ] ) ) {
				continue;
			}

			foreach ( array( 'last_name', 'city', 'state' ) as $hidden_suffix ) {
				$h_key = $group . '_' . $hidden_suffix;
				if ( isset( $fields[ $group ][ $h_key ] ) && is_array( $fields[ $group ][ $h_key ] ) ) {
					$fields[ $group ][ $h_key ]['type']     = 'hidden';
					$fields[ $group ][ $h_key ]['required'] = false;
					$fields[ $group ][ $h_key ]['label']    = '';
					$fields[ $group ][ $h_key ]['default']  = '';
					$fields[ $group ][ $h_key ]['class']    = array( 'form-row-wide', 'iz-hidden-field' );
				}
			}

			$country_key = $group . '_country';
			if ( isset( $fields[ $group ][ $country_key ] ) && is_array( $fields[ $group ][ $country_key ] ) ) {
				$fields[ $group ][ $country_key ]['type']     = 'hidden';
				$fields[ $group ][ $country_key ]['required'] = false;
				$fields[ $group ][ $country_key ]['label']    = '';
				$fields[ $group ][ $country_key ]['default']  = 'PL';
				$fields[ $group ][ $country_key ]['class']    = array( 'form-row-wide', 'iz-hidden-field' );
			}

			$first_key = $group . '_first_name';
			if ( isset( $fields[ $group ][ $first_key ] ) && is_array( $fields[ $group ][ $first_key ] ) ) {
				$fields[ $group ][ $first_key ]['type']         = 'text';
				$fields[ $group ][ $first_key ]['label']        = 'Imię i nazwisko';
				$fields[ $group ][ $first_key ]['placeholder']  = 'np. Jan Kowalski';
				$fields[ $group ][ $first_key ]['required']     = true;
				$fields[ $group ][ $first_key ]['class']        = array( 'form-row-wide' );
				$fields[ $group ][ $first_key ]['autocomplete'] = 'name';
				$fields[ $group ][ $first_key ]['priority']     = 10;
			}

			$company_key = $group . '_company';
			if ( isset( $fields[ $group ][ $company_key ] ) && is_array( $fields[ $group ][ $company_key ] ) ) {
				$fields[ $group ][ $company_key ]['label']       = 'Dane firmy / NIP';
				$fields[ $group ][ $company_key ]['placeholder'] = 'np. Studio Kreatywne Sp. z o.o., 1234567890';
				$fields[ $group ][ $company_key ]['required']    = false;
				$fields[ $group ][ $company_key ]['class']       = array( 'form-row-wide' );
				$fields[ $group ][ $company_key ]['priority']    = 20;
			}

			$addr1_key = $group . '_address_1';
			if ( isset( $fields[ $group ][ $addr1_key ] ) && is_array( $fields[ $group ][ $addr1_key ] ) ) {
				$fields[ $group ][ $addr1_key ]['label']       = 'Ulica i numer domu / lokalu';
				$fields[ $group ][ $addr1_key ]['placeholder'] = 'np. ul. Krakowska 15/4';
				$fields[ $group ][ $addr1_key ]['required']    = true;
				$fields[ $group ][ $addr1_key ]['class']       = array( 'form-row-wide', 'address-field' );
				$fields[ $group ][ $addr1_key ]['priority']    = 30;
			}

			$post_key = $group . '_postcode';
			if ( isset( $fields[ $group ][ $post_key ] ) && is_array( $fields[ $group ][ $post_key ] ) ) {
				$fields[ $group ][ $post_key ]['type']         = 'text';
				$fields[ $group ][ $post_key ]['label']        = 'Kod pocztowy i miejscowość';
				$fields[ $group ][ $post_key ]['placeholder']  = 'np. 30-001 Kraków';
				$fields[ $group ][ $post_key ]['required']     = true;
				$fields[ $group ][ $post_key ]['class']        = array( 'form-row-wide', 'address-field' );
				$fields[ $group ][ $post_key ]['validate']     = array();
				$fields[ $group ][ $post_key ]['autocomplete'] = 'postal-code';
				$fields[ $group ][ $post_key ]['priority']     = 40;
			}

			// Add clean placeholder to any existing NIP / VAT field without duplicating it.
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
			$fields['billing']['billing_phone']['placeholder'] = 'np. 500 600 700';
			$fields['billing']['billing_phone']['priority']    = 50;
		}

		if ( isset( $fields['billing']['billing_email'] ) && is_array( $fields['billing']['billing_email'] ) ) {
			$fields['billing']['billing_email']['label']       = 'Adres e-mail';
			$fields['billing']['billing_email']['placeholder'] = 'np. jan.kowalski@firma.pl';
			$fields['billing']['billing_email']['priority']    = 60;
		}

		// 3. Order notes & any additional NIP field in the order section.
		if ( ! empty( $fields['order'] ) && is_array( $fields['order'] ) ) {
			if ( isset( $fields['order']['order_comments'] ) && is_array( $fields['order']['order_comments'] ) ) {
				$fields['order']['order_comments']['label']       = 'Uwagi do zamówienia';
				$fields['order']['order_comments']['placeholder'] = 'np. prośba o telefon przed doręczeniem';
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
	add_filter( 'woocommerce_form_field_args', 'iz_checkout_optional_company_field_args', 9999, 2 );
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

if ( ! function_exists( 'iz_checkout_get_value_merged_prefill' ) ) {
	/**
	 * Prefill merged fields (Imię i nazwisko, Kod pocztowy i miejscowość) cleanly
	 * for logged-in customers and guarantee PL country defaults.
	 *
	 * @param mixed  $value Current field value.
	 * @param string $input Field key.
	 * @return mixed
	 */
	function iz_checkout_get_value_merged_prefill( $value, $input ) {
		if ( 'billing_country' === $input || 'shipping_country' === $input ) {
			return empty( $value ) ? 'PL' : $value;
		}

		if ( ! function_exists( 'WC' ) || ! WC()->customer ) {
			return $value;
		}

		if ( 'billing_first_name' === $input || 'shipping_first_name' === $input ) {
			$prefix = ( 'billing_first_name' === $input ) ? 'billing' : 'shipping';
			$first  = trim( (string) $value );
			$last   = ( 'billing' === $prefix ) ? trim( (string) WC()->customer->get_billing_last_name() ) : trim( (string) WC()->customer->get_shipping_last_name() );
			if ( '' !== $last && '' !== $first && false === stripos( $first, $last ) ) {
				return trim( $first . ' ' . $last );
			}
			return $first;
		}

		if ( 'billing_postcode' === $input || 'shipping_postcode' === $input ) {
			$prefix   = ( 'billing_postcode' === $input ) ? 'billing' : 'shipping';
			$postcode = trim( (string) $value );
			$city     = ( 'billing' === $prefix ) ? trim( (string) WC()->customer->get_billing_city() ) : trim( (string) WC()->customer->get_shipping_city() );
			if ( '' !== $city && '' !== $postcode && false === stripos( $postcode, $city ) ) {
				return trim( $postcode . ' ' . $city );
			}
			return $postcode;
		}

		return $value;
	}
	add_filter( 'woocommerce_checkout_get_value', 'iz_checkout_get_value_merged_prefill', 999, 2 );
}

if ( ! function_exists( 'iz_checkout_split_posted_data' ) ) {
	/**
	 * Split combined full name and postcode+city fields back into standard
	 * WooCommerce fields before validation and order creation.
	 *
	 * @param array $data Posted checkout data.
	 * @return array
	 */
	function iz_checkout_split_posted_data( $data ) {
		if ( ! is_array( $data ) ) {
			return $data;
		}

		if ( empty( $data['billing_country'] ) ) {
			$data['billing_country'] = 'PL';
		}
		if ( empty( $data['shipping_country'] ) ) {
			$data['shipping_country'] = 'PL';
		}

		// Split billing full name (even if legacy last_name is empty).
		if ( isset( $data['billing_first_name'] ) ) {
			$raw_name = trim( (string) $data['billing_first_name'] );
			if ( '' !== $raw_name && ( empty( $data['billing_last_name'] ) || false !== strpos( $raw_name, ' ' ) ) ) {
				$name_parts                 = iz_checkout_split_full_name( $raw_name );
				$data['billing_first_name'] = $name_parts['first_name'];
				if ( '' !== $name_parts['last_name'] ) {
					$data['billing_last_name'] = $name_parts['last_name'];
				}
			}
		}

		// Split billing postcode + city.
		if ( isset( $data['billing_postcode'] ) ) {
			$raw_pc = trim( (string) $data['billing_postcode'] );
			if ( '' !== $raw_pc ) {
				$pc_parts = iz_checkout_split_postcode_city( $raw_pc );
				if ( '' !== $pc_parts['postcode'] ) {
					$data['billing_postcode'] = $pc_parts['postcode'];
				}
				if ( '' !== $pc_parts['city'] ) {
					$data['billing_city'] = $pc_parts['city'];
				}
			}
		}

		// Split shipping fields when shipping to a different address.
		if ( ! empty( $data['ship_to_different_address'] ) ) {
			if ( isset( $data['shipping_first_name'] ) ) {
				$raw_sname = trim( (string) $data['shipping_first_name'] );
				if ( '' !== $raw_sname && ( empty( $data['shipping_last_name'] ) || false !== strpos( $raw_sname, ' ' ) ) ) {
					$sname_parts                 = iz_checkout_split_full_name( $raw_sname );
					$data['shipping_first_name'] = $sname_parts['first_name'];
					if ( '' !== $sname_parts['last_name'] ) {
						$data['shipping_last_name'] = $sname_parts['last_name'];
					}
				}
			}

			if ( isset( $data['shipping_postcode'] ) ) {
				$raw_spc = trim( (string) $data['shipping_postcode'] );
				if ( '' !== $raw_spc ) {
					$spc_parts = iz_checkout_split_postcode_city( $raw_spc );
					if ( '' !== $spc_parts['postcode'] ) {
						$data['shipping_postcode'] = $spc_parts['postcode'];
					}
					if ( '' !== $spc_parts['city'] ) {
						$data['shipping_city'] = $spc_parts['city'];
					}
				}
			}
		}

		return $data;
	}
	add_filter( 'woocommerce_checkout_posted_data', 'iz_checkout_split_posted_data', 5 );
}

if ( ! function_exists( 'iz_checkout_split_order_review_ajax' ) ) {
	/**
	 * Ensure AJAX update_order_review sees clean postcode and city when customer
	 * types "30-001 Kraków" into the merged postcode+city input.
	 */
	function iz_checkout_split_order_review_ajax() {
		if ( ! empty( $_POST['postcode'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$raw = sanitize_text_field( wp_unslash( $_POST['postcode'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$res = iz_checkout_split_postcode_city( $raw );
			if ( '' !== $res['postcode'] ) {
				$_POST['postcode'] = $res['postcode'];
			}
			if ( '' !== $res['city'] ) {
				$_POST['city'] = $res['city'];
			}
		}

		if ( ! empty( $_POST['s_postcode'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$raw = sanitize_text_field( wp_unslash( $_POST['s_postcode'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$res = iz_checkout_split_postcode_city( $raw );
			if ( '' !== $res['postcode'] ) {
				$_POST['s_postcode'] = $res['postcode'];
			}
			if ( '' !== $res['city'] ) {
				$_POST['s_city'] = $res['city'];
			}
		}
	}
	add_action( 'woocommerce_checkout_update_order_review', 'iz_checkout_split_order_review_ajax', 1 );
}

if ( ! function_exists( 'iz_checkout_validate_merged_and_shipping_fields' ) ) {
	/**
	 * Validate merged postcode+city fields and required shipping_phone.
	 *
	 * @param array    $data   Posted checkout data (already split).
	 * @param WP_Error $errors Validation errors object.
	 */
	function iz_checkout_validate_merged_and_shipping_fields( $data, $errors ) {
		if ( ! $errors || ! is_wp_error( $errors ) ) {
			return;
		}

		// Validate billing postcode + city.
		$b_post = isset( $data['billing_postcode'] ) ? trim( (string) $data['billing_postcode'] ) : '';
		$b_city = isset( $data['billing_city'] ) ? trim( (string) $data['billing_city'] ) : '';
		if ( ! preg_match( '/^\d{2}-\d{3}$/', $b_post ) || mb_strlen( $b_city, 'UTF-8' ) < 2 ) {
			$errors->add(
				'billing_postcode_city_validation',
				'<strong>Kod pocztowy i miejscowość</strong> (Twoje dane) muszą zawierać kod w formacie 00-000 oraz nazwę miejscowości, np. <em>30-001 Kraków</em>.'
			);
		}

		if ( empty( $data['ship_to_different_address'] ) ) {
			return;
		}

		// Validate shipping postcode + city.
		$s_post = isset( $data['shipping_postcode'] ) ? trim( (string) $data['shipping_postcode'] ) : '';
		$s_city = isset( $data['shipping_city'] ) ? trim( (string) $data['shipping_city'] ) : '';
		if ( ! preg_match( '/^\d{2}-\d{3}$/', $s_post ) || mb_strlen( $s_city, 'UTF-8' ) < 2 ) {
			$errors->add(
				'shipping_postcode_city_validation',
				'<strong>Kod pocztowy i miejscowość</strong> (adres dostawy) muszą zawierać kod w formacie 00-000 oraz nazwę miejscowości, np. <em>30-001 Kraków</em>.'
			);
		}

		// Validate required shipping_phone.
		$ship_phone = isset( $data['shipping_phone'] )
			? trim( (string) $data['shipping_phone'] )
			: ( isset( $_POST['shipping_phone'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['shipping_phone'] ) ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing

		if ( '' === $ship_phone ) {
			if ( empty( $errors->get_error_message( 'shipping_phone_required' ) ) ) {
				$errors->add(
					'shipping_phone_required',
					'<strong>Numer kontaktowy dla kuriera</strong> jest wymaganym polem przy wysyłce na inny adres.'
				);
			}
			return;
		}

		if ( class_exists( 'WC_Validation' ) && ! WC_Validation::is_phone( $ship_phone ) ) {
			$errors->add(
				'shipping_phone_validation',
				'<strong>Numer kontaktowy dla kuriera</strong> nie jest prawidłowym numerem telefonu.'
			);
		}
	}
	add_action( 'woocommerce_after_checkout_validation', 'iz_checkout_validate_merged_and_shipping_fields', 20, 2 );
}

if ( ! function_exists( 'iz_checkout_save_split_and_shipping_phone' ) ) {
	/**
	 * Persist cleanly split first/last name, postcode/city, and shipping_phone on the order.
	 *
	 * @param WC_Order $order Order instance.
	 * @param array    $data  Posted checkout data.
	 */
	function iz_checkout_save_split_and_shipping_phone( $order, $data ) {
		if ( ! $order || ! is_object( $order ) ) {
			return;
		}

		if ( isset( $data['billing_first_name'] ) && method_exists( $order, 'set_billing_first_name' ) ) {
			$order->set_billing_first_name( (string) $data['billing_first_name'] );
		}
		if ( isset( $data['billing_last_name'] ) && method_exists( $order, 'set_billing_last_name' ) ) {
			$order->set_billing_last_name( (string) $data['billing_last_name'] );
		}
		if ( isset( $data['billing_postcode'] ) && method_exists( $order, 'set_billing_postcode' ) ) {
			$order->set_billing_postcode( (string) $data['billing_postcode'] );
		}
		if ( isset( $data['billing_city'] ) && method_exists( $order, 'set_billing_city' ) ) {
			$order->set_billing_city( (string) $data['billing_city'] );
		}

		if ( empty( $data['ship_to_different_address'] ) ) {
			return;
		}

		if ( isset( $data['shipping_first_name'] ) && method_exists( $order, 'set_shipping_first_name' ) ) {
			$order->set_shipping_first_name( (string) $data['shipping_first_name'] );
		}
		if ( isset( $data['shipping_last_name'] ) && method_exists( $order, 'set_shipping_last_name' ) ) {
			$order->set_shipping_last_name( (string) $data['shipping_last_name'] );
		}
		if ( isset( $data['shipping_postcode'] ) && method_exists( $order, 'set_shipping_postcode' ) ) {
			$order->set_shipping_postcode( (string) $data['shipping_postcode'] );
		}
		if ( isset( $data['shipping_city'] ) && method_exists( $order, 'set_shipping_city' ) ) {
			$order->set_shipping_city( (string) $data['shipping_city'] );
		}

		$ship_phone = isset( $data['shipping_phone'] )
			? trim( sanitize_text_field( (string) $data['shipping_phone'] ) )
			: ( isset( $_POST['shipping_phone'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['shipping_phone'] ) ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing

		if ( '' !== $ship_phone ) {
			if ( method_exists( $order, 'set_shipping_phone' ) ) {
				$order->set_shipping_phone( $ship_phone );
			}
			if ( method_exists( $order, 'update_meta_data' ) ) {
				$order->update_meta_data( '_shipping_phone', $ship_phone );
			}
		}
	}
	add_action( 'woocommerce_checkout_create_order', 'iz_checkout_save_split_and_shipping_phone', 20, 2 );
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

if ( ! function_exists( 'iz_checkout_top_row_open' ) ) {
	/**
	 * Open a flex/grid wrapper so the returning-customer box and coupon box sit side by side.
	 */
	function iz_checkout_top_row_open() {
		$solo = is_user_logged_in() || 'yes' !== get_option( 'woocommerce_enable_checkout_login_reminder' );
		echo '<div class="iz-checkout-top' . ( $solo ? ' iz-checkout-top--solo' : '' ) . '">';
	}
	function iz_checkout_top_row_close() {
		echo '</div>';
	}
	add_action( 'woocommerce_before_checkout_form', 'iz_checkout_top_row_open', 5 );
	add_action( 'woocommerce_before_checkout_form', 'iz_checkout_top_row_close', 99 );
}

if ( ! function_exists( 'iz_checkout_hidden_fields_and_coupon_css' ) ) {
	/**
	 * Hide technical split/locale fields and always display the checkout coupon box
	 * cleanly in Aqua Splash styling.
	 */
	function iz_checkout_hidden_fields_and_coupon_css() {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() ) {
			return;
		}
		?>
		<style id="iz-checkout-hidden-fields">
			#billing_last_name_field,
			#shipping_last_name_field,
			#billing_city_field,
			#shipping_city_field,
			#billing_state_field,
			#shipping_state_field,
			#billing_country_field,
			#shipping_country_field,
			.woocommerce-checkout .form-row.iz-hidden-field {
				display: none !important;
			}
			.woocommerce-checkout .woocommerce-form-coupon-toggle {
				display: none !important;
			}
			.woocommerce-checkout form.checkout_coupon.woocommerce-form-coupon {
				display: flex !important;
				flex-wrap: wrap;
				align-items: center;
				gap: 10px;
				margin: 0 0 22px 0 !important;
				padding: 14px 18px !important;
				background: #F0FAFB !important;
				border: 1px solid #B2EBF2 !important;
				border-radius: 10px !important;
			}
			.woocommerce-checkout form.checkout_coupon.woocommerce-form-coupon p.form-row {
				margin: 0 !important;
				padding: 0 !important;
				width: auto !important;
				float: none !important;
			}
			.woocommerce-checkout form.checkout_coupon.woocommerce-form-coupon p.form-row-first {
				flex: 1 1 240px;
			}
			.woocommerce-checkout form.checkout_coupon.woocommerce-form-coupon input#coupon_code {
				width: 100% !important;
				min-height: 42px;
				padding: 8px 14px;
				border: 1px solid #CBD5E1;
				border-radius: 8px;
				background: #FFFFFF;
			}
			.woocommerce-checkout form.checkout_coupon.woocommerce-form-coupon button[name="apply_coupon"] {
				min-height: 42px;
				padding: 9px 18px !important;
				border-radius: 8px !important;
				background: #00A8B5 !important;
				border-color: #00A8B5 !important;
				color: #FFFFFF !important;
				font-weight: 700 !important;
				cursor: pointer;
			}
			.woocommerce-checkout form.checkout_coupon.woocommerce-form-coupon button[name="apply_coupon"]:hover {
				background: #008B99 !important;
				border-color: #008B99 !important;
			}
			/* Top row: returning customer + coupon side by side */
			.iz-checkout-top {
				display: grid;
				grid-template-columns: 1fr 1fr;
				gap: 16px;
				align-items: stretch;
				margin: 0 0 22px 0;
			}
			.iz-checkout-top > .woocommerce-form-login-toggle { grid-column: 1; grid-row: 1; margin: 0 !important; }
			.iz-checkout-top > form.checkout_coupon.woocommerce-form-coupon { grid-column: 2; grid-row: 1; margin: 0 !important; box-sizing: border-box; height: 100%; flex-wrap: nowrap !important; }
			.iz-checkout-top > form.woocommerce-form-login { grid-column: 1 / -1; grid-row: 2; margin: 0 !important; }
			.iz-checkout-top--solo > form.checkout_coupon.woocommerce-form-coupon { grid-column: 1 / -1; }
			.iz-checkout-top > .woocommerce-form-login-toggle .woocommerce-info {
				display: flex !important;
				align-items: center;
				justify-content: space-between;
				gap: 12px;
				box-sizing: border-box;
				height: 100%;
				margin: 0 !important;
				padding: 14px 18px !important;
				background: #F0FAFB !important;
				border: 1px solid #B2EBF2 !important;
				border-radius: 10px !important;
				color: #111827;
				font-weight: 600;
			}
			.iz-checkout-top > .woocommerce-form-login-toggle .woocommerce-info::before { display: none !important; }
			.iz-checkout-top > .woocommerce-form-login-toggle a.showlogin,
			.woocommerce-checkout form.checkout_coupon.woocommerce-form-coupon button[name="apply_coupon"] {
				display: inline-flex !important;
				align-items: center;
				justify-content: center;
				box-sizing: border-box;
				min-height: 42px;
				padding: 9px 18px !important;
				border: 1px solid #00A8B5 !important;
				border-radius: 8px !important;
				background: #00A8B5 !important;
				color: #FFFFFF !important;
				font-size: 13px !important;
				font-weight: 700 !important;
				text-transform: uppercase;
				text-decoration: none !important;
				white-space: nowrap;
				cursor: pointer;
				transition: background-color .15s ease, border-color .15s ease;
			}
			.iz-checkout-top > .woocommerce-form-login-toggle a.showlogin:hover,
			.iz-checkout-top > .woocommerce-form-login-toggle a.showlogin:focus {
				background: #008B99 !important;
				border-color: #008B99 !important;
				color: #FFFFFF !important;
			}
			@media (max-width: 767px) {
				.iz-checkout-top { grid-template-columns: 1fr; }
				.iz-checkout-top > .woocommerce-form-login-toggle,
				.iz-checkout-top > form.checkout_coupon.woocommerce-form-coupon,
				.iz-checkout-top > form.woocommerce-form-login { grid-column: 1; grid-row: auto; }
				.iz-checkout-top > form.checkout_coupon.woocommerce-form-coupon { flex-wrap: wrap !important; }
			}
			/* Beat custom-izebra.css 769-1200px block rule and aqua-theme link colour rule */
			@media (min-width: 768px) {
				html body.woocommerce-checkout .woocommerce .iz-checkout-top {
					display: grid !important;
					grid-template-columns: 1fr 1fr !important;
					width: 100% !important;
				}
				html body.woocommerce-checkout .woocommerce .iz-checkout-top > .woocommerce-form-login-toggle,
				html body.woocommerce-checkout .woocommerce .iz-checkout-top > form.checkout_coupon.woocommerce-form-coupon {
					display: flex !important;
					width: auto !important;
					float: none !important;
				}
				html body.woocommerce-checkout .woocommerce .iz-checkout-top > .woocommerce-form-login-toggle { display: block !important; }
				html body.woocommerce-checkout .woocommerce .iz-checkout-top > form.woocommerce-form-login { width: auto !important; }
			}
			html body.iz-aqua-site .page .entry-content .iz-checkout-top a.showlogin:not(.button),
			html body.iz-aqua-site .iz-checkout-top a.showlogin {
				color: #FFFFFF !important;
				text-decoration: none !important;
			}
		</style>
		<?php
	}
	add_action( 'wp_head', 'iz_checkout_hidden_fields_and_coupon_css', 99 );
}

if ( ! function_exists( 'iz_checkout_sync_default_coupons' ) ) {
	/**
	 * Enable WooCommerce coupons and ensure active unlimited coupons
	 * `darmowawysylka` and `rabat5` exist in the database.
	 */
	function iz_checkout_sync_default_coupons() {
		if ( '1' === get_option( 'iz_checkout_coupons_synced_v1', '' ) ) {
			return;
		}
		if ( ! class_exists( 'WC_Coupon' ) || ! function_exists( 'wc_get_coupon_id_by_code' ) ) {
			return;
		}

		update_option( 'woocommerce_enable_coupons', 'yes' );

		$coupons = array(
			'darmowawysylka' => array(
				'discount_type' => 'fixed_cart',
				'amount'        => '0',
				'free_shipping' => true,
				'description'   => 'Darmowa wysyłka (kurier DPD / Paczkomat InPost)',
			),
			'rabat5'         => array(
				'discount_type' => 'percent',
				'amount'        => '5',
				'free_shipping' => false,
				'description'   => '5% rabatu na produkty w koszyku (bez kosztów wysyłki)',
			),
		);

		foreach ( $coupons as $code => $cfg ) {
			$coupon_id = wc_get_coupon_id_by_code( $code );
			$coupon    = $coupon_id ? new WC_Coupon( $coupon_id ) : new WC_Coupon();

			$coupon->set_code( $code );
			$coupon->set_status( 'publish' );
			$coupon->set_discount_type( $cfg['discount_type'] );
			$coupon->set_amount( $cfg['amount'] );
			$coupon->set_free_shipping( $cfg['free_shipping'] );
			$coupon->set_date_expires( null );
			$coupon->set_individual_use( false );
			$coupon->set_usage_limit( 0 );
			$coupon->set_usage_limit_per_user( 0 );
			$coupon->set_description( $cfg['description'] );
			$coupon->save();
		}

		update_option( 'iz_checkout_coupons_synced_v1', '1', false );
	}
	add_action( 'init', 'iz_checkout_sync_default_coupons', 30 );
}

if ( ! function_exists( 'iz_checkout_apply_free_shipping_coupon_rates' ) ) {
	/**
	 * When a free-shipping coupon (such as `darmowawysylka`) is applied in cart,
	 * zero out shipping method costs while keeping DPD and InPost Paczkomat selectable.
	 *
	 * @param array $rates   Shipping rates.
	 * @param array $package Shipping package.
	 * @return array
	 */
	function iz_checkout_apply_free_shipping_coupon_rates( $rates, $package ) {
		if ( ! is_array( $rates ) || empty( $rates ) || ! function_exists( 'WC' ) || ! WC()->cart ) {
			return $rates;
		}

		$has_free_shipping_coupon = false;
		foreach ( WC()->cart->get_coupons() as $code => $coupon ) {
			$code_norm = function_exists( 'wc_format_coupon_code' ) ? wc_format_coupon_code( (string) $code ) : strtolower( (string) $code );
			if ( 'darmowawysylka' === $code_norm || ( is_object( $coupon ) && method_exists( $coupon, 'get_free_shipping' ) && $coupon->get_free_shipping() ) ) {
				$has_free_shipping_coupon = true;
				break;
			}
		}

		if ( ! $has_free_shipping_coupon ) {
			return $rates;
		}

		foreach ( $rates as $rate_id => $rate ) {
			if ( is_object( $rate ) ) {
				$rate->cost = 0;
				if ( isset( $rate->taxes ) && is_array( $rate->taxes ) ) {
					foreach ( $rate->taxes as $tax_id => $tax_val ) {
						$rate->taxes[ $tax_id ] = 0;
					}
				}
			}
		}

		return $rates;
	}
	add_filter( 'woocommerce_package_rates', 'iz_checkout_apply_free_shipping_coupon_rates', 100, 2 );
}
