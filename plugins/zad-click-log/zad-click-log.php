<?php
/**
 * Plugin Name: سجل الضغطات (زاد)
 * Description: يسجّل ضغطات الاتصال والواتساب (ونماذج الطلب) على السيرفر نفسه، مستقلاً عن GA4 ومانعات الإعلانات. يعرض الإحصاءات (وعنوان IP لكل ضغطة) للمدير فقط.
 * Version: 1.0.3
 * Requires PHP: 7.4
 * Requires at least: 5.8
 * Author: Zad
 * License: GPL-2.0-or-later
 * Text Domain: zad-click-log
 *
 * ملاحظة الإسناد: IP Geolocation by DB-IP (https://db-ip.com), قاعدة DB-IP Lite تحت رخصة CC BY 4.0.
 */

defined( 'ABSPATH' ) || exit;

define( 'ZAD_CL_VERSION', '1.0.3' );
define( 'ZAD_CL_FILE', __FILE__ );
define( 'ZAD_CL_DIR', plugin_dir_path( __FILE__ ) );
define( 'ZAD_CL_URL', plugin_dir_url( __FILE__ ) );
define( 'ZAD_CL_DB_VERSION', '2' );

require_once ZAD_CL_DIR . 'includes/db.php';
require_once ZAD_CL_DIR . 'includes/geo.php';
require_once ZAD_CL_DIR . 'includes/track.php';
require_once ZAD_CL_DIR . 'includes/admin.php';

register_activation_hook( __FILE__, 'zad_cl_activate' );
register_deactivation_hook( __FILE__, 'zad_cl_deactivate' );

function zad_cl_activate() {
	zad_cl_install_table();
	zad_cl_schedule();
	// أول تنزيل لقاعدة المواقع بعد دقيقة من التفعيل، حتى لا يبطئ التفعيل نفسه.
	if ( ! zad_cl_geo_file_ok() && ! wp_next_scheduled( 'zad_cl_geo_first' ) ) {
		wp_schedule_single_event( time() + 60, 'zad_cl_geo_first' );
	}
}

function zad_cl_deactivate() {
	foreach ( array( 'zad_cl_purge_event', 'zad_cl_geo_update_event', 'zad_cl_geo_first' ) as $hook ) {
		wp_clear_scheduled_hook( $hook );
	}
}
