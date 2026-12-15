<?php
/**
 * Tests for class PersonioIntegrationLight\PersonioIntegration\Api.
 *
 * @package personio-integration-light
 */

namespace PersonioIntegrationLight\Tests\Unit\PersonioIntegration;

use PersonioIntegrationLight\Tests\PersonioTestCase;

/**
 * Object to test functions in class PersonioIntegrationLight\PersonioIntegration\Api.
 */
class Api extends PersonioTestCase {

	/**
	 * Prepare the test environment.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		// install the db table for the API.
		\PersonioIntegrationLight\PersonioIntegration\Api::get_instance()->create_table();

		// set pseudo credentials for the API.
		update_option( 'personioIntegrationClientId', 'client id example' );
		update_option( 'personioIntegrationApiSecret', 'api secret example' );
	}

	/**
	 * Test if the returning variable is an array.
	 *
	 * @return void
	 */
	public function test_get_no_access_token(): void {
		$access_token = \PersonioIntegrationLight\PersonioIntegration\Api::get_instance()->get_access_token();
		$this->assertIsString( $access_token );
		$this->assertEmpty( $access_token );
	}

	/**
	 * Test if the returning variable is an array.
	 *
	 * @return void
	 */
	public function test_get_access_token(): void {
		// set an example token.
		set_transient( \PersonioIntegrationLight\PersonioIntegration\Api::ACCESS_TOKEN_TRANSIENT, \PersonioIntegrationLight\Plugin\Crypt::get_instance()->encrypt( 'example', \PersonioIntegrationLight\PersonioIntegration\Api::ACCESS_TOKEN_TRANSIENT ), 180 );

		// test is.
		$access_token = \PersonioIntegrationLight\PersonioIntegration\Api::get_instance()->get_access_token();
		$this->assertIsString( $access_token );
		$this->assertNotEmpty( $access_token );
	}

	/**
	 * Test if the return value is an array.
	 *
	 * @return void
	 */
	public function test_add_log_category(): void {
		$log_categories = \PersonioIntegrationLight\PersonioIntegration\Api::get_instance()->add_log_category( array() );
		$this->assertIsArray( $log_categories );
		$this->assertNotEmpty( $log_categories );
	}

	/**
	 * Test if the credentials from the settings are used if no constants are set.
	 *
	 * @return void
	 */
	public function test_credentials_from_settings(): void {
		$api_obj = \PersonioIntegrationLight\PersonioIntegration\Api::get_instance();
		$this->assertFalse( $api_obj->has_credentials_in_constants() );
		$this->assertEquals( 'client id example', $api_obj->get_client_id() );
		$this->assertEquals( 'api secret example', $api_obj->get_api_secret() );
		$this->assertTrue( $api_obj->is_credential_prepared() );
	}

	/**
	 * Test if the credentials from constants have priority over the settings.
	 *
	 * Runs in a separate process, as constants could not be removed after this test.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function test_credentials_from_constants(): void {
		\define( 'PERSONIO_INTEGRATION_LIGHT_CLIENT_ID', 'client id from constant' );
		\define( 'PERSONIO_INTEGRATION_LIGHT_API_SECRET', 'api secret from constant' );

		$api_obj = \PersonioIntegrationLight\PersonioIntegration\Api::get_instance();
		$this->assertTrue( $api_obj->has_credentials_in_constants() );
		$this->assertEquals( 'client id from constant', $api_obj->get_client_id() );
		$this->assertEquals( 'api secret from constant', $api_obj->get_api_secret() );
		$this->assertTrue( $api_obj->is_credential_prepared() );
	}

	/**
	 * Test if only one set constant is ignored.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function test_incomplete_constants_are_ignored(): void {
		\define( 'PERSONIO_INTEGRATION_LIGHT_CLIENT_ID', 'client id from constant' );

		$api_obj = \PersonioIntegrationLight\PersonioIntegration\Api::get_instance();
		$this->assertFalse( $api_obj->has_credentials_in_constants() );
		$this->assertEquals( 'client id example', $api_obj->get_client_id() );
	}

	/**
	 * Test if a changed secret in the settings does not disable the token schedule if constants are used.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function test_check_for_api_support_ignored_with_constants(): void {
		\define( 'PERSONIO_INTEGRATION_LIGHT_CLIENT_ID', 'client id from constant' );
		\define( 'PERSONIO_INTEGRATION_LIGHT_API_SECRET', 'api secret from constant' );

		update_option( 'personioIntegrationEnableApiAccessToken', 1 );
		\PersonioIntegrationLight\PersonioIntegration\Api::get_instance()->check_for_api_support( 'api secret example', '' );
		$this->assertEquals( 1, absint( get_option( 'personioIntegrationEnableApiAccessToken' ) ) );
	}

	/**
	 * Test if the fingerprint option is saved empty without constants.
	 *
	 * @return void
	 */
	public function test_sync_without_constants(): void {
		delete_option( \PersonioIntegrationLight\PersonioIntegration\Api::CONSTANTS_FINGERPRINT_OPTION );
		\PersonioIntegrationLight\PersonioIntegration\Api::get_instance()->sync_credentials_from_constants();
		$this->assertSame( '', get_option( \PersonioIntegrationLight\PersonioIntegration\Api::CONSTANTS_FINGERPRINT_OPTION ) );
	}

	/**
	 * Test if the return value is an array.
	 *
	 * @return void
	 */
	public function test_add_schedule(): void {
		$log_categories = \PersonioIntegrationLight\PersonioIntegration\Api::get_instance()->add_schedule( array() );
		$this->assertIsArray( $log_categories );
		$this->assertNotEmpty( $log_categories );
	}
}
