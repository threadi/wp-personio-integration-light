<?php
/**
 * File for manage any Personio API v2 tasks. This is not an extension but is used by some of them.
 *
 * Hint: API v2 from Personio is Beta and should not and could not be used on productive systems.
 *
 * @package personio-integration-light
 */

namespace PersonioIntegrationLight\PersonioIntegration;

// prevent direct access.
\defined( 'ABSPATH' ) || exit;

use easySettingsForWordPress\Fields\Password;
use easySettingsForWordPress\Fields\Text;
use easySettingsForWordPress\Page;
use easySettingsForWordPress\Section;
use easySettingsForWordPress\Tab;
use PersonioIntegrationLight\Helper;
use PersonioIntegrationLight\Log;
use PersonioIntegrationLight\Plugin\Admin\SettingsRead\GetDecryptValue;
use PersonioIntegrationLight\Plugin\Admin\SettingsSavings\SaveAsCryptValue;
use PersonioIntegrationLight\Plugin\Crypt;
use PersonioIntegrationLight\Plugin\Schedules\ApiAccessToken;
use PersonioIntegrationLight\Plugin\Settings;

/**
 * Object to manage any Personio API tasks.
 */
class Api {
	/**
	 * Name of the transient for the access token. It is also the context of its encrypted value.
	 *
	 * @var string
	 */
	public const ACCESS_TOKEN_TRANSIENT = 'personio_integration_api_token';

	/**
	 * Name of the constant for the client ID (e.g., in wp-config.php).
	 *
	 * @var string
	 */
	public const CLIENT_ID_CONSTANT = 'PERSONIO_INTEGRATION_LIGHT_CLIENT_ID';

	/**
	 * Name of the constant for the API secret (e.g., in wp-config.php).
	 *
	 * @var string
	 */
	public const API_SECRET_CONSTANT = 'PERSONIO_INTEGRATION_LIGHT_API_SECRET';

	/**
	 * Name of the option for the fingerprint of the credentials from constants.
	 *
	 * It contains only a hash of the credentials, never the credentials themselves.
	 *
	 * @var string
	 */
	public const CONSTANTS_FINGERPRINT_OPTION = 'personio_integration_light_api_constants_fingerprint';

	/**
	 * Instance of this object.
	 *
	 * @var ?Api
	 */
	private static ?Api $instance = null;

	/**
	 * Constructor for this object.
	 */
	public function __construct() {}

	/**
	 * Prevent cloning of this object.
	 *
	 * @return void
	 */
	private function __clone() {}

	/**
	 * Return the instance of this Singleton object.
	 */
	public static function get_instance(): Api {
		if ( \is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Initialize this object.
	 *
	 * @return void
	 */
	public function init(): void {
		// add settings.
		add_action( 'init', array( $this, 'add_the_settings' ), 20 );

		// use option hooks.
		add_action( 'update_option_personioIntegrationApiSecret', array( $this, 'check_for_api_support' ), 10, 2 );

		// react to added, changed or removed credentials in constants.
		add_action( 'wp_loaded', array( $this, 'sync_credentials_from_constants' ) );

		// show the source of the credentials in Site Health.
		add_filter( 'debug_information', array( $this, 'add_debug_info' ), 20 );

		// use our own hooks.
		add_filter( 'personio_integration_objects_with_db_tables', array( $this, 'add_table' ) );
		add_filter( 'personio_integration_log_categories', array( $this, 'add_log_category' ) );
		add_filter( 'personio_integration_schedules', array( $this, 'add_schedule' ) );
	}

	/**
	 * Add settings for API.
	 *
	 * @return void
	 */
	public function add_the_settings(): void {
		// get settings object.
		$settings_obj = Settings::get_instance()->get_settings_object();

		// get the main settings page.
		$main_settings_page = $settings_obj->get_page( 'personioPositions' );

		// bail if the page could not be loaded.
		if ( ! $main_settings_page instanceof Page ) {
			return;
		}

		// get the general tab.
		$general_tab = $main_settings_page->get_tab( 'personio_integration_basic' );

		// bail if the basic tab does not exist.
		if ( ! $general_tab instanceof Tab ) {
			return;
		}

		// create the section.
		$api_section = $general_tab->add_section( 'settings_section_api', 70 );
		$api_section->set_title( __( 'Settings for API v2', 'personio-integration-light' ) );
		$api_section->set_setting( $settings_obj );
		$api_section->set_callback( array( $this, 'show_api_settings_hint' ) );
		$api_section->set_hidden( ! \PersonioIntegrationLight\PersonioIntegration\Imports\Api::get_instance()->is_enabled() );

		// add the fields for the credentials only if they are not set via constants.
		// If they are registered, saving the settings would overwrite the stored secret with an empty value.
		if ( ! $this->has_credentials_in_constants() ) {
			$this->add_credential_settings( $settings_obj, $api_section );
		}

		// get the hidden section.
		$hidden = Settings::get_instance()->get_hidden_section();

		// bail if a hidden section does not exist.
		if ( ! $hidden instanceof Section ) {
			return;
		}

		// add setting.
		$setting = $settings_obj->add_setting( 'personioIntegrationEnableApiAccessToken' );
		$setting->set_section( $hidden );
		$setting->set_type( 'integer' );
		$setting->set_default( 0 );
	}

	/**
	 * Add the settings for client ID and API secret.
	 *
	 * @param \easySettingsForWordPress\Settings $settings_obj The settings object.
	 * @param Section                            $api_section  The section for the API settings.
	 *
	 * @return void
	 */
	private function add_credential_settings( \easySettingsForWordPress\Settings $settings_obj, Section $api_section ): void {
		// add setting.
		$setting = $settings_obj->add_setting( 'personioIntegrationClientId' );
		$setting->set_section( $api_section );
		$setting->set_show_in_rest( true );
		$setting->set_type( 'string' );
		$setting->set_default( '' );
		$setting->set_read_callback( GetDecryptValue::get_callback( $setting->get_name() ) );
		$setting->set_save_callback( SaveAsCryptValue::get_callback( $setting->get_name() ) );
		$setting->prevent_export( true );
		$field = new Text( $settings_obj );
		$field->set_title( __( 'Your Client-ID', 'personio-integration-light' ) );
		$field->set_readonly( ! Helper::is_personio_url_set() );
		$setting->set_field( $field );

		// add setting.
		$setting = $settings_obj->add_setting( 'personioIntegrationApiSecret' );
		$setting->set_section( $api_section );
		$setting->set_show_in_rest( true );
		$setting->set_type( 'string' );
		$setting->set_default( '' );
		$setting->set_read_callback( GetDecryptValue::get_callback( $setting->get_name() ) );
		$setting->set_save_callback( SaveAsCryptValue::get_callback( $setting->get_name() ) );
		$setting->prevent_export( true );
		$field = new Password( $settings_obj );
		$field->set_title( __( 'Access token', 'personio-integration-light' ) );
		$field->set_readonly( ! Helper::is_personio_url_set() );
		if ( method_exists( $field, 'set_delete_option ' ) ) { // @phpstan-ignore function.impossibleType
			$field->set_delete_option( true );
			$field->set_delete_option_label( __( 'Remove access token', 'personio-integration-light' ) );
		}
		$setting->set_field( $field );
	}

	/**
	 * Show hint why API credentials are necessary.
	 *
	 * @return void
	 */
	public function show_api_settings_hint(): void {
		// show only a hint if the credentials are set via constants.
		if ( $this->has_credentials_in_constants() ) {
			/* translators: %1$s and %2$s will be replaced by the names of the constants. */
			echo '<p>' . wp_kses_post( \sprintf( __( 'The credentials for the Personio API v2 are set via the constants <code>%1$s</code> and <code>%2$s</code>, e.g. in your <em>wp-config.php</em>. To change them, edit these constants.', 'personio-integration-light' ), self::CLIENT_ID_CONSTANT, self::API_SECRET_CONSTANT ) ) . '</p>';
			return;
		}

		// show a warning if a saved credential could not be decrypted (e.g. after the loss of the encryption key).
		$this->show_unreadable_credentials_hint();

		if ( empty( get_option( 'personioIntegrationLoginUrl' ) ) ) {
			/* translators: %1$s will be replaced by a URL. */
			echo '<p>' . wp_kses_post( \sprintf( __( 'You can find this information in your Personio account (opens in a new window) under Marketplace > Integrations. For more information, take a look at the <a href="%1$s">Personio documentation about API credentials</a>.', 'personio-integration-light' ), esc_url( Helper::get_personio_api_documentation_url() ) ) ) . '</p>';
			return;
		}

		/* translators: %1$s will be replaced by a URL. */
		echo '<p>' . wp_kses_post( \sprintf( __( 'You can find this information <a href="%1$s" target="_blank">in your Personio account (open in a new window)</a> under Marketplace > Integrations. For more information, take a look at the <a href="%2$s">Personio documentation about API credentials</a>.', 'personio-integration-light' ), esc_url( Personio_Accounts::get_instance()->get_personio_api_management_url() ), esc_url( Helper::get_personio_api_documentation_url() ) ) ) . '</p>';
	}

	/**
	 * Show a warning if a saved credential could not be decrypted.
	 *
	 * @return void
	 */
	private function show_unreadable_credentials_hint(): void {
		// read the credentials: the read callbacks remember the values, which could not be decrypted.
		get_option( 'personioIntegrationClientId' );
		get_option( 'personioIntegrationApiSecret' );

		// get the list of values, which could not be decrypted.
		$unreadable = array_intersect( array( 'personioIntegrationClientId', 'personioIntegrationApiSecret' ), array_keys( Crypt::get_instance()->get_unreadable_contexts() ) );

		// bail if all values could be read.
		if ( empty( $unreadable ) ) {
			return;
		}

		// show the hint.
		/* translators: %1$s will be replaced by a line of code. */
		echo '<div class="notice notice-error inline"><p><strong>' . esc_html__( 'The saved credentials cannot be read anymore.', 'personio-integration-light' ) . '</strong> ' . wp_kses_post( \sprintf( __( 'They have been encrypted with another key than the one of this website - usually after moving the website or replacing the wp-config.php. Either restore the line %1$s from a backup of your former wp-config.php, or enter the credentials again. Do only one of both: after entering them again, the former line would make the new values unreadable.', 'personio-integration-light' ), '<code>define( \'' . esc_html( Crypt::get_instance()->get_key_constant() ) . '\', … );</code>' ) ) . '</p></div>';
	}

	/**
	 * Return whether the credentials are prepared.
	 *
	 * @return bool
	 */
	public function is_credential_prepared(): bool {
		return '' !== $this->get_client_id() && '' !== $this->get_api_secret();
	}

	/**
	 * Return whether the credentials are set via constants (e.g., in wp-config.php).
	 *
	 * Both constants must be set and not empty. Otherwise, the credentials from the settings are used.
	 *
	 * @return bool
	 */
	public function has_credentials_in_constants(): bool {
		return '' !== $this->get_constant_value( self::CLIENT_ID_CONSTANT ) && '' !== $this->get_constant_value( self::API_SECRET_CONSTANT );
	}

	/**
	 * Return the client ID for the Personio API v2.
	 *
	 * The value from the constant has priority over the value from the settings.
	 *
	 * @return string
	 */
	public function get_client_id(): string {
		if ( $this->has_credentials_in_constants() ) {
			return $this->get_constant_value( self::CLIENT_ID_CONSTANT );
		}

		$client_id = get_option( 'personioIntegrationClientId' );
		return \is_string( $client_id ) ? $client_id : '';
	}

	/**
	 * Return the API secret for the Personio API v2.
	 *
	 * The value from the constant has priority over the value from the settings.
	 *
	 * @return string
	 */
	public function get_api_secret(): string {
		if ( $this->has_credentials_in_constants() ) {
			return $this->get_constant_value( self::API_SECRET_CONSTANT );
		}

		$api_secret = get_option( 'personioIntegrationApiSecret' );
		return \is_string( $api_secret ) ? $api_secret : '';
	}

	/**
	 * Return the trimmed string value of the given constant or an empty string if it is not set.
	 *
	 * @param string $name The name of the constant.
	 *
	 * @return string
	 */
	private function get_constant_value( string $name ): string {
		// bail if the constant is not set.
		if ( ! \defined( $name ) ) {
			return '';
		}

		// get the value.
		$value = \constant( $name );

		// bail if the value is not a string.
		if ( ! \is_string( $value ) ) {
			return '';
		}

		// return the trimmed value.
		return trim( $value );
	}

	/**
	 * Compare the credentials from constants with the last known ones and react to changes.
	 *
	 * Without constants, the access token is requested if the API secret is saved in the settings.
	 * With constants, this never happens, so we check here on each request whether the constants
	 * have been added, changed or removed. Only a hash of the credentials is saved for this.
	 *
	 * @return void
	 */
	public function sync_credentials_from_constants(): void {
		// get the fingerprint of the actual credentials from constants.
		$fingerprint = $this->has_credentials_in_constants() ? hash( 'sha256', $this->get_client_id() . '|' . $this->get_api_secret() ) : '';

		// get the last known fingerprint.
		$saved_fingerprint = get_option( self::CONSTANTS_FINGERPRINT_OPTION, false );

		// if the option does not exist and no constants are used, save it as an autoloaded option to prevent a DB query on each request.
		if ( false === $saved_fingerprint && '' === $fingerprint ) {
			add_option( self::CONSTANTS_FINGERPRINT_OPTION, '', '', true );
			return;
		}

		// bail if nothing has been changed.
		if ( $fingerprint === $saved_fingerprint ) {
			return;
		}

		// save the new state first, so this runs only once for each change.
		update_option( self::CONSTANTS_FINGERPRINT_OPTION, $fingerprint, true );

		// the access token belongs to the old credentials: revoke and remove it.
		$this->delete_access_token();
		delete_transient( self::ACCESS_TOKEN_TRANSIENT );

		// remove the header for the revoke request, so it does not affect other requests in this request.
		remove_filter( 'personio_integration_light_request_header', array( $this, 'set_api_request_header' ) );

		// get the schedule object.
		$schedule_obj = new ApiAccessToken();

		// if no credentials are usable anymore or the API import is not enabled, disable the schedule.
		if ( ! $this->is_credential_prepared() || ! \PersonioIntegrationLight\PersonioIntegration\Imports\Api::get_instance()->is_enabled() ) {
			$schedule_obj->delete();
			update_option( 'personioIntegrationEnableApiAccessToken', 0 );
			return;
		}

		// log this event.
		Log::get_instance()->add( '' !== $fingerprint ? __( 'The credentials for the Personio API v2 from constants have been changed. A new access token will be requested.', 'personio-integration-light' ) : __( 'The credentials for the Personio API v2 are no longer set via constants. The credentials from the settings will be used.', 'personio-integration-light' ), 'success', 'api' );

		// enable the schedule settings.
		update_option( 'personioIntegrationEnableApiAccessToken', 1 );

		// install the schedule to update the token daily.
		$schedule_obj->install();

		// get the access token.
		$this->get_access_token();

		// remove the header for the token request, so it does not affect other requests in this request (e.g., an import via cron).
		remove_filter( 'personio_integration_light_request_header', array( $this, 'set_api_request_header_for_bearer_update' ) );
	}

	/**
	 * Add the source of the API credentials to the Site Health debug information.
	 *
	 * The credentials themselves are never shown.
	 *
	 * @param array<string,mixed> $debug_information List of debug information for the actual project.
	 *
	 * @return array<string,mixed>
	 */
	public function add_debug_info( array $debug_information ): array {
		// get our section.
		$section = $debug_information['personio-integration-light'] ?? null;

		// bail if our section does not exist.
		if ( ! \is_array( $section ) || ! isset( $section['fields'] ) || ! \is_array( $section['fields'] ) ) {
			return $debug_information;
		}

		// get the source.
		$source = __( 'not set', 'personio-integration-light' );
		if ( $this->has_credentials_in_constants() ) {
			$source = __( 'constants', 'personio-integration-light' );
		} elseif ( $this->is_credential_prepared() ) {
			$source = __( 'settings', 'personio-integration-light' );
		}

		// add the entry.
		$section['fields']['personioIntegrationApiCredentialsSource'] = array(
			'label' => __( 'Source of API v2 credentials', 'personio-integration-light' ),
			'value' => $source,
		);

		// save the changed section.
		$debug_information['personio-integration-light'] = $section;

		// return the resulting list.
		return $debug_information;
	}

	/**
	 * Return the access token for the Personio API.
	 *
	 * If the token is not set, get it atm via API request.
	 *
	 * @return string
	 */
	public function get_access_token(): string {
		// bail if credentials are not set.
		if ( ! $this->is_credential_prepared() ) {
			return '';
		}

		// get the saved token from the DB.
		$access_token = $this->get_access_token_from_db();

		// return token if it is known.
		if ( ! empty( $access_token ) ) {
			return $access_token;
		}

		/**
		 * As the access token is unknown, we request a new one from Personio API.
		 */

		// define our custom header for this API request.
		add_filter( 'personio_integration_light_request_header', array( $this, 'set_api_request_header_for_bearer_update' ) );

		// collect the post-data for this request.
		$post_data = array(
			'client_id'     => $this->get_client_id(),
			'client_secret' => $this->get_api_secret(),
			'grant_type'    => 'client_credentials',
		);

		// create the request.
		$request_object = new Api_Request();
		$request_object->set_url( 'https://api.personio.de/v2/auth/token' );
		$request_object->set_post_data( $post_data );

		// send it.
		$request_object->send();

		// bail if HTTP status is not 200.
		if ( 200 !== $request_object->get_http_status() ) {
			// log this event.
			Log::get_instance()->add( __( 'Could not get access token from Personio API v2. Response:', 'personio-integration-light' ) . ' <em>' . $request_object->get_http_status() . '</em>', 'error', 'import' );

			// show on WP CLI.
			Helper::is_cli() ? \WP_CLI::error( __( 'Could not get access token. See logs for details. Response:', 'personio-integration-light' ) . ' ' . $request_object->get_http_status() ) : '';

			// do nothing more.
			return '';
		}

		// get the response.
		$response = json_decode( $request_object->get_response(), true );

		// bail if the response does not contain "access_token", "expires_in or "token_type".
		if ( ! isset( $response['access_token'], $response['token_type'], $response['expires_in'] ) ) {
			return '';
		}

		// get the access token.
		$access_token = $response['access_token'];

		// bail if the token is empty.
		if ( empty( $access_token ) ) {
			return '';
		}

		// save this token as transients.
		set_transient( self::ACCESS_TOKEN_TRANSIENT, Crypt::get_instance()->encrypt( $access_token, self::ACCESS_TOKEN_TRANSIENT ), absint( $response['expires_in'] ) );

		// return the token.
		return $access_token;
	}

	/**
	 * Revoke the access token.
	 *
	 * @return void
	 */
	public function delete_access_token(): void {
		// get the access token from the DB.
		$access_token = $this->get_access_token_from_db();

		// bail if a token is not set.
		if ( empty( $access_token ) ) {
			return;
		}

		// define our custom header for this API request.
		add_filter( 'personio_integration_light_request_header', array( $this, 'set_api_request_header' ) );

		// collect the post-data for this request.
		$post_data = array(
			'token' => $access_token,
		);

		// create the request.
		$request_object = new Api_Request();
		$request_object->set_url( 'https://api.personio.de/v2/auth/revoke' );
		$request_object->set_post_data( $post_data );

		// send it.
		$request_object->send();

		// bail if HTTP status is not 200.
		if ( 200 !== $request_object->get_http_status() ) {
			return;
		}

		// delete the token in DB.
		delete_transient( self::ACCESS_TOKEN_TRANSIENT );
	}

	/**
	 * Add this object to the list of objects, which add tables in the DB.
	 *
	 * @param array<int,string> $table_objects List of objects, which add tables in the DB.
	 *
	 * @return array<int,string>
	 */
	public function add_table( array $table_objects ): array {
		$table_objects[] = '\PersonioIntegrationLight\PersonioIntegration\Api';
		return $table_objects;
	}

	/**
	 * Create the request table on plugin activation.
	 *
	 * @return void
	 */
	public function create_table(): void {
		global $wpdb;

		// initialize the database-tables.
		$charset_collate = $wpdb->get_charset_collate();

		// table for API metadata.
		$table_name = $wpdb->prefix . 'personio_api_requests';
		$sql        = "CREATE TABLE $table_name (
                `id` mediumint(9) NOT NULL AUTO_INCREMENT,
                `insertdate` datetime DEFAULT '1970-01-01 00:00:00' NOT NULL,
                `md5` varchar(32) NOT NULL,
                UNIQUE KEY id (id)
            ) $charset_collate;";

		// get db-functions.
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	/**
	 * Add the log category for Personio API.
	 *
	 * @param array<string> $categories List of categories.
	 *
	 * @return array<string>
	 */
	public function add_log_category( array $categories ): array {
		// add a category for this extension type.
		$categories['api'] = __( 'Personio API', 'personio-integration-light' );

		// return the resulting list.
		return $categories;
	}

	/**
	 * Set a specific HTTP header for an update of the bearer token.
	 *
	 * @return array<string,mixed>
	 */
	public function set_api_request_header_for_bearer_update(): array {
		return array(
			'accept'       => 'application/json',
			'Content-Type' => 'application/x-www-form-urlencoded',
		);
	}

	/**
	 * Get the decrypted access token from the transient with the specific format.
	 *
	 * @return string
	 */
	private function get_access_token_from_db(): string {
		// get the encrypted token.
		$encrypted_token = get_transient( self::ACCESS_TOKEN_TRANSIENT );

		// bail if no token is saved.
		if ( ! \is_string( $encrypted_token ) || '' === $encrypted_token ) {
			return '';
		}

		// return the decrypted token. The name of the transient is the context of the token.
		return Crypt::get_instance()->decrypt( $encrypted_token, self::ACCESS_TOKEN_TRANSIENT );
	}

	/**
	 * Set a specific HTTP header for an update of the bearer token.
	 *
	 * @return array<string,mixed>
	 */
	public function set_api_request_header(): array {
		// get the access token from the DB.
		$access_token = $this->get_access_token_from_db();

		// return the header.
		return array(
			'Content-Type'  => 'application/x-www-form-urlencoded',
			'Authorization' => 'Bearer ' . $access_token,
		);
	}

	/**
	 * Update the access token (e.g., via schedule).
	 *
	 * @return void
	 */
	public function update_access_token(): void {
		$this->get_access_token();
	}

	/**
	 * If the token has been changed, get the access token in one first request and enable the schedule if the token has a value.
	 *
	 * If the token has no value, remove the access token and disable the schedule.
	 *
	 * @param string $old_value The old value.
	 * @param string $new_value The new value.
	 *
	 * @return void
	 */
	public function check_for_api_support( string $old_value, string $new_value ): void {
		// bail if the credentials are set via constants: the value in the settings is not used then.
		if ( $this->has_credentials_in_constants() ) {
			return;
		}

		// bail if the value has not been changed.
		if ( GetDecryptValue::get_with_context( $new_value, 'personioIntegrationApiSecret' ) === $old_value ) {
			return;
		}

		// get the schedule object.
		$schedule_obj = new ApiAccessToken();

		// if the new value is empty, remove the access token and disable the schedule.
		if ( empty( $new_value ) ) {
			$schedule_obj->delete();
			$this->delete_access_token();
			update_option( 'personioIntegrationEnableApiAccessToken', 0 );
			return;
		}

		// get the access token.
		$this->get_access_token();

		// enable the schedule settings.
		update_option( 'personioIntegrationEnableApiAccessToken', 1 );

		// install the schedule to update the token daily.
		$schedule_obj->install();
	}

	/**
	 * Add our own schedule to the list.
	 *
	 * @param array<string> $list_of_schedules List of schedules.
	 *
	 * @return array<string>
	 */
	public function add_schedule( array $list_of_schedules ): array {
		// add the schedule-objekt.
		$list_of_schedules[] = '\PersonioIntegrationLight\Plugin\Schedules\ApiAccessToken';

		// return the resulting list.
		return $list_of_schedules;
	}
}
