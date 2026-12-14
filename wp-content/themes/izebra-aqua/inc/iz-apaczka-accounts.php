<?php
/**
 * iZebra.pl — Apaczka.pl Dual-Account Manager & Manual Dispatch Safeguards.
 *
 * Dynamically switches Apaczka Web API v2 credentials, isolated service caches,
 * default parcel dimensions, dispatch locker (CBA01M), and default services per
 * WooCommerce order shipping method:
 *   - Courier orders        -> Account 1 (marcin.krol@vp.pl, 20x10x8 cm, 1 kg, CBA01M)
 *   - InPost Locker orders  -> Account 2 (elzdckr@gmail.com, Gabaryt A 64x38x8 cm, 1 kg, CBA01M)
 *
 * Secrets (App ID / App Secret) are NEVER stored in Git; they are saved solely
 * in wp_options (`iz_apaczka_dual_accounts`, autoload=no) via WooCommerce -> Konta Apaczka
 * or optional wp-config.php constants.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'IZ_Apaczka_Dual_Accounts' ) ) {

	class IZ_Apaczka_Dual_Accounts {

		const OPTION_KEY        = 'iz_apaczka_dual_accounts';
		const ORDER_MAP_OPTION  = 'iz_apaczka_order_id_map';
		const ORDER_META_KEY    = '_iz_apaczka_account_used';
		const APACZKA_PREFIX    = 'apaczka_woocommerce';
		const APACZKA_API_URL   = 'https://www.apaczka.pl/api/v2/';

		/**
		 * Currently forced account key for this request ('courier' | 'locker' | null).
		 *
		 * @var string|null
		 */
		private static $forced_account = null;

		/**
		 * Re-entrancy guard for pre_option / pre_update_option filters.
		 *
		 * @var bool
		 */
		private static $in_option_filter = false;

		/**
		 * Cached resolved account for current request.
		 *
		 * @var string|false|null
		 */
		private static $resolved_cache = false;

		/**
		 * Boot all hooks.
		 */
		public static function init() {
			add_action( 'admin_menu', array( __CLASS__, 'register_admin_menu' ), 60 );
			add_action( 'admin_init', array( __CLASS__, 'handle_admin_actions' ), 5 );
			add_action( 'init', array( __CLASS__, 'sync_default_sender_chabowka' ), 25 );
			add_action( 'admin_footer', array( __CLASS__, 'relax_bank_account_required_js' ), 99 );

			// Intercept Apaczka plugin AJAX very early (priority 1) to select the right account & enforce CBA01M.
			add_action( 'wp_ajax_apaczka', array( __CLASS__, 'before_ajax_apaczka' ), 1 );

			// Prepare order meta & account context BEFORE Apaczka's checkout / metabox hooks run.
			add_action( 'woocommerce_checkout_update_order_meta', array( __CLASS__, 'before_checkout_order_meta' ), 50, 2 );
			add_action( 'woocommerce_checkout_update_order_meta', array( __CLASS__, 'after_checkout_order_meta' ), 120, 2 );
			add_action( 'add_meta_boxes', array( __CLASS__, 'before_add_meta_boxes' ), 5, 2 );

			// Track apaczka_order_id -> account mapping whenever _apaczka meta is updated after sending a shipment.
			add_action( 'updated_post_meta', array( __CLASS__, 'track_apaczka_order_mapping_postmeta' ), 20, 4 );
			add_action( 'added_post_meta', array( __CLASS__, 'track_apaczka_order_mapping_postmeta' ), 20, 4 );
			add_action( 'woocommerce_after_order_object_save', array( __CLASS__, 'track_apaczka_order_mapping_hpos' ), 20, 1 );

			// Inject clear admin account banner & default CBA01M hidden input in the Apaczka metabox.
			add_action( 'admin_footer', array( __CLASS__, 'render_order_metabox_banner_js' ), 99 );

			// WooCommerce REST API: separate order sources per Apaczka account (API key description) + receiver data.
			add_filter( 'woocommerce_rest_orders_prepare_object_query', array( __CLASS__, 'rest_filter_orders_query' ), 20, 2 );
			add_filter( 'woocommerce_rest_prepare_shop_order_object', array( __CLASS__, 'rest_prepare_order_response' ), 20, 3 );

			// Register dynamic pre_option_* filters for Apaczka settings and isolated per-account caches.
			self::register_option_filters();
		}

		/**
		 * Default configuration structure (NO secrets here).
		 *
		 * @return array
		 */
		public static function get_defaults() {
			return array(
				'courier' => array(
					'label'           => 'marcin.krol@vp.pl',
					'display_role'    => 'Kurier / Szybkie Zwroty',
					'app_id'          => '',
					'app_secret'      => '',
					'length'          => '20', // package_width in apaczka-pl (dimension1)
					'width'           => '10', // package_depth in apaczka-pl (dimension2)
					'height'          => '8',  // package_height in apaczka-pl (dimension3)
					'weight'          => '1',
					'parcel_type'     => 'box',
					'is_nstd'         => 'no',
					'shipping_method' => 'POINT',
					'dispatch_point'  => 'CBA01M',
					'service_id'      => '47', // Szybkie Zwroty Paczkomat-Drzwi.
				),
				'locker'  => array(
					'label'           => 'elzdckr@gmail.com',
					'display_role'    => 'Paczkomat InPost — Gabaryt A',
					'app_id'          => '',
					'app_secret'      => '',
					'length'          => '64', // Gabaryt A: 64 x 38 x 8 cm
					'width'           => '38',
					'height'          => '8',
					'weight'          => '1',
					'parcel_type'     => 'box',
					'is_nstd'         => 'no',
					'shipping_method' => 'POINT',
					'dispatch_point'  => 'CBA01M',
					'service_id'      => '41',
				),
			);
		}

		/**
		 * Load dual account configuration from wp_options with optional wp-config.php constant overrides.
		 *
		 * @return array
		 */
		public static function get_accounts_config() {
			$defaults = self::get_defaults();
			$saved    = get_option( self::OPTION_KEY, array() );
			if ( ! is_array( $saved ) ) {
				$saved = array();
			}

			$config = array();
			foreach ( array( 'courier', 'locker' ) as $key ) {
				$row            = isset( $saved[ $key ] ) && is_array( $saved[ $key ] ) ? $saved[ $key ] : array();
				$config[ $key ] = array_merge( $defaults[ $key ], $row );
			}

			// Optional wp-config.php constants override DB values when defined.
			if ( defined( 'IZ_APACZKA_COURIER_APP_ID' ) && '' !== (string) IZ_APACZKA_COURIER_APP_ID ) {
				$config['courier']['app_id'] = (string) IZ_APACZKA_COURIER_APP_ID;
			}
			if ( defined( 'IZ_APACZKA_COURIER_APP_SECRET' ) && '' !== (string) IZ_APACZKA_COURIER_APP_SECRET ) {
				$config['courier']['app_secret'] = (string) IZ_APACZKA_COURIER_APP_SECRET;
			}
			if ( defined( 'IZ_APACZKA_LOCKER_APP_ID' ) && '' !== (string) IZ_APACZKA_LOCKER_APP_ID ) {
				$config['locker']['app_id'] = (string) IZ_APACZKA_LOCKER_APP_ID;
			}
			if ( defined( 'IZ_APACZKA_LOCKER_APP_SECRET' ) && '' !== (string) IZ_APACZKA_LOCKER_APP_SECRET ) {
				$config['locker']['app_secret'] = (string) IZ_APACZKA_LOCKER_APP_SECRET;
			}

			return $config;
		}

		/**
		 * Determine which account ('courier' or 'locker') applies to a given WooCommerce order.
		 *
		 * @param WC_Order|int|null $order Order object or ID.
		 * @return string 'courier'|'locker'
		 */
		public static function detect_account_for_order( $order ) {
			if ( is_numeric( $order ) && function_exists( 'wc_get_order' ) ) {
				$order = wc_get_order( (int) $order );
			}
			if ( ! $order || ! is_object( $order ) || ! method_exists( $order, 'get_id' ) ) {
				return 'courier';
			}

			// Preserve the exact account already used to create a shipment for this order.
			$locked = trim( (string) $order->get_meta( self::ORDER_META_KEY ) );
			if ( 'courier' === $locked || 'locker' === $locked ) {
				return $locked;
			}

			$is_locker = false;
			$is_courier_explicit = false;

			if ( method_exists( $order, 'get_shipping_methods' ) ) {
				foreach ( $order->get_shipping_methods() as $shipping_item ) {
					$method_id    = method_exists( $shipping_item, 'get_method_id' ) ? (string) $shipping_item->get_method_id() : '';
					$method_title = method_exists( $shipping_item, 'get_name' ) ? (string) $shipping_item->get_name() : '';
					$haystack     = $method_id . ' ' . $method_title;

					if ( preg_match( '/easypack_parcel_machines|paczkomat|parcel_machine|inpost_locker/iu', $haystack ) ) {
						$is_locker = true;
						break;
					}
					if ( preg_match( '/kurier|dpd|flat_rate|easypack_shipping_courier/iu', $haystack ) ) {
						$is_courier_explicit = true;
					}
				}
			}

			if ( ! $is_locker && ! $is_courier_explicit ) {
				$pm_id = trim( (string) $order->get_meta( '_parcel_machine_id' ) );
				if ( '' !== $pm_id ) {
					$is_locker = true;
				}
			}

			return $is_locker ? 'locker' : 'courier';
		}

		/**
		 * Clean phone: spaces, dashes, brackets, dots removed. Keeps digits and a leading plus.
		 */
		private static function clean_phone( $phone ) {
			$phone = trim( (string) $phone );
			$plus  = ( 0 === strpos( $phone, '+' ) );
			$digits = preg_replace( '/\D+/', '', $phone );
			return ( $plus ? '+' : '' ) . $digits;
		}

		/**
		 * Phone WITH +48 prefix (Account 1 / Szybkie Zwroty require it).
		 */
		public static function phone_with_prefix( $phone ) {
			$p = self::clean_phone( $phone );
			if ( '' === $p ) {
				return '';
			}
			$digits = ltrim( $p, '+' );
			if ( 0 === strpos( $p, '+' ) ) {
				return $p; // Already international.
			}
			if ( 0 === strpos( $digits, '0048' ) ) {
				$digits = substr( $digits, 2 );
			}
			if ( 9 === strlen( $digits ) ) {
				return '+48' . $digits;
			}
			if ( 11 === strlen( $digits ) && 0 === strpos( $digits, '48' ) ) {
				return '+' . $digits;
			}
			return $p;
		}

		/**
		 * Phone WITHOUT prefix: pure 9 digits (Account 2).
		 */
		public static function phone_plain( $phone ) {
			$p = self::clean_phone( $phone );
			if ( '' === $p ) {
				return '';
			}
			$digits = ltrim( $p, '+' );
			if ( 0 === strpos( $digits, '0048' ) ) {
				$digits = substr( $digits, 4 );
			} elseif ( 0 === strpos( $digits, '48' ) && 11 === strlen( $digits ) ) {
				$digits = substr( $digits, 2 );
			}
			return $digits;
		}

		/**
		 * Postcode to XX-XXX when it consists of 5 digits.
		 */
		public static function normalize_postcode( $postcode ) {
			$postcode = trim( (string) $postcode );
			$digits   = preg_replace( '/\D+/', '', $postcode );
			if ( 5 === strlen( $digits ) ) {
				return substr( $digits, 0, 2 ) . '-' . substr( $digits, 2 );
			}
			return $postcode;
		}

		/**
		 * Normalize an Apaczka receiver array for the given account.
		 *
		 * @param array         $receiver Receiver array (country_code, name, line1, ... email, phone).
		 * @param string        $account  'courier'|'locker'.
		 * @param WC_Order|null $order    Order for billing fallbacks.
		 * @return array
		 */
		public static function normalize_receiver_array( array $receiver, $account, $order = null ) {
			if ( isset( $receiver['postal_code'] ) ) {
				$receiver['postal_code'] = self::normalize_postcode( $receiver['postal_code'] );
			}

			if ( 'courier' === $account ) {
				$receiver['email'] = 'elzdckr@gmail.com';

				$phone = isset( $receiver['phone'] ) ? (string) $receiver['phone'] : '';
				if ( '' === trim( $phone ) && $order ) {
					$phone = method_exists( $order, 'get_shipping_phone' ) ? (string) $order->get_shipping_phone() : '';
					if ( '' === trim( $phone ) ) {
						$phone = (string) $order->get_billing_phone();
					}
				}
				$receiver['phone'] = self::phone_with_prefix( $phone );

				if ( $order ) {
					$fallbacks = array(
						'line1'       => $order->get_billing_address_1(),
						'city'        => $order->get_billing_city(),
						'postal_code' => self::normalize_postcode( $order->get_billing_postcode() ),
					);
					foreach ( $fallbacks as $field => $value ) {
						if ( empty( $receiver[ $field ] ) && '' !== trim( (string) $value ) ) {
							$receiver[ $field ] = trim( (string) $value );
						}
					}
					if ( empty( $receiver['name'] ) ) {
						$company = trim( (string) $order->get_billing_company() );
						$person  = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
						$receiver['name'] = '' !== $company ? $company : $person;
					}
					if ( empty( $receiver['contact_person'] ) ) {
						$receiver['contact_person'] = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
					}
				}
				if ( empty( $receiver['country_code'] ) ) {
					$receiver['country_code'] = 'PL';
				}
			} else {
				if ( $order && empty( $receiver['email'] ) ) {
					$receiver['email'] = trim( (string) $order->get_billing_email() );
				}
				if ( isset( $receiver['phone'] ) ) {
					$receiver['phone'] = self::phone_plain( $receiver['phone'] );
				}
			}

			return $receiver;
		}

		/**
		 * Resolve account ('courier'|'locker'|null) from the WooCommerce REST API key used in this request.
		 * Matches the API key description ("Apaczka Konto 1 Kurier" / "Apaczka Konto 2 Paczkomaty").
		 */
		public static function rest_account_from_api_key() {
			global $wpdb;

			$ck = '';
			if ( ! empty( $_SERVER['PHP_AUTH_USER'] ) ) {
				$ck = (string) $_SERVER['PHP_AUTH_USER'];
			} elseif ( ! empty( $_GET['consumer_key'] ) ) {
				$ck = (string) wp_unslash( $_GET['consumer_key'] );
			} elseif ( ! empty( $_SERVER['HTTP_AUTHORIZATION'] ) && 0 === stripos( $_SERVER['HTTP_AUTHORIZATION'], 'basic ' ) ) {
				$decoded = base64_decode( substr( $_SERVER['HTTP_AUTHORIZATION'], 6 ) );
				if ( $decoded && false !== strpos( $decoded, ':' ) ) {
					$ck = explode( ':', $decoded, 2 )[0];
				}
			}

			$descriptions = array();
			$table        = $wpdb->prefix . 'woocommerce_api_keys';
			if ( '' !== $ck && function_exists( 'wc_api_hash' ) ) {
				$row = $wpdb->get_var( $wpdb->prepare( "SELECT description FROM {$table} WHERE consumer_key = %s LIMIT 1", wc_api_hash( sanitize_text_field( $ck ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				if ( null !== $row ) {
					$descriptions[] = (string) $row;
				}
			}
			if ( empty( $descriptions ) && get_current_user_id() > 0 ) {
				$rows = $wpdb->get_col( $wpdb->prepare( "SELECT description FROM {$table} WHERE user_id = %d", get_current_user_id() ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				if ( is_array( $rows ) && 1 === count( $rows ) ) {
					$descriptions = $rows; // Only unambiguous when the user owns exactly one key.
				}
			}

			foreach ( $descriptions as $desc ) {
				if ( false !== stripos( $desc, 'Apaczka Konto 1 Kurier' ) ) {
					return 'courier';
				}
				if ( false !== stripos( $desc, 'Apaczka Konto 2 Paczkomaty' ) ) {
					return 'locker';
				}
			}
			return null;
		}

		/**
		 * Split REST order query between Apaczka accounts (works for classic posts and HPOS).
		 * Courier key: shipping line name NOT containing "paczkomat"; locker key: containing "paczkomat".
		 *
		 * @param array           $args    Query args.
		 * @param WP_REST_Request $request Request.
		 * @return array
		 */
		public static function rest_filter_orders_query( $args, $request = null ) {
			$account = self::rest_account_from_api_key();
			if ( null === $account || ! is_array( $args ) ) {
				return $args;
			}

			global $wpdb;
			$like = '%' . $wpdb->esc_like( 'paczkomat' ) . '%';
			$ids  = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT order_id FROM {$wpdb->prefix}woocommerce_order_items WHERE order_item_type = 'shipping' AND order_item_name LIKE %s", $like ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$ids  = array_map( 'absint', (array) $ids );

			if ( 'locker' === $account ) {
				if ( ! empty( $args['post__in'] ) ) {
					$ids = array_values( array_intersect( $ids, array_map( 'absint', (array) $args['post__in'] ) ) );
				}
				$args['post__in'] = ! empty( $ids ) ? $ids : array( 0 );
			} else {
				if ( ! empty( $ids ) ) {
					$not_in               = isset( $args['post__not_in'] ) ? array_map( 'absint', (array) $args['post__not_in'] ) : array();
					$args['post__not_in'] = array_values( array_unique( array_merge( $not_in, $ids ) ) );
				}
			}
			return $args;
		}

		/**
		 * Adjust REST order response receiver data per Apaczka account (response only; order is not modified).
		 *
		 * @param WP_REST_Response $response Response.
		 * @param WC_Order|mixed   $order    Order.
		 * @param WP_REST_Request  $request  Request.
		 * @return WP_REST_Response
		 */
		public static function rest_prepare_order_response( $response, $order = null, $request = null ) {
			if ( ! is_object( $response ) || ! method_exists( $response, 'get_data' ) || ! $order || ! method_exists( $order, 'get_billing_phone' ) ) {
				return $response;
			}
			$account = self::rest_account_from_api_key();
			if ( null === $account ) {
				return $response;
			}

			$data     = $response->get_data();
			$billing  = isset( $data['billing'] ) && is_array( $data['billing'] ) ? $data['billing'] : array();
			$shipping = isset( $data['shipping'] ) && is_array( $data['shipping'] ) ? $data['shipping'] : array();

			if ( 'courier' === $account ) {
				// Fill empty shipping fields from billing.
				foreach ( array( 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'postcode', 'country' ) as $f ) {
					if ( ( ! isset( $shipping[ $f ] ) || '' === trim( (string) $shipping[ $f ] ) ) && ! empty( $billing[ $f ] ) ) {
						$shipping[ $f ] = $billing[ $f ];
					}
				}
				if ( empty( $shipping['country'] ) ) {
					$shipping['country'] = 'PL';
				}
				if ( empty( $billing['country'] ) ) {
					$billing['country'] = 'PL';
				}
				$shipping['postcode'] = self::normalize_postcode( isset( $shipping['postcode'] ) ? $shipping['postcode'] : '' );
				$billing['postcode']  = self::normalize_postcode( isset( $billing['postcode'] ) ? $billing['postcode'] : '' );

				$phone = '';
				foreach ( array( isset( $shipping['phone'] ) ? $shipping['phone'] : '', isset( $billing['phone'] ) ? $billing['phone'] : '' ) as $candidate ) {
					if ( '' !== trim( (string) $candidate ) ) {
						$phone = $candidate;
						break;
					}
				}
				$phone             = self::phone_with_prefix( $phone );
				$billing['phone']  = $phone;
				$shipping['phone'] = $phone;
				$billing['email']  = 'elzdckr@gmail.com';
				$shipping['email'] = 'elzdckr@gmail.com';
			} else {
				if ( isset( $billing['phone'] ) ) {
					$billing['phone'] = self::phone_plain( $billing['phone'] );
				}
				if ( isset( $shipping['phone'] ) ) {
					$shipping['phone'] = self::phone_plain( $shipping['phone'] );
				}
			}

			$data['billing']  = $billing;
			$data['shipping'] = $shipping;
			$response->set_data( $data );
			return $response;
		}

		/**
		 * Extract current WooCommerce order ID from admin edit screens, AJAX, or waybill requests.
		 *
		 * @return int
		 */
		private static function detect_current_order_id() {
			// 1. AJAX apaczka request.
			// phpcs:disable WordPress.Security.NonceVerification.Recommended
			if ( wp_doing_ajax() && isset( $_REQUEST['action'] ) && 'apaczka' === $_REQUEST['action'] ) {
				if ( ! empty( $_REQUEST['order_id'] ) ) {
					return absint( $_REQUEST['order_id'] );
				}
			}

			// 2. HPOS order edit screen: admin.php?page=wc-orders&action=edit&id=123
			if ( is_admin() && isset( $_GET['page'] ) && 'wc-orders' === $_GET['page'] && ! empty( $_GET['id'] ) ) {
				return absint( $_GET['id'] );
			}

			// 3. Classic CPT order edit screen: post.php?post=123&action=edit
			if ( is_admin() && ! empty( $_GET['post'] ) && is_numeric( $_GET['post'] ) ) {
				$pid = absint( $_GET['post'] );
				if ( 'shop_order' === get_post_type( $pid ) ) {
					return $pid;
				}
			}

			// 4. Classic post save.
			if ( is_admin() && ! empty( $_POST['post_ID'] ) && is_numeric( $_POST['post_ID'] ) ) {
				$pid = absint( $_POST['post_ID'] );
				if ( 'shop_order' === get_post_type( $pid ) ) {
					return $pid;
				}
			}
			// phpcs:enable WordPress.Security.NonceVerification.Recommended

			return 0;
		}

		/**
		 * Resolve which account should override Apaczka options right now.
		 * Returns null on global Apaczka settings page so sender settings remain editable.
		 *
		 * @return string|null 'courier'|'locker'|null
		 */
		public static function resolve_active_account() {
			if ( null !== self::$forced_account ) {
				return self::$forced_account;
			}

			// Do NOT override options on Apaczka's own global settings tab.
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( is_admin() && isset( $_GET['page'], $_GET['tab'] ) && 'wc-settings' === $_GET['page'] && ( 'apaczka_woocommerce_settings_general' === $_GET['tab'] || 'apaczka_settings' === $_GET['tab'] ) ) {
				return null;
			}

			if ( false !== self::$resolved_cache ) {
				return self::$resolved_cache;
			}

			// Waybill PDF download request (?apaczka_get_waybill=APACZKA_ORDER_ID).
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( is_admin() && ! empty( $_REQUEST['apaczka_get_waybill'] ) ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$ap_id = sanitize_text_field( wp_unslash( $_REQUEST['apaczka_get_waybill'] ) );
				$map   = get_option( self::ORDER_MAP_OPTION, array() );
				if ( is_array( $map ) && ! empty( $map[ $ap_id ] ) && in_array( $map[ $ap_id ], array( 'courier', 'locker' ), true ) ) {
					self::$resolved_cache = $map[ $ap_id ];
					return self::$resolved_cache;
				}
			}

			$order_id = self::detect_current_order_id();
			if ( $order_id > 0 && function_exists( 'wc_get_order' ) ) {
				$order = wc_get_order( $order_id );
				if ( $order ) {
					self::$resolved_cache = self::detect_account_for_order( $order );
					return self::$resolved_cache;
				}
			}

			self::$resolved_cache = null;
			return null;
		}

		/**
		 * Force an account context temporarily.
		 *
		 * @param string|null $account 'courier'|'locker'|null.
		 */
		public static function set_forced_account( $account ) {
			self::$forced_account = in_array( $account, array( 'courier', 'locker' ), true ) ? $account : null;
			self::$resolved_cache = false;
		}

		/**
		 * Register WordPress pre_option_* and pre_update_option_* filters for Apaczka settings and cache isolation.
		 */
		private static function register_option_filters() {
			$setting_map = array(
				'app_id'               => 'app_id',
				'app_secret'           => 'app_secret',
				'service'              => 'service_id',
				'shipping_method'      => 'shipping_method',
				'parcel_type'          => 'parcel_type',
				'is_nstd'              => 'is_nstd',
				'package_width'        => 'length', // apaczka-pl uses package_width as Length (dimension1)
				'package_depth'        => 'width',  // apaczka-pl uses package_depth as Width (dimension2)
				'package_height'       => 'height', // dimension3
				'package_weight'       => 'weight',
				'dispath_point_inpost' => 'dispatch_point',
			);

			foreach ( $setting_map as $apaczka_key => $cfg_field ) {
				$option_name = self::APACZKA_PREFIX . '_settings_general_' . $apaczka_key;
				add_filter(
					'pre_option_' . $option_name,
					function ( $pre ) use ( $cfg_field ) {
						if ( self::$in_option_filter ) {
							return $pre;
						}
						$account = self::resolve_active_account();
						if ( null === $account ) {
							return $pre;
						}

						self::$in_option_filter = true;
						$cfg                    = self::get_accounts_config();
						self::$in_option_filter = false;

						if ( isset( $cfg[ $account ][ $cfg_field ] ) && '' !== (string) $cfg[ $account ][ $cfg_field ] ) {
							return (string) $cfg[ $account ][ $cfg_field ];
						}
						return $pre;
					},
					20
				);
			}

			// Never allow auto-completing orders before manual verification.
			add_filter(
				'pre_option_' . self::APACZKA_PREFIX . '_settings_general_set_order_status_completed',
				function () {
					return 'no';
				},
				20
			);

			// Isolate Apaczka API service_structure caches per account so both accounts keep their own services.
			$cache_options = array(
				self::APACZKA_PREFIX . '_SC_CACHE',
				self::APACZKA_PREFIX . '_SC_CACHE_TIMESTAMP',
				self::APACZKA_PREFIX . '_SERVICES',
				self::APACZKA_PREFIX . '_PACKAGE_TYPE',
				self::APACZKA_PREFIX . '_POINTS_TYPE',
				self::APACZKA_PREFIX . '_OPTIONS',
			);

			foreach ( $cache_options as $cache_opt ) {
				add_filter(
					'pre_option_' . $cache_opt,
					function ( $pre ) use ( $cache_opt ) {
						if ( self::$in_option_filter ) {
							return $pre;
						}
						$account = self::resolve_active_account();
						if ( null === $account ) {
							return $pre;
						}
						self::$in_option_filter = true;
						$val                    = get_option( $cache_opt . '_' . $account, false );
						self::$in_option_filter = false;
						return $val;
					},
					20
				);

				add_filter(
					'pre_update_option_' . $cache_opt,
					function ( $value, $old_value ) use ( $cache_opt ) {
						if ( self::$in_option_filter ) {
							return $value;
						}
						$account = self::resolve_active_account();
						if ( null === $account ) {
							return $value;
						}
						self::$in_option_filter = true;
						update_option( $cache_opt . '_' . $account, $value, false );
						self::$in_option_filter = false;
						return $old_value;
					},
					20,
					2
				);
			}
		}

		/**
		 * Set account context before Apaczka's checkout meta creation hook runs.
		 *
		 * @param int   $order_id Order ID.
		 * @param array $posted   Posted data.
		 */
		public static function before_checkout_order_meta( $order_id, $posted = array() ) {
			if ( ! function_exists( 'wc_get_order' ) ) {
				return;
			}
			$order = wc_get_order( $order_id );
			if ( $order ) {
				self::set_forced_account( self::detect_account_for_order( $order ) );
			}
		}

		/**
		 * Ensure clean receiver & InPost delivery point data after checkout order meta is saved.
		 *
		 * @param int   $order_id Order ID.
		 * @param array $posted   Posted data.
		 */
		public static function after_checkout_order_meta( $order_id, $posted = array() ) {
			if ( ! function_exists( 'wc_get_order' ) ) {
				return;
			}
			$order = wc_get_order( $order_id );
			if ( $order ) {
				self::prepare_order_apaczka_meta( $order );
			}
			self::set_forced_account( null );
		}

		/**
		 * Prepare account context & _apaczka draft meta before Apaczka registers its order metabox.
		 *
		 * @param string           $post_type Screen/post type.
		 * @param WP_Post|WC_Order $post      Order or post object.
		 */
		public static function before_add_meta_boxes( $post_type, $post ) {
			if ( ! function_exists( 'wc_get_order' ) ) {
				return;
			}

			$order = null;
			if ( is_a( $post, 'WC_Order' ) ) {
				$order = $post;
			} elseif ( is_object( $post ) && isset( $post->ID ) && 'shop_order' === get_post_type( $post->ID ) ) {
				$order = wc_get_order( (int) $post->ID );
			}

			if ( ! $order ) {
				return;
			}

			$account = self::detect_account_for_order( $order );
			self::set_forced_account( $account );
			self::prepare_order_apaczka_meta( $order );
		}

		/**
		 * Build or synchronize unsent `_apaczka` order meta so:
		 * - older orders (placed before Apaczka install) also display the metabox,
		 * - split checkout fields (`iz-checkout-fields.php`) populate receiver cleanly,
		 * - InPost locker ID (`_parcel_machine_id`) prefills Apaczka delivery point,
		 * - active account dimensions, weight, CBA01M dispatch point & service apply automatically.
		 *
		 * @param WC_Order $order WooCommerce order.
		 */
		public static function prepare_order_apaczka_meta( WC_Order $order ) {
			$existing = $order->get_meta( '_apaczka' );
			if ( is_array( $existing ) && ! empty( $existing['package_send'] ) && 1 === (int) $existing['package_send'] ) {
				return;
			}

			$account = self::detect_account_for_order( $order );
			$cfg_all = self::get_accounts_config();
			$acct    = $cfg_all[ $account ];

			// Sync InPost destination parcel locker from inpost-for-woocommerce if present.
			$pm_id          = trim( (string) $order->get_meta( '_parcel_machine_id' ) );
			$delivery_point = $order->get_meta( 'apaczka_delivery_point' );
			$dirty          = false;

			if ( 'locker' === $account && '' !== $pm_id && ( ! is_array( $delivery_point ) || empty( $delivery_point['apm_foreign_access_point_id'] ) ) ) {
				$delivery_point = array(
					'apm_access_point_id'         => $pm_id,
					'apm_supplier'                => 'INPOST',
					'apm_name'                    => $pm_id,
					'apm_foreign_access_point_id' => $pm_id,
					'apm_street'                  => '',
					'apm_city'                    => '',
					'apm_postal_code'             => '',
					'apm_country_code'            => 'PL',
				);
				$order->update_meta_data( 'apaczka_delivery_point', $delivery_point );
				$dirty = true;
			}

			// Build clean receiver from split shipping_* fields with safe billing_* fallbacks.
			$first   = trim( (string) $order->get_shipping_first_name() );
			$last    = trim( (string) $order->get_shipping_last_name() );
			$company = trim( (string) $order->get_shipping_company() );
			$addr1   = trim( (string) $order->get_shipping_address_1() );
			$post    = trim( (string) $order->get_shipping_postcode() );
			$city    = trim( (string) $order->get_shipping_city() );
			$country = trim( (string) $order->get_shipping_country() );
			$phone   = method_exists( $order, 'get_shipping_phone' ) ? trim( (string) $order->get_shipping_phone() ) : '';

			if ( '' === $first ) {
				$first = trim( (string) $order->get_billing_first_name() );
			}
			if ( '' === $last ) {
				$last = trim( (string) $order->get_billing_last_name() );
			}
			if ( '' === $company ) {
				$company = trim( (string) $order->get_billing_company() );
			}
			if ( '' === $addr1 ) {
				$addr1 = trim( (string) $order->get_billing_address_1() );
			}
			if ( '' === $post ) {
				$post = trim( (string) $order->get_billing_postcode() );
			}
			if ( '' === $city ) {
				$city = trim( (string) $order->get_billing_city() );
			}
			if ( '' === $country ) {
				$country = trim( (string) $order->get_billing_country() );
			}
			if ( '' === $country ) {
				$country = 'PL';
			}
			if ( '' === $phone ) {
				$phone = trim( (string) $order->get_billing_phone() );
			}

			$contact_person = trim( $first . ' ' . $last );
			$receiver_name  = '' !== $company ? $company : $contact_person;
			$foreign_id     = ( 'locker' === $account && '' !== $pm_id )
				? $pm_id
				: ( is_array( $delivery_point ) && ! empty( $delivery_point['apm_foreign_access_point_id'] ) ? (string) $delivery_point['apm_foreign_access_point_id'] : '' );

			$post = self::normalize_postcode( $post );
			$meta = is_array( $existing ) ? $existing : array();

			// Always populate receiver if missing or incomplete.
			if ( empty( $meta['receiver'] ) || ! is_array( $meta['receiver'] ) || empty( $meta['receiver']['line1'] ) || empty( $meta['receiver']['postal_code'] ) ) {
				$meta['receiver'] = array(
					'country_code'       => $country,
					'name'               => $receiver_name,
					'line1'              => $addr1,
					'line2'              => '',
					'postal_code'        => $post,
					'city'               => $city,
					'is_residential'     => '' === $company ? 1 : 0,
					'contact_person'     => $contact_person,
					'email'              => trim( (string) $order->get_billing_email() ),
					'phone'              => $phone,
					'foreign_address_id' => $foreign_id,
				);
				$dirty = true;
			} else {
				if ( empty( $meta['receiver']['phone'] ) && '' !== $phone ) {
					$meta['receiver']['phone'] = $phone;
					$dirty = true;
				}
				if ( 'locker' === $account && '' !== $foreign_id && empty( $meta['receiver']['foreign_address_id'] ) ) {
					$meta['receiver']['foreign_address_id'] = $foreign_id;
					$dirty = true;
				}
			}

			// Normalize receiver contact data per account (e-mail / phone / address completeness).
			if ( ! empty( $meta['receiver'] ) && is_array( $meta['receiver'] ) ) {
				$before_receiver  = $meta['receiver'];
				$meta['receiver'] = self::normalize_receiver_array( $meta['receiver'], $account, $order );
				if ( $before_receiver !== $meta['receiver'] ) {
					$dirty = true;
				}
			}

			// Ensure package_properties exist and match the active account defaults before dispatch.
			$pp = isset( $meta['package_properties'] ) && is_array( $meta['package_properties'] ) ? $meta['package_properties'] : array();
			if ( empty( $pp['_iz_account_applied'] ) || $pp['_iz_account_applied'] !== $account ) {
				$pp['package_width']        = (string) $acct['length'];
				$pp['package_depth']        = (string) $acct['width'];
				$pp['package_height']       = (string) $acct['height'];
				$pp['package_weight']       = (string) $acct['weight'];
				$pp['parcel_type']          = (string) $acct['parcel_type'];
				$pp['is_nstd']              = (string) $acct['is_nstd'];
				$pp['shipping_method']      = (string) $acct['shipping_method'];
				$pp['dispath_point_inpost'] = (string) $acct['dispatch_point'];
				if ( ! empty( $acct['service_id'] ) ) {
					$pp['service'] = (string) $acct['service_id'];
				}
				if ( empty( $pp['package_contents'] ) ) {
					$pp['package_contents'] = 'Materiały poligraficzne';
				}
				if ( empty( $pp['declared_content'] ) ) {
					$pp['declared_content'] = (string) $order->get_total();
				}
				if ( empty( $pp['pickup_hour_from'] ) ) {
					$pp['pickup_hour_from'] = '09:00';
				}
				if ( empty( $pp['pickup_hour_to'] ) ) {
					$pp['pickup_hour_to'] = '17:00';
				}
				$pp['_iz_account_applied'] = $account;
				$meta['package_properties'] = $pp;
				$dirty = true;
			}

			// Always keep sender on unsent orders synced with current global Apaczka sender settings.
			if ( class_exists( 'Inspire_Labs\Apaczka_Woocommerce\Global_Settings' ) ) {
				$fresh_sender = ( new \Inspire_Labs\Apaczka_Woocommerce\Global_Settings() )->get_current_sender_config();
				if ( is_array( $fresh_sender ) && ! empty( $fresh_sender['street'] ) ) {
					if ( ! isset( $meta['sender'] ) || $meta['sender'] !== $fresh_sender ) {
						$meta['sender'] = $fresh_sender;
						$dirty          = true;
					}
				}
			}

			if ( $dirty ) {
				$order->update_meta_data( '_apaczka', $meta );
				$order->save();
			}
		}

		/**
		 * Runs at priority 1 on wp_ajax_apaczka before Apaczka handles valuation / create_package / cancel.
		 */
		public static function before_ajax_apaczka() {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended
			$order_id = ! empty( $_REQUEST['order_id'] ) ? absint( $_REQUEST['order_id'] ) : 0;
			if ( $order_id <= 0 || ! function_exists( 'wc_get_order' ) ) {
				return;
			}

			$order = wc_get_order( $order_id );
			if ( ! $order ) {
				return;
			}

			$account = self::detect_account_for_order( $order );
			self::set_forced_account( $account );

			$cfg_all        = self::get_accounts_config();
			$dispatch_point = ! empty( $cfg_all[ $account ]['dispatch_point'] ) ? (string) $cfg_all[ $account ]['dispatch_point'] : 'CBA01M';

			// Guarantee sender dispatch point (CBA01M) is sent to Apaczka API when shipping method is POINT.
			if ( isset( $_POST['apaczka'] ) && is_array( $_POST['apaczka'] ) ) {
				$ship_method = isset( $_POST['apaczka']['package_properties']['shipping_method'] )
					? (string) $_POST['apaczka']['package_properties']['shipping_method']
					: 'POINT';

				if ( 'POINT' === $ship_method && empty( $_POST['apaczka']['sender']['apm_foreign_access_point_id'] ) ) {
					$_POST['apaczka']['sender']['apm_foreign_access_point_id']    = $dispatch_point;
					$_REQUEST['apaczka']['sender']['apm_foreign_access_point_id'] = $dispatch_point;
				}

				// Manual creation: normalize receiver e-mail / phone / postcode before it is sent to Apaczka.
				if ( isset( $_POST['apaczka']['receiver'] ) && is_array( $_POST['apaczka']['receiver'] ) ) {
					$posted_receiver                  = wp_unslash( $_POST['apaczka']['receiver'] );
					$normalized_receiver              = self::normalize_receiver_array( $posted_receiver, $account, $order );
					$_POST['apaczka']['receiver']     = wp_slash( $normalized_receiver );
					$_REQUEST['apaczka']['receiver']  = wp_slash( $normalized_receiver );
				}

				if ( 'locker' === $account && empty( $_POST['apaczka']['delivery_point_id'] ) ) {
					$pm_id = trim( (string) $order->get_meta( '_parcel_machine_id' ) );
					if ( '' !== $pm_id ) {
						$_POST['apaczka']['delivery_point_id']    = $pm_id;
						$_REQUEST['apaczka']['delivery_point_id'] = $pm_id;
					}
				}
			}

			// Lock the account on the order when admin manually clicks Create Package.
			$ap_action = isset( $_REQUEST['apaczka_action'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['apaczka_action'] ) ) : '';
			if ( 'create_package' === $ap_action || 'create_package_pickup_self' === $ap_action ) {
				$order->update_meta_data( self::ORDER_META_KEY, $account );
				$order->save();
			}
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
		}

		/**
		 * Persist apaczka_order_id -> account mapping on classic CPT meta updates.
		 */
		public static function track_apaczka_order_mapping_postmeta( $meta_id, $object_id, $meta_key, $meta_value ) {
			if ( '_apaczka' !== $meta_key || ! is_array( $meta_value ) ) {
				return;
			}
			self::record_order_mapping_from_meta( (int) $object_id, $meta_value );
		}

		/**
		 * Persist apaczka_order_id -> account mapping on HPOS order saves.
		 *
		 * @param WC_Order $order Order object.
		 */
		public static function track_apaczka_order_mapping_hpos( $order ) {
			if ( ! $order || ! is_object( $order ) || ! method_exists( $order, 'get_meta' ) ) {
				return;
			}
			$meta_value = $order->get_meta( '_apaczka' );
			if ( is_array( $meta_value ) ) {
				self::record_order_mapping_from_meta( (int) $order->get_id(), $meta_value );
			}
		}

		/**
		 * Record mapping apaczka_order_id => account key for future waybill PDF downloads.
		 *
		 * @param int   $order_id   WooCommerce order ID.
		 * @param array $meta_value `_apaczka` meta array.
		 */
		private static function record_order_mapping_from_meta( $order_id, array $meta_value ) {
			$ap_order_id = '';
			if ( isset( $meta_value['apaczka_order'] ) && is_object( $meta_value['apaczka_order'] ) && ! empty( $meta_value['apaczka_order']->id ) ) {
				$ap_order_id = (string) $meta_value['apaczka_order']->id;
			} elseif ( isset( $meta_value['apaczka_response'] ) && is_object( $meta_value['apaczka_response'] ) && ! empty( $meta_value['apaczka_response']->order->id ) ) {
				$ap_order_id = (string) $meta_value['apaczka_response']->order->id;
			}

			if ( '' === $ap_order_id ) {
				return;
			}

			$account = self::detect_account_for_order( $order_id );
			$map     = get_option( self::ORDER_MAP_OPTION, array() );
			if ( ! is_array( $map ) ) {
				$map = array();
			}
			if ( ! isset( $map[ $ap_order_id ] ) || $map[ $ap_order_id ] !== $account ) {
				$map[ $ap_order_id ] = $account;
				if ( count( $map ) > 2000 ) {
					$map = array_slice( $map, -1500, null, true );
				}
				update_option( self::ORDER_MAP_OPTION, $map, false );
			}
		}

		/**
		 * Render account indicator banner inside the Apaczka.pl metabox and keep CBA01M & service prefilled.
		 */
		public static function render_order_metabox_banner_js() {
			$order_id = self::detect_current_order_id();
			if ( $order_id <= 0 || ! function_exists( 'wc_get_order' ) ) {
				return;
			}
			$order = wc_get_order( $order_id );
			if ( ! $order ) {
				return;
			}

			$account = self::detect_account_for_order( $order );
			$cfg_all = self::get_accounts_config();
			$acct    = $cfg_all[ $account ];
			$pm_id   = trim( (string) $order->get_meta( '_parcel_machine_id' ) );

			$is_configured = ( '' !== trim( (string) $acct['app_id'] ) && '' !== trim( (string) $acct['app_secret'] ) );

			if ( 'locker' === $account ) {
				$headline = sprintf( 'Konto Apaczka: %s (%s)', $acct['label'], $acct['display_role'] );
				$details  = sprintf(
					'Gabaryt A: %s × %s × %s cm | Waga: %s kg | Paczkomat nadawczy: %s%s | Tryb ręczny (bez auto-opłacania)',
					$acct['height'],
					$acct['width'],
					$acct['length'],
					$acct['weight'],
					$acct['dispatch_point'],
					'' !== $pm_id ? ' | Paczkomat odbiorczy: ' . $pm_id : ''
				);
				$accent = '#008B99';
				$bg     = '#E6F7F9';
			} else {
				$headline = sprintf( 'Konto Apaczka: %s (%s)', $acct['label'], $acct['display_role'] );
				$details  = sprintf(
					'Domyślna paczka: %s × %s × %s cm | Waga: %s kg (standard) | Paczkomat nadawczy: %s | Tryb ręczny (bez auto-opłacania)',
					$acct['length'],
					$acct['width'],
					$acct['height'],
					$acct['weight'],
					$acct['dispatch_point']
				);
				$accent = '#00A8B5';
				$bg     = '#F0FAFB';
			}

			$warning = $is_configured ? '' : ' — UWAGA: uzupełnij klucze API w WooCommerce → Konta Apaczka.';
			$payload = array(
				'headline'      => $headline,
				'details'       => $details . $warning,
				'accent'        => $accent,
				'bg'            => $bg,
				'dispatchPoint' => (string) $acct['dispatch_point'],
				'serviceId'     => (string) $acct['service_id'],
				'shippingMode'  => (string) $acct['shipping_method'],
				'parcelMachine' => $pm_id,
				'account'       => $account,
			);
			?>
			<script id="iz-apaczka-order-banner-js">
			(function() {
				var cfg = <?php echo wp_json_encode( $payload ); ?>;
				function applyBanner() {
					var box = document.querySelector('#apaczka .inside');
					if (!box) return;
					if (!document.getElementById('iz-apaczka-account-banner')) {
						var banner = document.createElement('div');
						banner.id = 'iz-apaczka-account-banner';
						banner.style.cssText = 'margin:0 0 14px 0;padding:12px 15px;border-radius:8px;border:1px solid #B2EBF2;border-left:4px solid ' + cfg.accent + ';background:' + cfg.bg + ';color:#111827;font-size:13px;line-height:1.45;';
						var titleEl = document.createElement('div');
						titleEl.style.cssText = 'font-weight:700;font-size:14px;color:#0F172A;margin-bottom:3px;';
						titleEl.textContent = cfg.headline;
						var metaEl = document.createElement('div');
						metaEl.style.cssText = 'color:#334155;font-size:12.5px;';
						metaEl.textContent = cfg.details;
						banner.appendChild(titleEl);
						banner.appendChild(metaEl);
						box.insertBefore(banner, box.firstChild);
					}

					// Prefill hidden sender dispatch point (CBA01M) and visible InPost dispatch field if empty.
					var senderPoint = box.querySelector('input[name="_apaczka[sender][apm_foreign_access_point_id]"]');
					if (senderPoint && !senderPoint.value && cfg.dispatchPoint) {
						senderPoint.value = cfg.dispatchPoint;
					}
					var dispatchInpost = box.querySelector('input[name="_apaczka[package_properties][dispath_point_inpost]"]');
					if (dispatchInpost && !dispatchInpost.value && cfg.dispatchPoint) {
						dispatchInpost.value = cfg.dispatchPoint;
					}
					var deliveryPointInput = box.querySelector('input[name="_apaczka[delivery_point][apm_foreign_access_point_id]"]');
					if (deliveryPointInput && !deliveryPointInput.value && cfg.parcelMachine) {
						deliveryPointInput.value = cfg.parcelMachine;
					}
				}
				if (document.readyState === 'loading') {
					document.addEventListener('DOMContentLoaded', applyBanner);
				} else {
					applyBanner();
				}
				if (typeof jQuery !== 'undefined') {
					jQuery(document).ajaxComplete(function() { setTimeout(applyBanner, 120); });
				}
			})();
			</script>
			<?php
		}

		/**
		 * One-time sync of iZebra Chabówka 85B sender details into Apaczka global options.
		 */
		public static function sync_default_sender_chabowka() {
			if ( '1' === get_option( 'iz_apaczka_sender_chabowka_v1', '' ) ) {
				return;
			}
			$sender_opts = array(
				'sender_is_residential'   => '0',
				'sender_company_name'     => 'iZebra',
				'sender_first_name'       => 'Marcin',
				'sender_last_name'        => 'Król',
				'sender_street'           => 'Chabówka',
				'sender_building_number'  => '85B',
				'sender_apartment_number' => '',
				'sender_postal_code'      => '34-700',
				'sender_city'             => 'Chabówka',
				'sender_contact_person'   => 'Marcin Król',
				'sender_phone'            => '504444498',
				'sender_email'            => 'projekty@i-zebra.pl',
				'shipping_method'         => 'POINT',
				'dispath_point_inpost'    => 'CBA01M',
				'parcel_type'             => 'box',
				'is_nstd'                 => 'no',
				'package_width'           => '20',
				'package_depth'           => '10',
				'package_height'          => '8',
				'package_weight'          => '1',
				'package_contents'        => 'Materiały poligraficzne',
				'set_order_status_completed' => 'no',
			);
			foreach ( $sender_opts as $k => $v ) {
				update_option( self::APACZKA_PREFIX . '_settings_general_' . $k, $v );
			}
			update_option( 'iz_apaczka_sender_chabowka_v1', '1', false );
		}

		/**
		 * Remove HTML5 required="true" from sender_bank_account_number on Apaczka settings tab
		 * so sender settings can be saved without COD bank account number.
		 */
		public static function relax_bank_account_required_js() {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( ! is_admin() || empty( $_GET['page'] ) || 'wc-settings' !== $_GET['page'] || empty( $_GET['tab'] ) || 'apaczka_woocommerce_settings_general' !== $_GET['tab'] ) {
				return;
			}
			?>
			<script>
			(function() {
				var el = document.getElementById('apaczka_woocommerce_settings_general_sender_bank_account_number');
				if (el) { el.removeAttribute('required'); }
			})();
			</script>
			<?php
		}

		/**
		 * Register WP-Admin settings page: WooCommerce -> Konta Apaczka.
		 */
		public static function register_admin_menu() {
			add_submenu_page(
				'woocommerce',
				'Konta Apaczka.pl (iZebra.pl)',
				'Konta Apaczka',
				'manage_woocommerce',
				'iz-apaczka-accounts',
				array( __CLASS__, 'render_admin_page' )
			);
		}

		/**
		 * Fetch read-only `service_structure` directly from Apaczka API v2 for a given account
		 * and populate its isolated cache options.
		 *
		 * @param string $account 'courier'|'locker'.
		 * @param array  $acct    Account config row.
		 * @return array{ok:bool,message:string,services:array,suggested_service_id:string}
		 */
		public static function fetch_account_services( $account, array $acct ) {
			$app_id     = trim( (string) $acct['app_id'] );
			$app_secret = trim( (string) $acct['app_secret'] );

			if ( '' === $app_id || '' === $app_secret ) {
				return array(
					'ok'                   => false,
					'message'              => 'Brak App ID lub App Secret dla tego konta.',
					'services'             => array(),
					'suggested_service_id' => '',
				);
			}

			$route     = 'service_structure/';
			$data_json = wp_json_encode( null );
			$expires   = strtotime( '+20min' );
			$to_sign   = sprintf( '%s:%s:%s:%s', $app_id, $route, $data_json, $expires );
			$signature = hash_hmac( 'sha256', $to_sign, $app_secret );

			$response = wp_remote_post(
				self::APACZKA_API_URL . $route,
				array(
					'method'    => 'POST',
					'timeout'   => 25,
					'sslverify' => true,
					'body'      => http_build_query(
						array(
							'app_id'    => $app_id,
							'request'   => $data_json,
							'expires'   => $expires,
							'signature' => $signature,
						)
					),
				)
			);

			if ( is_wp_error( $response ) ) {
				return array(
					'ok'                   => false,
					'message'              => 'Błąd połączenia HTTP: ' . $response->get_error_message(),
					'services'             => array(),
					'suggested_service_id' => '',
				);
			}

			$decoded = json_decode( wp_remote_retrieve_body( $response ) );
			if ( ! is_object( $decoded ) || ! isset( $decoded->status ) || 200 !== (int) $decoded->status || empty( $decoded->response->services ) ) {
				$err_msg = ( is_object( $decoded ) && ! empty( $decoded->message ) ) ? (string) $decoded->message : 'Nieprawidłowa odpowiedź API Apaczka.pl.';
				return array(
					'ok'                   => false,
					'message'              => 'Błąd API Apaczka: ' . $err_msg,
					'services'             => array(),
					'suggested_service_id' => '',
				);
			}

			$struct = $decoded->response;

			// Save isolated per-account caches directly.
			self::$in_option_filter = true;
			update_option( self::APACZKA_PREFIX . '_SC_CACHE_' . $account, $struct, false );
			update_option( self::APACZKA_PREFIX . '_SC_CACHE_TIMESTAMP_' . $account, time(), false );
			if ( isset( $struct->services ) ) {
				update_option( self::APACZKA_PREFIX . '_SERVICES_' . $account, $struct->services, false );
			}
			if ( isset( $struct->package_type ) ) {
				update_option( self::APACZKA_PREFIX . '_PACKAGE_TYPE_' . $account, $struct->package_type, false );
			}
			if ( isset( $struct->points_type ) ) {
				update_option( self::APACZKA_PREFIX . '_POINTS_TYPE_' . $account, $struct->points_type, false );
			}
			if ( isset( $struct->options ) ) {
				update_option( self::APACZKA_PREFIX . '_OPTIONS_' . $account, $struct->options, false );
			}
			self::$in_option_filter = false;

			$services_map = array();
			$suggested    = '';
			foreach ( $struct->services as $srv ) {
				if ( ! is_object( $srv ) || ! isset( $srv->service_id ) ) {
					continue;
				}
				$sid                  = (string) $srv->service_id;
				$sname                = isset( $srv->name ) ? (string) $srv->name : ( 'Usługa #' . $sid );
				$services_map[ $sid ] = $sname;

				if ( 'courier' === $account && '' === $suggested ) {
					if ( preg_match( '/szybkie\s*zwroty|paczkomat[\s\-]+drzwi|inpost.*drzwi/iu', $sname ) ) {
						$suggested = $sid;
					}
				} elseif ( 'locker' === $account && '' === $suggested ) {
					if ( '41' === $sid || preg_match( '/inpost.*paczkomat(?!.*drzwi)/iu', $sname ) ) {
						$suggested = $sid;
					}
				}
			}

			return array(
				'ok'                   => true,
				'message'              => sprintf( 'Połączono poprawnie (%d dostępnych usług).', count( $services_map ) ),
				'services'             => $services_map,
				'suggested_service_id' => $suggested,
			);
		}

		/**
		 * Handle saving settings and testing/refreshing services on WooCommerce -> Konta Apaczka.
		 */
		public static function handle_admin_actions() {
			if ( ! is_admin() || ! current_user_can( 'manage_woocommerce' ) ) {
				return;
			}
			if ( empty( $_POST['iz_apaczka_action'] ) ) {
				return;
			}
			check_admin_referer( 'iz_apaczka_dual_accounts_save', 'iz_apaczka_nonce' );

			$current = self::get_accounts_config();
			$posted  = isset( $_POST['iz_apaczka'] ) && is_array( $_POST['iz_apaczka'] ) ? wp_unslash( $_POST['iz_apaczka'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

			foreach ( array( 'courier', 'locker' ) as $key ) {
				if ( empty( $posted[ $key ] ) || ! is_array( $posted[ $key ] ) ) {
					continue;
				}
				$row = $posted[ $key ];
				$current[ $key ]['label']           = sanitize_text_field( $row['label'] ?? $current[ $key ]['label'] );
				$current[ $key ]['app_id']          = sanitize_text_field( $row['app_id'] ?? '' );
				$new_secret                         = isset( $row['app_secret'] ) ? trim( (string) $row['app_secret'] ) : '';
				if ( '' !== $new_secret ) {
					$current[ $key ]['app_secret'] = sanitize_text_field( $new_secret );
				}
				$current[ $key ]['length']          = (string) max( 1, absint( $row['length'] ?? $current[ $key ]['length'] ) );
				$current[ $key ]['width']           = (string) max( 1, absint( $row['width'] ?? $current[ $key ]['width'] ) );
				$current[ $key ]['height']          = (string) max( 1, absint( $row['height'] ?? $current[ $key ]['height'] ) );
				$current[ $key ]['weight']          = (string) max( 1, (float) str_replace( ',', '.', (string) ( $row['weight'] ?? $current[ $key ]['weight'] ) ) );
				$current[ $key ]['dispatch_point']  = strtoupper( sanitize_text_field( $row['dispatch_point'] ?? 'CBA01M' ) );
				$current[ $key ]['shipping_method'] = in_array( $row['shipping_method'] ?? 'POINT', array( 'POINT', 'COURIER', 'SELF' ), true ) ? $row['shipping_method'] : 'POINT';
				$current[ $key ]['service_id']      = sanitize_text_field( $row['service_id'] ?? '' );
			}

			update_option( self::OPTION_KEY, $current, false );

			$action = sanitize_key( wp_unslash( $_POST['iz_apaczka_action'] ) );
			if ( 'test_refresh' === $action ) {
				$results = array();
				foreach ( array( 'courier', 'locker' ) as $key ) {
					$res             = self::fetch_account_services( $key, $current[ $key ] );
					$results[ $key ] = $res;
					if ( $res['ok'] && '' === $current[ $key ]['service_id'] && '' !== $res['suggested_service_id'] ) {
						$current[ $key ]['service_id'] = $res['suggested_service_id'];
					}
				}
				update_option( self::OPTION_KEY, $current, false );
				set_transient( 'iz_apaczka_test_results_' . get_current_user_id(), $results, 120 );
			}

			wp_safe_redirect(
				add_query_arg(
					array(
						'page'    => 'iz-apaczka-accounts',
						'updated' => '1',
					),
					admin_url( 'admin.php' )
				)
			);
			exit;
		}

		/**
		 * Helper returning cached services array [service_id => name] for an account.
		 *
		 * @param string $account 'courier'|'locker'.
		 * @return array
		 */
		private static function get_cached_services_map( $account ) {
			self::$in_option_filter = true;
			$raw                    = get_option( self::APACZKA_PREFIX . '_SERVICES_' . $account, array() );
			self::$in_option_filter = false;

			$out = array();
			if ( is_array( $raw ) ) {
				foreach ( $raw as $srv ) {
					if ( is_object( $srv ) && isset( $srv->service_id ) ) {
						$out[ (string) $srv->service_id ] = isset( $srv->name ) ? (string) $srv->name : ( 'Usługa #' . $srv->service_id );
					}
				}
			}
			return $out;
		}

		/**
		 * Render WP-Admin settings page for the two Apaczka.pl accounts.
		 */
		public static function render_admin_page() {
			if ( ! current_user_can( 'manage_woocommerce' ) ) {
				return;
			}

			$cfg     = self::get_accounts_config();
			$results = get_transient( 'iz_apaczka_test_results_' . get_current_user_id() );
			if ( false !== $results ) {
				delete_transient( 'iz_apaczka_test_results_' . get_current_user_id() );
			}
			$plugin_active = class_exists( 'Inspire_Labs\Apaczka_Woocommerce\Plugin' );
			?>
			<div class="wrap">
				<h1>Konta Apaczka.pl — iZebra.pl (przełączanie wg metody dostawy)</h1>
				<p>
					Klucze API są zapisywane wyłącznie w bazie WordPressa (<code>wp_options</code>, poza repozytorium Git).
					Zlecenia Apaczka.pl tworzone i opłacane są <strong>wyłącznie ręcznie</strong> przyciskiem w edycji zamówienia WooCommerce.
				</p>

				<?php if ( ! $plugin_active ) : ?>
					<div class="notice notice-warning">
						<p><strong>Uwaga:</strong> Oficjalna wtyczka <em>Apaczka: integracja z WooCommerce</em> (<code>apaczka-pl</code>) nie jest jeszcze aktywna.</p>
					</div>
				<?php endif; ?>

				<?php
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				if ( ! empty( $_GET['updated'] ) ) :
					?>
					<div class="notice notice-success is-dismissible"><p>Zapisano konfigurację kont Apaczka.pl.</p></div>
				<?php endif; ?>

				<?php if ( is_array( $results ) ) : ?>
					<?php foreach ( array( 'courier' => 'Konto 1 (Kurier)', 'locker' => 'Konto 2 (Paczkomat InPost)' ) as $k => $title ) : ?>
						<?php if ( isset( $results[ $k ] ) ) : ?>
							<div class="notice <?php echo ! empty( $results[ $k ]['ok'] ) ? 'notice-success' : 'notice-error'; ?>">
								<p>
									<strong><?php echo esc_html( $title . ' — ' . $cfg[ $k ]['label'] ); ?>:</strong>
									<?php echo esc_html( $results[ $k ]['message'] ); ?>
									<?php if ( ! empty( $results[ $k ]['suggested_service_id'] ) && isset( $results[ $k ]['services'][ $results[ $k ]['suggested_service_id'] ] ) ) : ?>
										<br>Dopasowana usługa: <code><?php echo esc_html( $results[ $k ]['suggested_service_id'] . ' — ' . $results[ $k ]['services'][ $results[ $k ]['suggested_service_id'] ] ); ?></code>
									<?php endif; ?>
								</p>
							</div>
						<?php endif; ?>
					<?php endforeach; ?>
				<?php endif; ?>

				<form method="post" action="">
					<?php wp_nonce_field( 'iz_apaczka_dual_accounts_save', 'iz_apaczka_nonce' ); ?>

					<?php
					$sections = array(
						'courier' => array(
							'title' => 'Konto 1 — Wysyłki kurierskie (Kurier / Kurier DPD / Kurier InPost)',
							'desc'  => 'Domyślnie: 20 × 10 × 8 cm, waga 1 kg, standard, InPost Szybkie Zwroty Paczkomat-Drzwi, Paczkomat nadawczy CBA01M.',
						),
						'locker'  => array(
							'title' => 'Konto 2 — Paczkomaty InPost',
							'desc'  => 'Domyślnie: Gabaryt A (64 × 38 × 8 cm), waga 1 kg, Paczkomat nadawczy CBA01M.',
						),
					);
					foreach ( $sections as $key => $meta ) :
						$row          = $cfg[ $key ];
						$has_secret   = '' !== trim( (string) $row['app_secret'] );
						$services_map = self::get_cached_services_map( $key );
						?>
						<div style="background:#fff;border:1px solid #B2EBF2;border-top:3px solid #00A8B5;border-radius:8px;padding:18px 20px;margin:18px 0;max-width:920px;">
							<h2 style="margin-top:0;"><?php echo esc_html( $meta['title'] ); ?></h2>
							<p class="description" style="margin-bottom:14px;"><?php echo esc_html( $meta['desc'] ); ?></p>
							<table class="form-table" role="presentation">
								<tr>
									<th scope="row"><label for="iz_ap_<?php echo esc_attr( $key ); ?>_label">Etykieta / e-mail konta</label></th>
									<td><input type="text" class="regular-text" id="iz_ap_<?php echo esc_attr( $key ); ?>_label" name="iz_apaczka[<?php echo esc_attr( $key ); ?>][label]" value="<?php echo esc_attr( $row['label'] ); ?>"></td>
								</tr>
								<tr>
									<th scope="row"><label for="iz_ap_<?php echo esc_attr( $key ); ?>_app_id">App ID</label></th>
									<td><input type="text" class="regular-text" autocomplete="off" id="iz_ap_<?php echo esc_attr( $key ); ?>_app_id" name="iz_apaczka[<?php echo esc_attr( $key ); ?>][app_id]" value="<?php echo esc_attr( $row['app_id'] ); ?>"></td>
								</tr>
								<tr>
									<th scope="row"><label for="iz_ap_<?php echo esc_attr( $key ); ?>_app_secret">App Secret</label></th>
									<td>
										<input type="password" class="regular-text" autocomplete="new-password" id="iz_ap_<?php echo esc_attr( $key ); ?>_app_secret" name="iz_apaczka[<?php echo esc_attr( $key ); ?>][app_secret]" value="" placeholder="<?php echo $has_secret ? '•••••••• (zapisano w bazie — wpisz nowy tylko jeśli zmieniasz)' : 'Wpisz App Secret'; ?>">
									</td>
								</tr>
								<tr>
									<th scope="row">Wymiary [cm] i waga [kg]</th>
									<td>
										Długość: <input type="number" min="1" step="1" style="width:72px;" name="iz_apaczka[<?php echo esc_attr( $key ); ?>][length]" value="<?php echo esc_attr( $row['length'] ); ?>">
										&nbsp;Szerokość: <input type="number" min="1" step="1" style="width:72px;" name="iz_apaczka[<?php echo esc_attr( $key ); ?>][width]" value="<?php echo esc_attr( $row['width'] ); ?>">
										&nbsp;Wysokość: <input type="number" min="1" step="1" style="width:72px;" name="iz_apaczka[<?php echo esc_attr( $key ); ?>][height]" value="<?php echo esc_attr( $row['height'] ); ?>">
										&nbsp;Waga [kg]: <input type="number" min="0.1" step="0.1" style="width:72px;" name="iz_apaczka[<?php echo esc_attr( $key ); ?>][weight]" value="<?php echo esc_attr( $row['weight'] ); ?>">
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="iz_ap_<?php echo esc_attr( $key ); ?>_dp">Paczkomat nadawczy</label></th>
									<td>
										<input type="text" style="width:140px;" id="iz_ap_<?php echo esc_attr( $key ); ?>_dp" name="iz_apaczka[<?php echo esc_attr( $key ); ?>][dispatch_point]" value="<?php echo esc_attr( $row['dispatch_point'] ); ?>">
										&nbsp;Sposób nadania:
										<select name="iz_apaczka[<?php echo esc_attr( $key ); ?>][shipping_method]">
											<option value="POINT" <?php selected( $row['shipping_method'], 'POINT' ); ?>>Nadanie w punkcie / Paczkomacie (POINT)</option>
											<option value="COURIER" <?php selected( $row['shipping_method'], 'COURIER' ); ?>>Podjazd kuriera (COURIER)</option>
											<option value="SELF" <?php selected( $row['shipping_method'], 'SELF' ); ?>>Nadanie własne (SELF)</option>
										</select>
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="iz_ap_<?php echo esc_attr( $key ); ?>_srv">Domyślna usługa (service_id)</label></th>
									<td>
										<?php if ( ! empty( $services_map ) ) : ?>
											<select id="iz_ap_<?php echo esc_attr( $key ); ?>_srv" name="iz_apaczka[<?php echo esc_attr( $key ); ?>][service_id]" class="regular-text">
												<option value="">— wybierz usługę z API tego konta —</option>
												<?php foreach ( $services_map as $sid => $sname ) : ?>
													<option value="<?php echo esc_attr( $sid ); ?>" <?php selected( (string) $row['service_id'], (string) $sid ); ?>>
														<?php echo esc_html( $sname . ' (ID: ' . $sid . ')' ); ?>
													</option>
												<?php endforeach; ?>
											</select>
										<?php else : ?>
											<input type="text" style="width:140px;" id="iz_ap_<?php echo esc_attr( $key ); ?>_srv" name="iz_apaczka[<?php echo esc_attr( $key ); ?>][service_id]" value="<?php echo esc_attr( $row['service_id'] ); ?>" placeholder="np. 41">
											<span class="description">Kliknij „Odśwież usługi i przetestuj oba konta API”, aby pobrać listę usług z Apaczka.pl.</span>
										<?php endif; ?>
									</td>
								</tr>
							</table>
						</div>
					<?php endforeach; ?>

					<p class="submit" style="display:flex;gap:12px;align-items:center;">
						<button type="submit" name="iz_apaczka_action" value="save" class="button button-primary">Zapisz ustawienia</button>
						<button type="submit" name="iz_apaczka_action" value="test_refresh" class="button button-secondary">Odśwież usługi i przetestuj oba konta API</button>
					</p>
				</form>
			</div>
			<?php
		}
	}

	IZ_Apaczka_Dual_Accounts::init();
}
