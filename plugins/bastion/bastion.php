<?php
/**
 * Plugin Name:       Bastion
 * Plugin URI:        https://github.com/rkttu/wp-bastion
 * Description:       Restrict all posts to internal IP ranges by default, selectively publish chosen posts to the public internet. Fail-closed, zero external dependencies.
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            Pressento
 * Author URI:        https://github.com/rkttu
 * License:           Apache-2.0
 * License URI:       https://www.apache.org/licenses/LICENSE-2.0
 * Text Domain:       bastion
 * Domain Path:       /languages
 *
 * @package Pressento\Bastion
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'BASTION_VERSION', '0.1.0' );
define( 'BASTION_DIR', plugin_dir_path( __FILE__ ) );
define( 'BASTION_URL', plugin_dir_url( __FILE__ ) );
define( 'BASTION_FILE', __FILE__ );

// Autoload all includes.
require_once BASTION_DIR . 'includes/helpers.php';
require_once BASTION_DIR . 'includes/class-cidr-matcher.php';
require_once BASTION_DIR . 'includes/class-ip-resolver.php';
require_once BASTION_DIR . 'includes/class-zone-taxonomy.php';
require_once BASTION_DIR . 'includes/class-zone-repository.php';
require_once BASTION_DIR . 'includes/class-visibility-service.php';
require_once BASTION_DIR . 'includes/class-query-filter.php';
require_once BASTION_DIR . 'includes/class-singular-guard.php';
require_once BASTION_DIR . 'includes/class-meta-box.php';
require_once BASTION_DIR . 'includes/class-settings-page.php';
require_once BASTION_DIR . 'includes/class-admin-notices.php';
require_once BASTION_DIR . 'includes/class-bootstrap.php';

// Boot the plugin.
\Pressento\Bastion\Bootstrap::init();

// Activation hook — version checks.
register_activation_hook( __FILE__, array( \Pressento\Bastion\Bootstrap::class, 'activate' ) );
