<?php
/**
 * File that define P24_Override_298 class.
 *
 * @package Przelewy24
 */

defined( 'ABSPATH' ) || exit;


/**
 * The class for additional overrides for a payment method.
 */
class P24_Override_298 {
	const ID = 298;

	/**
	 * Get additional text
	 *
	 * @return string
	 */
	public static function get_additional_text() {
		return __( 'Dostępne tylko w Bank Millenium i VeloBank', 'przelewy24' );
	}
}
