<?php
/**
 * Extra Product Options Server Init.
 *
 * @package Extra Product Options/Functions
 * @version 8.0.0
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'THEMECOMPLETE_EPO_Server_Base' ) ) {

	/**
	 * Manages the Freemius SDK instance and related hooks for Extra Product Options.
	 */
	class THEMECOMPLETE_EPO_Server_Base {

		/**
		 * Freemius SDK instance.
		 *
		 * @var \Freemius|null
		 */
		private $fs = null;

		/**
		 * License Provider (e.g., 'direct', 'codecanyon', etc.)
		 *
		 * @var string
		 */
		private $provider = 'codecanyon';

		/**
		 * Plugin singleton instance.
		 *
		 * @var self|null
		 */
		private static $instance = null;

		/**
		 * Get or create the singleton instance.
		 *
		 * @return self
		 */
		public static function instance() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}

			return self::$instance;
		}

		/**
		 * Constructor. Initializes Freemius and registers hooks.
		 */
		private function __construct() {
			if ( isset( $_REQUEST['tcepo_provider_action'] ) && 'reset' === $_REQUEST['tcepo_provider_action'] ) { //phpcs:ignore
				delete_option( 'tc_epo_provider' );
			} else {
				$provider = get_option( 'tc_epo_provider' );
				if ( ! empty( $provider ) ) {
					$this->provider = $provider;
				}
				if ( isset( $_REQUEST['tcepo_provider_action'] ) && 'direct' === $_REQUEST['tcepo_provider_action'] ) { //phpcs:ignore
					$this->provider = 'direct';
					update_option( 'tc_epo_provider', $this->provider );
				}
			}
			$this->init_freemius();
			$this->register_hooks();
		}

		/**
		 * Pre-register hooks.
		 *
		 * @return void
		 */
		private function pre_register_hooks() {
			$variants = [ 'plan_purchased', 'plan_upgraded', 'license_activated', 'trial_started' ];

			foreach ( $variants as $variant ) {
				$hook_name = 'fs_sticky_title_' . $variant . '_themecomplete-extra-product-options';
				add_filter(
					$hook_name,
					function () {
						return '';
					},
					10
				);
			}

			add_filter(
				'fs_permission_diagnostic_default_themecomplete-extra-product-options',
				function () {
					return false;
				},
				10
			);

			add_action(
				'fs_connect/after_actions_themecomplete-extra-product-options',
				function () {
					$provider = get_option( 'tc_epo_provider' );
					// phpcs:disable
					?>
					<script type="text/javascript">
						(function($){
							$(function() {
								const link = '<?php	if ( 'direct' === $provider ) { ?><a class="button button-secondary" id="return-to-settings" href="<?php echo esc_url( admin_url( 'admin.php?page=tcepo&tcepo_provider_action=reset' ) ); ?>"><?php esc_html_e( 'Return to Settings', 'woocommerce-tm-extra-product-options' ); ?></a><?php } ?>';
								$("#license_issues_link").before($(link));
							} );
						} )(jQuery);
					</script>
					<?php
					// phpcs:enable
				},
				10
			);
		}

		/**
		 * Initialize the Freemius SDK instance.
		 *
		 * @return void
		 */
		private function init_freemius() {
			if ( ! $this->is_direct() ) {
				return;
			}
			$this->pre_register_hooks();
			if ( ! file_exists( THEMECOMPLETE_EPO_ABSPATH . 'vendor/freemius/start.php' ) ) {
				delete_option( 'tc_epo_provider' );
				return;
			}
			require_once THEMECOMPLETE_EPO_ABSPATH . 'vendor/freemius/start.php';

			$this->fs = fs_dynamic_init(
				[
					'id'                  => '29493',
					'slug'                => 'themecomplete-extra-product-options',
					'premium_slug'        => 'woocommerce-tm-extra-product-options',
					'type'                => 'plugin',
					'public_key'          => 'pk_5e360d6ffd39fb0865c8204eaed8d',
					'is_premium'          => true,
					'is_premium_only'     => true,
					'premium_suffix'      => 'Professional',
					'has_premium_version' => true,
					'has_addons'          => false,
					'has_paid_plans'      => true,
					'is_org_compliant'    => false,
					'menu'                => [
						'slug'    => 'tcepo',
						'contact' => true,
						'support' => true,
						'pricing' => true,
						'account' => true,
					],
				]
			);
		}

		/**
		 * Register WordPress and Freemius hooks.
		 *
		 * @return void
		 */
		private function register_hooks() {
			if ( $this->fs ) {
				$this->fs->add_filter( 'is_submenu_visible', [ $this, 'filter_submenu_visibility' ], 10, 2 );
				$this->fs->add_filter( 'support_forum_url', [ $this, 'filter_support_forum_url' ] );
				add_action( 'tc_epo_server_loaded', [ $this, 'on_server_loaded' ] );
			}

			if ( $this->is_codecanyon() ) {
				add_action( 'admin_notices', [ $this, 'display_admin_notice' ] );
				add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_admin_notice_scripts' ] );
				add_action( 'wp_ajax_tcepo_dismiss_admin_notice', [ $this, 'dismiss_admin_notice' ] );
			}
		}

		/**
		 * Determines if the admin notice should be displayed
		 *
		 * Checks whether the license is empty or inactive. If the license
		 * is active, the notice should not be shown.
		 *
		 * @since 1.0.0
		 * @access private
		 *
		 * @return bool True if notice should be shown (license empty), false otherwise
		 */
		private function can_show_admin_notice() {
			return empty( THEMECOMPLETE_EPO_LICENSE()->get_license() );
		}

		/**
		 * Displays the admin notice HTML
		 *
		 * Renders the promotional notice for CodeCanyon customers including
		 * the special offer details, SVG logo, and action links. The notice
		 * is dismissible and will only appear if conditions are met.
		 *
		 * @since 1.0.0
		 * @access public
		 *
		 * @return void Echoes HTML output directly
		 */
		public function display_admin_notice() {

			if ( ! $this->can_show_admin_notice() ) {
				return;
			}

			// Already dismissed by this user?
			if ( get_user_meta( get_current_user_id(), $this->get_admin_notice_key(), true ) ) {
				return;
			}

			?>
			<div class="notice notice-info is-dismissible tcepo-admin-notice">
				<div>
					<div><svg xmlns="http://www.w3.org/2000/svg" class="tc-logo-themecomplete" viewBox="0 0 4333 363"><defs><linearGradient id="brandGradient" x1="0" y1="0" x2="4333" y2="0" gradientUnits="userSpaceOnUse"><stop offset="0%" style="stop-color:#9333ea;stop-opacity:1"></stop><stop offset="100%" style="stop-color:#ec4899;stop-opacity:1"></stop></linearGradient></defs><path d="M2310,.4c7.5,1.1,15,2,22.4,3.5,67,13.5,116.8,63,130.5,130.4,9.4,46.2,7.2,91.8-13,135.1-23.7,50.7-63.6,81.5-118.7,92.4-.8.2-1.7,0-2.1,1h-71c-2.2-2.2-5.1-1.8-7.8-2.5-63.8-16.4-104-57.4-120.8-120.1-13.6-50.6-11-101.1,12.9-148.6,26.7-53.3,70.9-82.9,130.2-90.1,1.2-.1,2.7.5,3.5-1.1,11.3,0,22.7,0,34,0ZM2386.2,181.1c.2-9.8-.9-21.1-3.1-32.2-9.3-47.3-42.5-74.7-89.7-73.9-41.5.7-71.1,22.7-83.3,62.3-7.5,24.5-8,49.5-3.8,74.5,7.3,43.4,33.9,75.4,82.2,78.7,38.6,2.6,70.6-15.1,86.3-49.3,8.6-18.6,11.5-38.4,11.4-60.2Z"></path><path d="M1935.1,362.8c-3.3-3.2-7.8-2.1-11.7-2.6-25.5-3.1-49.7-10.4-72.1-23-26.2-14.8-46.2-35.7-60.2-62.2-19.4-36.8-23.8-76-16.6-116.5,10.2-57.5,41.1-100.5,92.9-128.2,20.2-10.8,42-16.2,64.4-19.8,20.2-3.3,40.4-2.8,60.7-2.8,26.3,0,52.6,0,79,0,9.8,0,14.4,7.3,10.5,16.2-7.8,18.1-16.5,35.8-25.3,53.5-6.6,13.3-17.7,20.5-32.6,20.9-19,.5-38,.4-56.9.8-15.8.4-31.1,3.8-45.3,10.5-24.6,11.6-38.7,31.9-44.3,57.9-5.8,27-.4,51.9,17.9,73.2,13.2,15.4,30.3,24.3,50.2,28.2,18.7,3.7,37.4,2.3,56.1.4,9.7-1,19.2-3,29.2-1.7,11.5,1.6,19.1,8,24.1,17.8,6.2,12.1,12.1,24.3,18.2,36.5,2.4,4.9,5,9.7,7.1,14.8,3.1,7.6-.8,14.7-9,15.9-20,3.1-40.1,5.5-60.3,7.4-7.6.7-15.4.3-22.9,2.7h-53Z"></path><path d="M4332.7,359.8c-1.7-.9-3.6-.4-5.4-.4-68.3,0-136.6,0-204.9.1-5.3,0-6.1-1.5-6.1-6.3.1-113.6.1-227.2,0-340.8,0-5,1.4-5.8,6-5.8,68.1.2,136.3.1,204.4.1,2,0,4-.1,6-.2v71.9c-44.8,0-89.6,0-134.5,0-3.7,0-4.7.7-4.7,4.6.2,19.8.2,39.6,0,59.4,0,4.1.9,5.2,5.1,5.1,40-.2,80,0,120-.2,3.9,0,5.3.6,5.3,5-.3,19.3-.3,38.6,0,57.9,0,4.2-1.1,5.1-5.2,5.1-40.2-.2-80.3,0-120.5-.2-3.6,0-4.7.7-4.7,4.6.2,21.1.2,42.3,0,63.4,0,4.2,1.1,5.1,5.2,5.1,44.7-.1,89.3,0,134,0v71.9Z"></path><path d="M.4,9.4h163c0,2.1-1.8,2.3-2.9,2.9-24.1,13.7-41.5,33.3-52.1,59-3,7.3-4.9,14.8-6.2,22.5-.5,3.3-1.7,4.4-5.4,4.4-32.1-.2-64.3,0-96.4,0V9.4Z"></path><path d="M1233.9,269.5c7.3-18,14.2-35.2,21.1-52.4,27.5-68.6,54.9-137.2,82.3-205.8,1.3-3.3,2.8-4.8,6.7-4.7,22.2.2,44.3.2,66.5,0,3.5,0,4.8.5,4.8,4.5-.1,114.6-.1,229.2,0,343.8,0,3.9-1.2,4.6-4.7,4.5-22-.1-44-.2-66,0-3.5,0-4.4-.9-4.4-4.4.2-46.4,0-92.8.3-139.2,0-15.1,1.1-30.2,3.1-45.9-2.4,2.4-2.6,5.1-3.5,7.4-23,59.2-45.9,118.3-68.8,177.5-1.3,3.4-3,4.7-6.8,4.7-20.3-.2-40.7-.2-61,0-3.4,0-5.2-.8-6.5-4.3-23.1-60.3-46.4-120.6-69.6-180.9-.4-1.2-.5-2.6-2.1-3.1,5.5,43.4,3.5,87,3.9,130.5.2,17.8,0,35.6.1,53.4,0,3.6-1.1,4.4-4.5,4.3-22.2-.1-44.3-.1-66.5,0-3.2,0-4.2-.8-4.2-4.1,0-114.8,0-229.6,0-344.3,0-3.4.8-4.5,4.4-4.4,21.8.2,43.7.2,65.5,0,4.1,0,5.7,1.3,7.1,4.9,31.3,78.8,62.8,157.6,94.2,236.4,2.8,6.9,5.5,13.8,8.7,21.8Z"></path><path d="M402.6,183.1c0-57,0-114.1-.1-171.1,0-4.4.9-5.5,5.4-5.5,22.3.3,44.6.3,67,0,4.7,0,5.3,1.3,5.3,5.6-.2,42.9,0,85.8-.2,128.7,0,4,.9,5.3,5.1,5.2,42-.2,84-.2,125.9,0,4.6,0,5.3-1.3,5.3-5.5-.2-42.9,0-85.8-.2-128.7,0-4,.8-5.3,5.1-5.3,22.7.2,45.3.2,68,0,3.5,0,4.4.9,4.4,4.4,0,114.8,0,229.5,0,344.3,0,3.3-.8,4.2-4.1,4.2-23-.1-46-.2-69,0-3.6,0-4.3-1.1-4.3-4.5.1-44.2,0-88.5.2-132.7,0-3.7-.7-5-4.8-5-42.3.2-84.6.2-126.9,0-3.8,0-4.6,1-4.6,4.7.1,44.1,0,88.2.2,132.2,0,4-.7,5.4-5,5.3-22.7-.2-45.3-.2-68,0-3.7,0-4.7-.8-4.7-4.7.1-57.2,0-114.4,0-171.6Z"></path><path d="M766.7,182.8c0-57.1,0-114.1,0-171.2,0-4.2,1.1-5.1,5.2-5.1,71.3.1,142.6.1,213.9,0,4.5,0,5.5,1.1,5.4,5.5-.3,20.3-.3,40.6,0,60.9,0,4.9-1.6,5.5-5.8,5.5-45.3-.1-90.6,0-135.9-.2-4.5,0-5.4,1.2-5.3,5.4.2,19.8.2,39.6,0,59.4,0,3.6,1,4.3,4.4,4.3,40.3-.1,80.6,0,120.9-.2,3.8,0,5,.8,4.9,4.8-.2,19.5-.3,38.9,0,58.4,0,4.2-1.4,4.7-5,4.7-40.1-.1-80.3,0-120.4-.2-3.9,0-4.9,1-4.8,4.9.2,21.1.2,42.2,0,63.4,0,4.1,1.2,4.8,5,4.8,45.6-.1,91.3,0,136.9-.2,4.2,0,5.2,1.1,5.1,5.2-.2,20.8-.2,41.6,0,62.4,0,3.4-1,4.1-4.2,4.1-72,0-143.9,0-215.9,0-4.2,0-4.4-1.7-4.4-5,0-57.2,0-114.4,0-171.7Z"></path><path d="M1488.3,182.9c0-57.1,0-114.1,0-171.2,0-4,.9-5.2,5.1-5.2,71.3.1,142.6.1,213.9,0,4,0,5.4.7,5.3,5-.2,20.5-.2,40.9,0,61.4,0,4.2-.8,5.5-5.3,5.5-45.5-.2-91,0-136.5-.2-4.1,0-5.3.8-5.2,5.1.3,19.8.2,39.6,0,59.4,0,3.8.8,4.6,4.6,4.6,40.2-.2,80.3,0,120.5-.2,4.5,0,5.4,1.2,5.4,5.5-.3,19.3-.2,38.6,0,57.9,0,3.9-1.1,4.6-4.7,4.6-40.2-.1-80.3,0-120.5-.2-4,0-5.3.7-5.2,5,.3,21.1.2,42.3,0,63.4,0,3.8.9,4.7,4.7,4.6,45.7-.1,91.3,0,137-.2,4.4,0,5.4,1.1,5.4,5.4-.3,20.6-.2,41.3,0,61.9,0,3.5-.9,4.4-4.4,4.4-71.8,0-143.6-.1-215.4,0-4,0-4.5-1.3-4.5-4.8.1-57.2,0-114.5,0-171.7Z"></path><path d="M349.2,7c-10.3,17.1-20.6,33.7-30.5,50.6-5.8,9.9-11.2,20-20,27.7-9.7,8.6-21.4,11.8-33.8,12.9-14.4,1.3-29-.2-43.4.8-10.6.8-17.8,7-18.7,17.7-1.4,16.4-.5,32.9-.6,49.4,0,62.7,0,125.4.2,188.1,0,3.9-.7,5.5-5.1,5.4-27-.2-54-.2-81,0-3.5,0-4-1.2-4-4.3.1-78.7-.4-157.4.5-236,.4-37.4,16.9-68,46.9-90.5,20.3-15.2,43.8-22.1,69.1-22.2,39.6-.2,79.3-.1,118.9-.1.3,0,.6.2,1.5.5Z"></path><path d="M2593,171.1c.6,7.1,1.3,14.2,1.9,21.2,1.4,17.4,1.4,34.9,1.5,52.4.2,36.8,0,73.5.1,110.3,0,3.4-.7,4.5-4.3,4.5-22.2-.2-44.3-.1-66.5,0-3.2,0-4.2-.7-4.2-4.1.1-114.9,0-229.9,0-344.8,0-3,.7-3.9,3.9-3.9,22.5.1,45,.2,67.5,0,3.7,0,4.3,1.9,5.3,4.5,33.9,85.1,67.9,170.2,101.8,255.3.3.8.7,1.5,1.4,3.1,4.3-10.7,8.4-20.6,12.4-30.6,30.4-75.8,60.8-151.6,91-227.5,1.4-3.4,2.8-4.8,6.7-4.7,22.2.2,44.3.2,66.5,0,3.5,0,4.8.5,4.8,4.5-.1,114.6-.1,229.2,0,343.8,0,3.3-.6,4.6-4.3,4.5-22.2-.2-44.3-.1-66.5,0-2.9,0-4.4-.3-4.4-3.9.3-49.1.2-98.1.5-147.2,0-9.6,1.1-19.2,1.7-28.9.1-2.2.7-4.5-.4-7.5-6,15.3-11.7,30-17.4,44.8-17.9,46-35.7,92.1-53.5,138.1-1.4,3.5-3,4.7-6.8,4.7-20.2-.2-40.3-.2-60.5,0-4.2,0-5.9-1.4-7.4-5.2-23.1-60.3-46.4-120.6-69.6-180.9-.3-.8.2-2.1-1.4-2.2,0-.4-.1-.7-.2-1.1-.1.1-.4.3-.4.4,0,.4,0,.9.7.6Z"></path><path d="M3532.5,182.6c0-56.9,0-113.8-.1-170.7,0-4.5,1.1-5.4,5.5-5.4,71.2.1,142.3.1,213.5,0,4.3,0,5.6.8,5.5,5.4-.3,20.6-.2,41.3,0,61.9,0,3.8-1,4.6-4.7,4.6-45.8-.1-91.6,0-137.5-.2-3.8,0-5,.8-4.9,4.8.2,20,.2,39.9,0,59.9,0,3.5.8,4.4,4.3,4.4,40.3-.1,80.7,0,121-.2,3.7,0,5.1.6,5,4.8-.3,19.5-.3,38.9,0,58.4,0,4.1-1.3,4.8-5,4.8-40.2-.1-80.3,0-120.5-.2-3.9,0-4.9,1-4.9,4.9.2,21.1.2,42.3,0,63.4,0,4.1,1.3,4.8,5,4.8,45.7-.1,91.3,0,137-.2,4.2,0,5.2,1.1,5.1,5.2-.2,20.8-.2,41.6,0,62.4,0,3.4-1,4.1-4.2,4.1-72,0-144,0-216,0-3.8,0-4.2-1.4-4.2-4.6,0-57.4,0-114.8,0-172.2Z"></path><path d="M2955.9,183c0-57.1,0-114.1,0-171.2,0-4,.7-5.3,5-5.3,46.3.2,92.6,0,139,.2,31.9.1,60.9,8.6,84.6,30.9,21.5,20.2,32.1,45.7,34.3,74.7,2.2,29.6-2.5,57.7-20.1,82.5-19.7,27.8-47.2,42.5-80.6,46.1-26,2.8-52.3.7-78.4,1.2-6.5.1-6.5,0-6.5,6.7,0,35.3,0,70.5.1,105.8,0,4-1.1,4.9-5,4.9-22.3-.2-44.7-.3-67,0-4.9,0-5.5-1.6-5.5-5.8.1-56.9,0-113.8,0-170.7ZM3033.1,124.3c0,14.8.2,29.6-.1,44.4,0,4.1,1.3,4.8,5,4.8,15-.2,30,0,44.9,0,5.5,0,11-.3,16.4-1.3,18.1-3.3,31.5-12.2,36.3-31,2.8-11,2.7-22.1,0-33.1-3.3-13.5-11.5-22.9-24.6-27.9-5.2-2-10.5-3.3-15.9-3.8-19.6-1.8-39.3-.4-58.9-.9-3.5,0-3.1,1.9-3.1,4.1,0,15,0,29.9,0,44.9Z"></path><path d="M3892.7,218.5c0-45.1,0-90.2.1-135.2,0-4.2-1.1-5.1-5.2-5.1-30.2.2-60.3,0-90.5.2-3.6,0-4.7-.7-4.7-4.5.2-21,.2-41.9,0-62.9,0-3.5.9-4.4,4.4-4.4,89.6.1,179.3.1,268.9,0,3.6,0,4.4,1.1,4.3,4.5-.2,21-.2,41.9,0,62.9,0,4-1.3,4.5-4.8,4.5-30.2-.1-60.3,0-90.5-.2-4.3,0-5.1,1.3-5.1,5.3.1,90.2,0,180.3.2,270.5,0,4.2-.7,5.6-5.3,5.6-22.5-.3-45-.2-67.5,0-3.8,0-4.7-.9-4.6-4.7.1-45.4,0-90.8,0-136.2Z"></path><path d="M3267.5,183c0-57.1,0-114.1,0-171.2,0-4,.8-5.3,5.1-5.3,22.5.2,45,.2,67.5,0,3.9,0,4.9.9,4.9,4.9-.1,90-.1,180-.1,270q0,6.4,6.7,6.4c42.5,0,85,0,127.5-.1,4.1,0,5.2.9,5.1,5.1-.2,20.8-.2,41.6,0,62.4,0,3.2-.7,4.2-4.1,4.2-69.5,0-139-.1-208.4,0-4,0-4-1.8-4-4.8,0-57.2,0-114.5,0-171.7Z"></path></svg></div>
					<strong>Extra Product Options – Special offer for CodeCanyon customers</strong><br>
					<p>You can keep using your Envato purchase code, or switch to a Direct license and get 50% off the first year + 2 extra months free.</p>
					<div>
					<a href="https://themecomplete.com/special-codecanyon-customer-offer/" target="_blank">View offer</a>
					&middot;
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=tcepo' ) ); ?>">Go to License settings</a>
					</div>
				</div>
			</div>
			<?php
		}

		/**
		 * Enqueues JavaScript for the admin notice dismissal functionality
		 *
		 * Loads the admin-notice.js script and localizes it with AJAX data
		 * for handling the dismiss action. Only enqueues if the notice
		 * conditions are met and the user hasn't dismissed it.
		 *
		 * @since 1.0.0
		 * @access public
		 *
		 * @return void
		 */
		public function enqueue_admin_notice_scripts() {

			if ( ! $this->can_show_admin_notice() ) {
				return;
			}

			// Already dismissed by this user?
			if ( get_user_meta( get_current_user_id(), $this->get_admin_notice_key(), true ) ) {
				return;
			}

			wp_enqueue_style(
				'themecomplete-epo-admin-order',
				THEMECOMPLETE_EPO_PLUGIN_URL . '/assets/css/admin/admin-notice.css',
				[],
				THEMECOMPLETE_EPO_VERSION
			);

			wp_enqueue_script(
				'tcepo-admin-notice',
				THEMECOMPLETE_EPO_PLUGIN_URL . '/assets/js/admin/admin-notice.js',
				[ 'jquery' ],
				THEMECOMPLETE_EPO_VERSION,
				true
			);

			wp_localize_script(
				'tcepo-admin-notice',
				'TCEPOADMINNOTICEJS',
				[
					'ajaxurl' => admin_url( 'admin-ajax.php' ),
					'nonce'   => wp_create_nonce( 'tcepo_admin_notice' ),
				]
			);
		}

		/**
		 * Handles AJAX request to dismiss the admin notice
		 *
		 * Verifies the AJAX nonce for security and stores the dismissal
		 * status in the current user's meta data. Returns a JSON success
		 * response upon completion.
		 *
		 * This method is hooked to the WordPress AJAX action
		 * 'wp_ajax_tcepo_dismiss_admin_notice'.
		 *
		 * @since 1.0.0
		 * @access public
		 *
		 * @return void Sends JSON response and terminates script execution
		 *
		 * @throws wp_die() On nonce verification failure.
		 */
		public function dismiss_admin_notice() {

			check_ajax_referer( 'tcepo_admin_notice', 'nonce' );

			update_user_meta(
				get_current_user_id(),
				$this->get_admin_notice_key(),
				true
			);

			wp_send_json_success();
		}

		/**
		 * Retrieves the unique meta key for the admin notice dismissal
		 *
		 * Generates a unique identifier used to store and check the
		 * dismissal status in user meta data.
		 *
		 * @since 1.0.0
		 * @access private
		 *
		 * @return string The meta key for the admin notice dismissal
		 */
		private function get_admin_notice_key() {
			return 'tcepo_notice_welcome_12a3_dismissed';
		}

		/**
		 * Get the Freemius SDK instance.
		 *
		 * @return \Freemius
		 */
		public function get_fs() {
			return $this->fs;
		}

		/**
		 * Get the licenseprovider.
		 *
		 * @return string License provider (e.g., 'direct', 'codecanyon', etc.)
		 */
		public function get_provider() {
			return $this->provider;
		}

		/**
		 * Check if the license provider is CodeCanyon.
		 *
		 * @return bool True if the provider is 'codecanyon', false otherwise.
		 */
		public function is_codecanyon() {
			return 'codecanyon' === $this->provider;
		}

		/**
		 * Check if the license provider is direct.
		 *
		 * @return bool True if the provider is 'direct', false otherwise.
		 */
		public function is_direct() {
			return 'direct' === $this->provider;
		}

		/**
		 * Filter submenu visibility — hide everything except Account when no active license.
		 *
		 * @param bool   $is_visible Current visibility state.
		 * @param string $menu_id    The menu item ID being evaluated.
		 * @return bool
		 */
		public function filter_submenu_visibility( $is_visible, $menu_id ) {
			if ( 'account' === $menu_id ) {
				return $is_visible;
			}

			return $this->fs->has_active_valid_license();
		}

		/**
		 * Filter the support forum URL to point at the ThemeComplete support portal.
		 *
		 * @return string
		 */
		public function filter_support_forum_url() {
			return 'https://themecomplete.support/forums/forum/extra-product-options/';
		}

		/**
		 * Fires when the server is loaded — registers admin asset hooks.
		 *
		 * @return void
		 */
		public function on_server_loaded() {
			add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_admin_assets' ], 10 );
		}

		/**
		 * Enqueue admin stylesheet for the Freemius SDK UI.
		 *
		 * @return void
		 */
		public function enqueue_admin_assets() {
			wp_enqueue_style(
				'tc_epo_server_admin_styles',
				THEMECOMPLETE_EPO_PLUGIN_URL . '/axiomframework/assets/css/styles.css',
				[],
				THEMECOMPLETE_EPO_VERSION
			);
		}
	}
}
