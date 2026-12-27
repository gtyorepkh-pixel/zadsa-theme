<?php
defined( 'ABSPATH' ) || exit;
/**
 * البلد والمدينة من قاعدة DB-IP Lite City (mmdb، رخصة CC BY 4.0) بمكتبة MaxMind DB Reader (PHP خالص).
 * القاعدة في wp-content/uploads/zad-geo/ وتتحدث شهرياً بـ WP-Cron. بدون القاعدة: البلد من ترويسة CF-IPCountry لو وُجدت.
 */

function zad_cl_geo_dir() {
	$u = wp_upload_dir( null, false );
	return trailingslashit( $u['basedir'] ) . 'zad-geo/';
}
function zad_cl_geo_file() { return zad_cl_geo_dir() . 'dbip-city-lite.mmdb'; }
/** الحد الأدنى لحجم الملف الصحيح (قاعدة DB-IP City الحقيقية أكبر بكثير)؛ الفلتر للاختبار فقط. */
function zad_cl_geo_min_size() { return (int) apply_filters( 'zad_cl_geo_min_size', 1000000 ); }
function zad_cl_geo_file_ok() { $f = zad_cl_geo_file(); return is_file( $f ) && filesize( $f ) > zad_cl_geo_min_size(); }

/** يسجّل تحميل مكتبة MaxMind المرفقة، إلا لو الفئة محمّلة أصلاً من إضافة أخرى (WooCommerce مثلاً). */
function zad_cl_geo_autoload() {
	static $done = false;
	if ( $done || class_exists( '\MaxMind\Db\Reader', false ) ) { return; }
	$done = true;
	$base = ZAD_CL_DIR . 'vendor/maxmind-db/';
	spl_autoload_register( function ( $c ) use ( $base ) {
		if ( 0 !== strpos( $c, 'MaxMind\\Db\\' ) ) { return; }
		$f = $base . str_replace( '\\', '/', $c ) . '.php';
		if ( is_file( $f ) ) { require_once $f; }
	} );
}

/** المكتبة المرفقة، إلا لو كانت نفس الفئة محمّلة أصلاً من إضافة أخرى (WooCommerce مثلاً). */
function zad_cl_geo_reader() {
	static $reader = null, $tried = false;
	if ( $tried ) { return $reader; }
	if ( ! zad_cl_geo_file_ok() ) { return null; } // غياب الملف لا يُخزَّن: لو نزل لاحقاً في نفس العملية يُستعمل
	$tried = true;
	zad_cl_geo_autoload();
	try {
		$reader = new \MaxMind\Db\Reader( zad_cl_geo_file() );
	} catch ( \Throwable $e ) {
		$reader = null;
		update_option( 'zad_cl_geo_status', array( 'time' => time(), 'ok' => false, 'msg' => 'تعذّر فتح القاعدة: ' . $e->getMessage() ), false );
	}
	return $reader;
}

/** @return array{country:string,city:string} رمز البلد (حرفان) واسم المدينة (عربي لو متاح). */
function zad_cl_geo_lookup( $ip ) {
	$out = array( 'country' => '', 'city' => '' );
	$r   = zad_cl_geo_reader();
	if ( $r && $ip && filter_var( $ip, FILTER_VALIDATE_IP ) ) {
		try {
			$rec = $r->get( $ip );
			if ( is_array( $rec ) ) {
				$out['country'] = strtoupper( (string) ( $rec['country']['iso_code'] ?? '' ) );
				$out['city']    = zad_cl_city_clean( $rec['city']['names']['en'] ?? '' );
			}
		} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
		}
	}
	// احتياطي البلد: ترويسة Cloudflare.
	if ( '' === $out['country'] && ! empty( $_SERVER['HTTP_CF_IPCOUNTRY'] ) && function_exists( 'zad_cl_from_cloudflare' ) && zad_cl_from_cloudflare() ) {
		$cc = strtoupper( sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_IPCOUNTRY'] ) ) );
		if ( preg_match( '/^[A-Z]{2}$/', $cc ) && ! in_array( $cc, array( 'XX', 'T1' ), true ) ) { $out['country'] = $cc; }
	}
	return $out;
}

/* ---------------- التنزيل والتحديث ---------------- */

/** يحمّل قاعدة الشهر الحالي (وإلا الشهر السابق)، يفكّ ضغطها، يتأكد منها، ثم يبدّلها ذرّياً. @return true|string true عند النجاح أو رسالة الخطأ. */
function zad_cl_geo_update( $force = false ) {
	if ( ! $force && zad_cl_geo_file_ok() && ( time() - filemtime( zad_cl_geo_file() ) ) < 25 * DAY_IN_SECONDS ) { return true; }
	if ( ! function_exists( 'gzopen' ) ) { return 'إضافة zlib غير متاحة على الخادم.'; }
	require_once ABSPATH . 'wp-admin/includes/file.php';
	@set_time_limit( 600 ); // phpcs:ignore
	$dir = zad_cl_geo_dir();
	if ( ! wp_mkdir_p( $dir ) ) { return 'تعذّر إنشاء مجلد ' . $dir; }
	if ( ! is_file( $dir . 'index.php' ) ) { @file_put_contents( $dir . 'index.php', "<?php // silence\n" ); } // phpcs:ignore
	if ( ! is_file( $dir . '.htaccess' ) ) { @file_put_contents( $dir . '.htaccess', "Options -Indexes\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" ); } // phpcs:ignore
	$err = '';
	foreach ( array( gmdate( 'Y-m' ), gmdate( 'Y-m', strtotime( 'first day of last month' ) ) ) as $ym ) {
		$url = (string) apply_filters( 'zad_cl_geo_url', 'https://download.db-ip.com/free/dbip-city-lite-' . $ym . '.mmdb.gz', $ym );
		$gz  = download_url( $url, 600 );
		if ( is_wp_error( $gz ) ) { $err = $gz->get_error_message(); continue; }
		$tmp = $dir . 'new-' . wp_generate_password( 8, false ) . '.mmdb';
		$in  = gzopen( $gz, 'rb' );
		$out = $in ? fopen( $tmp, 'wb' ) : false;
		if ( ! $in || ! $out ) { @unlink( $gz ); $err = 'تعذّر فكّ الضغط.'; continue; } // phpcs:ignore
		$written = 0; $max = 600 * 1048576; // سقف لحجم الملف بعد فك الضغط (الحقيقي ~120MB) حماية من قنبلة الضغط
		while ( ! gzeof( $in ) ) { $chunk = gzread( $in, 1048576 ); $written += strlen( (string) $chunk ); if ( $written > $max ) { break; } fwrite( $out, $chunk ); }
		$too_big = $written > $max;
		gzclose( $in ); fclose( $out ); @unlink( $gz ); // phpcs:ignore
		if ( $too_big || ! zad_cl_geo_validate( $tmp ) ) { @unlink( $tmp ); $err = 'الملف المنزَّل غير صالح.'; continue; } // phpcs:ignore
		if ( ! @rename( $tmp, zad_cl_geo_file() ) ) { @unlink( $tmp ); return 'تعذّر استبدال القاعدة القديمة.'; } // phpcs:ignore
		update_option( 'zad_cl_geo_status', array( 'time' => time(), 'ok' => true, 'msg' => 'تم تحديث القاعدة (' . $ym . ')' ), false );
		return true;
	}
	update_option( 'zad_cl_geo_status', array( 'time' => time(), 'ok' => false, 'msg' => $err ?: 'فشل التنزيل' ), false );
	return $err ?: 'فشل التنزيل';
}

/** يتأكد أن الملف قاعدة MaxMind سليمة من نوع City وبداخلها بيانات. */
function zad_cl_geo_validate( $file ) {
	if ( ! is_file( $file ) || filesize( $file ) < zad_cl_geo_min_size() ) { return false; }
	zad_cl_geo_autoload();
	try {
		$r  = new \MaxMind\Db\Reader( $file );
		$ok = $r->metadata()->recordSize > 0 && $r->metadata()->nodeCount > 0 && false !== stripos( (string) $r->metadata()->databaseType, 'city' );
		$r->close();
		return $ok;
	} catch ( \Throwable $e ) {
		return false;
	}
}

add_action( 'zad_cl_geo_update_event', function () { zad_cl_geo_update( false ); } );
add_action( 'zad_cl_geo_first', function () { zad_cl_geo_update( true ); } );

/* ---------------- الأسماء (إنجليزي كما في القاعدة) ---------------- */

/** اسم البلد بالإنجليزي من رمزه (intl لو متاح، وإلا خريطة للأشهر، وإلا الرمز نفسه). */
function zad_cl_country_name( $code ) {
	$code = strtoupper( (string) $code );
	if ( '' === $code ) { return 'Unknown'; }
	static $m = array(
		'SA' => 'Saudi Arabia', 'AE' => 'United Arab Emirates', 'KW' => 'Kuwait', 'QA' => 'Qatar', 'BH' => 'Bahrain', 'OM' => 'Oman', 'YE' => 'Yemen',
		'EG' => 'Egypt', 'JO' => 'Jordan', 'LB' => 'Lebanon', 'SY' => 'Syria', 'IQ' => 'Iraq', 'PS' => 'Palestine', 'SD' => 'Sudan', 'LY' => 'Libya',
		'TN' => 'Tunisia', 'DZ' => 'Algeria', 'MA' => 'Morocco', 'TR' => 'Turkey', 'IR' => 'Iran', 'PK' => 'Pakistan', 'IN' => 'India', 'BD' => 'Bangladesh',
		'PH' => 'Philippines', 'ID' => 'Indonesia', 'US' => 'United States', 'GB' => 'United Kingdom', 'DE' => 'Germany', 'FR' => 'France', 'NL' => 'Netherlands',
		'IE' => 'Ireland', 'CA' => 'Canada', 'SG' => 'Singapore', 'CN' => 'China', 'RU' => 'Russia', 'IT' => 'Italy', 'ES' => 'Spain', 'SE' => 'Sweden',
		'FI' => 'Finland', 'UA' => 'Ukraine', 'BR' => 'Brazil', 'AU' => 'Australia', 'JP' => 'Japan', 'KR' => 'South Korea',
	);
	if ( class_exists( 'Locale' ) ) {
		$n = \Locale::getDisplayRegion( '-' . $code, 'en' );
		if ( $n && $n !== $code && $n !== '-' . $code ) { return $n; }
	}
	return $m[ $code ] ?? $code;
}

/** اسم المدينة كما في DB-IP، بدون الأقواس (Riyadh (Ad Dhubbat) ← Riyadh) ليتجمّع العدّ تحت اسم واحد. */
function zad_cl_city_clean( $en ) {
	$en = trim( preg_replace( '/\s*\([^)]*\)\s*/u', ' ', (string) $en ) );
	return $en;
}
