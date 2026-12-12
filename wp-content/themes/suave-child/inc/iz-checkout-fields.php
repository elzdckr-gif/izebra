<?php
/**
 * iZebra.pl — WooCommerce checkout field cleanup, labels, and placeholders.
 *
 * Removes redundant address fields (address_2, state) and applies clear Polish
 * labels and format placeholders across billing, shipping, and order fields
 * without breaking invoicing/NIP, InPost, courier, or payment integrations.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'iz_checkout_default_address_fields' ) ) {
	/**
	 * Customize default WooCommerce address fields (shared by billing & shipping).
	 *
	 * High priority (999) ensures WooCommerce core / PL localization defaults
	 * do not overwrite our labels, placeholders, or removed fields.
	 *
	 * @param array $fields Default address fields.
	 * @return array
	 */
	function iz_checkout_default_address_fields( $fields ) {
		if ( ! is_array( $fields ) ) {
			return $fields;
		}

		// Remove redundant fields not needed for Polish print orders & shipping.
		unset( $fields['address_2'], $fields['state'] );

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
				'placeholder' => 'np. Drukarnia Pixel Sp. z o.o. (opcjonalnie)',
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

		// 1. Remove redundant second address line and state/province fields.
		unset(
			$fields['billing']['billing_address_2'],
			$fields['shipping']['shipping_address_2'],
			$fields['billing']['billing_state'],
			$fields['shipping']['shipping_state']
		);

		// Ensure shipping postcode & city exist when shipping section is active
		// (guards against legacy DB config where shipping_address_2 held postcode/city).
		if ( isset( $fields['shipping'] ) && is_array( $fields['shipping'] ) && ! empty( $fields['shipping'] ) ) {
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
				'placeholder' => 'np. Drukarnia Pixel Sp. z o.o. (opcjonalnie)',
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
			'phone'      => array(
				'label'       => 'Telefon',
				'placeholder' => 'np. 500 600 700 (dla kuriera / Paczkomatu)',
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
