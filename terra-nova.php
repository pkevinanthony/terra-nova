<?php
/**
 * Plugin Name:       Terra Nova
 * Plugin URI:        https://github.com/pkevinanthony/terra-nova
 * Description:       Lightweight page and content enhancements. Starts with Hero: full-screen video or image headers that look like your slider but load in a fraction of the time.
 * Version:           0.1.5
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Terra Nova
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       terra-nova
 * Update URI:        https://github.com/pkevinanthony/terra-nova
 */

defined( 'ABSPATH' ) || exit;

define( 'TN_VERSION', '0.1.5' );
define( 'TN_FILE', __FILE__ );
define( 'TN_DIR', plugin_dir_path( __FILE__ ) );
define( 'TN_URL', plugin_dir_url( __FILE__ ) );

// Updates come from GitHub releases until licensing is added.
if ( ! defined( 'TN_UPDATE_REPO' ) ) {
	define( 'TN_UPDATE_REPO', 'pkevinanthony/terra-nova' );
}

require_once TN_DIR . 'includes/class-tn-hero.php';
require_once TN_DIR . 'includes/class-tn-rs-import.php';
require_once TN_DIR . 'includes/class-tn-updater.php';

TN_Hero::init();
TN_Updater::init();

if ( is_admin() ) {
	require_once TN_DIR . 'includes/class-tn-hero-admin.php';
	TN_Hero_Admin::init();
}
