<?php
// عند حذف الإضافة من لوحة التحكم: يُحذف الجدول والإعدادات وملف قاعدة المواقع. (التعطيل وحده لا يمسح شيئاً.)
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
global $wpdb;
$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'zad_leads' ); // phpcs:ignore WordPress.DB
foreach ( array( 'zad_cl_db_version', 'zad_cl_geo_status' ) as $o ) { delete_option( $o ); }
delete_transient( 'zad_cl_sum' );
foreach ( array( 'zad_cl_purge_event', 'zad_cl_geo_update_event', 'zad_cl_geo_first' ) as $h ) { wp_clear_scheduled_hook( $h ); }
$u = wp_upload_dir( null, false );
$d = trailingslashit( $u['basedir'] ) . 'zad-geo/';
if ( is_dir( $d ) ) { foreach ( (array) glob( $d . '*' ) as $f ) { if ( is_file( $f ) ) { @unlink( $f ); } } @rmdir( $d ); } // phpcs:ignore
