<?php

namespace WebpConverter\Notice;

use WebpConverter\HookableInterface;
use WebpConverter\PluginInfo;
use WebpConverter\Service\OptionsAccessManager;
use WebpConverter\Service\ViewLoader;

/**
 * Supports ability to display notice and its management.
 */
class NoticeIntegrator implements HookableInterface {

	private PluginInfo $plugin_info;

	private NoticeInterface $notice;

	private string $notice_name;

	public function __construct( PluginInfo $plugin_info, NoticeInterface $notice ) {
		$this->plugin_info = $plugin_info;
		$this->notice      = $notice;
		$this->notice_name = sprintf( 'webpc_notice_%s', $notice->get_option_name() );
	}

	/**
	 * {@inheritdoc}
	 */
	public function init_hooks(): void {
		add_action( 'admin_init', [ $this, 'init_notice_hooks' ] );

		if ( $ajax_action = $this->notice->get_ajax_action_to_disable() ) {
			add_action( 'wp_ajax_' . $ajax_action, [ $this, 'handle_ajax_disable' ] );
		}
	}

	/**
	 * Initializes displaying notice in administration panel.
	 *
	 * @internal
	 */
	public function init_notice_hooks(): void {
		if ( ! $this->notice->is_available() || ! $this->notice->is_active() ) {
			return;
		}

		if ( ! is_multisite() ) {
			add_action( 'admin_notices', [ $this, 'load_notice' ], 0 );
		} else {
			add_action( 'network_admin_notices', [ $this, 'load_notice' ], 0 );
		}
	}

	/**
	 * Loads view template for notice.
	 *
	 * @internal
	 */
	public function load_notice(): void {
		$view_vars = $this->notice->get_vars_for_view();
		if ( $view_vars === null ) {
			return;
		}

		$view_vars['ajax_url']   = admin_url( 'admin-ajax.php' );
		$view_vars['ajax_nonce'] = wp_create_nonce( $this->notice_name );

		( new ViewLoader( $this->plugin_info ) )->load_view(
			$this->notice->get_output_path(),
			$view_vars
		);
	}

	/**
	 * Sets value for option that specifies whether to display notice.
	 *
	 * @param string $notice_name   .
	 * @param string $default_value .
	 */
	public static function set_default_value( string $notice_name, string $default_value ): void {
		if ( OptionsAccessManager::get_option( $notice_name ) !== null ) {
			return;
		}

		OptionsAccessManager::update_option( $notice_name, $default_value );
	}

	/**
	 * @internal
	 */
	public function handle_ajax_disable(): void {
		check_ajax_referer( $this->notice_name, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}

		$this->set_disable_value();
	}

	/**
	 * Sets options to disable notice.
	 */
	public function set_disable_value(): void {
		OptionsAccessManager::update_option( $this->notice->get_option_name(), $this->notice->get_disable_value() );
	}
}
