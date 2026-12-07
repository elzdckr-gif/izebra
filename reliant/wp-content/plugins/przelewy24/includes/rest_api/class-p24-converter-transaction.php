<?php
/**
 * File that define P24_Converter_Transaction class.
 *
 * @package Przelewy24
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class that generate payloads for the REST API.
 */
class P24_Converter_Transaction {

	/**
	 * The core of the plugin.
	 *
	 * @var P24_Core
	 */
	private $core;

	/**
	 * The constructor.
	 *
	 * @param P24_Core $core The core of the plugin.
	 */
	public function __construct( P24_Core $core ) {
		$this->core = $core;
	}

	/**
	 * Get paylod for REST API.
	 *
	 * @param WC_Order $order The provided order.
	 * @return array
	 */
	public function generate_payload_for_rest( WC_Order $order ) {
		global $locale;

		$config = $this->core->get_config_for_currency( $order->get_currency() );
		$config->access_mode_to_strict();
		$test_mode = $config->is_p24_operation_mode( 'sandbox' );

		$status_page = add_query_arg(
			array(
				'wc-api' => 'WC_Gateway_Przelewy24',
				'status' => 'REST',
			),
			home_url( '/' )
		);

		$ret = array(
			'merchantId'       => (int) $config->get_merchant_id(),
			'posId'            => (int) $config->get_shop_id(),
			'sessionId'        => P24_Order_Generator_Support::generate_transaction( $order ),
			'amount'           => (int) round( $order->get_total() * 100 ),
			'currency'         => strtoupper( $order->get_currency() ),
			'description'      => P24_Order_Generator_Support::get_description( $test_mode, $order ),
			'email'            => filter_var( $order->get_billing_email(), FILTER_SANITIZE_EMAIL ),
			'client'           => $order->get_billing_first_name() . ' ' . $order->get_billing_last_name(),
			'address'          => (string) $order->get_billing_address_1(),
			'zip'              => (string) $order->get_billing_postcode(),
			'city'             => (string) $order->get_billing_city(),
			'country'          => (string) $order->get_billing_country(),
			'language'         => P24_Order_Generator_Support::extract_language_from_locale( $locale ),
			'urlReturn'        => filter_var( WC_Gateway_Przelewy24::getReturnUrlStatic( $order ), FILTER_SANITIZE_URL ),
			'urlStatus'        => filter_var( $status_page, FILTER_SANITIZE_URL ),
			'waitForResult'    => $config->get_p24_wait_for_result(),
			'regulationAccept' => false,
			'shipping'         => (int) round( $order->get_shipping_total() * 100 ),
			'encoding'         => 'UTF-8',
			'method'           => 0,
		);

		if ( $config->get_pass_cart() ) {
			$ret['cart'] = $this->get_products_for_rest( $order, $config );
		}

		return $ret;
	}

	/**
	 * Get list of products.
	 *
	 * @param WC_Order            $order The provided order.
	 * @param P24_Config_Accessor $config The config accessor.
	 * @return array
	 */
	private function get_products_for_rest( WC_Order $order, P24_Config_Accessor $config ) {
		$ret = array();

		foreach ( $order->get_items() as $product ) {
			$row   = array(
				'sellerId'       => (string) (int) $config->get_merchant_id(),
				'sellerCategory' => 'common',
				'name'           => substr( wp_strip_all_tags( $product['name'] ), 0, 127 ),
				'description'    => wp_strip_all_tags( get_post( $product['product_id'] )->post_content ),
				'quantity'       => (int) $product['qty'],
				'price'          => (int) round( $product['price'] * 100 ),
				'number'         => (string) $product['product_id'],
			);
			$ret[] = $row;
		}

		return $ret;
	}
}
