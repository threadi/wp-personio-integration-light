<?php
/**
 * File for handling site health options of this plugin.
 *
 * @package personio-integration-light
 */

namespace PersonioIntegrationLight\Plugin\Admin;

// prevent direct access.
\defined( 'ABSPATH' ) || exit;

use PersonioIntegrationLight\Helper;
use PersonioIntegrationLight\Plugin\Crypt;
use PersonioIntegrationLight\Plugin\Crypt_Key_Report;
use PersonioIntegrationLight\Plugin\Schedules\Import;
use PersonioIntegrationLight\Plugin\Settings;
use WP_REST_Server;

/**
 * Helper-function for Site Health options of this plugin.
 */
class Site_Health {
	/**
	 * Instance of this object.
	 *
	 * @var ?Site_Health
	 */
	private static ?Site_Health $instance = null;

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
	public static function get_instance(): Site_Health {
		if ( \is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Initialize the site health support.
	 *
	 * @return void
	 */
	public function init(): void {
		// add debug info.
		add_filter( 'debug_information', array( $this, 'add_debug_info' ) );

		// register REST API.
		add_action( 'rest_api_init', array( $this, 'add_rest_api' ) );

		// add checks.
		add_filter( 'site_status_tests', array( $this, 'add_checks' ) );
	}

	/**
	 * Return the list of endpoints the site health should use for our plugin.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function get_endpoints(): array {
		$list = array(
			array(
				'namespace' => 'personio/v1',
				'route'     => '/import_cron_checks/',
				'callback'  => array( $this, 'import_cron_checks' ),
				'args'      => array(),
			),
		);

		/**
		 * Filter the endpoints for Site Health this plugin is using.
		 *
		 * Hint: these are just arrays that define the endpoints.
		 *
		 * @param array<int,array<string,mixed>> $list List of endpoints.
		 */
		return apply_filters( 'personio_integration_site_health_endpoints', $list );
	}

	/**
	 * Register each REST API endpoint for site health checks.
	 *
	 * @return void
	 */
	public function add_rest_api(): void {
		foreach ( $this->get_endpoints() as $check ) {
			// bail if no callback is set.
			if ( empty( $check['callback'] ) ) {
				continue;
			}

			// check if args are set.
			if ( ! isset( $check['args'] ) ) {
				$check['args'] = array();
			}

			// register the route.
			register_rest_route(
				$check['namespace'],
				$check['route'],
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => $check['callback'],
					'args'                => $check['args'],
					'permission_callback' => function () {
						return current_user_can( 'manage_options' );
					},
				)
			);
		}
	}

	/**
	 * Return result after checking cronjob-states.
	 *
	 * @return array<string,mixed>
	 * @noinspection PhpUnused
	 */
	public function import_cron_checks(): array {
		// define default results.
		$result = array(
			'label'       => __( 'Personio Integration Import Cron Check', 'personio-integration-light' ),
			'status'      => 'good',
			'badge'       => array(
				'label' => __( 'Personio Integration Light', 'personio-integration-light' ),
				'color' => 'gray',
			),
			'description' => '<p>' . __( 'Running cronjobs helps to import new positions from Personio automatically.<br><strong>All ok with the cronjob!</strong>', 'personio-integration-light' ) . '</p>',
			'actions'     => '',
			'test'        => 'personio_integration_rest_api_import_cron_checks',
		);

		// get scheduled event.
		$schedule_obj    = new Import();
		$scheduled_event = $schedule_obj->get_event();

		// event does not exist => show error.
		if ( false === $scheduled_event ) {
			$url                   = add_query_arg(
				array(
					'action' => 'personioPositionsCreateSchedules',
					'nonce'  => wp_create_nonce( 'wp-personio-integration-create-schedules' ),
				),
				get_admin_url() . 'admin.php'
			);
			$result['status']      = 'recommended';
			$result['description'] = '<p>' . __( 'Cronjob to import new Positions from Personio does not exist!', 'personio-integration-light' ) . '</p>';
			$result['actions']     = '<p><a href="' . $url . '" class="button button-primary">' . __( 'Recreate the schedules', 'personio-integration-light' ) . '</a></p>';

			// return this result.
			return $result;
		}

		// if the scheduled event exists, check if the next run is in the past.
		if ( $scheduled_event->timestamp < time() ) { // @phpstan-ignore property.notFound
			$result['status'] = 'recommended';
			/* translators: %1$s will be replaced by the date of the planned next schedule run (which is in the past) */
			$result['description'] = '<p>' . \sprintf( __( 'Cronjob to import new Positions from Personio should have been run at %1$s, but was not executed!<br><strong>Please check the cron-system of your WordPress-installation.</strong>', 'personio-integration-light' ), Helper::get_format_date_time( gmdate( 'Y-m-d H:i:s', $scheduled_event->timestamp ) ) ) . '</p>';

			// return this result.
			return $result;
		}

		// return result.
		return $result;
	}

	/**
	 * Add custom status-check for running cronjobs of our own plugin.
	 * Only if Personio-URL is set.
	 *
	 * @param array<string,mixed> $statuses List of tests to run.
	 * @return array<string,mixed>
	 */
	public function add_checks( array $statuses ): array {
		if ( Helper::is_personio_url_set() ) {
			$statuses['async']['personio_integration_import_cron_checks'] = array(
				'label'    => __( 'Personio Integration Import Cron Check', 'personio-integration-light' ),
				'test'     => rest_url( 'personio/v1/import_cron_checks' ),
				'has_rest' => true,
			);
		}

		// add the check for the encryption key.
		$statuses['direct']['personio_integration_light_crypt_key'] = array(
			'label' => __( 'Encryption key of Personio Integration Light', 'personio-integration-light' ),
			'test'  => array( $this, 'crypt_key_check' ),
		);

		// return the statuses.
		return $statuses;
	}

	/**
	 * Return the result of the check for the encryption key of this plugin.
	 *
	 * Shows where the key is stored and what to keep when the website is moved. This is only a lookup:
	 * no key is generated or saved.
	 *
	 * @return array<string,mixed>
	 */
	public function crypt_key_check(): array {
		// get the crypt object.
		$crypt_obj = Crypt::get_instance();

		// return the result.
		return Crypt_Key_Report::get_site_health_result(
			array(
				'plugin_name'      => __( 'Personio Integration Light', 'personio-integration-light' ),
				'test'             => 'personio_integration_light_crypt_key',
				'place_constant'   => Crypt::PLACE_CONSTANT,
				'setting_constant' => Crypt::PLACE_SETTING_CONSTANT,
				'key_constant'     => $crypt_obj->get_key_constant(),
				'key_in_use'       => $crypt_obj->is_key_in_use(),
				'key_place'        => $crypt_obj->is_key_in_use() ? $crypt_obj->get_key_place() : '',
				'plugin_file'      => WP_PERSONIO_INTEGRATION_PLUGIN,
				'affected'         => __( 'Without the key, the saved credentials for the Personio API v2 cannot be read anymore. They can also be set as constants, which need no key.', 'personio-integration-light' ),
				'not_in_use'       => __( 'The key is created as soon as credentials for the Personio API v2 are saved in the settings. Credentials set as constants need no key.', 'personio-integration-light' ),
			)
		);
	}

	/**
	 * Add our own debug information to site health.
	 *
	 * @param array<string,mixed> $debug_information List of debug information for the actual project.
	 *
	 * @return array<string,mixed>
	 */
	public function add_debug_info( array $debug_information ): array {
		$debug_information['personio-integration-light'] = array(
			'label'  => Helper::get_plugin_name(),
			'fields' => array(),
		);

		// loop through all settings and add them as fields if their export is allowed.
		foreach ( Settings::get_instance()->get_settings_object()->get_settings() as $setting ) {
			// bail if the source of this setting is not the light plugin.
			if ( \is_string( $setting->get_custom_var( 'source' ) ) ) {
				continue;
			}

			// mask emails, also in lists of emails.
			$value = $this->mask_emails( $setting->get_value() );

			// WordPress supports only one level of arrays as value: convert deeper levels to strings.
			if ( \is_array( $value ) ) {
				$value = array_map(
					static fn( mixed $entry ): mixed => \is_array( $entry ) ? (string) wp_json_encode( $entry ) : $entry,
					$value
				);
			}

			// create the entry.
			$entry = array(
				'label'   => $setting->get_name(),
				'value'   => $value,
				'private' => $setting->is_export_prevented(),
			);

			// add it to the list.
			$debug_information['personio-integration-light']['fields'][ $setting->get_name() ] = $entry;
		}

		// add the place of the encryption key and the source of the library. The key itself is never shown.
		$crypt_obj = Crypt::get_instance();
		$place     = $crypt_obj->is_key_in_use() ? $crypt_obj->get_key_place() : '';
		$debug_information['personio-integration-light']['fields']['personioIntegrationCryptKeyPlace'] = array(
			'label' => __( 'Place of the encryption key', 'personio-integration-light' ),
			'value' => '' !== $place ? $place : __( 'none', 'personio-integration-light' ),
		);

		// add the source of the crypt library.
		$debug_information['personio-integration-light']['fields']['personioIntegrationCryptLibrary'] = array(
			'label' => __( 'Encryption library loaded from', 'personio-integration-light' ),
			'value' => Crypt_Key_Report::get_library_source(),
		);

		// return the resulting list of debug information.
		return $debug_information;
	}

	/**
	 * Mask email addresses in the given value, also inside arrays.
	 *
	 * @param mixed $value The value.
	 *
	 * @return mixed
	 */
	private function mask_emails( mixed $value ): mixed {
		if ( \is_array( $value ) ) {
			return array_map( array( $this, 'mask_emails' ), $value );
		}
		if ( \is_string( $value ) && is_email( $value ) ) {
			return 'masked';
		}
		return $value;
	}
}
