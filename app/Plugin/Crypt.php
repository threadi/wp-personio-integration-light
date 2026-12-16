<?php
/**
 * File with the handler for any crypt tasks in this plugin
 * We use the composer package "Crypt for WordPress" as help for these tasks.
 *
 * @package personio-integration-light
 */

namespace PersonioIntegrationLight\Plugin;

// prevent direct access.
\defined( 'ABSPATH' ) || exit;

use CryptForWordPress\Method_Base;
use PersonioIntegrationLight\PersonioIntegration\Api;
use WP_Error;

/**
 * Object to handle any crypt tasks in this plugin.
 */
class Crypt {
	/**
	 * Name of the constant to choose the place of the key (e.g. in wp-config.php or the environment).
	 *
	 * @var string
	 */
	public const PLACE_CONSTANT = 'PERSONIO_INTEGRATION_LIGHT_CRYPT_PLACE';

	/**
	 * Name of the constant with the setting of the chosen place: the name of the variable or the path of the file.
	 *
	 * @var string
	 */
	public const PLACE_SETTING_CONSTANT = 'PERSONIO_INTEGRATION_LIGHT_CRYPT_PLACE_SETTING';

	/**
	 * The used crypt object.
	 *
	 * @var \CryptForWordPress\Crypt|null
	 */
	private ?\CryptForWordPress\Crypt $crypt_obj = null;

	/**
	 * List of contexts, whose values could not be decrypted during this request, with the codes of the errors.
	 *
	 * @var array<string,array<int,string>>
	 */
	private array $unreadable_contexts = array();

	/**
	 * Instance of this object.
	 *
	 * @var ?Crypt
	 */
	private static ?Crypt $instance = null;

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
	public static function get_instance(): Crypt {
		if ( \is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Return the crypt object with its configuration for this plugin.
	 *
	 * @return \CryptForWordPress\Crypt
	 */
	private function get_crypt_obj(): \CryptForWordPress\Crypt {
		if ( null === $this->crypt_obj ) {
			// configure the crypt object.
			$this->crypt_obj = new \CryptForWordPress\Crypt( WP_PERSONIO_INTEGRATION_PLUGIN );
			$this->crypt_obj->set_config( $this->get_config() );
		}

		// return the crypt object.
		return $this->crypt_obj;
	}

	/**
	 * Return the configuration for the crypt library.
	 *
	 * The place of the key can be chosen with the constants PERSONIO_INTEGRATION_LIGHT_CRYPT_PLACE and
	 * PERSONIO_INTEGRATION_LIGHT_CRYPT_PLACE_SETTING, see doc/encryption.md. Without them the library chooses
	 * the place automatically. With them, the place is forced without fallback - also if the configuration is
	 * not valid, so no new key is created in another place by mistake.
	 *
	 * @return array<string,mixed>
	 */
	public function get_config(): array {
		// the default configuration.
		$config = array(
			'openssl' => array(
				'hash_type'        => 'hash_pbkdf2',
				'hash_algorithm'   => 'sha256',
				'cipher_algorithm' => 'chacha20-poly1305',
			),
			'sodium'  => array(
				'hash_type' => 'sodium_crypto_secretbox_keygen',
			),
		);

		// add the place from the constants.
		$config = array_merge( $config, Crypt_Key_Report::get_config_from_constants( self::PLACE_CONSTANT, self::PLACE_SETTING_CONSTANT ) );

		/**
		 * Filter the configuration of the crypt library "Crypt for WordPress" for this plugin.
		 *
		 * Changing the place, the method or its settings can make the values encrypted so far unreadable.
		 * See doc/encryption.md before using it.
		 *
		 * @since 6.2.0 Available since 6.2.0.
		 * @param array<string,mixed> $config The configuration.
		 */
		return apply_filters( 'personio_integration_light_crypt_config', $config );
	}

	/**
	 * Return the name of the constant, which holds the key of this plugin.
	 *
	 * @return string
	 */
	public function get_key_constant(): string {
		return Init::get_instance()->set_crypt_constant_name();
	}

	/**
	 * Return the name of the place, which holds the key of this plugin - or an empty string.
	 *
	 * This is only a lookup: no key is generated or saved.
	 *
	 * @return string
	 */
	public function get_key_place(): string {
		return Crypt_Key_Report::get_key_place( $this->get_crypt_obj(), $this->get_key_constant() );
	}

	/**
	 * Return whether a key has been used by this plugin.
	 *
	 * @return bool
	 */
	public function is_key_in_use(): bool {
		return Crypt_Key_Report::is_key_in_use( $this->get_crypt_obj()->get_slug(), $this->get_key_constant() );
	}

	/**
	 * Encrypt a given string.
	 *
	 * The optional context names what the value belongs to, e.g. the name of the setting. It is not encrypted,
	 * but the value can only be decrypted with the very same context. Errors of the crypt library name the
	 * context in their data, so it is shown in the log. Never use anything secret as context.
	 *
	 * @param string $plain_text The plain string.
	 * @param string $context    The context (optional).
	 *
	 * @return string
	 */
	public function encrypt( #[\SensitiveParameter] string $plain_text, string $context = '' ): string {
		return $this->get_crypt_obj()->encrypt( $plain_text, $context );
	}

	/**
	 * Decrypt a given string.
	 *
	 * The context must be the same as the one used for the encryption of the value.
	 *
	 * @param string $encrypted_string The encrypted string.
	 * @param string $context          The context (optional).
	 *
	 * @return string
	 */
	public function decrypt( string $encrypted_string, string $context = '' ): string {
		return $this->get_crypt_obj()->decrypt( $encrypted_string, $context );
	}

	/**
	 * Decrypt a given string and return a WP_Error if it could not be decrypted.
	 *
	 * Uses decrypt_or_error() of the crypt library since version 4.3.0. With older versions, a non-empty value
	 * which results in an empty string is treated as error, as empty values are never encrypted by this plugin.
	 *
	 * @param string $encrypted_string The encrypted string.
	 * @param string $context          The context (optional).
	 *
	 * @return string|WP_Error
	 */
	public function decrypt_or_error( string $encrypted_string, string $context = '' ): string|WP_Error {
		// get the crypt object.
		$crypt_obj = $this->get_crypt_obj();

		// use the method of the library, if it is available.
		if ( method_exists( $crypt_obj, 'decrypt_or_error' ) ) { // @phpstan-ignore function.alreadyNarrowedType
			return $crypt_obj->decrypt_or_error( $encrypted_string, $context );
		}

		// decrypt the value.
		$plain = $crypt_obj->decrypt( $encrypted_string, $context );

		// return an error if a value could not be decrypted.
		if ( '' === $plain && '' !== $encrypted_string ) {
			return new WP_Error( 'decrypt_failed', 'The value could not be decrypted.', array( 'context' => $context ) );
		}

		// return the decrypted value.
		return $plain;
	}

	/**
	 * Remember that the value of the given context could not be decrypted during this request.
	 *
	 * @param string   $context The context of the value.
	 * @param WP_Error $error   The error.
	 *
	 * @return void
	 */
	public function add_unreadable_context( string $context, WP_Error $error ): void {
		$this->unreadable_contexts[ $context ] = array_map( 'strval', $error->get_error_codes() );
	}

	/**
	 * Return the contexts, whose values could not be decrypted during this request, with the codes of the errors.
	 *
	 * @return array<string,array<int,string>>
	 */
	public function get_unreadable_contexts(): array {
		return $this->unreadable_contexts;
	}

	/**
	 * Return whether the crypt library supports the rotation of the key (since version 4.3.0).
	 *
	 * @return bool
	 */
	public function is_key_rotation_supported(): bool {
		$crypt_obj = $this->get_crypt_obj();
		return method_exists( $crypt_obj, 'rotate_key' ) && method_exists( $crypt_obj, 'reencrypt' ) && method_exists( $crypt_obj, 'discard_previous_keys' ); // @phpstan-ignore function.alreadyNarrowedType, function.alreadyNarrowedType, function.alreadyNarrowedType
	}

	/**
	 * Replace the key of this plugin by a new one and move every encrypted value of this plugin to it.
	 *
	 * The former key is only discarded, if every value has been moved. Needs version 4.3.0 of the crypt library.
	 *
	 * @return true|WP_Error
	 */
	public function rotate_key(): true|WP_Error {
		// get the crypt object.
		$crypt_obj = $this->get_crypt_obj();

		// bail if the library does not support it.
		if ( ! $this->is_key_rotation_supported() ) {
			return new WP_Error( 'not_supported', __( 'The rotation of the key needs version 4.3.0 or newer of the library "Crypt for WordPress".', 'personio-integration-light' ) );
		}

		// replace the key: the former one is kept as previous key.
		$result = $crypt_obj->rotate_key(); // @phpstan-ignore method.notFound
		if ( $result instanceof WP_Error ) {
			return $result;
		}

		// move every value to the new key.
		$moved = $this->reencrypt_values();

		// bail if a value could not be moved: keep the previous key, so it stays readable.
		if ( ! empty( $moved['failed'] ) ) {
			/* translators: %1$s will be replaced by a list of names. */
			return new WP_Error( 'reencrypt_failed', \sprintf( __( 'The key has been replaced, but these values could not be moved to it: %1$s. The former key is kept, so they stay readable. Check the log and run the rotation again.', 'personio-integration-light' ), implode( ', ', $moved['failed'] ) ) );
		}

		// discard the former key.
		$crypt_obj->discard_previous_keys(); // @phpstan-ignore method.notFound

		// return true as everything has been done.
		return true;
	}

	/**
	 * Return the names of the options, which contain values encrypted by this plugin.
	 *
	 * The name of each option is the context of its value.
	 *
	 * @return array<int,string>
	 */
	public function get_encrypted_option_names(): array {
		$option_names = array( 'personioIntegrationClientId', 'personioIntegrationApiSecret' );

		/**
		 * Filter the names of the options, which contain values encrypted by Personio Integration Light.
		 *
		 * The name of each option must be the context of its encrypted value.
		 *
		 * @since 6.2.0 Available since 6.2.0.
		 * @param array<int,string> $option_names The names of the options.
		 */
		return apply_filters( 'personio_integration_light_encrypted_options', $option_names );
	}

	/**
	 * Encrypt every value of this plugin again with the key in use and the current format of the library.
	 *
	 * Moves values of a previous key or of an older format. Needs version 4.3.0 of the crypt library, does nothing
	 * otherwise. The access token is removed, a new one is requested with the next usage of the API.
	 *
	 * @return array{moved: int, failed: array<int,string>}
	 */
	public function reencrypt_values(): array {
		$result = array(
			'moved'  => 0,
			'failed' => array(),
		);

		// get the crypt object.
		$crypt_obj = $this->get_crypt_obj();

		// bail if the library does not support it.
		if ( ! method_exists( $crypt_obj, 'reencrypt' ) ) { // @phpstan-ignore function.alreadyNarrowedType
			return $result;
		}

		// remove the access token: it is short-living and requested again.
		delete_transient( Api::ACCESS_TOKEN_TRANSIENT );

		// move each option.
		foreach ( $this->get_encrypted_option_names() as $option_name ) {
			$moved = $this->with_raw_option(
				$option_name,
				static function ( string $raw ) use ( $crypt_obj, $option_name ): string|WP_Error {
					return $crypt_obj->reencrypt( $raw, $option_name ); // @phpstan-ignore method.notFound
				}
			);

			// count the result.
			if ( $moved instanceof WP_Error ) {
				$result['failed'][] = $option_name;
			} elseif ( true === $moved ) {
				++$result['moved'];
			}
		}

		// return the result.
		return $result;
	}

	/**
	 * Run the given callback with the raw (encrypted) value of the given option and save its result.
	 *
	 * The read and save callbacks of the setting and the check of the API credentials are removed during this.
	 *
	 * @param string   $option_name The name of the option.
	 * @param callable $callback    The callback, gets the raw value and returns the new raw value or a WP_Error.
	 *
	 * @return bool|WP_Error True if the value has been changed, false if not, WP_Error on error.
	 */
	private function with_raw_option( string $option_name, callable $callback ): bool|WP_Error {
		// get the callbacks of the setting, if it is registered.
		$setting = Settings::get_instance()->get_settings_object()->get_setting( $option_name );
		$read    = false !== $setting && $setting->has_read_callback() ? $setting->get_read_callback() : null;
		$save    = false !== $setting && $setting->has_save_callback() ? $setting->get_save_callback() : null;

		// take them out of the way, if they are hooked.
		$read_priority = null !== $read ? has_filter( 'option_' . $option_name, $read ) : false;
		$save_priority = null !== $save ? has_filter( 'pre_update_option_' . $option_name, $save ) : false;
		if ( null !== $read && false !== $read_priority ) {
			remove_filter( 'option_' . $option_name, $read, $read_priority );
		}
		if ( null !== $save && false !== $save_priority ) {
			remove_filter( 'pre_update_option_' . $option_name, $save, $save_priority );
		}

		// take the check for API support out of the way: the credentials do not change.
		$api_obj        = Api::get_instance();
		$check_priority = has_action( 'update_option_' . $option_name, array( $api_obj, 'check_for_api_support' ) );
		if ( false !== $check_priority ) {
			remove_action( 'update_option_' . $option_name, array( $api_obj, 'check_for_api_support' ), $check_priority );
		}

		try {
			// get the raw value.
			$raw = get_option( $option_name, '' );

			// bail if there is no value.
			if ( ! \is_string( $raw ) || '' === $raw ) {
				return false;
			}

			// get the new value.
			$new = $callback( $raw );

			// bail on error.
			if ( $new instanceof WP_Error ) {
				return $new;
			}

			// bail if nothing has changed.
			if ( ! \is_string( $new ) || '' === $new || $new === $raw ) {
				return false;
			}

			// save the new value.
			update_option( $option_name, $new );
			return true;
		} finally {
			// put the callbacks back.
			if ( null !== $read && false !== $read_priority ) {
				add_filter( 'option_' . $option_name, $read, $read_priority );
			}
			if ( null !== $save && false !== $save_priority ) {
				add_filter( 'pre_update_option_' . $option_name, $save, $save_priority, 3 );
			}
			if ( false !== $check_priority ) {
				add_action( 'update_option_' . $option_name, array( $api_obj, 'check_for_api_support' ), $check_priority, 2 );
			}
		}
	}

	/**
	 * Return the used method.
	 *
	 * @return Method_Base|false
	 */
	public function get_method(): Method_Base|false {
		return $this->get_crypt_obj()->get_method();
	}

	/**
	 * Remove the crypt data (e.g. the key) of this plugin during uninstallation.
	 *
	 * @return void
	 */
	public function uninstall(): void {
		// get the crypt object.
		$crypt_obj = $this->get_crypt_obj();

		// bail if the library does not support uninstallation.
		if ( ! method_exists( $crypt_obj, 'uninstall' ) ) { // @phpstan-ignore function.alreadyNarrowedType
			return;
		}

		// run the uninstallation of the library.
		$crypt_obj->uninstall();
	}
}
