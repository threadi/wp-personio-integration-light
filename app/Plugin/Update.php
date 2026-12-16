<?php
/**
 * File for handling updates of this plugin.
 *
 * @package personio-integration-light
 */

namespace PersonioIntegrationLight\Plugin;

// prevent direct access.
\defined( 'ABSPATH' ) || exit;

use PersonioIntegrationLight\Helper;
use PersonioIntegrationLight\Log;
use PersonioIntegrationLight\PersonioIntegration\Api;
use PersonioIntegrationLight\PersonioIntegration\Extensions;
use PersonioIntegrationLight\PersonioIntegration\Imports\Xml;
use PersonioIntegrationLight\PersonioIntegration\Positions;
use PersonioIntegrationLight\PersonioIntegration\Widgets;

/**
 * Helper-function for updates of this plugin.
 */
class Update {
	/**
	 * Instance of this object.
	 *
	 * @var ?Update
	 */
	private static ?Update $instance = null;

	/**
	 * Constructor for this object.
	 */
	private function __construct() {}

	/**
	 * Prevent cloning of this object.
	 *
	 * @return void
	 */
	private function __clone() { }

	/**
	 * Return the instance of this Singleton object.
	 */
	public static function get_instance(): Update {
		if ( \is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Initialize the Updater.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'init', array( $this, 'check_db' ), 5 );
		add_action( 'init', array( $this, 'run' ) );
	}

	/**
	 * Run check for updates.
	 *
	 * @return void
	 */
	public function run(): void {
		// get installed plugin-version (version of the actual files in this plugin).
		$installed_plugin_version = WP_PERSONIO_INTEGRATION_VERSION;

		// get db-version (version, which was last installed).
		$db_plugin_version = get_option( 'personioIntegrationVersion', '1.0.0' );

		// bail if we are in development-mode.
		if ( Helper::is_development_mode_active() ) {
			return;
		}

		// bail if no update is necessary.
		if ( ! version_compare( $installed_plugin_version, $db_plugin_version, '>' ) ) {
			return;
		}

		// get the lock for the update to prevent parallel runs.
		$lock_token = Lock::acquire( 'personio_integration_update_running', 5 * MINUTE_IN_SECONDS );

		// bail if another process is running the update.
		if ( 0 === $lock_token ) {
			return;
		}

		// get the db-version again, as another process could have run the update in the meantime.
		$db_plugin_version = get_option( 'personioIntegrationVersion', '1.0.0' );

		// bail if no update is necessary anymore.
		if ( ! version_compare( $installed_plugin_version, $db_plugin_version, '>' ) ) {
			Lock::release( 'personio_integration_update_running', $lock_token );
			return;
		}

		if ( ! \defined( 'PERSONIO_INTEGRATION_UPDATE_RUNNING' ) ) {
			\define( 'PERSONIO_INTEGRATION_UPDATE_RUNNING', 1 );
		}

		try {
			if ( version_compare( $db_plugin_version, '3.0.0', '<' ) ) {
				$this->version300();
			}
			if ( version_compare( $db_plugin_version, '3.1.0', '<' ) ) {
				$this->version310();
			}
			if ( version_compare( $db_plugin_version, '3.2.0', '<' ) ) {
				$this->version320();
			}
			if ( version_compare( $db_plugin_version, '4.0.0', '<' ) ) {
				$this->version400();
			}
			if ( version_compare( $db_plugin_version, '5.0.0', '<' ) ) {
				$this->version500();
			}
			if ( version_compare( $db_plugin_version, '5.5.3', '<' ) ) {
				$this->version553();
			}
			if ( version_compare( $db_plugin_version, '5.6.1', '<' ) ) {
				$this->version561();
			}
			if ( version_compare( $db_plugin_version, '6.1.0', '<' ) ) {
				$this->version610();
			}

			// move encrypted values to the format of the crypt library in use (since its version 4.3.0).
			$this->reencrypt_values_once();
		} catch ( \Throwable $e ) {
			// log the error.
			/* translators: %1$s will be replaced by the error message. */
			Log::get_instance()->add( \sprintf( __( 'Error during update of Personio Integration Light: %1$s', 'personio-integration-light' ), '<code>' . esc_html( $e->getMessage() ) . '</code>' ), 'error', 'system' );

			// do not release the lock: it expires after 5 minutes, so the update is retried then and not on every request.
			return;
		}

		// save the new plugin-version in the DB.
		if ( update_option( 'personioIntegrationVersion', $installed_plugin_version ) || get_option( 'personioIntegrationVersion' ) === $installed_plugin_version ) {
			// log that this update has been run.
			/* translators: %1$s and %2$s are replaced by the old and new version. */
			Log::get_instance()->add( \sprintf( __( 'Personio Integration Light has been updated from %1$s to %2$s.', 'personio-integration-light' ), $db_plugin_version, $installed_plugin_version ), 'info', 'system' );
		} else {
			/* translators: %1$s will be replaced by the version. */
			Log::get_instance()->add( \sprintf( __( 'The new version %1$s of Personio Integration Light could not be saved in the database.', 'personio-integration-light' ), $installed_plugin_version ), 'error', 'system' );
		}

		// refresh permalinks.
		update_option( 'personio_integration_update_slugs', 1 );

		// release the lock.
		Lock::release( 'personio_integration_update_running', $lock_token );
	}

	/**
	 * Check the DB-version to run the table installation if necessary.
	 *
	 * @return void
	 */
	public function check_db(): void {
		if ( WP_PERSONIO_INTEGRATION_VERSION !== get_option( 'personio_integration_db_version', '' ) ) {
			Init::get_instance()->install_db_tables();
			update_option( 'personio_integration_db_version', WP_PERSONIO_INTEGRATION_VERSION );
		}
	}

	/**
	 * To run on an update to version 3.0.0 or newer.
	 *
	 * @return void
	 */
	private function version300(): void {
		// get extensions.
		Extensions::get_instance()->init();

		// delete an old wrong-named interval.
		wp_clear_scheduled_hook( 'personio_integration_schudule_events' );

		// delete old transients.
		$old_transients = array(
			'personio_integration_elementor',
			'personio_integration_divi',
			'personio_integration_wpbakery',
			'personio_integration_beaver',
			'personio_integration_siteorigin',
			'personio_integration_themify',
			'personio_integration_avada',
		);
		foreach ( $old_transients as $transient ) {
			delete_transient( $transient );
		}

		// initialize the settings.
		Settings::get_instance()->get_settings_object()->activation();

		// create our schedules.
		Schedules::get_instance()->create_schedules();

		// if Personio-URL is set, set setup and intro to complete.
		if ( Helper::is_personio_url_set() ) {
			$this->mark_setup_as_completed();
			Intro::get_instance()->set_closed();
		}
	}

	/**
	 * Mark our setup as completed.
	 *
	 * Hint: Setup::set_completed() could not be used here, as it is only usable in REST requests
	 * and sends a JSON-response.
	 *
	 * @return void
	 */
	private function mark_setup_as_completed(): void {
		// get the list of completed setups.
		$completed = get_option( 'esfw_completed' );

		// use the old setup option if the new one is not set.
		if ( empty( $completed ) ) {
			$completed = get_option( 'wp_easy_setup_completed' );
		}

		// if it is not an array, create one.
		if ( ! \is_array( $completed ) ) {
			$completed = array();
		}

		// get our setup name.
		$setup_name = Setup::get_instance()->get_setup_name();

		// bail if our setup is already marked as completed.
		if ( \in_array( $setup_name, $completed, true ) ) {
			return;
		}

		// add our setup.
		$completed[] = $setup_name;

		// save the list.
		update_option( 'esfw_completed', $completed );
	}

	/**
	 * To run on an update to version 3.1.0 or newer.
	 *
	 * @return void
	 */
	private function version310(): void {
		// update db tables.
		Init::get_instance()->install_db_tables();
	}

	/**
	 * To run on an update to version 3.2.0 or newer.
	 *
	 * @return void
	 */
	private function version320(): void {
		// enable the new help functions, if not already set.
		if ( ! get_option( 'personioIntegrationShowHelp' ) ) {
			update_option( 'personioIntegrationShowHelp', 1 );
		}
	}

	/**
	 * To run on an update to version 4.0.0 or newer.
	 *
	 * @return void
	 */
	private function version400(): void {
		// get the actual value for the setup and save it in the new field, if not already set.
		if ( ! get_option( 'esfw_completed' ) ) {
			update_option( 'esfw_completed', get_option( 'wp_easy_setup_completed' ) );
		}

		// clean the setup completed from multiple entries.
		$setup_completed = get_option( 'esfw_completed' );
		if ( \is_array( $setup_completed ) ) {
			$setup_completed_new = array();
			foreach ( $setup_completed as $config_name ) {
				if ( \in_array( $config_name, $setup_completed_new, true ) ) {
					continue;
				}
				$setup_completed_new[] = $config_name;
			}
			update_option( 'esfw_completed', $setup_completed_new );
		}

		// delete old setup options (except the main config as other plugins might use it).
		delete_option( 'wp_easy_setup_max_steps' );
		delete_option( 'wp_easy_setup_step' );
		delete_option( 'wp_easy_setup_step_label' );
		delete_option( 'wp_easy_setup_running' );
	}

	/**
	 * To run on an update to version 5.0.0 or newer.
	 *
	 * @return void
	 */
	private function version500(): void {
		// enable the Import XML extension.
		Xml::get_instance()->set_enabled();

		// re-initiate each schedule to set the new intervals.
		Schedules::get_instance()->delete_all();
		Schedules::get_instance()->create_schedules();

		// enable new extensions.
		update_option( 'personioIntegrationPersonioAccountsStatus', 1 );

		// show hint to re-import positions.
		Positions::get_instance()->trigger_reimport_hint();

		// enable all widgets.
		foreach ( Widgets::get_instance()->get_widgets_as_objects() as $widget_obj ) {
			$widget_obj->set_enabled();
		}
	}

	/**
	 * To run on an update to version 5.5.3 or newer.
	 *
	 * @return void
	 */
	private function version553(): void {
		Init::get_instance()->install_db_tables();
	}

	/**
	 * To run on an update to version 5.6.1 or newer.
	 *
	 * @return void
	 */
	private function version561(): void {
		if ( 'weekly' === get_option( 'personio_integration_email_interval_report' ) ) {
			update_option( 'personio_integration_email_interval_report', '' );
		}
	}

	/**
	 * To run on an update to version 6.1.0 or newer.
	 *
	 * @return void
	 */
	private function version610(): void {
		$this->bind_encrypted_values_to_context();
	}

	/**
	 * Move the encrypted values of this plugin to the format of the crypt library in use.
	 *
	 * Since version 4.3.0, the library writes every value with a header, which names its format and its key. Values
	 * of older versions stay readable, but only values in the new format tell which key they belong to - e.g. after
	 * the key got lost. This runs only once, as soon as the library supports it, also if the update routine is run
	 * for multiple versions.
	 *
	 * @return void
	 */
	private function reencrypt_values_once(): void {
		// bail if this has been done already.
		if ( 1 === absint( get_option( 'personio_integration_crypt_values_reencrypted' ) ) ) {
			return;
		}

		// get the crypt object.
		$crypt = Crypt::get_instance();

		// bail if the library does not support it (yet).
		if ( ! $crypt->is_key_rotation_supported() ) {
			return;
		}

		// move the values.
		$result = $crypt->reencrypt_values();

		// bail if a value could not be moved: it stays readable, and this is tried again with the next update.
		if ( ! empty( $result['failed'] ) ) {
			/* translators: %1$s will be replaced by a list of names. */
			Log::get_instance()->add( \sprintf( __( 'These encrypted values could not be moved to the current format: %1$s. They stay readable as they are.', 'personio-integration-light' ), '<code>' . esc_html( implode( ', ', $result['failed'] ) ) . '</code>' ), 'error', 'system' );
			return;
		}

		// mark this as done.
		update_option( 'personio_integration_crypt_values_reencrypted', 1 );
	}

	/**
	 * Bind the encrypted values to their context.
	 *
	 * Encrypted settings could only be decrypted with their name as context from now on. Existing values are
	 * decrypted without context and saved again with context. The access token is removed, a new one will be
	 * requested with the next usage of the API.
	 *
	 * This is done only once, also if the update routine is run for multiple versions.
	 *
	 * @return void
	 */
	private function bind_encrypted_values_to_context(): void {
		// bail if this has been done already.
		if ( 1 === absint( get_option( 'personio_integration_crypt_context_bound' ) ) ) {
			return;
		}

		// remove the access token, as it is encrypted without context.
		delete_transient( Api::ACCESS_TOKEN_TRANSIENT );

		// get our crypt object.
		$crypt = Crypt::get_instance();

		// take the check for API support out of the way: the API secret is not changed here.
		$api_obj        = Api::get_instance();
		$check_priority = has_action( 'update_option_personioIntegrationApiSecret', array( $api_obj, 'check_for_api_support' ) );
		if ( false !== $check_priority ) {
			remove_action( 'update_option_personioIntegrationApiSecret', array( $api_obj, 'check_for_api_support' ), $check_priority );
		}

		// names of the encrypted settings. The name is also the context of each value.
		$names = array( 'personioIntegrationClientId', 'personioIntegrationApiSecret' );

		foreach ( $names as $name ) {
			// get the callbacks of the setting, if it is registered already.
			$setting = Settings::get_instance()->get_settings_object()->get_setting( $name );
			$read    = false !== $setting && $setting->has_read_callback() ? $setting->get_read_callback() : null;
			$save    = false !== $setting && $setting->has_save_callback() ? $setting->get_save_callback() : null;

			// take them out of the way, if they are hooked.
			$read_priority = null !== $read ? has_filter( 'option_' . $name, $read ) : false;
			$save_priority = null !== $save ? has_filter( 'pre_update_option_' . $name, $save ) : false;
			if ( null !== $read && false !== $read_priority ) {
				remove_filter( 'option_' . $name, $read, $read_priority );
			}
			if ( null !== $save && false !== $save_priority ) {
				remove_filter( 'pre_update_option_' . $name, $save, $save_priority );
			}

			// get the stored value.
			$raw = get_option( $name );

			$false = false;
			/**
			 * Do not decrypt a given value if requested.
			 *
			 * @since 5.0.0 Available since 5.0.0.
			 *
			 * @param bool $false Return true to prevent decrypting.
			 * @param string $value The requested value.
			 *
			 * @noinspection PhpConditionAlreadyCheckedInspection
			 */
			$is_plain = ! \is_string( $raw ) || '' === $raw || apply_filters( 'personio_integration_light_do_not_decrypt', $false, $raw );

			// decrypt the stored value without context and encrypt it with context.
			$plain = $is_plain ? '' : $crypt->decrypt( $raw );
			if ( '' !== $plain ) {
				$encrypted = $crypt->encrypt( $plain, $name );
				if ( '' !== $encrypted ) {
					update_option( $name, $encrypted );
				}
			}

			// put the callbacks back.
			if ( null !== $read && false !== $read_priority ) {
				add_filter( 'option_' . $name, $read, $read_priority );
			}
			if ( null !== $save && false !== $save_priority ) {
				add_filter( 'pre_update_option_' . $name, $save, $save_priority, 3 );
			}
		}

		// put the check for API support back.
		if ( false !== $check_priority ) {
			add_action( 'update_option_personioIntegrationApiSecret', array( $api_obj, 'check_for_api_support' ), $check_priority, 2 );
		}

		// mark this as done.
		update_option( 'personio_integration_crypt_context_bound', 1 );
	}
}
