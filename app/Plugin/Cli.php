<?php
/**
 * File for cli-commands of this plugin.
 *
 * @package personio-integration-light
 */

namespace PersonioIntegrationLight\Plugin;

// prevent direct access.
\defined( 'ABSPATH' ) || exit;

use PersonioIntegrationLight\Log;
use PersonioIntegrationLight\PersonioIntegration\Imports;
use PersonioIntegrationLight\PersonioIntegration\PostTypes\PersonioPosition;
use PersonioIntegrationLight\PersonioIntegration\Taxonomies;

/**
 * Handler for WP CLI commands.
 */
class Cli {
	/**
	 * Import actual open positions from Personio.
	 *
	 * @since  1.0.0
	 * @return void
	 * @noinspection PhpUnused
	 */
	public function import_positions(): void {
		// get the import object.
		$imports_obj = Imports::get_instance()->get_import_extension();

		// bail if no import extension is enabled.
		if ( ! $imports_obj ) {
			return;
		}

		// run the import.
		$imports_obj->run();
	}

	/**
	 * Clean up the database from plugin-data.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public function delete_all(): void {
		// log this event.
		Log::get_instance()->add( 'WP CLI-command delete_all has been used.', 'success', 'cli' );

		// delete all taxonomies.
		Taxonomies::get_instance()->delete_all();

		// delete all positions.
		PersonioPosition::get_instance()->delete_positions();
	}

	/**
	 * Remove all position from the local database.
	 *
	 * @since  1.0.0
	 * @return void
	 * @noinspection PhpUnused
	 */
	public function delete_positions(): void {
		PersonioPosition::get_instance()->delete_positions();
	}

	/**
	 * Resets all settings of this plugin.
	 *
	 * [--delete-all]
	 * : Reset all data and not just settings.
	 *
	 * [--not-light]
	 * : Prevent reset of light plugin.
	 *
	 * [--yes]
	 * : Answer yes to the confirmation message.
	 *
	 * @since        1.0.0
	 *
	 * @param array<string,string> $attributes Marker to delete all data or not.
	 * @param array<string,string> $options List of options.
	 *
	 * @return void
	 * @noinspection PhpUnused
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function reset_plugin( array $attributes = array(), array $options = array() ): void {
		\WP_CLI::confirm(
			\sprintf( 'Reset Personio Integration Light on %s? All settings of this plugin will be reset (with --delete-all also all positions, taxonomies and other data of this plugin) on this site.', home_url() ),
			$options
		);

		// check for "delete-all"-marker.
		$delete_all = isset( $options['delete-all'] ) ? 1 : 0;

		// run uninstaller tasks.
		if ( ! isset( $options['not-light'] ) ) {
			Uninstaller::get_instance()->run( array( $delete_all ) );
		}

		/**
		 * Run additional tasks for uninstallation via WP CLI.
		 *
		 * @since 3.0.0 Available since 3.0.0.
		 * @updated 4.0.0 Using options instead of attributes.
		 *
		 * @param array $options Options used to call this command.
		 */
		do_action( 'personio_integration_uninstaller', $options );

		// run installer tasks.
		Installer::get_instance()->activation();

		/**
		 * Run additional tasks for installation via WP CLI.
		 *
		 * @since 3.0.0 Available since 3.0.0.
		 */
		do_action( 'personio_integration_installer' );
	}

	/**
	 * Replace the encryption key of Personio Integration Light by a new one.
	 *
	 * Every value encrypted by Personio Integration Light is moved to the new key. The former key is only
	 * discarded, if every value has been moved. Needs version 4.3.0 or newer of the library "Crypt for WordPress".
	 * The key of Personio Integration Pro is not changed.
	 *
	 * [--yes]
	 * : Answer yes to the confirmation message.
	 *
	 * @since 6.2.0
	 *
	 * @param array<int,string>    $arguments List of arguments.
	 * @param array<string,string> $options   List of options.
	 *
	 * @return void
	 * @noinspection PhpUnused
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function rotate_key( array $arguments = array(), array $options = array() ): void {
		// get the crypt object.
		$crypt_obj = Crypt::get_instance();

		// bail if the library does not support the rotation.
		if ( ! $crypt_obj->is_key_rotation_supported() ) {
			\WP_CLI::error( 'The rotation of the key needs version 4.3.0 or newer of the library "Crypt for WordPress".' );
		}

		// ask for confirmation.
		\WP_CLI::confirm( \sprintf( 'Replace the encryption key of Personio Integration Light on %s? Backups made before cannot be read with the new key.', home_url() ), $options );

		// run the rotation.
		$result = $crypt_obj->rotate_key();

		// show the error.
		if ( $result instanceof \WP_Error ) {
			\WP_CLI::error( $result->get_error_message() . ' (' . implode( ', ', $result->get_error_codes() ) . ')' );
		}

		// log this event.
		Log::get_instance()->add( __( 'The encryption key of Personio Integration Light has been replaced via WP CLI.', 'personio-integration-light' ), 'success', 'system' );

		// show success.
		\WP_CLI::success( 'The encryption key has been replaced and every value has been moved to it.' );
	}
}
