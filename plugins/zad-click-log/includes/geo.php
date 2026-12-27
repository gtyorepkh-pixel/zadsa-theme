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
				$names          = $rec['city']['names'] ?? array();
				$en             = (string) ( $names['en'] ?? '' );
				$ar             = (string) ( $names['ar'] ?? '' );
				$out['city']    = '' !== $ar ? $ar : zad_cl_city_ar( $en );
			}
		} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
		}
	}
	// احتياطي البلد: ترويسة Cloudflare.
	if ( '' === $out['country'] && ! empty( $_SERVER['HTTP_CF_IPCOUNTRY'] ) ) {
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
	$err = '';
	foreach ( array( gmdate( 'Y-m' ), gmdate( 'Y-m', strtotime( 'first day of last month' ) ) ) as $ym ) {
		$url = (string) apply_filters( 'zad_cl_geo_url', 'https://download.db-ip.com/free/dbip-city-lite-' . $ym . '.mmdb.gz', $ym );
		$gz  = download_url( $url, 600 );
		if ( is_wp_error( $gz ) ) { $err = $gz->get_error_message(); continue; }
		$tmp = $dir . 'new-' . wp_generate_password( 8, false ) . '.mmdb';
		$in  = gzopen( $gz, 'rb' );
		$out = $in ? fopen( $tmp, 'wb' ) : false;
		if ( ! $in || ! $out ) { @unlink( $gz ); $err = 'تعذّر فكّ الضغط.'; continue; } // phpcs:ignore
		while ( ! gzeof( $in ) ) { fwrite( $out, gzread( $in, 1048576 ) ); }
		gzclose( $in ); fclose( $out ); @unlink( $gz ); // phpcs:ignore
		if ( ! zad_cl_geo_validate( $tmp ) ) { @unlink( $tmp ); $err = 'الملف المنزَّل غير صالح.'; continue; } // phpcs:ignore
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

/* ---------------- الأسماء بالعربي ---------------- */

/** اسم البلد بالعربي من رمزه. */
function zad_cl_country_ar( $code ) {
	$code = strtoupper( (string) $code );
	if ( '' === $code ) { return 'غير معروف'; }
	static $m = array(
		'SA' => 'السعودية', 'AE' => 'الإمارات', 'KW' => 'الكويت', 'QA' => 'قطر', 'BH' => 'البحرين', 'OM' => 'عُمان', 'YE' => 'اليمن',
		'EG' => 'مصر', 'JO' => 'الأردن', 'LB' => 'لبنان', 'SY' => 'سوريا', 'IQ' => 'العراق', 'PS' => 'فلسطين', 'SD' => 'السودان',
		'LY' => 'ليبيا', 'TN' => 'تونس', 'DZ' => 'الجزائر', 'MA' => 'المغرب', 'MR' => 'موريتانيا', 'SO' => 'الصومال', 'DJ' => 'جيبوتي',
		'TR' => 'تركيا', 'IR' => 'إيران', 'PK' => 'باكستان', 'IN' => 'الهند', 'BD' => 'بنغلاديش', 'PH' => 'الفلبين', 'ID' => 'إندونيسيا',
		'US' => 'الولايات المتحدة', 'GB' => 'المملكة المتحدة', 'DE' => 'ألمانيا', 'FR' => 'فرنسا', 'NL' => 'هولندا', 'IE' => 'أيرلندا',
		'CA' => 'كندا', 'SG' => 'سنغافورة', 'CN' => 'الصين', 'RU' => 'روسيا', 'IT' => 'إيطاليا', 'ES' => 'إسبانيا', 'SE' => 'السويد', 'FI' => 'فنلندا',
		'LT' => 'ليتوانيا', 'UA' => 'أوكرانيا', 'BR' => 'البرازيل', 'AU' => 'أستراليا', 'JP' => 'اليابان', 'KR' => 'كوريا الجنوبية',
	);
	if ( isset( $m[ $code ] ) ) { return $m[ $code ]; }
	if ( class_exists( 'Locale' ) ) {
		$n = \Locale::getDisplayRegion( '-' . $code, 'ar' );
		if ( $n && $n !== $code && $n !== '-' . $code ) { return $n; }
	}
	return $code;
}

/** اسم المدينة بالعربي لأشهر المدن، وإلا الاسم الإنجليزي كما هو. */
function zad_cl_city_ar( $en ) {
	$en = trim( (string) $en );
	if ( '' === $en ) { return ''; }
	$base = trim( preg_replace( '/\s*\([^)]*\)\s*/u', ' ', $en ) ); // «Riyadh (Ad Dhubbat)» ← «Riyadh» (DB-IP أسماؤها إنجليزية فقط)
	static $m = array(
		'riyadh' => 'الرياض', 'jeddah' => 'جدة', 'jiddah' => 'جدة', 'mecca' => 'مكة المكرمة', 'makkah' => 'مكة المكرمة', 'medina' => 'المدينة المنورة', 'madinah' => 'المدينة المنورة',
		'dammam' => 'الدمام', 'ad dammam' => 'الدمام', 'khobar' => 'الخبر', 'al khobar' => 'الخبر', 'dhahran' => 'الظهران', 'qatif' => 'القطيف', 'al qatif' => 'القطيف',
		'jubail' => 'الجبيل', 'al jubail' => 'الجبيل', 'taif' => 'الطائف', 'at taif' => 'الطائف', 'buraydah' => 'بريدة', 'buraidah' => 'بريدة', 'unaizah' => 'عنيزة', 'unayzah' => 'عنيزة',
		'tabuk' => 'تبوك', 'abha' => 'أبها', 'khamis mushait' => 'خميس مشيط', 'hail' => 'حائل', "ha'il" => 'حائل', 'jazan' => 'جازان', 'jizan' => 'جازان', 'najran' => 'نجران',
		'ad diriyah' => 'الدرعية', 'diriyah' => 'الدرعية', 'al qassim' => 'القصيم', 'al-hasa' => 'الأحساء', 'al ahsa' => 'الأحساء', 'yanbu' => 'ينبع', 'yanbu al bahr' => 'ينبع', 'hofuf' => 'الهفوف', 'al hofuf' => 'الهفوف', 'al hufuf' => 'الهفوف', 'mubarraz' => 'المبرز', 'al mubarraz' => 'المبرز',
		'kharj' => 'الخرج', 'al kharj' => 'الخرج', 'sakaka' => 'سكاكا', 'arar' => 'عرعر', 'al baha' => 'الباحة', 'baha' => 'الباحة', 'hafar al-batin' => 'حفر الباطن',
		'hafar al batin' => 'حفر الباطن', 'al qunfudhah' => 'القنفذة', 'rabigh' => 'رابغ', 'al majmaah' => 'المجمعة', 'majmaah' => 'المجمعة', 'dawadmi' => 'الدوادمي', 'ad dawadimi' => 'الدوادمي',
		'dubai' => 'دبي', 'abu dhabi' => 'أبوظبي', 'sharjah' => 'الشارقة', 'ajman' => 'عجمان', 'al ain' => 'العين', 'ras al khaimah' => 'رأس الخيمة', 'doha' => 'الدوحة',
		'kuwait city' => 'مدينة الكويت', 'manama' => 'المنامة', 'muscat' => 'مسقط', 'sanaa' => 'صنعاء', "sana'a" => 'صنعاء', 'aden' => 'عدن',
		'cairo' => 'القاهرة', 'giza' => 'الجيزة', 'alexandria' => 'الإسكندرية', 'amman' => 'عمّان', 'beirut' => 'بيروت', 'baghdad' => 'بغداد', 'damascus' => 'دمشق',
		'khartoum' => 'الخرطوم', 'casablanca' => 'الدار البيضاء', 'rabat' => 'الرباط', 'tunis' => 'تونس', 'algiers' => 'الجزائر', 'tripoli' => 'طرابلس',
		'istanbul' => 'إسطنبول', 'ankara' => 'أنقرة', 'london' => 'لندن', 'paris' => 'باريس', 'new york' => 'نيويورك', 'frankfurt am main' => 'فرانكفورت',
	);
	$k = strtolower( '' !== $base ? $base : $en );
	return $m[ $k ] ?? $en;
}
