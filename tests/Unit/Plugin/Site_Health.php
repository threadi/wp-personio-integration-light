<?php
/**
 * Tests for class PersonioIntegrationLight\Plugin\Admin\Site_Health.
 *
 * @package personio-integration-light
 */

namespace PersonioIntegrationLight\Tests\Unit\Plugin;

use PersonioIntegrationLight\Tests\PersonioTestCase;

/**
 * Object to test functions in class PersonioIntegrationLight\Plugin\Admin\Site_Health.
 */
class Site_Health extends PersonioTestCase {

	/**
	 * Test if the debug info contains only values which are supported by WordPress (max. one level of arrays).
	 *
	 * @return void
	 */
	public function test_add_debug_info_without_nested_arrays(): void {
		// set a nested value.
		update_option( 'personio_integration_schedules', array( 'example' => array( 'settings' => array( 'a' => 'b' ) ) ) );

		// get the debug info.
		$debug_information = \PersonioIntegrationLight\Plugin\Admin\Site_Health::get_instance()->add_debug_info( array() );
		$fields            = $debug_information['personio-integration-light']['fields'];
		$this->assertArrayHasKey( 'personio_integration_schedules', $fields );
		$this->assertStringContainsString( '"a":"b"', $fields['personio_integration_schedules']['value']['example'] );

		// check all values.
		foreach ( $fields as $name => $field ) {
			foreach ( (array) $field['value'] as $entry ) {
				$this->assertIsNotArray( $entry, $name );
			}
		}
	}
}
