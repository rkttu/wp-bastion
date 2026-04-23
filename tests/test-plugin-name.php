<?php
/**
 * Backward-compatible test — verifies Bastion loaded (replaces old plugin-name check).
 */
class Test_Plugin_Name extends WP_UnitTestCase {

	/**
	 * Verify the Bastion plugin is loaded and version constant is defined.
	 */
	public function test_plugin_is_loaded(): void {
		$this->assertTrue( defined( 'BASTION_VERSION' ) );
	}
}
