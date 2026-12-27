<?php
defined( 'ABSPATH' ) || exit;
/**
 * الجدول {prefix}zad_leads + المهام المجدولة (حذف الأقدم من 12 شهراً، تحديث قاعدة المواقع شهرياً).
 * الوقت يُخزَّن UTC. v2: عمود ip لعرضه للمدير بجوار المدينة (يمكن إيقاف حفظه بفلتر zad_cl_store_ip)، مع ip_hash للفلترة.
 */

function zad_cl_table() {
	global $wpdb;
	return $wpdb->prefix . 'zad_leads';
}

function zad_cl_install_table() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$t       = zad_cl_table();
	$charset = $wpdb->get_charset_collate();
	// dbDelta: سطران بعد PRIMARY KEY، وكل مفتاح في سطر.
	$sql = "CREATE TABLE {$t} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  created_at datetime NOT NULL,
  type varchar(10) NOT NULL DEFAULT '',
  post_id bigint(20) unsigned NOT NULL DEFAULT 0,
  page_url varchar(500) NOT NULL DEFAULT '',
  btn varchar(40) NOT NULL DEFAULT '',
  device varchar(10) NOT NULL DEFAULT '',
  source varchar(10) NOT NULL DEFAULT '',
  country char(2) NOT NULL DEFAULT '',
  city varchar(100) NOT NULL DEFAULT '',
  ip_hash char(32) NOT NULL DEFAULT '',
  ip varchar(45) NOT NULL DEFAULT '',
  PRIMARY KEY  (id),
  KEY created_at (created_at),
  KEY type_created (type,created_at),
  KEY post_created (post_id,created_at),
  KEY iph_created (ip_hash,created_at)
) {$charset};";
	dbDelta( $sql );
	update_option( 'zad_cl_db_version', ZAD_CL_DB_VERSION, false );
}

/** تحديث الجدول لو تغيّر الإصدار (بعد تحديث الإضافة بدون إعادة تفعيل). */
add_action( 'plugins_loaded', function () {
	if ( get_option( 'zad_cl_db_version' ) !== ZAD_CL_DB_VERSION ) {
		zad_cl_install_table();
	}
} );

/* ---------------- WP-Cron ---------------- */
add_filter( 'cron_schedules', function ( $s ) {
	$s['zad_cl_monthly'] = array( 'interval' => 30 * DAY_IN_SECONDS, 'display' => 'كل 30 يوماً' );
	return $s;
} );

function zad_cl_schedule() {
	if ( ! wp_next_scheduled( 'zad_cl_purge_event' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'zad_cl_purge_event' );
	}
	if ( ! wp_next_scheduled( 'zad_cl_geo_update_event' ) ) {
		wp_schedule_event( time() + DAY_IN_SECONDS, 'zad_cl_monthly', 'zad_cl_geo_update_event' );
	}
}
// لو اتمسحت المهام لأي سبب (نقل الموقع مثلاً) ترجع تلقائياً.
add_action( 'init', function () {
	if ( ! wp_next_scheduled( 'zad_cl_purge_event' ) || ! wp_next_scheduled( 'zad_cl_geo_update_event' ) ) { zad_cl_schedule(); }
} );

/** حذف السجلات الأقدم من 12 شهراً (على دفعات حتى لا يثقل السيرفر). */
add_action( 'zad_cl_purge_event', 'zad_cl_purge' );
function zad_cl_purge() {
	global $wpdb;
	$t   = zad_cl_table();
	$cut = gmdate( 'Y-m-d H:i:s', strtotime( '-12 months' ) );
	for ( $i = 0; $i < 20; $i++ ) {
		$n = $wpdb->query( $wpdb->prepare( "DELETE FROM {$t} WHERE created_at < %s LIMIT 5000", $cut ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $n || $n < 5000 ) { break; }
	}
}
