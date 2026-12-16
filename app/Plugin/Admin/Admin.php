<?php
/**
 * File for handling tasks in wp-admin.
 *
 * @package personio-integration-light
 */

namespace PersonioIntegrationLight\Plugin\Admin;

// prevent direct access.
\defined( 'ABSPATH' ) || exit;

use PersonioIntegrationLight\Helper;
use PersonioIntegrationLight\Log;
use PersonioIntegrationLight\PersonioIntegration\Imports;
use PersonioIntegrationLight\PersonioIntegration\Positions;
use PersonioIntegrationLight\PersonioIntegration\PostTypes\PersonioPosition;
use PersonioIntegrationLight\Plugin\Crypt;
use PersonioIntegrationLight\Plugin\Intro;
use PersonioIntegrationLight\Plugin\License;
use PersonioIntegrationLight\Plugin\Lock;
use PersonioIntegrationLight\Plugin\Settings;
use PersonioIntegrationLight\Plugin\Setup;
use PersonioIntegrationLight\Dependencies\easyTransientsForWordPress\Transients;
use WP_Admin_Bar;
use WP_Error;
use WP_Screen;
use WP_User;

/**
 * Helper-function for tasks in wp-admin.
 */
class Admin {
	/**
	 * Instance of this object.
	 *
	 * @var ?Admin
	 */
	private static ?Admin $instance = null;

	/**
	 * Constructor for this object.
	 */
	private function __construct() {}

	/**
	 * Prevent cloning of this object.
	 *
	 * @return void
	 */
	private function __clone() {}

	/**
	 * Return the instance of this Singleton object.
	 */
	public static function get_instance(): Admin {
		if ( \is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Initialize the wp-admin support.
	 *
	 * @return void
	 */
	public function init(): void {
		// enqueue scripts and styles.
		add_action( 'admin_enqueue_scripts', array( $this, 'add_styles_and_js' ), PHP_INT_MAX );
		add_action( 'admin_enqueue_scripts', array( $this, 'add_dialog' ), PHP_INT_MAX );

		// initialize the Dashboard-support.
		Dashboard::get_instance()->init();

		// initialize the Site Health support.
		Site_Health::get_instance()->init();

		// initialize the help system.
		Help_System::get_instance()->init();

		// initialize the license handler.
		License::get_instance()->init();

		// show hint for the Pro-version.
		add_filter( 'personio_integration_admin_show_pro_hint', array( $this, 'get_pro_hint' ), 10, 2 );
		add_filter( 'admin_body_class', array( $this, 'add_body_classes' ) );
		add_action( 'personio_integration_light_extension_table_buttons', array( $this, 'add_extension_table_buttons' ) );

		// add our own checks in wp-admin.
		add_action( 'admin_init', array( $this, 'check_config' ) );
		add_action( 'admin_init', array( $this, 'check_language' ) );
		add_action( 'admin_init', array( $this, 'show_review_hint' ) );
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_menu', array( $this, 'mark_errors_in_menu' ), 999 );
		add_action( 'admin_init', array( $this, 'get_setting_errors' ), 100 );
		add_action( 'init', array( $this, 'configure_transients' ), 5 );
		add_action( 'admin_bar_menu', array( $this, 'add_custom_toolbar' ), 100 );

		// register our own importer in the backend.
		add_action( 'admin_init', array( $this, 'add_importer' ) );
		add_action( 'admin_init', array( $this, 'check_php' ) );
		add_action( 'load-importer-personio-integration-importer', array( $this, 'forward_importer_to_settings' ) );

		// add admin_actions.
		add_action( 'admin_action_personioPositionsImport', array( $this, 'import_positions' ) );
		add_action( 'admin_action_personioPositionsReImport', array( $this, 'reimport_positions' ) );
		add_action( 'admin_action_personioPositionsCancelImport', array( $this, 'cancel_import' ) );
		add_action( 'admin_action_personioPositionsDelete', array( $this, 'delete_positions' ) );
		add_action( 'admin_action_personio_integration_log_export', array( $this, 'export_log' ) );
		add_action( 'admin_action_personio_integration_log_empty', array( $this, 'empty_log' ) );
		add_action( 'admin_action_personio_integration_log_reset_marker', array( $this, 'reset_error_marker_by_request' ) );

		// misc.
		add_action( 'personio-integration-light_crypt_error', array( $this, 'save_crypt_error' ), 10, 3 );
	}

	/**
	 * Add own CSS and JS for the backend.
	 *
	 * @return void
	 */
	public function add_styles_and_js(): void {
		// admin-specific styles.
		wp_enqueue_style(
			'personio-integration-admin',
			Helper::get_plugin_url() . 'admin/styles.css',
			array(),
			Helper::get_file_version( Helper::get_plugin_path() . 'admin/styles.css' ),
		);

		// backend-JS.
		wp_enqueue_script(
			'personio-integration-admin',
			Helper::get_plugin_url() . 'admin/main.js',
			array( 'jquery', 'easy-dialog-for-wordpress' ),
			Helper::get_file_version( Helper::get_plugin_path() . 'admin/main.js' ),
			true
		);

		// add php-vars to our js-script.
		wp_localize_script(
			'personio-integration-admin',
			'personioIntegrationLightJsVars',
			array(
				'ajax_url'                           => admin_url( 'admin-ajax.php' ),
				'rest_personioposition_delete'       => rest_url( 'wp/v2/personioposition' ),
				'pro_url'                            => Helper::get_pro_url(),
				'review_url'                         => Helper::get_review_url(),
				'run_import_nonce'                   => wp_create_nonce( 'personio-run-import' ),
				'get_import_nonce'                   => wp_create_nonce( 'personio-get-import-info' ),
				'get_import_dialog_nonce'            => wp_create_nonce( 'personio-import-dialog' ),
				'get_deletion_nonce'                 => wp_create_nonce( 'personio-get-deletion-info' ),
				'settings_import_file_nonce'         => wp_create_nonce( 'personio-integration-settings-import-file' ),
				'extension_state_nonce'              => wp_create_nonce( 'personio-integration-extension-state' ),
				'rest_nonce'                         => wp_create_nonce( 'wp_rest' ),
				'settings_import_dialog_nonce'       => wp_create_nonce( 'personio-run-settings-import' ),
				'test_email_nonce'                   => wp_create_nonce( 'personio-integration-light-test-email' ),
				'label_import_is_running'            => __( 'Import is running', 'personio-integration-light' ),
				'logo_img'                           => Helper::get_logo_img(),
				'url_example'                        => Helper::get_personio_url_example(),
				'title_rate_us'                      => __( 'Rate us', 'personio-integration-light' ),
				'title_run_import'                   => __( 'Run import', 'personio-integration-light' ),
				'import_url'                         => Helper::get_import_url(),
				'title_get_pro'                      => __( 'Get Personio Integration Pro', 'personio-integration-light' ),
				'title_import_progress'              => __( 'Import in progress', 'personio-integration-light' ),
				'title_delete_positions'             => __( 'Delete all positions', 'personio-integration-light' ),
				'txt_delete_positions'               => __( '<strong>Are you sure you want to delete all positions in WordPress?</strong><br>Hint: the positions in Personio are not influenced.', 'personio-integration-light' ),
				'lbl_yes'                            => __( 'Yes', 'personio-integration-light' ),
				'lbl_no'                             => __( 'No', 'personio-integration-light' ),
				'title_pro_hint'                     => __( 'Use applications with Personio Integration Pro', 'personio-integration-light' ),
				'txt_pro_hint'                       => __( 'With <strong>Personio Integration Pro</strong> you will be able to capture applications within your website.<br>Several form templates are available for this purpose, which you can also customize individually.<br>Incoming applications are automatically transferred to your Personio account via the Personio API.', 'personio-integration-light' ),
				'lbl_get_more_information'           => __( 'Get more information', 'personio-integration-light' ),
				'lbl_look_later'                     => __( 'I will look later', 'personio-integration-light' ),
				'import_title_error'                 => __( 'Error during import of positions', 'personio-integration-light' ),
				'import_txt_error'                   => __( 'The following error occurred:', 'personio-integration-light' ),
				'lbl_ok'                             => __( 'OK', 'personio-integration-light' ),
				'title_import_success'               => __( 'Positions has been imported', 'personio-integration-light' ),
				/* translators: %1$s is replaced with "string", %2$s is replaced with "string" */
				'txt_import_success'                 => \sprintf( __( '<strong>The import has been manually run.</strong> Please check the list of positions <a href="%1$s">in backend</a> and <a href="%2$s">frontend</a>.', 'personio-integration-light' ), esc_url( PersonioPosition::get_instance()->get_link() ), esc_url( PersonioPosition::get_instance()->get_archive_url() ) ),
				'title_settings_import_file_missing' => __( 'Import file missing', 'personio-integration-light' ),
				'title_settings_import_file_result'  => __( 'Import file uploaded', 'personio-integration-light' ),
				'text_settings_import_file_missing'  => __( 'Please choose a file for the import.', 'personio-integration-light' ),
				'title_delete_progress'              => __( 'Deletion in progress', 'personio-integration-light' ),
				'title_deletion_success'             => __( 'Deletion endet', 'personio-integration-light' ),
				'txt_deletion_success'               => __( '<strong>All positions have been deleted from WordPress.</strong><br>They are still available in Personio.<br>You can re-import the positions at any time.', 'personio-integration-light' ),
				'title_error'                        => __( 'Error', 'personio-integration-light' ),
				'txt_error'                          => __( '<strong>An unexpected error occurred.</strong> The error was:', 'personio-integration-light' ),
				'generate_error_text'                => __( 'Unknown error during AJAX-request', 'personio-integration-light' ),
				'title_please_wait'                  => __( 'Please wait', 'personio-integration-light' ),
				'txt_please_wait'                    => __( 'The data will be loaded. This may take a few moments.', 'personio-integration-light' ),
			)
		);

		// add php-vars to our js-script for possible import-errors.
		wp_localize_script(
			'personio-integration-admin',
			'personioIntegrationLightJsImportErrors',
			array(
				/* translators: %1$s will be replaced by the URL for the Pro-plugin */
				'Request Timeout'  => \sprintf( __( '<u>Request Timeout</u> - The import apparently took too long to be completed.<br>Use <a href="%1$s">Personio Integration Pro</a> to use partial imports without timeouts.', 'personio-integration-light' ), esc_url( Helper::get_pro_url() ) ),
				/* translators: %1$s will be replaced by the URL for the Pro-plugin */
				'Gateway Time-out' => \sprintf( __( '<u>Gateway Timeout</u> - The import apparently took too long to be completed.<br>Use <a href="%1$s">Personio Integration Pro</a> to use partial imports without timeouts.', 'personio-integration-light' ), esc_url( Helper::get_pro_url() ) ),
			)
		);
	}

	/**
	 * Add the dialog-scripts and -styles.
	 *
	 * @return void
	 */
	public function add_dialog(): void {
		// embed the necessary scripts for the dialog.
		$path = Helper::get_plugin_path() . 'vendor/threadi/easy-dialog-for-wordpress/';
		$url  = Helper::get_plugin_url() . 'vendor/threadi/easy-dialog-for-wordpress/';

		// bail if the path does not exist.
		if ( ! file_exists( $path ) ) {
			return;
		}

		// embed the dialog-components JavaScript.
		$script_asset_path = $path . 'build/index.asset.php';

		// bail if the script does not exist.
		if ( ! file_exists( $script_asset_path ) ) {
			return;
		}

		// embed script.
		$script_asset = require $script_asset_path;
		wp_enqueue_script(
			'easy-dialog-for-wordpress',
			$url . 'build/index.js',
			$script_asset['dependencies'],
			$script_asset['version'],
			true
		);

		// embed the dialog-components CSS file.
		$admin_css      = $url . 'build/style-index.css';
		$admin_css_path = $path . 'build/style-index.css';
		wp_enqueue_style(
			'easy-dialog-for-wordpress',
			$admin_css,
			array( 'wp-components' ),
			Helper::get_file_version( $admin_css_path )
		);
	}

	/**
	 * Show hint for our Pro-version.
	 *
	 * Every $hint should use %1$s where the link to the Pro-info-page and the plugin name is set.
	 *
	 * @param string $hint The individual hint to show before pro-hint.
	 * @param bool   $do_not_use_ending_p Marker to do not use the ending p-element.
	 *
	 * @return string
	 */
	public function get_pro_hint( string $hint, bool $do_not_use_ending_p = false ): string {
		$text = '<a href="' . esc_url( Helper::get_pro_url() ) . '" target="_blank">' . esc_html__( 'Personio Integration Pro', 'personio-integration-light' ) . Helper::get_a11n_window_hint() . '</a>';
		/**
		 * Filter the hint text for Pro-plugin.
		 *
		 * @since 3.0.0 Available since 3.0.0.
		 *
		 * @param string $text The text.
		 */
		return '<p class="personio-pro-hint">' . wp_kses_post( \sprintf( $hint, apply_filters( 'personio_integration_pro_hint_text', $text ) ) ) . ( $do_not_use_ending_p ? '' : '</p>' );
	}

	/**
	 * Add custom importer for positions under Tools > Import.
	 *
	 * @return void
	 */
	public function add_importer(): void {
		register_importer(
			'personio-integration-importer',
			__( 'Personio', 'personio-integration-light' ),
			__( 'Import positions from Personio', 'personio-integration-light' ),
			'__return_true'
		);
	}

	/**
	 * Forward user to the settings-page.
	 *
	 * @return void
	 * @noinspection PhpNoReturnAttributeCanBeAddedInspection
	 */
	public function forward_importer_to_settings(): void {
		wp_safe_redirect( Helper::get_settings_url( 'personioPositions', 'import' ) );
		exit;
	}

	/**
	 * Start import manually via request.
	 *
	 * @return void
	 * @noinspection PhpNoReturnAttributeCanBeAddedInspection
	 */
	public function import_positions(): void {
		check_admin_referer( 'personio-integration-import', 'nonce' );

		// bail if capability is missing.
		if ( ! current_user_can( Settings::get_instance()->get_settings_object()->get_capability() ) ) {
			return;
		}

		// get the import object.
		$imports_obj = Imports::get_instance()->get_import_extension();

		// bail if no import is enabled.
		if ( ! $imports_obj ) {
			// redirect user.
			wp_safe_redirect( wp_get_referer() );
			exit;
		}

		// run import.
		$imports_obj->run();

		// add hint.
		$message = \sprintf(
			/* translators: %1$s is replaced with "string", %2$s is replaced with "string" */
			__(
				'<strong>The import has been manually run.</strong> Please check the list of positions <a href="%1$s">in backend</a> and <a href="%2$s">frontend</a>.',
				'personio-integration-light'
			),
			esc_url( PersonioPosition::get_instance()->get_link() ),
			esc_url( PersonioPosition::get_instance()->get_archive_url() )
		);
		$transient_obj = Transients::get_instance()->add();
		$transient_obj->set_name( 'personio_integration_import_run' );
		$transient_obj->set_message( $message );
		$transient_obj->set_type( 'hint' );
		$transient_obj->save();

		// redirect user.
		wp_safe_redirect( wp_get_referer() );
		exit;
	}

	/**
	 * Start import manually via request.
	 *
	 * @return void
	 * @noinspection PhpNoReturnAttributeCanBeAddedInspection
	 */
	public function reimport_positions(): void {
		// check nonce.
		check_ajax_referer( 'personio-integration-re-import', 'nonce' );

		// bail if capability is missing.
		if ( ! current_user_can( Settings::get_instance()->get_settings_object()->get_capability() ) ) {
			return;
		}

		// get the import object.
		$imports_obj = Imports::get_instance()->get_import_extension();

		// bail if no import is enabled, before any positions are deleted.
		if ( ! $imports_obj ) {
			// show error.
			$transient_obj = Transients::get_instance()->add();
			$transient_obj->set_name( 'personio_integration_no_import_extension' );
			$transient_obj->set_message( __( '<strong>The positions could not be re-imported.</strong> No import extension is enabled.', 'personio-integration-light' ) );
			$transient_obj->set_type( 'error' );
			$transient_obj->save();

			// redirect user.
			wp_safe_redirect( wp_get_referer() );
			exit;
		}

		// delete positions.
		PersonioPosition::get_instance()->delete_positions();

		// run the import.
		$imports_obj->run();

		// redirect user.
		wp_safe_redirect( wp_get_referer() );
		exit;
	}

	/**
	 * Set the marker to cancel running import.
	 *
	 * @return void
	 * @noinspection PhpNoReturnAttributeCanBeAddedInspection
	 */
	public function cancel_import(): void {
		// check nonce.
		check_ajax_referer( 'personio-integration-cancel-import', 'nonce' );

		// bail if capability is missing.
		if ( ! current_user_can( Settings::get_instance()->get_settings_object()->get_capability() ) ) {
			return;
		}

		// check if import as running.
		if ( get_option( WP_PERSONIO_INTEGRATION_IMPORT_RUNNING, 0 ) > 0 ) {
			// remove running marker, regardless of which process holds it.
			Lock::force_release( WP_PERSONIO_INTEGRATION_IMPORT_RUNNING );

			// add hint.
			$transient_obj = Transients::get_instance()->add();
			$transient_obj->set_name( 'personio_integration_import_canceled' );
			$transient_obj->set_message( __( '<strong>The running import has been canceled.</strong> Click on the following button to start a new import. If it also takes too long, please check your hosting logfiles for possible restrictions mentioned there.', 'personio-integration-light' ) . ' <br><br><a href="' . esc_url( Helper::get_import_url() ) . '" class="button button-primary personio-integration-import-hint">' . __( 'Run import', 'personio-integration-light' ) . '</a>' );
			$transient_obj->set_type( 'error' );
			$transient_obj->save();

			// get active user.
			$user = wp_get_current_user();

			// bail if the user could not be loaded.
			if ( ! $user instanceof WP_User ) { // @phpstan-ignore instanceof.alwaysTrue
				return;
			}

			// log this event.
			/* translators: a username will replace %1$s. */
			Log::get_instance()->add( \sprintf( __( 'A running import has been canceled through %1$s.', 'personio-integration-light' ), esc_html( $user->display_name ) ), 'info', 'import' );
		}

		// redirect user.
		wp_safe_redirect( wp_get_referer() );
		exit;
	}

	/**
	 * Delete all positions manually.
	 *
	 * @return void
	 * @noinspection PhpNoReturnAttributeCanBeAddedInspection
	 * @noinspection PhpUnused
	 */
	public function delete_positions(): void {
		// check nonce.
		check_ajax_referer( 'personio-integration-delete', 'nonce' );

		// bail if capability is missing.
		if ( ! current_user_can( Settings::get_instance()->get_settings_object()->get_capability() ) ) {
			return;
		}

		// delete positions.
		PersonioPosition::get_instance()->delete_positions();

		// redirect user.
		wp_safe_redirect( wp_get_referer() );
		exit;
	}

	/**
	 * Check plugin configuration and enable hints if necessary.
	 *
	 * @return void
	 * @noinspection PhpUnused
	 */
	public function check_config(): void {
		// bail if setup is not completed.
		if ( ! Setup::get_instance()->is_completed() ) {
			return;
		}

		$false          = false;
		$transients_obj = Transients::get_instance();
		if ( ! Helper::is_personio_url_set() ) {
			$transient_obj = $transients_obj->add();
			$transient_obj->set_dismissible_days( 60 );
			$transient_obj->set_name( 'personio_integration_no_url_set' );
			/* translators: %1$s will be replaced by the URL to the settings-page. */
			$transient_obj->set_message( \sprintf( __( 'The specification of your Personio URL is still pending. <strong>Add it now on the <a href="%1$s">settings page</a>.</strong>', 'personio-integration-light' ), esc_url( Helper::get_settings_url() ) ) );
			$transient_obj->set_type( 'hint' );
			$transient_obj->set_hide_on( array( Helper::get_settings_url() ) );
			$transient_obj->save();
			/**
			 * Hide the additional buttons for reviews or pro-version.
			 *
			 * @since 3.0.0 Available since 3.0.0
			 *
			 * @param bool $false Set true to hide the buttons.
			 * @noinspection PhpConditionAlreadyCheckedInspection
			 */
		} elseif ( ! apply_filters( 'personio_integration_hide_pro_hints', $false ) && absint( get_option( 'personioIntegrationPositionCount', 0 ) ) > 10 ) {
			$transient_obj = $transients_obj->add();
			$transient_obj->set_dismissible_days( 60 );
			$transient_obj->set_name( 'personio_integration_limit_hint' );
			/* translators: %1$s will be replaced by the URL to the Pro-information-page, %2$s will be replaced by the a11y-window-hint. */
			$transient_obj->set_message( \sprintf( __( 'The list of positions is limited to a maximum of 10 entries in the frontend. With <a href="%1$s">Personio Integration Pro%2$s</a> all positions can be displayed - and you get many additional features.', 'personio-integration-light' ), esc_url( Helper::get_pro_url() ), Helper::get_a11n_window_hint() ) );
			$transient_obj->set_type( 'error' );
			$transient_obj->set_hide_on(
				array(
					get_admin_url() . 'edit.php?post_type=' . PersonioPosition::get_instance()->get_name() . '&page=personioPositionsLicense',
				)
			);
			$transient_obj->save();
		} else {
			$transients_obj->get_transient_by_name( 'personio_integration_no_url_set' )->delete();
			$transients_obj->get_transient_by_name( 'personio_integration_limit_hint' )->delete();
		}
	}

	/**
	 * Show hint to review our plugin every 90 days.
	 *
	 * @return void
	 */
	public function show_review_hint(): void {
		// bail if transient is already dismissed.
		if ( Transients::get_instance()->get_transient_by_name( 'personio_integration_admin_show_review_hint' )->is_dismissed() ) {
			return;
		}

		$install_date = absint( get_option( 'personioIntegrationLightInstallDate' ) );
		if ( $install_date > 0 ) {
			if ( time() > strtotime( '+90 days', $install_date ) ) {
				$transient_obj = Transients::get_instance()->add();
				$transient_obj->set_dismissible_days( 90 );
				$transient_obj->set_name( 'personio_integration_admin_show_review_hint' );
				$transient_obj->set_message(
					/* translators: %1$d is replaced with a day-count, %2$s will be replaced with the review-URL */
					\sprintf( __( 'You have used the WordPress-plugin Personio Integration Light since more than %1$d days. Do you like it? Feel free to <a href="%2$s" target="_blank">leave us a review%3$s</a>.', 'personio-integration-light' ), ( absint( get_option( 'personioIntegrationLightInstallDate', 1 ) - time() ) / 60 / 60 / 24 ), esc_url( Helper::get_review_url() ), Helper::get_a11n_window_hint() ) . ' <span class="dashicons dashicons-star-filled"></span><span class="dashicons dashicons-star-filled"></span><span class="dashicons dashicons-star-filled"></span><span class="dashicons dashicons-star-filled"></span><span class="dashicons dashicons-star-filled"></span>',
				);
				$transient_obj->set_type( 'info' );
				$transient_obj->save();
			}
			return;
		}
		Transients::get_instance()->get_transient_by_name( 'personio_integration_admin_show_review_hint' )->delete();
	}

	/**
	 * Add custom classes to body-tag.
	 *
	 * @param string $classes List of classes.
	 *
	 * @return string
	 */
	public function add_body_classes( string $classes ): string {
		$false = false;
		/**
		 * Hide the additional buttons for reviews or pro-version.
		 *
		 * @since 3.0.0 Available since 3.0.0
		 *
		 * @param bool $false Set true to hide the buttons.
		 * @noinspection PhpConditionAlreadyCheckedInspection
		 */
		if ( apply_filters( 'personio_integration_hide_pro_hints', $false ) || ! Helper::is_personio_url_set() ) {
			$classes .= ' personio-integration-hide-buttons';
		}

		// enable intros if set as a parameter.
		$import_intro = filter_input( INPUT_GET, 'import_intro', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
		if ( ! empty( $import_intro ) ) {
			global $pagenow;
			Intro::get_instance()->add_js( $pagenow );
			$classes .= ' personio-integration-import-intro';
		}
		// enable intros if set as a parameter.
		$template_intro = filter_input( INPUT_GET, 'template_intro', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
		if ( ! empty( $template_intro ) ) {
			global $pagenow;
			Intro::get_instance()->add_js( $pagenow );
			$classes .= ' personio-integration-template-intro';
		}

		// return resulting classes.
		return $classes;
	}

	/**
	 * Add a link in the toolbar to the list of positions.
	 * Only if Personio URL is given and the list-view is not disabled.
	 *
	 * @param WP_Admin_Bar $admin_bar The object of the Admin-Bar.
	 *
	 * @return void
	 * @noinspection PhpUnused
	 **/
	public function add_custom_toolbar( WP_Admin_Bar $admin_bar ): void {
		$true = Helper::is_personio_url_set();
		/**
		 * Filter whether to show the link to the archive page in the admin bar.
		 *
		 * @since 4.0.0 Available since 4.0.0.
		 * @param bool $true True if it should be visible.
		 */
		if ( ! apply_filters( 'personio_integration_light_show_admin_bar_menu', $true ) ) {
			return;
		}

		// add a link in the admin bar dropdown.
		$admin_bar->add_menu(
			array(
				'id'     => PersonioPosition::get_instance()->get_name() . '-archive',
				'parent' => 'site-name',
				'title'  => __( 'Personio Positions', 'personio-integration-light' ),
				'href'   => PersonioPosition::get_instance()->get_archive_url(),
			)
		);

		// bail if we are not in the backend.
		if ( ! is_admin() ) {
			return;
		}

		// add link to view position in frontend if one is called in the backend.
		$post_id = absint( filter_input( INPUT_GET, 'post', FILTER_SANITIZE_NUMBER_INT ) );
		if ( $post_id > 0 && PersonioPosition::get_instance()->get_name() === get_post_type( $post_id ) ) {
			$position_obj = Positions::get_instance()->get_position( $post_id );
			if ( $position_obj->is_visible() ) {
				$admin_bar->add_menu(
					array(
						'id'     => 'personio-integration-detail',
						'parent' => null,
						'group'  => null,
						'title'  => __( 'View Position in frontend', 'personio-integration-light' ),
						'href'   => $position_obj->get_link(),
					)
				);
			} else {
				$admin_bar->add_menu(
					array(
						'id'     => 'personio-integration-detail',
						'parent' => null,
						'group'  => null,
						'title'  => __( 'Not visible in frontend', 'personio-integration-light' ),
					)
				);
			}
		} else {
			$post_type = filter_input( INPUT_GET, 'post_type', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
			if ( ! empty( $post_type ) && PersonioPosition::get_instance()->get_name() === $post_type ) {
				$admin_bar->add_menu(
					array(
						'id'     => 'personio-integration-list',
						'parent' => null,
						'group'  => null,
						'title'  => __( 'View Positions in frontend', 'personio-integration-light' ),
						'href'   => PersonioPosition::get_instance()->get_archive_url(),
					)
				);
			}
		}
	}

	/**
	 * Show the help page for Pro-plugin.
	 *
	 * It is also visible before the license is validated.
	 *
	 * @return void
	 */
	public function show_help_page(): void {
		// add the boxes.
		$this->add_meta_boxes_for_help();

		// get screen.
		$screen = get_current_screen();

		// bail if the screen could not be loaded.
		if ( ! $screen instanceof WP_Screen ) {
			return;
		}

		// output.
		?>
		<div class="wrap">
			<h1 class="wp-heading-inline"><?php echo esc_html( get_admin_page_title() ); ?></h1>
			<div id="poststuff">
				<?php
				do_meta_boxes( $screen, 'normal', null );
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * Add the settings-page for the plugin if setup has been completed.
	 *
	 * @return void
	 */
	public function add_menu(): void {
		// bail if setup is not completed.
		if ( ! Setup::get_instance()->is_completed() ) {
			return;
		}

		// add menu entry for applications (with a hint to pro).
		$false = false;
		/**
		 * Hide hint for Pro-plugin.
		 *
		 * @since 3.0.0 Available since 3.0.0
		 *
		 * @param bool $false Set true to hide the hint.
		 * @noinspection PhpConditionAlreadyCheckedInspection
		 */
		if ( ! apply_filters( 'personio_integration_hide_pro_hints', $false ) ) {
			add_submenu_page(
				PersonioPosition::get_instance()->get_link( true ),
				__( 'Personio Integration Light', 'personio-integration-light' ) . ' ' . __( 'Settings', 'personio-integration-light' ),
				__( 'Applications', 'personio-integration-light' ),
				'manage_' . PersonioPosition::get_instance()->get_name(),
				'personioApplication',
				array( $this, 'show_application_hint' ),
				2
			);
		}

		// create the capability as string.
		$capability = 'read_' . PersonioPosition::get_instance()->get_name();

		// add the help link.
		add_submenu_page(
			PersonioPosition::get_instance()->get_link( true ),
			__( 'Need help with Personio Integration?', 'personio-integration-light' ),
			'<span class="disable">' . __( 'Get help', 'personio-integration-light' ) . '</span>',
			$capability,
			'personioPositionsHelp',
			array( $this, 'show_help_page' ),
			9
		);
	}

	/**
	 * Define not post-type- or taxonomy-assigned boxes in wp-admin for our plugin.
	 *
	 * @return void
	 */
	public function add_meta_boxes_for_help(): void {
		// box for links in help.
		add_meta_box(
			PersonioPosition::get_instance()->get_name() . '-links',
			__( 'Get help', 'personio-integration-light' ),
			array( $this, 'help_page_link_box' ),
			get_current_screen(),
			'normal'
		);

		// box for tours in help.
		add_meta_box(
			PersonioPosition::get_instance()->get_name() . '-tours',
			__( 'Tours', 'personio-integration-light' ),
			array( $this, 'help_page_tours_box' ),
			get_current_screen(),
			'normal'
		);

		/**
		 * Add additional boxes for the help page.
		 */
		do_action( 'personio_integration_help_page' );
	}

	/**
	 * Show tasks the user could use.
	 *
	 * @return void
	 */
	public function help_page_tours_box(): void {
		// button to show import options as intro.
		$dialog_import = array(
			'title'   => __( 'How to change the import of positions?', 'personio-integration-light' ),
			'texts'   => array(
				'<p>' . __( 'Click on the button bellow to start a journey through the settings to import positions.', 'personio-integration-light' ) . '</p>',
			),
			'buttons' => array(
				array(
					'action'  => 'location.href="' . esc_url_raw( add_query_arg( array( 'import_intro' => 1 ), Helper::get_settings_url( 'personioPositions', 'import' ) ) ) . '";',
					'variant' => 'primary',
					'text'    => __( 'Start', 'personio-integration-light' ),
				),
				array(
					'action'  => 'closeDialog();',
					'variant' => 'secondary',
					'text'    => __( 'Cancel', 'personio-integration-light' ),
				),
			),
		);
		?>
		<p><a href="#" class="button button-primary easy-dialog-for-wordpress" data-dialog="<?php echo esc_attr( Helper::get_json( $dialog_import ) ); ?>"><?php echo esc_html__( 'How to change the import of positions?', 'personio-integration-light' ); ?></a></p>
																							<?php

																							// button to show template options as intro.
																							$dialog_templates = array(
																								'title'   => __( 'How to configure templates?', 'personio-integration-light' ),
																								'texts'   => array(
																									'<p>' . __( 'Click on the button bellow to start a journey through the settings for templates.', 'personio-integration-light' ) . '</p>',
																								),
																								'buttons' => array(
																									array(
																										'action'  => 'location.href="' . esc_url_raw( add_query_arg( array( 'template_intro' => 1 ), Helper::get_settings_url( 'personioPositions', 'templates' ) ) ) . '";',
																										'variant' => 'primary',
																										'text'    => __( 'Start', 'personio-integration-light' ),
																									),
																									array(
																										'action'  => 'closeDialog();',
																										'variant' => 'secondary',
																										'text'    => __( 'Cancel', 'personio-integration-light' ),
																									),
																								),
																							);
																							?>
		<p><a href="#" class="button button-primary easy-dialog-for-wordpress" data-dialog="<?php echo esc_attr( Helper::get_json( $dialog_templates ) ); ?>"><?php echo esc_html__( 'How to configure templates?', 'personio-integration-light' ); ?></a></p>
																							<?php

																							// button to show how to get the pro-version.
																							$false = false;
																							/**
																							 * Hide hint for Pro-plugin.
																							 *
																							 * @since 3.0.0 Available since 3.0.0
																							 *
																							 * @param bool $false Set true to hide the hint.
																							 * @noinspection PhpConditionAlreadyCheckedInspection
																							 */
																							if ( ! apply_filters( 'personio_integration_hide_pro_hints', $false ) ) {
																								$dialog_templates = array(
																									'title'   => __( 'How to get the Pro-version?', 'personio-integration-light' ),
																									'texts'   => array(
																										/* translators: %1$s will be replaced by the Pro-plugin-URL */
																										'<p>' . \sprintf( __( 'If you want to use the Pro-version of our plugin, check out <a href="%1$s" target="_blank">our website%2$s</a> and fill out the order form there.', 'personio-integration-light' ), esc_url( Helper::get_pro_url() ), Helper::get_a11n_window_hint() ) . '</p>',
																									),
																									'buttons' => array(
																										array(
																											'action'  => 'closeDialog();',
																											'variant' => 'primary',
																											'text'    => __( 'OK', 'personio-integration-light' ),
																										),
																									),
																								);
																								?>
			<p><a href="#" class="button button-primary easy-dialog-for-wordpress" data-dialog="<?php echo esc_attr( Helper::get_json( $dialog_templates ) ); ?>"><?php echo esc_html__( 'How to get the Pro-version?', 'personio-integration-light' ); ?></a></p>
																								<?php
																							}

																							/**
																							 * Add additional helper tasks via hook.
																							 *
																							 * @since 3.0.0 Available since 3.0.0.
																							 */
																							do_action( 'personio_integration_help_tours' );
	}

	/**
	 * Show links for help and more information.
	 *
	 * @return void
	 */
	public function help_page_link_box(): void {
		?>
		<p>
			<?php
			echo wp_kses_post( __( 'Click on the <a href="#" id="personio-open-help">help button</a> top right in this site. You will find multiple help texts for this plugin.', 'personio-integration-light' ) );
			?>
		</p>
		<p>
			<?php
			/* translators: %1$s will be replaced by the support-forum-URL. */
			echo wp_kses_post( \sprintf( __( 'If you have any questions, do not hesitate to ask them in our <a href="%1$s" target="_blank">forum%2$s</a>.', 'personio-integration-light' ), esc_url( Helper::get_plugin_support_url() ), Helper::get_a11n_window_hint() ) );
			?>
		</p>
		<p>
			<?php
			/* translators: %1$s and %2$s will be replaced by external URLs, %3$s will be replaced by the window-hint. */
			echo wp_kses_post( \sprintf( __( 'Check out our repository on <a href="%1$s" target="_blank">GitHub</a>. There you will also find <a href="%2$s" target="_blank">some documentation%3$s</a>.', 'personio-integration-light' ), esc_url( 'https://github.com/threadi/wp-personio-integration-light' ), esc_url( Helper::get_github_documentation_link() ), Helper::get_a11n_window_hint() ) );
			?>
			</p>
		<?php
	}

	/**
	 * Export log as CSV.
	 *
	 * @return void
	 * @noinspection PhpNoReturnAttributeCanBeAddedInspection
	 */
	public function export_log(): void {
		// check the nonce.
		check_admin_referer( 'personio-integration-log-export', 'nonce' );

		// bail if capability is missing.
		if ( ! current_user_can( Settings::get_instance()->get_settings_object()->get_capability() ) ) {
			return;
		}

		// get entries.
		$log     = Log::get_instance();
		$entries = $log->get_entries();

		// create the filename for JSON-download-file.
		$filename = gmdate( 'YmdHi' ) . '_' . get_option( 'blogname' ) . '_Personio_Integration_Light_Logs.csv';
		/**
		 * Filter the filename for CSV-download.
		 *
		 * @since 3.0.0 Available since 3.0.0.
		 *
		 * @param string $filename The generated filename for CSV-download.
		 */
		$filename = apply_filters( 'personio_integration_log_export_filename', $filename );

		// set the header for response as CSV-download.
		header( 'Content-Type: text/csv' );
		header( 'Content-Disposition: attachment; filename=' . sanitize_file_name( $filename ) );

		// generate CSV-output.
		$fp = fopen( 'php://output', 'w' );

		// bail if the file could not be opened.
		if ( ! $fp ) {
			exit;
		}

		// bail if no entries are available.
		if ( empty( $entries ) ) {
			fclose( $fp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			exit;
		}

		// get the header.
		$head_row = reset( $entries );

		// add the header.
		fputcsv( $fp, array_keys( (array) $head_row ) );

		// add the entries.
		foreach ( $entries as $data ) {
			fputcsv(
				$fp,
				array_map(
					static function ( $value ) {
						$value = (string) $value;

						// prefix values Excel would evaluate as a formula.
						return preg_match( '/^[=+\-@\t\r]/', $value ) ? "'" . $value : $value;
					},
					$data
				)
			);
		}

		// do nothing more.
		exit;
	}

	/**
	 * Empty the log per request.
	 *
	 * @return void
	 * @noinspection PhpNoReturnAttributeCanBeAddedInspection
	 */
	public function empty_log(): void {
		global $wpdb;

		// check nonce.
		check_admin_referer( 'personio-integration-log-empty', 'nonce' );

		// bail if capability is missing.
		if ( ! current_user_can( Settings::get_instance()->get_settings_object()->get_capability() ) ) {
			return;
		}

		// empty the table.
		$wpdb->query( 'TRUNCATE TABLE `' . $wpdb->prefix . 'personio_import_logs`' );

		// redirect user.
		wp_safe_redirect( wp_get_referer() );
		exit;
	}

	/**
	 * Show hint for applications on the application page which are usable with Pro-plugin.
	 *
	 * @return void
	 */
	public function show_application_hint(): void {
		// output.
		?>
			<div class="wrap">
				<h1 class="wp-heading-inline"><?php echo esc_html__( 'Applications for your positions', 'personio-integration-light' ); ?></h1>
				<?php
					/* translators: %1$s will be replaced with the plugin pro-name */
					echo wp_kses_post( $this->get_pro_hint( __( 'Collect and manage applications for your positions at this point with %1$s', 'personio-integration-light' ) ) );
				?>
			</div>
		<?php
	}

	/**
	 * Show a warning, if the website is using an old PHP version.
	 *
	 * @return void
	 */
	public function check_php(): void {
		// get transients object.
		$transients_obj = Transients::get_instance();

		// bail if setup has not been run yet.
		if ( ! Setup::get_instance()->is_completed() ) {
			$transients_obj->delete_transient( $transients_obj->get_transient_by_name( 'personio_integration_light_php_hint' ) );
			return;
		}

		// bail if WordPress is in developer mode.
		if ( Helper::is_development_mode_active() ) {
			$transients_obj->delete_transient( $transients_obj->get_transient_by_name( 'personio_integration_light_php_hint' ) );
			return;
		}

		// bail if PHP >= 8.3 is used.
		if ( PHP_VERSION_ID >= 80300 ) { // @phpstan-ignore greaterOrEqual.alwaysTrue
			$transients_obj->delete_transient( $transients_obj->get_transient_by_name( 'personio_integration_light_php_hint' ) );
			return;
		}

		// show hint for the necessary configuration to restrict access to application files.
		$transient_obj = Transients::get_instance()->add(); // @phpstan-ignore deadCode.unreachable
		$transient_obj->set_type( 'error' );
		$transient_obj->set_name( 'personio_integration_light_php_hint' );
		$transient_obj->set_dismissible_days( 90 );
		$transient_obj->set_message( '<strong>' . __( 'Your website is using an outdated PHP-version!', 'personio-integration-light' ) . '</strong><br>' . __( 'Future versions of <i>Personio Integration Light</i> will no longer be compatible with PHP 8.2 or older. These versions <a href="https://www.php.net/supported-versions.php" target="_blank">have been outdated</a> since December 2026. To continue using the plugins new features, please update your PHP version.', 'personio-integration-light' ) . '<br>' . __( 'Talk to your hosters support team about this.', 'personio-integration-light' ) );
		$transient_obj->save();
	}

	/**
	 * Set the base configuration for each transient.
	 *
	 * @return void
	 */
	public function configure_transients(): void {
		$transients_obj = Transients::get_instance();
		$transients_obj->set_slug( 'pi' );
		$transients_obj->set_capability( 'manage_' . PersonioPosition::get_instance()->get_name() );
		$transients_obj->set_template( 'grouped.php' );
		$transients_obj->set_display_method( 'grouped' );
		$transients_obj->set_url( Helper::get_plugin_url() . '/app/Dependencies/easyTransientsForWordPress/' );
		$transients_obj->set_path( Helper::get_plugin_path() . '/app/Dependencies/easyTransientsForWordPress/' );
		$transients_obj->set_vendor_path( Helper::get_plugin_path() . 'vendor/' );
		$transients_obj->set_translations(
			array(
				/* translators: %1$d will be replaced by the days this message will be hidden. */
				'hide_message' => __( 'Hide this message for %1$d days.', 'personio-integration-light' ),
				'dismiss'      => __( 'Dismiss', 'personio-integration-light' ),
			)
		);
		$transients_obj->init();
	}

	/**
	 * Show a hint for Pro in the extension table.
	 *
	 * @return void
	 */
	public function add_extension_table_buttons(): void {
		$false = false;
		/**
		 * Hide the additional buttons for reviews or pro-version.
		 *
		 * @since 3.0.0 Available since 3.0.0
		 *
		 * @param bool $false Set true to hide the buttons.
		 * @noinspection PhpConditionAlreadyCheckedInspection
		 */
		if ( apply_filters( 'personio_integration_hide_pro_hints', $false ) ) {
			return;
		}

		// show the hint for Pro plugin.
		echo '<a href="' . esc_url( Helper::get_pro_url() ) . '" class="page-title-action" target="_blank">' . esc_html__( 'Use more than 60 extensions in Personio Integration Pro', 'personio-integration-light' ) . '</a>';
	}

	/**
	 * Check the language and show a hint if we have no translations for it.
	 *
	 * @return void
	 */
	public function check_language(): void {
		// get the object for transients.
		$transients_obj = Transients::get_instance();

		// bail if the language is Englisch or the Personio URL is not set.
		if ( get_locale() === 'en_US' || get_user_locale() === 'en_US' || ! Helper::is_personio_url_set() ) {
			$transients_obj->get_transient_by_name( 'personio_integration_light_translatable' )->delete();
			return;
		}

		// bail if 'Provides recruiting handling for Personio.' is translated.
		if ( __( 'Provides recruiting handling for Personio.', 'personio-integration-light' ) !== 'Provides recruiting handling for Personio.' ) {
			$transients_obj->get_transient_by_name( 'personio_integration_light_translatable' )->delete();
			return;
		}

		// show hint that the plugin could be translated in the actually used language.
		$transient_obj = $transients_obj->add();
		$transient_obj->set_type( 'hint' );
		$transient_obj->set_name( 'personio_integration_light_translatable' );
		$transient_obj->set_dismissible_days( 180 );
		/* translators: URLs will replace %1$s and %2$s. */
		$transient_obj->set_message( \sprintf( __( '<strong>You are using a language in your WordPress that has not yet been translated for the plugin "Personio Integration Light".</strong> You are welcome to help by providing translations for your language <a href="%1$s" target="_blank">here</a>. If you have any questions, please feel free to contact us <a href="%2$s" target="_blank">in the support forum</a>.', 'personio-integration-light' ), 'https://translate.wordpress.org/projects/wp-plugins/personio-integration-light/', Helper::get_plugin_support_url() ) );
		$transient_obj->save();
	}

	/**
	 * Show the hint that the encryption key has changed and how to get the values back.
	 *
	 * The values encrypted with the former key are not deleted: restoring the former key makes them readable
	 * again. Entering them again and restoring the former key afterward would make the new values unreadable,
	 * so the hint names both ways and that only one of them should be used.
	 *
	 * @return void
	 */
	private function add_crypt_key_lost_hint(): void {
		// get the crypt object.
		$crypt_obj = Crypt::get_instance();

		// bail if the credentials are set via constants: they are not encrypted, and the access token is requested again.
		// Hint: do not read the encrypted options here, as their decryption would report this error again.
		if ( \PersonioIntegrationLight\PersonioIntegration\Api::get_instance()->has_credentials_in_constants() ) {
			return;
		}

		// collect the message.
		$message  = '<strong>' . esc_html__( 'Personio Integration Light: the encryption key of this website has changed.', 'personio-integration-light' ) . '</strong> ';
		$message .= esc_html__( 'This usually happens after moving the website, a deployment or restoring a backup, which replaced the wp-config.php. The saved credentials for the Personio API v2 cannot be read with the new key. Choose one of these ways:', 'personio-integration-light' );
		$message .= '<ol>';
		/* translators: %1$s will be replaced by a line of code. */
		$message .= '<li>' . wp_kses_post( \sprintf( __( 'If you have a backup of your former wp-config.php, restore the line %1$s from it. The saved values are readable again.', 'personio-integration-light' ), '<code>define( \'' . esc_html( $crypt_obj->get_key_constant() ) . '\', … );</code>' ) ) . '</li>';
		/* translators: %1$s will be replaced by a URL. */
		$message .= '<li>' . wp_kses_post( \sprintf( __( 'Otherwise enter the credentials <a href="%1$s">in the settings</a> again. Do not restore the former line afterward: the newly entered values could not be read then.', 'personio-integration-light' ), esc_url( Helper::get_settings_url() ) ) ) . '</li>';
		$message .= '</ol>';

		// add the hint to prevent this in the future.
		$message .= '<p>' . esc_html__( 'Tip: keep the line with the key when you move the website, or set the credentials as constants. See also the Site Health of WordPress.', 'personio-integration-light' ) . '</p>';

		// save the hint.
		$transient_obj = Transients::get_instance()->add();
		$transient_obj->set_name( 'personio_integration_light_crypt_key_lost' );
		$transient_obj->set_type( 'error' );
		$transient_obj->set_dismissible_days( 30 );
		$transient_obj->set_message( $message );
		$transient_obj->save();
	}

	/**
	 * Save any error from the crypt library.
	 *
	 * @param string              $code    The error code.
	 * @param string              $message The message.
	 * @param array<string,mixed> $data    The data.
	 *
	 * @return void
	 */
	public function save_crypt_error( string $code, string $message, array $data ): void {
		// tell the user if the key is gone or changed: the values encrypted with the former key cannot be read.
		if ( \in_array( $code, array( 'key_missing', 'key_changed', 'key_mismatch' ), true ) ) {
			$this->add_crypt_key_lost_hint();
		}

		// tell the user if the key exists, but cannot be loaded right now (e.g. the Secrets API is not reachable).
		if ( 'key_unavailable' === $code ) {
			$transient_obj = Transients::get_instance()->add();
			$transient_obj->set_name( 'personio_integration_light_crypt_key_unavailable' );
			$transient_obj->set_type( 'error' );
			$transient_obj->set_message(
				'<strong>' . esc_html__( 'Personio Integration Light: the encryption key of this website cannot be loaded at the moment.', 'personio-integration-light' ) . '</strong> '
				. esc_html__( 'Nothing is encrypted or decrypted until it is available again, so the import via API v2 does not work. Check the Site Health of WordPress and the configuration of your hosting.', 'personio-integration-light' )
			);
			$transient_obj->save();
		}

		// log the same error for the same value only once per hour: some of them are reported on every request.
		$context      = isset( $data['context'] ) && \is_string( $data['context'] ) ? $data['context'] : '';
		$throttle_key = 'personio_integration_light_crypt_error_' . md5( $code . '|' . $context );
		if ( false !== get_transient( $throttle_key ) ) {
			return;
		}
		set_transient( $throttle_key, 1, HOUR_IN_SECONDS );

		// collect the data for the log entry.
		$log_entry = array(
			__( 'Error Code', 'personio-integration-light' ) => '<code>' . $code . '</code>',
			__( 'Message', 'personio-integration-light' ) => '<code>' . $message . '</code>',
			__( 'Data', 'personio-integration-light' )    => '<code>' . Helper::get_json( $data ) . '</code>',
		);

		// add the context of the value, if the error has one: it shows which value is affected.
		if ( ! empty( $data['context'] ) && \is_string( $data['context'] ) ) {
			$log_entry[ __( 'Context', 'personio-integration-light' ) ] = '<code>' . esc_html( $data['context'] ) . '</code>';
		}

		// log the data.
		Log::get_instance()->add(
			'<strong>' . __( 'Error in encryption:', 'personio-integration-light' ) . '</strong><br>' . wp_kses_post(
				implode(
					'<br>',
					array_map(
						static fn( $key, $value ) => "$key: $value",
						array_keys( $log_entry ),
						$log_entry
					)
				)
			),
			'error',
			'system'
		);
	}

	/**
	 * Collect errors from settings library.
	 *
	 * @return void
	 */
	public function get_setting_errors(): void {
		// get the settings object.
		$settings_obj = Settings::get_instance()->get_settings_object();

		// bail if no errors occurred.
		if ( ! method_exists( $settings_obj, 'has_errors' ) || ! $settings_obj->has_errors() ) { // @phpstan-ignore function.alreadyNarrowedType
			return;
		}

		// get the errors.
		$errors = $settings_obj->get_errors();

		// bail if errors are not set.
		if ( ! $errors instanceof WP_Error ) {
			return;
		}

		// bail if exactly these errors have already been logged in the last day (this runs on every admin request).
		$hash = md5( (string) wp_json_encode( $errors->errors ) );
		if ( get_transient( 'personio_integration_settings_errors_logged' ) === $hash ) {
			return;
		}
		set_transient( 'personio_integration_settings_errors_logged', $hash, DAY_IN_SECONDS );

		// log these errors.
		foreach ( $errors->errors as $key => $errors ) {
			Log::get_instance()->add( __( 'Error in plugin settings:', 'personio-integration-light' ) . ' <em>' . esc_html( $key ) . '</em>: ' . esc_html( implode( ' ', $errors ) ), 'error', 'system' );
		}
	}

	/**
	 * Mark errors in log in menu.
	 *
	 * @return void
	 */
	public function mark_errors_in_menu(): void {
		global $menu, $submenu;

		// bail if user has no capability to change settings.
		if ( ! current_user_can( Settings::get_instance()->get_settings_object()->get_capability() ) ) {
			return;
		}

		// bail if setting is disabled.
		if ( 1 !== absint( get_option( 'personio_integration_light_enable_log_error_count' ) ) ) {
			return;
		}

		// get the count of errors.
		$error_count = absint( get_option( 'personio_integration_light_log_error_count' ) );

		// define the main menu slug.
		$menu_slug = 'edit.php?post_type=' . PersonioPosition::get_instance()->get_name();

		// bail if no errors are given or our submenu is missing.
		if ( $error_count < 1 || ! isset( $submenu[ $menu_slug ] ) ) {
			return;
		}

		// change the main menu item.
		foreach ( $menu as $key => $item ) {
			if ( isset( $item[2] ) && $item[2] === $menu_slug ) {
				$menu[ $key ][0] .= ' <span class="update-plugins"><span class="update-count">!</span></span>';
			}
		}

		// change the settings menu item.
		foreach ( $submenu[ $menu_slug ] as $key => $item ) {
			if ( 'personioPositions' === $item[2] ) {
				$submenu[ $menu_slug ][ $key ][0] .= ' <span class="update-plugins"><span class="update-count">!</span></span>';
			}
		}
	}

	/**
	 * Reset the error marker.
	 *
	 * @return void
	 */
	public function reset_error_marker_by_request(): void {
		// check nonce.
		check_admin_referer( 'personio-integration-log-reset-marker', 'nonce' );

		// bail if capability is missing.
		if ( ! current_user_can( Settings::get_instance()->get_settings_object()->get_capability() ) ) {
			return;
		}

		// reset the marker.
		update_option( 'personio_integration_light_log_error_count', 0 );

		// redirect user.
		wp_safe_redirect( wp_get_referer() );
		exit;
	}
}
