<?php
/**
 * اختبار إضافة «سجل الضغطات (زاد)» على ووردبريس حقيقي (SQLite). تشغيل:
 *   php tools/wptest/clicklog-test.php /path/to/GeoIP2-City-Test.mmdb
 * الإضافة لازم تكون مفعّلة في /tmp/wpsite (setup.sh ثم ln -s plugins/zad-click-log).
 */
require '/tmp/wpsite/wp-load.php';
global $wpdb;
$mm = $argv[1] ?? '';
$ok = 0; $bad = 0;
function chk( $name, $cond, $info = '' ) { global $ok, $bad; if ( $cond ) { $ok++; echo "  ok  $name\n"; } else { $bad++; echo "FAIL  $name $info\n"; } }
function set_req( $ip, $ua ) { $_SERVER['REMOTE_ADDR'] = $ip; $_SERVER['HTTP_USER_AGENT'] = $ua; unset( $_SERVER['HTTP_CF_CONNECTING_IP'], $_SERVER['HTTP_CF_IPCOUNTRY'] ); }
$UA = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1';
$UD = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36';
$t  = zad_cl_table();
$wpdb->query( "DELETE FROM {$t}" );
foreach ( (array) glob( zad_cl_geo_dir() . '*.mmdb' ) as $old ) { unlink( $old ); } // يبدأ بلا قاعدة (الاختبار يضع ملفه الخاص)
wp_set_current_user( 0 );

echo "== الجدول ==\n";
$cols = array_column( $wpdb->get_results( "DESCRIBE {$t}", ARRAY_A ), 'Field' );
chk( 'الأعمدة المطلوبة', array() === array_diff( array( 'id', 'created_at', 'type', 'post_id', 'page_url', 'btn', 'device', 'source', 'country', 'city', 'ip_hash' ), $cols ), implode( ',', $cols ) );
chk( 'عمود ip موجود (v2)', in_array( 'ip', $cols, true ) );

echo "== الفلاتر ==\n";
set_req( '203.0.113.5', 'curl/8.0' );               chk( 'بوت (curl) مرفوض', 'bot' === zad_cl_record( 'whatsapp', 'header', 0, '/', '' ) );
set_req( '203.0.113.5', '' );                       chk( 'UA فارغ مرفوض', 'bot' === zad_cl_record( 'whatsapp', 'header', 0, '/', '' ) );
set_req( '203.0.113.5', 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)' ); chk( 'Googlebot مرفوض', 'bot' === zad_cl_record( 'call', 'header', 0, '/', '' ) );
set_req( '203.0.113.5', $UA );
$admin = get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0]; wp_set_current_user( $admin->ID );
chk( 'ضغطة المدير المسجّل مرفوضة', 'admin' === zad_cl_record( 'whatsapp', 'header', 0, '/', '' ) );
wp_set_current_user( 0 );
chk( 'نوع غير معروف مرفوض', 'bad' === zad_cl_record( 'sms', 'header', 0, '/', '' ) );
chk( 'ضغطة سليمة تُسجَّل', 'ok' === zad_cl_record( 'whatsapp', 'header', 0, '/cleaning/tanks/riyadh/?utm=x#a', 'www.google.com.sa' ) );
chk( 'تكرار نفس الزر خلال 60 ث مرفوض', 'dup' === zad_cl_record( 'whatsapp', 'header', 0, '/cleaning/tanks/riyadh/', 'www.google.com.sa' ) );
chk( 'زر آخر من نفس الجهاز يُسجَّل', 'ok' === zad_cl_record( 'call', 'footer', 0, '/', '' ) );
$wpdb->query( "UPDATE {$t} SET created_at = '" . gmdate( 'Y-m-d H:i:s', time() - 120 ) . "' WHERE btn='header'" );
chk( 'نفس الزر بعد 60 ث يُسجَّل', 'ok' === zad_cl_record( 'whatsapp', 'header', 0, '/', '' ) );
$r = $wpdb->get_row( "SELECT * FROM {$t} WHERE type='whatsapp' AND source='google'", ARRAY_A );
chk( 'الرابط بدون query/hash', '/cleaning/tanks/riyadh/' === $r['page_url'], $r['page_url'] );
chk( 'الجهاز موبايل', 'mobile' === $r['device'] );
chk( 'المصدر google', 'google' === $r['source'] );
chk( 'ip_hash من 32 حرفاً وليس IP', 32 === strlen( $r['ip_hash'] ) && false === strpos( $r['ip_hash'], '203.0.113.5' ) );
chk( 'الـIP محفوظ في عمود ip', '203.0.113.5' === $r['ip'], $r['ip'] );
$all = $wpdb->get_results( "SELECT * FROM {$t}", ARRAY_A ); $dump = json_encode( $all );
$hashonly = json_encode( array_map( function ( $x ) { return $x['ip_hash']; }, $all ) ); chk( 'ip_hash لا يحتوي الـIP', false === strpos( $hashonly, '203.0.113' ) );
add_filter( 'zad_cl_store_ip', '__return_false' ); set_req( '203.0.113.88', $UA ); zad_cl_record( 'call', 'noip', 0, '/', '' ); remove_all_filters( 'zad_cl_store_ip' ); chk( 'فلتر zad_cl_store_ip=false لا يحفظ الـIP', '' === (string) $wpdb->get_var( "SELECT ip FROM {$t} WHERE btn='noip'" ) ); set_req( '203.0.113.5', $UA );
set_req( '203.0.113.5', $UD ); chk( 'الجهاز كمبيوتر', 'desktop' === zad_cl_device( $UD ) );
// حد 30/ساعة: نفس الـip_hash بأزرار مختلفة
set_req( '198.51.100.9', $UA );
$res = array();
for ( $i = 1; $i <= 33; $i++ ) { $res[] = zad_cl_record( 'whatsapp', 'btn' . $i, 0, '/', '' ); }
chk( 'أول 30 تُسجَّل', 30 === count( array_keys( $res, 'ok', true ) ), json_encode( array_count_values( $res ) ) );
chk( 'ما بعد 30 في الساعة مرفوض (limit)', 3 === count( array_keys( $res, 'limit', true ) ) );
set_req( '198.51.100.10', $UA ); chk( 'IP آخر غير متأثر بالحد', 'ok' === zad_cl_record( 'whatsapp', 'btn1', 0, '/', '' ) );

echo "== انتحال IP ==\n";
set_req( '203.0.113.50', $UA ); $_SERVER['HTTP_CF_CONNECTING_IP'] = '9.9.9.9'; chk( 'CF-Connecting-IP من غير Cloudflare يُتجاهل', '203.0.113.50' === zad_cl_client_ip() );
$_SERVER['HTTP_X_FORWARDED_FOR'] = '8.8.8.8'; chk( 'X-Forwarded-For لا يُستعمل', '203.0.113.50' === zad_cl_client_ip() );
$_SERVER['REMOTE_ADDR'] = '173.245.48.5'; chk( 'من Cloudflare: يُقبل CF-Connecting-IP', '9.9.9.9' === zad_cl_client_ip() );
$_SERVER['REMOTE_ADDR'] = '2606:4700::1'; $_SERVER['HTTP_CF_CONNECTING_IP'] = '2001:db8::5'; chk( 'IPv6 Cloudflare', '2001:db8::5' === zad_cl_client_ip() );
$_SERVER['REMOTE_ADDR'] = '173.245.64.1'; chk( 'خارج نطاق CF (173.245.64.x) لا يُوثق', '173.245.64.1' === zad_cl_client_ip() );
unset( $_SERVER['HTTP_CF_CONNECTING_IP'], $_SERVER['HTTP_X_FORWARDED_FOR'] );
echo "== المصدر ==\n";
foreach ( array( '' => 'direct', 'www.google.com' => 'google', 'google.com.sa' => 'google', 'chatgpt.com' => 'ai', 'www.perplexity.ai' => 'ai', 'gemini.google.com' => 'ai', 'claude.ai' => 'ai', 'bing.com' => 'referral', 'facebook.com' => 'referral', 'evil<script>' => 'direct', 'google.evil.com' => 'referral' ) as $h => $exp ) {
	chk( "مصدر «{$h}» ← {$exp}", $exp === zad_cl_classify_source( $h ), zad_cl_classify_source( $h ) );
}
$own = wp_parse_url( home_url(), PHP_URL_HOST ); chk( 'موقعك نفسه = direct', 'direct' === zad_cl_classify_source( 'www.' . $own ) );

echo "== نموذج الطلب (hook الثيم) ==\n";
set_req( '192.0.2.77', $UA ); $_COOKIE['zcl_ref'] = rawurlencode( 'chatgpt.com' );
do_action( 'zad_lead_created', 999, array( 'page_id' => 0, 'source' => home_url( '/cleaning/tanks/jeddah/' ) ) );
$f = $wpdb->get_row( "SELECT * FROM {$t} WHERE type='form'", ARRAY_A );
chk( 'سجل form بمصدر ai ومسار الصفحة', $f && 'ai' === $f['source'] && '/cleaning/tanks/jeddah/' === $f['page_url'], json_encode( $f ) );

echo "== الجغرافيا ==\n";
chk( 'بدون قاعدة: ملف غير جاهز', ! zad_cl_geo_file_ok() );
set_req( '2.125.160.216', $UA ); $_SERVER['HTTP_CF_IPCOUNTRY'] = 'sa';
chk( 'CF-IPCountry من غير Cloudflare يُتجاهل (انتحال)', '' === zad_cl_geo_lookup( '2.125.160.216' )['country'] );
$_SERVER['REMOTE_ADDR'] = '173.245.48.5'; // نطاق Cloudflare
$g = zad_cl_geo_lookup( '2.125.160.216' ); chk( 'احتياطي CF-IPCountry للبلد', 'SA' === $g['country'] && '' === $g['city'], json_encode( $g ) );
$_SERVER['HTTP_CF_IPCOUNTRY'] = 'XX'; chk( 'CF XX يُتجاهل', '' === zad_cl_geo_lookup( '2.125.160.216' )['country'] ); unset( $_SERVER['HTTP_CF_IPCOUNTRY'] );
if ( $mm && is_file( $mm ) ) {
	add_filter( 'zad_cl_geo_min_size', function () { return 1000; } );
	wp_mkdir_p( zad_cl_geo_dir() ); copy( $mm, zad_cl_geo_file() );
	chk( 'القاعدة الاختبارية تُقبل', zad_cl_geo_file_ok() && zad_cl_geo_validate( zad_cl_geo_file() ) );
	$g = zad_cl_geo_lookup( '2.125.160.216' ); chk( 'IP معروف ← بلد ومدينة', 'GB' === $g['country'] && 'Boxford' === $g['city'], json_encode( $g, JSON_UNESCAPED_UNICODE ) );
	chk( 'IP غير موجود ← فارغ', '' === zad_cl_geo_lookup( '10.0.0.1' )['country'] );
	chk( 'IP غير صالح لا يكسر', '' === zad_cl_geo_lookup( 'abc' )['country'] );
	set_req( '2.125.160.216', $UA ); zad_cl_record( 'call', 'sidebar', 0, '/x/', '' );
	$row = $wpdb->get_row( "SELECT country, city FROM {$t} WHERE btn='sidebar'", ARRAY_A ); chk( 'التسجيل يحفظ البلد والمدينة', 'GB' === $row['country'] && '' !== $row['city'], json_encode( $row ) );
	// تنزيل + فك ضغط + استبدال عبر سيرفر محلي
	$gz = sys_get_temp_dir() . '/dbip-test.mmdb.gz'; $o = gzopen( $gz, 'wb9' ); gzwrite( $o, file_get_contents( $mm ) ); gzclose( $o );
	unlink( zad_cl_geo_file() );
	add_filter( 'zad_cl_geo_url', function () use ( $gz ) { return 'http://127.0.0.1:8098/' . basename( $gz ); } );
	add_filter( 'http_request_host_is_external', '__return_true' ); add_filter( 'http_allowed_safe_ports', function ( $p ) { $p[] = 8098; return $p; } );
	$srv = proc_open( 'php -S 127.0.0.1:8098 -t ' . escapeshellarg( dirname( $gz ) ), array( 1 => array( 'file', '/dev/null', 'w' ), 2 => array( 'file', '/dev/null', 'w' ) ), $pipes ); usleep( 800000 );
	$res = zad_cl_geo_update( true );
	chk( 'التنزيل وفكّ الضغط والاستبدال', true === $res && zad_cl_geo_file_ok(), is_string( $res ) ? $res : '' );
	chk( 'حالة التحديث محفوظة', ! empty( get_option( 'zad_cl_geo_status' )['ok'] ) );
	// ملف تالف لا يستبدل القاعدة السليمة
	file_put_contents( $gz . '.tmp', 'x' ); $o = gzopen( $gz, 'wb9' ); gzwrite( $o, str_repeat( 'junk', 5000 ) ); gzclose( $o );
	$before = md5_file( zad_cl_geo_file() ); $res = zad_cl_geo_update( true );
	chk( 'ملف تالف مرفوض والقاعدة القديمة سليمة', is_string( $res ) && md5_file( zad_cl_geo_file() ) === $before, (string) $res );
	proc_terminate( $srv ); @unlink( $gz ); @unlink( $gz . '.tmp' );
} else { echo "  (تخطّي اختبارات القاعدة: لم يُمرَّر ملف mmdb)\n"; }

echo "== الأسماء (إنجليزي) ==\n";
chk( 'SA ← Saudi Arabia', 'Saudi Arabia' === zad_cl_country_name( 'SA' ) ); chk( 'فارغ ← Unknown', 'Unknown' === zad_cl_country_name( '' ) );
chk( 'Riyadh (Ad Dhubbat) ← Riyadh', 'Riyadh' === zad_cl_city_clean( 'Riyadh (Ad Dhubbat)' ) ); chk( 'مدينة عادية كما هي', 'Al Khobar' === zad_cl_city_clean( 'Al Khobar' ) );
echo "== الحذف بعد 12 شهراً ==\n";
$wpdb->insert( $t, array( 'created_at' => gmdate( 'Y-m-d H:i:s', strtotime( '-13 months' ) ), 'type' => 'call', 'btn' => 'old', 'ip_hash' => 'x' ) );
$wpdb->insert( $t, array( 'created_at' => gmdate( 'Y-m-d H:i:s', strtotime( '-11 months' ) ), 'type' => 'call', 'btn' => 'recent', 'ip_hash' => 'x' ) );
zad_cl_purge();
chk( 'الأقدم من 12 شهراً محذوف', 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t} WHERE btn='old'" ) ); chk( 'الأحدث باقٍ', 1 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t} WHERE btn='recent'" ) );

echo "== العرض (صلاحيات + محتوى) ==\n";
wp_set_current_user( 0 ); chk( 'الزائر لا يرى العدّاد', ! current_user_can( 'manage_options' ) );
require_once ABSPATH . 'wp-admin/includes/admin.php'; require_once ABSPATH . 'wp-admin/includes/dashboard.php'; wp_set_current_user( $admin->ID ); set_current_screen( 'dashboard' );
delete_transient( 'zad_cl_sum' ); $s = zad_cl_summary();
chk( 'ملخص النهارده/7/30', $s['today']['n'] > 0 && $s['d7']['n'] >= $s['today']['n'] && $s['d30']['n'] >= $s['d7']['n'], json_encode( $s ) );
require_once ABSPATH . WPINC . '/class-wp-admin-bar.php'; $bar = new WP_Admin_Bar(); do_action_ref_array( 'admin_bar_menu', array( &$bar ) ); $node = $bar->get_node( 'zad-cl' );
chk( 'عدّاد الشريط العلوي', $node && 0 === strpos( $node->title, '📞 النهارده: ' ) && (int) substr( $node->title, strlen( '📞 النهارده: ' ) ) === (int) $s['today']['n'], $node ? $node->title : 'لا عقدة' );
$_GET = array( 'page' => 'zad-click-log' ); ob_start(); zad_cl_page(); $html = ob_get_clean();
foreach ( array( '<th>IP</th>', '203.0.113.5', 'أكثر الصفحات', 'أكثر المدن', 'البلاد', 'مكان الزر', 'الجهاز', 'المصدر', 'آخر 100 ضغطة', 'IP Geolocation by DB-IP', 'CC BY 4.0', 'تصدير CSV', 'واتساب', 'اتصال' ) as $needle ) { chk( "الصفحة فيها «{$needle}»", false !== strpos( $html, $needle ) ); }
chk( 'الوقت بتوقيت الرياض (+3)', zad_cl_fmt_time( '2026-01-01 00:00:00' ) === '2026-01-01 03:00' );
$_GET = array( 'page' => 'zad-click-log', 'type' => 'form', 'from' => gmdate( 'Y-m-d', strtotime( '-1 day' ) ), 'to' => gmdate( 'Y-m-d', strtotime( '+1 day' ) ) ); ob_start(); zad_cl_page(); $h2 = ob_get_clean();
chk( 'فلتر النوع form يعرض صف الـform فقط', false !== strpos( $h2, 'zcl-t-form' ) && false === strpos( $h2, 'zcl-t-call' ) && false === strpos( $h2, 'zcl-t-whatsapp' ) );
$_GET = array( 'page' => 'zad-click-log', 'pg' => "'; DROP TABLE x; --" ); ob_start(); zad_cl_page(); ob_get_clean(); chk( 'الفلتر آمن ضد SQL injection والجدول سليم', (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t}" ) > 0 );
ob_start(); do_action( 'wp_dashboard_setup' ); ob_end_clean(); global $wp_meta_boxes; chk( 'ودجت الرئيسية مسجّل', ! empty( $wp_meta_boxes['dashboard']['normal']['core']['zad_cl_widget'] ) );
global $menu; do_action( 'admin_menu' ); $found = false; foreach ( (array) $GLOBALS['menu'] as $m ) { if ( 'zad-click-log' === $m[2] ) { $found = ( 'dashicons-phone' === $m[6] ); } } chk( 'القائمة «الضغطات» بأيقونة dashicons-phone', $found );

echo "\n== النتيجة: $ok نجح، $bad فشل ==\n";
exit( $bad ? 1 : 0 );
