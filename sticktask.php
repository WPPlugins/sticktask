<?php
/**
 * Plugin Name:       StickTask
 * Plugin URI:        https://manhastudio.com/sticktask/
 * Description:       Manage contextual notes, team tasks, and collaboration directly in WordPress with a floating workspace.
 * Version:           1.0.7
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            ManhaStudio
 * Author URI:        https://manhastudio.com/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       sticktask
 *
 * @package StickTask
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'STICKTASK_VERSION', '1.0.7' );
define( 'STICKTASK_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'STICKTASK_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once STICKTASK_PLUGIN_DIR . 'includes/class-sticktask-access.php';
require_once STICKTASK_PLUGIN_DIR . 'includes/class-sticktask-cpt.php';
require_once STICKTASK_PLUGIN_DIR . 'includes/class-sticktask-rest-api.php';
require_once STICKTASK_PLUGIN_DIR . 'includes/class-sticktask-assets.php';

StickTask_CPT::init();
add_action( 'rest_api_init', array( 'StickTask_REST_API', 'register_routes' ) );
add_action( 'init', array( 'StickTask_Assets', 'init' ) );
