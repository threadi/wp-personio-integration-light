<?php
/**
 * File with helper for the configuration of the place of the encryption key and the report about it.
 *
 * Used by Personio Integration Light and Personio Integration Pro, which have their own keys.
 *
 * @package personio-integration-light
 */

namespace PersonioIntegrationLight\Plugin;

// prevent direct access.
\defined( 'ABSPATH' ) || exit;

use ReflectionClass;
use ReflectionException;

/**
 * Object with helper for the place of the encryption key.
 */
class Crypt_Key_Report {
	/**
	 * List of the places the crypt library supports, with the name of their setting (if they need one).
	 *
	 * @var array<string,string>
	 */
	private const PLACES = array(
		'wpconfig'             => '',
		'muplugin'             => '',
		'secrets_api'          => '',
		'customfile'           => 'custom_file_path',
		'environment_variable' => 'environment_variable',
		'server_variable'      => 'server_variable',
		'database'             => '',
		'wordpress_salts'      => '',
	);

	/**
	 * Return the configuration for the crypt library from the given constants.
	 *
	 * Returns an empty array if the constants are not set or not valid. The library uses its automatic
	 * selection of the place then.
	 *
	 * @param string $place_constant   Name of the constant with the name of the place.
	 * @param string $setting_constant Name of the constant with the setting of the place (variable name or file path).
	 *
	 * @return array<string,string>
	 */
	public static function get_config_from_constants( string $place_constant, string $setting_constant ): array {
		// get the place.
		$place = self::get_constant_value( $place_constant );

		// bail if no place is set.
		if ( '' === $place ) {
			return array();
		}

		// force the place - also if it is not valid: then nothing is encrypted until the configuration is fixed.
		// Falling back to the automatic selection would generate a new key in another place, which makes the
		// values encrypted so far unreadable.
		$config = array(
			'force_place' => $place,
		);

		// add the setting of the place, if it needs one.
		if ( ! empty( self::PLACES[ $place ] ) ) {
			$config[ self::PLACES[ $place ] ] = self::get_constant_value( $setting_constant );
		}

		// return the resulting configuration.
		return $config;
	}

	/**
	 * Return the name of the place, which is configured via the given constant, or an empty string.
	 *
	 * @param string $place_constant Name of the constant with the name of the place.
	 *
	 * @return string
	 */
	public static function get_configured_place( string $place_constant ): string {
		return self::get_constant_value( $place_constant );
	}

	/**
	 * Return a description of the problem with the given constants or an empty string if there is none.
	 *
	 * @param string $place_constant   Name of the constant with the name of the place.
	 * @param string $setting_constant Name of the constant with the setting of the place.
	 *
	 * @return string
	 */
	public static function get_constant_problem( string $place_constant, string $setting_constant ): string {
		// get the place.
		$place = self::get_constant_value( $place_constant );

		// bail if no place is set: this is no problem.
		if ( '' === $place ) {
			return '';
		}

		// bail if the place is unknown.
		if ( ! isset( self::PLACES[ $place ] ) ) {
			/* translators: %1$s will be replaced by the name of a constant, %2$s by its value, %3$s by a list of values. */
			return \sprintf( __( 'The constant %1$s contains the unknown place %2$s. Possible values are: %3$s. Nothing is encrypted and new values cannot be saved until this is fixed.', 'personio-integration-light' ), '<code>' . esc_html( $place_constant ) . '</code>', '<code>' . esc_html( $place ) . '</code>', '<code>' . implode( '</code>, <code>', array_keys( self::PLACES ) ) . '</code>' );
		}

		// bail if the place needs a setting, which is missing.
		if ( '' !== self::PLACES[ $place ] && '' === self::get_constant_value( $setting_constant ) ) {
			/* translators: %1$s will be replaced by the name of a place, %2$s by the name of a constant. */
			return \sprintf( __( 'The place %1$s needs the name of the variable or the path of the file in the constant %2$s. Nothing is encrypted and new values cannot be saved until this is fixed.', 'personio-integration-light' ), '<code>' . esc_html( $place ) . '</code>', '<code>' . esc_html( $setting_constant ) . '</code>' );
		}

		// no problem found.
		return '';
	}

	/**
	 * Return the trimmed string value of the given constant or an empty string.
	 *
	 * @param string $name The name of the constant.
	 *
	 * @return string
	 */
	private static function get_constant_value( string $name ): string {
		// bail if the constant is not set.
		if ( ! \defined( $name ) ) {
			return '';
		}

		// get the value.
		$value = \constant( $name );

		// return the trimmed value, if it is a string.
		return \is_string( $value ) ? trim( $value ) : '';
	}

	/**
	 * Return the label of a place.
	 *
	 * @param string $place The name of the place.
	 *
	 * @return string
	 */
	public static function get_place_label( string $place ): string {
		$labels = array(
			'wpconfig'             => __( 'the file wp-config.php', 'personio-integration-light' ),
			'muplugin'             => __( 'a must-use plugin', 'personio-integration-light' ),
			'secrets_api'          => __( 'the Secrets API of WordPress', 'personio-integration-light' ),
			'customfile'           => __( 'a custom file', 'personio-integration-light' ),
			'environment_variable' => __( 'an environment variable', 'personio-integration-light' ),
			'server_variable'      => __( 'a server variable', 'personio-integration-light' ),
			'database'             => __( 'the database', 'personio-integration-light' ),
			'wordpress_salts'      => __( 'the WordPress salts', 'personio-integration-light' ),
		);
		return $labels[ $place ] ?? $place;
	}

	/**
	 * Return the hint what has to be kept for the given place, e.g. during a move of the website.
	 *
	 * @param string $place    The name of the place.
	 * @param string $constant The name of the constant of the key.
	 *
	 * @return string
	 */
	public static function get_place_hint( string $place, string $constant ): string {
		switch ( $place ) {
			case 'wpconfig':
				/* translators: %1$s will be replaced by a line of code. */
				return \sprintf( __( 'Keep the line %1$s in the wp-config.php when you move the website, deploy a new wp-config.php or restore a backup - and keep a backup of it.', 'personio-integration-light' ), '<code>define( \'' . esc_html( $constant ) . '\', … );</code>' );
			case 'muplugin':
				return __( 'Keep the must-use plugin with the key (folder wp-content/mu-plugins) when you move the website or restore a backup - and keep a backup of it.', 'personio-integration-light' );
			case 'secrets_api':
				return __( 'The key is saved encrypted in the database. It can only be read with the constant WP_SECRETS_KEY or the WordPress salts of your wp-config.php: keep them unchanged.', 'personio-integration-light' );
			case 'customfile':
				return __( 'Keep the custom file with the key when you move the website - and keep a backup of it.', 'personio-integration-light' );
			case 'environment_variable':
			case 'server_variable':
				return __( 'Keep the variable in the configuration of your hosting when you move the website - and keep a backup of its value.', 'personio-integration-light' );
			case 'database':
			case 'wordpress_salts':
				return __( 'This place is not recommended: the key is not separated from the encrypted data or changes with the salts. Use another place.', 'personio-integration-light' );
		}
		return '';
	}

	/**
	 * Return whether the given place is not recommended.
	 *
	 * @param string $place The name of the place.
	 *
	 * @return bool
	 */
	public static function is_insecure_place( string $place ): bool {
		return \in_array( $place, array( 'database', 'wordpress_salts' ), true );
	}

	/**
	 * Return whether a key has been used for the given slug.
	 *
	 * Checks the fingerprints, which the crypt library saves for each used key, and the constant.
	 * Nothing is generated or saved here.
	 *
	 * @param string $slug     The slug the crypt library uses (the name of the plugin directory).
	 * @param string $constant The name of the constant of the key.
	 *
	 * @return bool
	 */
	public static function is_key_in_use( string $slug, string $constant ): bool {
		// a defined constant is a key in use.
		if ( \defined( $constant ) ) {
			return true;
		}

		// check the fingerprint of each method.
		foreach ( array( 'openssl', 'sodium' ) as $method ) {
			$option_name = $slug . '_crypt_key_id_' . $method;
			if ( ! empty( get_option( $option_name ) ) || ( is_multisite() && ! empty( get_site_option( $option_name ) ) ) ) {
				return true;
			}
		}

		// no key in use.
		return false;
	}

	/**
	 * Return the name of the place, which holds the key for the given constant - or an empty string.
	 *
	 * This is only a lookup: no key is generated or saved.
	 *
	 * @param \CryptForWordPress\Crypt $crypt_obj The crypt object.
	 * @param string                   $constant  The name of the constant of the key.
	 *
	 * @return string
	 */
	public static function get_key_place( \CryptForWordPress\Crypt $crypt_obj, string $constant ): string {
		// bail if the library does not support this lookup.
		if ( ! method_exists( $crypt_obj, 'get_places_as_objects' ) || ! method_exists( $crypt_obj, 'get_stored_keys' ) ) { // @phpstan-ignore function.alreadyNarrowedType, function.alreadyNarrowedType
			return '';
		}

		// get the configuration and the forced place.
		$config = $crypt_obj->get_config();
		$forced = ! empty( $config['force_place'] ) && \is_string( $config['force_place'] ) ? $config['force_place'] : '';

		// use a copy without forced place for the lookup: a key in another place is used as well.
		$lookup_obj = clone $crypt_obj;
		unset( $config['force_place'] );
		$lookup_obj->set_config( $config );

		// if the key is loaded: ask each place whether it holds exactly this key.
		// Places loaded by WordPress itself (wp-config.php, must-use plugin) can only be found this way.
		if ( \defined( $constant ) && \is_string( \constant( $constant ) ) && '' !== \constant( $constant ) ) {
			foreach ( $lookup_obj->get_places_as_objects() as $place_obj ) {
				$place_obj->set_constant( $constant );
				if ( $place_obj->is_saved( \constant( $constant ) ) ) {
					return $place_obj->get_name();
				}
			}
		}

		// ask the places, which are searched for a key (e.g. database, custom file, Secrets API).
		foreach ( $lookup_obj->get_stored_keys( $constant, true ) as $entry ) {
			return $entry['place']->get_name();
		}

		// places which cannot save anything (variables, salts) hold the key, if they are the active place and usable.
		$active = $forced;
		if ( '' === $active && method_exists( $crypt_obj, 'get_place' ) ) { // @phpstan-ignore function.alreadyNarrowedType
			$place_obj = $crypt_obj->get_place();
			$active    = $place_obj instanceof \CryptForWordPress\Place_Base ? $place_obj->get_name() : '';
		}
		if ( \in_array( $active, array( 'environment_variable', 'server_variable', 'wordpress_salts' ), true ) ) {
			foreach ( $crypt_obj->get_places_as_objects() as $place_obj ) {
				if ( $place_obj->get_name() === $active && $place_obj->is_usable() ) {
					return $active;
				}
			}
		}

		// no place found.
		return '';
	}

	/**
	 * Return the result of a Site Health test for the key of a plugin.
	 *
	 * Shows where the key is stored and what to keep when the website is moved. This is only a lookup:
	 * no key is generated or saved.
	 *
	 * @param array{plugin_name: string, test: string, place_constant: string, setting_constant: string, key_constant: string, key_in_use: bool, key_place: string, plugin_file: string, affected: string, not_in_use: string} $args The settings of the plugin.
	 *
	 * @return array<string,mixed>
	 */
	public static function get_site_health_result( array $args ): array {
		// define the default result.
		$result = array(
			/* translators: %1$s will be replaced by the name of a plugin. */
			'label'       => \sprintf( __( '%1$s does not use an encryption key yet', 'personio-integration-light' ), $args['plugin_name'] ),
			'status'      => 'good',
			'badge'       => array(
				'label' => $args['plugin_name'],
				'color' => 'gray',
			),
			'description' => '<p>' . wp_kses_post( $args['not_in_use'] ) . '</p>',
			'actions'     => '',
			'test'        => $args['test'],
		);

		// check the configuration of the place.
		$problem = self::get_constant_problem( $args['place_constant'], $args['setting_constant'] );
		if ( '' !== $problem ) {
			/* translators: %1$s will be replaced by the name of a plugin. */
			$result['label']       = \sprintf( __( 'The place of the encryption key of %1$s is configured incorrectly', 'personio-integration-light' ), $args['plugin_name'] );
			$result['status']      = 'recommended';
			$result['description'] = '<p>' . wp_kses_post( $problem ) . '</p>';
			return $result;
		}

		// check whether the library of another plugin is used.
		if ( ! self::is_library_loaded_from( $args['plugin_file'] ) ) {
			/* translators: %1$s will be replaced by the name of a plugin. */
			$result['label']  = \sprintf( __( '%1$s uses the encryption library of another plugin', 'personio-integration-light' ), $args['plugin_name'] );
			$result['status'] = 'recommended';
			/* translators: %1$s will be replaced by the name of a plugin, %2$s by the path of a directory. */
			$result['description'] = '<p>' . wp_kses_post( \sprintf( __( 'Another plugin or theme provides the library "Crypt for WordPress", which is used by %1$s as well (loaded from %2$s). Its version may differ from the one %1$s has been tested with. Keep all plugins and themes up to date.', 'personio-integration-light' ), $args['plugin_name'], '<code>' . esc_html( self::get_library_source() ) . '</code>' ) ) . '</p>';
			return $result;
		}

		// bail if no key is used.
		if ( ! $args['key_in_use'] ) {
			return $result;
		}

		// get the line of the key in the wp-config.php.
		$line = '<code>define( \'' . esc_html( $args['key_constant'] ) . '\', … );</code>';

		// the key could not be found.
		if ( '' === $args['key_place'] ) {
			/* translators: %1$s will be replaced by the name of a plugin. */
			$result['label']  = \sprintf( __( 'The encryption key of %1$s could not be found', 'personio-integration-light' ), $args['plugin_name'] );
			$result['status'] = 'recommended';
			/* translators: %1$s will be replaced by a line of code. */
			$result['description'] = '<p>' . wp_kses_post( \sprintf( __( 'A key has been used before, but it is not stored in any place, which is known. Values encrypted with it cannot be read. Restore the line %1$s from a backup of your wp-config.php or enter the values again.', 'personio-integration-light' ), $line ) ) . '</p><p>' . wp_kses_post( $args['affected'] ) . '</p>';
			return $result;
		}

		// the key is not stored in the configured place: the key found elsewhere is used as long as it exists.
		$configured = self::get_configured_place( $args['place_constant'] );
		if ( '' !== $configured && $configured !== $args['key_place'] ) {
			/* translators: %1$s will be replaced by the name of a plugin. */
			$result['label']  = \sprintf( __( 'The encryption key of %1$s is not stored in the configured place', 'personio-integration-light' ), $args['plugin_name'] );
			$result['status'] = 'recommended';
			/* translators: %1$s will be replaced by the name of a place, %2$s by the name of another place. */
			$result['description'] = '<p>' . wp_kses_post( \sprintf( __( 'The configured place is %1$s, but the key in use is stored in %2$s. It is used from there as long as it exists. To use the configured place, remove the key from %2$s and enter the encrypted values again: the configured place gets a new key.', 'personio-integration-light' ), self::get_place_label( $configured ), self::get_place_label( $args['key_place'] ) ) ) . '</p>';
			return $result;
		}

		// show the place and what to keep.
		/* translators: %1$s will be replaced by the name of a plugin, %2$s by the name of a place. */
		$result['label']       = \sprintf( __( 'The encryption key of %1$s is stored in %2$s', 'personio-integration-light' ), $args['plugin_name'], self::get_place_label( $args['key_place'] ) );
		$result['description'] = '<p>' . wp_kses_post( self::get_place_hint( $args['key_place'], $args['key_constant'] ) ) . '</p><p>' . wp_kses_post( $args['affected'] ) . '</p>';

		// the place is not recommended.
		if ( self::is_insecure_place( $args['key_place'] ) ) {
			$result['status'] = 'recommended';
		}

		// return the result.
		return $result;
	}

	/**
	 * Return whether the crypt library in use is loaded from the given plugin directory.
	 *
	 * If another plugin ships the library too, PHP loads only one copy: the first one, which is requested.
	 *
	 * @param string $plugin_file The main file of the plugin, which should provide the library.
	 *
	 * @return bool
	 */
	public static function is_library_loaded_from( string $plugin_file ): bool {
		$source = self::get_library_path();
		return '' === $source || str_starts_with( $source, wp_normalize_path( plugin_dir_path( $plugin_file ) ) );
	}

	/**
	 * Return the directory of the plugin or theme, from which the crypt library in use is loaded (e.g. "plugins/my-plugin").
	 *
	 * @return string
	 */
	public static function get_library_source(): string {
		// get the path.
		$path = self::get_library_path();

		// bail if it is unknown.
		if ( '' === $path ) {
			return '';
		}

		// return the directory of the plugin or theme, if the path is inside one.
		$roots = array(
			'plugins'    => WP_PLUGIN_DIR,
			'mu-plugins' => WPMU_PLUGIN_DIR,
			'themes'     => get_theme_root(),
		);
		foreach ( $roots as $name => $root ) {
			$root = trailingslashit( wp_normalize_path( $root ) );
			if ( str_starts_with( $path, $root ) ) {
				$parts = explode( '/', substr( $path, \strlen( $root ) ) );
				return $name . '/' . $parts[0];
			}
		}

		// return the complete path otherwise.
		return $path;
	}

	/**
	 * Return the path of the file of the crypt class in use, or an empty string.
	 *
	 * @return string
	 */
	private static function get_library_path(): string {
		// bail if the class does not exist.
		if ( ! class_exists( '\CryptForWordPress\Crypt' ) ) {
			return '';
		}

		try {
			$file = ( new ReflectionClass( '\CryptForWordPress\Crypt' ) )->getFileName();
		} catch ( ReflectionException $e ) {
			return '';
		}

		return \is_string( $file ) ? wp_normalize_path( $file ) : '';
	}
}
