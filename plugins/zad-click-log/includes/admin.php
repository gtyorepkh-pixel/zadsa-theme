<?php
defined( 'ABSPATH' ) || exit;
/**
 * العرض: للمدير فقط (manage_options). قائمة «الضغطات»، عدّاد الشريط العلوي، ودجت الرئيسية، صفحة الأداة، تصدير CSV.
 * بدون مكتبات خارجية. الوقت المعروض بتوقيت الرياض، والمخزَّن UTC.
 */

/* ---------------- أدوات الوقت ---------------- */
function zad_cl_tz() { return new DateTimeZone( 'Asia/Riyadh' ); }

/** بداية يوم الرياض 'Y-m-d' كوقت UTC بصيغة MySQL. */
function zad_cl_day_start_utc( $ymd ) {
	try {
		$d = new DateTime( $ymd . ' 00:00:00', zad_cl_tz() );
	} catch ( Exception $e ) {
		$d = new DateTime( 'today', zad_cl_tz() );
	}
	$d->setTimezone( new DateTimeZone( 'UTC' ) );
	return $d->format( 'Y-m-d H:i:s' );
}
function zad_cl_today_ymd( $offset_days = 0 ) {
	$d = new DateTime( 'now', zad_cl_tz() );
	if ( $offset_days ) { $d->modify( ( $offset_days > 0 ? '+' : '' ) . $offset_days . ' days' ); }
	return $d->format( 'Y-m-d' );
}
function zad_cl_fmt_time( $utc ) {
	try {
		$d = new DateTime( $utc, new DateTimeZone( 'UTC' ) );
		$d->setTimezone( zad_cl_tz() );
		return $d->format( 'Y-m-d H:i' );
	} catch ( Exception $e ) {
		return (string) $utc;
	}
}

/* ---------------- تسميات ---------------- */
function zad_cl_label( $group, $v ) {
	static $m = array(
		'type'   => array( 'whatsapp' => 'واتساب', 'call' => 'اتصال', 'form' => 'نموذج طلب' ),
		'device' => array( 'mobile' => 'موبايل', 'desktop' => 'كمبيوتر' ),
		'source' => array( 'google' => 'جوجل', 'direct' => 'مباشر', 'ai' => 'ذكاء اصطناعي', 'referral' => 'موقع آخر' ),
		'btn'    => array(
			'header' => 'الهيدر', 'footer' => 'الفوتر', 'service-hero' => 'هيرو الخدمة', 'field-work-card' => 'بطاقة عمل ميداني', 'packages' => 'الباقات',
			'bottom-dock' => 'الشريط السفلي', 'floating-fab' => 'الزر العائم', 'final-cta' => 'الدعوة الأخيرة', 'sidebar' => 'الشريط الجانبي', 'page' => 'داخل الصفحة',
			'svc-bar-photo' => 'شريط «أرسل صورة»', 'promo-bar' => 'شريط العرض', 'quote-form' => 'نموذج الطلب', 'hero_ticket' => 'تذكرة الحجز',
		),
	);
	return $m[ $group ][ $v ] ?? ( '' === (string) $v ? 'غير معروف' : (string) $v );
}

/* ---------------- الفلاتر ---------------- */
function zad_cl_filters() {
	// phpcs:disable WordPress.Security.NonceVerification
	$f = array(
		'from' => isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : '',
		'to'   => isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : '',
		'type' => isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : '',
		'city' => isset( $_GET['city'] ) ? sanitize_text_field( wp_unslash( $_GET['city'] ) ) : '',
		'page' => isset( $_GET['pg'] ) ? sanitize_text_field( wp_unslash( $_GET['pg'] ) ) : '',
	);
	// phpcs:enable
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $f['from'] ) ) { $f['from'] = zad_cl_today_ymd( -29 ); }
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $f['to'] ) ) { $f['to'] = zad_cl_today_ymd(); }
	if ( $f['from'] > $f['to'] ) { $tmp = $f['from']; $f['from'] = $f['to']; $f['to'] = $tmp; }
	if ( ! in_array( $f['type'], array( 'whatsapp', 'call', 'form' ), true ) ) { $f['type'] = ''; }
	return $f;
}

/** @return array{0:string,1:array} شرط WHERE وقيمه. */
function zad_cl_where( $f ) {
	global $wpdb;
	$to_excl = gmdate( 'Y-m-d H:i:s', strtotime( zad_cl_day_start_utc( $f['to'] ) . ' UTC' ) + DAY_IN_SECONDS );
	$w       = array( 'created_at >= %s', 'created_at < %s' );
	$a       = array( zad_cl_day_start_utc( $f['from'] ), $to_excl );
	if ( '' !== $f['type'] ) { $w[] = 'type = %s'; $a[] = $f['type']; }
	if ( '' !== $f['city'] ) { $w[] = 'city = %s'; $a[] = $f['city']; }
	if ( '' !== $f['page'] ) { $w[] = 'page_url LIKE %s'; $a[] = '%' . $wpdb->esc_like( $f['page'] ) . '%'; }
	return array( implode( ' AND ', $w ), $a );
}

/** عدّ سريع بين وقتين (UTC)، مع تفصيل واتساب/اتصال. */
function zad_cl_count_since( $start_utc ) {
	global $wpdb;
	$t = zad_cl_table();
	$r = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS n, SUM(type='whatsapp') AS wa, SUM(type='call') AS ca FROM {$t} WHERE created_at >= %s", $start_utc ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	return array( 'n' => (int) ( $r['n'] ?? 0 ), 'wa' => (int) ( $r['wa'] ?? 0 ), 'call' => (int) ( $r['ca'] ?? 0 ) );
}

function zad_cl_summary() {
	$c = get_transient( 'zad_cl_sum' );
	if ( is_array( $c ) ) { return $c; }
	$c = array(
		'today' => zad_cl_count_since( zad_cl_day_start_utc( zad_cl_today_ymd() ) ),
		'd7'    => zad_cl_count_since( zad_cl_day_start_utc( zad_cl_today_ymd( -6 ) ) ),
		'd30'   => zad_cl_count_since( zad_cl_day_start_utc( zad_cl_today_ymd( -29 ) ) ),
	);
	set_transient( 'zad_cl_sum', $c, 60 );
	return $c;
}
// أي تسجيل جديد يبطل الكاش القصير للعدادات.
add_action( 'zad_cl_recorded', function () { delete_transient( 'zad_cl_sum' ); } );

/* ---------------- القائمة + الأصول ---------------- */
add_action( 'admin_menu', function () {
	$hook = add_menu_page( 'سجل الضغطات', 'الضغطات', 'manage_options', 'zad-click-log', 'zad_cl_page', 'dashicons-phone', 26 );
	add_action( 'admin_print_styles-' . $hook, function () {
		wp_enqueue_style( 'zad-cl-admin', ZAD_CL_URL . 'assets/admin.css', array(), ZAD_CL_VERSION );
	} );
} );

/* ---------------- عدّاد الشريط العلوي ---------------- */
add_action( 'admin_bar_menu', function ( $bar ) {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	$s = zad_cl_summary();
	$bar->add_node( array(
		'id'    => 'zad-cl',
		'title' => '📞 النهارده: ' . (int) $s['today']['n'],
		'href'  => admin_url( 'admin.php?page=zad-click-log' ),
		'meta'  => array( 'title' => 'واتساب: ' . (int) $s['today']['wa'] . ' · اتصال: ' . (int) $s['today']['call'] ),
	) );
}, 100 );

/* ---------------- ودجت الرئيسية ---------------- */
add_action( 'wp_dashboard_setup', function () {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	wp_add_dashboard_widget( 'zad_cl_widget', 'الضغطات', function () {
		$s = zad_cl_summary();
		echo '<div dir="rtl" style="display:flex;gap:10px;text-align:center">';
		foreach ( array( 'today' => 'النهارده', 'd7' => '7 أيام', 'd30' => '30 يوم' ) as $k => $lbl ) {
			echo '<div style="flex:1;background:#e3f5f1;border-radius:10px;padding:12px 6px"><div style="font-size:26px;font-weight:700;color:#0b2e3a">' . (int) $s[ $k ]['n'] . '</div><div style="color:#0b2e3a">' . esc_html( $lbl ) . '</div><small style="color:#555">واتساب ' . (int) $s[ $k ]['wa'] . ' · اتصال ' . (int) $s[ $k ]['call'] . '</small></div>';
		}
		echo '</div><p style="text-align:center;margin:12px 0 0"><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=zad-click-log' ) ) . '">التفاصيل</a></p>';
	} );
} );

/* ---------------- مساعد جداول ---------------- */
function zad_cl_group( $col, $f, $limit = 10 ) {
	global $wpdb;
	list( $w, $a ) = zad_cl_where( $f );
	$t   = zad_cl_table();
	$col = in_array( $col, array( 'page_url', 'city', 'country', 'btn', 'device', 'source' ), true ) ? $col : 'btn';
	return $wpdb->get_results( $wpdb->prepare( "SELECT {$col} AS k, COUNT(*) AS n FROM {$t} WHERE {$w} GROUP BY {$col} ORDER BY n DESC LIMIT %d", array_merge( $a, array( $limit ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

function zad_cl_table_html( $title, $rows, $total, $labeler ) {
	echo '<div class="zcl-box"><h3>' . esc_html( $title ) . '</h3>';
	if ( ! $rows ) { echo '<p class="zcl-empty">لا بيانات في هذه الفترة.</p></div>'; return; }
	$max = max( array_map( function ( $r ) { return (int) $r['n']; }, $rows ) );
	echo '<table class="zcl-tbl"><tbody>';
	foreach ( $rows as $r ) {
		$n   = (int) $r['n'];
		$pct = $total ? round( 100 * $n / $total ) : 0;
		echo '<tr><td class="zcl-k">' . $labeler( $r['k'] ) . '</td><td class="zcl-n"><b>' . $n . '</b> <small>' . $pct . '%</small></td><td class="zcl-b"><i style="width:' . ( $max ? max( 3, (int) round( 100 * $n / $max ) ) : 3 ) . '%"></i></td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}
	echo '</tbody></table></div>';
}

/* ---------------- صفحة الأداة ---------------- */
function zad_cl_page() {
	if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'غير مسموح', '', array( 'response' => 403 ) ); }
	global $wpdb;
	$t = zad_cl_table();
	$f = zad_cl_filters();
	list( $w, $a ) = zad_cl_where( $f );

	$tot = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS n, SUM(type='whatsapp') AS wa, SUM(type='call') AS ca, SUM(type='form') AS fo FROM {$t} WHERE {$w}", $a ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$n   = (int) ( $tot['n'] ?? 0 );
	$cities = $wpdb->get_col( "SELECT city FROM {$t} WHERE city <> '' GROUP BY city ORDER BY COUNT(*) DESC LIMIT 300" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$csv = wp_nonce_url( add_query_arg( array( 'action' => 'zad_cl_csv', 'from' => $f['from'], 'to' => $f['to'], 'type' => $f['type'], 'city' => $f['city'], 'pg' => $f['page'] ), admin_url( 'admin-post.php' ) ), 'zad_cl_csv' );

	echo '<div class="wrap zcl" dir="rtl"><h1>📞 سجل الضغطات</h1>';
	echo '<p class="zcl-sub">ضغطات الاتصال والواتساب مسجّلة على سيرفرك مباشرة، مستقلة عن GA4 ومانعات الإعلانات. يُحفظ عنوان IP لكل ضغطة ويظهر للمدير فقط، ويُحذف مع السجل بعد 12 شهراً. لا تُسجَّل ضغطات المدير والبوتات.</p>';

	// فلتر
	echo '<form method="get" class="zcl-filter"><input type="hidden" name="page" value="zad-click-log">';
	echo '<label>من<input type="date" name="from" value="' . esc_attr( $f['from'] ) . '"></label><label>إلى<input type="date" name="to" value="' . esc_attr( $f['to'] ) . '"></label>';
	echo '<label>النوع<select name="type"><option value="">الكل</option>';
	foreach ( array( 'whatsapp', 'call', 'form' ) as $ty ) { echo '<option value="' . esc_attr( $ty ) . '"' . selected( $f['type'], $ty, false ) . '>' . esc_html( zad_cl_label( 'type', $ty ) ) . '</option>'; }
	echo '</select></label><label>المدينة<select name="city"><option value="">الكل</option>';
	foreach ( $cities as $c ) { echo '<option value="' . esc_attr( $c ) . '"' . selected( $f['city'], $c, false ) . '>' . esc_html( $c ) . '</option>'; }
	echo '</select></label><label>الصفحة (جزء من الرابط)<input type="text" name="pg" value="' . esc_attr( $f['page'] ) . '" placeholder="/cleaning/tanks/"></label>';
	echo '<button class="button button-primary">عرض</button> <a class="button" href="' . esc_url( admin_url( 'admin.php?page=zad-click-log' ) ) . '">إعادة ضبط</a> <a class="button" href="' . esc_url( $csv ) . '">⬇ تصدير CSV</a></form>';

	// كروت
	echo '<div class="zcl-cards">';
	foreach ( array( array( 'الإجمالي', $n, 'zcl-c0' ), array( 'واتساب', (int) ( $tot['wa'] ?? 0 ), 'zcl-c1' ), array( 'اتصال', (int) ( $tot['ca'] ?? 0 ), 'zcl-c2' ), array( 'نموذج طلب', (int) ( $tot['fo'] ?? 0 ), 'zcl-c3' ) ) as $c ) {
		echo '<div class="zcl-card ' . esc_attr( $c[2] ) . '"><span>' . esc_html( $c[0] ) . '</span><b>' . (int) $c[1] . '</b></div>';
	}
	echo '</div>';

	if ( ! $n ) {
		echo '<div class="zcl-box"><p class="zcl-empty">لا ضغطات مسجّلة في هذه الفترة بعد. افتح الموقع من متصفح غير مسجَّل دخول (أو نافذة خاصة) واضغط زر الواتساب لتجربة التسجيل.</p></div>';
	} else {
		echo '<div class="zcl-grid">';
		zad_cl_table_html( 'أكثر الصفحات', zad_cl_group( 'page_url', $f, 10 ), $n, function ( $k ) {
			$u = home_url( $k );
			return '<a href="' . esc_url( $u ) . '" target="_blank" rel="noopener" dir="auto">' . esc_html( $k ) . '</a>';
		} );
		zad_cl_table_html( 'أكثر المدن', zad_cl_group( 'city', $f, 10 ), $n, function ( $k ) { return esc_html( '' === $k ? 'غير معروف' : $k ); } );
		zad_cl_table_html( 'البلاد', zad_cl_group( 'country', $f, 10 ), $n, function ( $k ) { return esc_html( zad_cl_country_name( $k ) ); } );
		zad_cl_table_html( 'مكان الزر', zad_cl_group( 'btn', $f, 10 ), $n, function ( $k ) { return esc_html( zad_cl_label( 'btn', $k ) ); } );
		zad_cl_table_html( 'الجهاز', zad_cl_group( 'device', $f, 5 ), $n, function ( $k ) { return esc_html( zad_cl_label( 'device', $k ) ); } );
		zad_cl_table_html( 'المصدر', zad_cl_group( 'source', $f, 5 ), $n, function ( $k ) { return esc_html( zad_cl_label( 'source', $k ) ); } );
		echo '</div>';

		$last = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE {$w} ORDER BY id DESC LIMIT 100", $a ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		echo '<div class="zcl-box"><h3>آخر 100 ضغطة <small>(بتوقيت الرياض)</small></h3><div class="zcl-scroll"><table class="zcl-tbl zcl-last"><thead><tr><th>الوقت</th><th>النوع</th><th>الصفحة</th><th>الزر</th><th>الجهاز</th><th>المصدر</th><th>البلد</th><th>المدينة</th><th>IP</th></tr></thead><tbody>';
		foreach ( $last as $r ) {
			echo '<tr><td dir="ltr">' . esc_html( zad_cl_fmt_time( $r['created_at'] ) ) . '</td><td><span class="zcl-tag zcl-t-' . esc_attr( $r['type'] ) . '">' . esc_html( zad_cl_label( 'type', $r['type'] ) ) . '</span></td><td dir="auto">' . esc_html( $r['page_url'] ) . '</td><td>' . esc_html( zad_cl_label( 'btn', $r['btn'] ) ) . '</td><td>' . esc_html( zad_cl_label( 'device', $r['device'] ) ) . '</td><td>' . esc_html( zad_cl_label( 'source', $r['source'] ) ) . '</td><td>' . esc_html( zad_cl_country_name( $r['country'] ) ) . '</td><td>' . esc_html( '' === $r['city'] ? '—' : $r['city'] ) . '</td><td dir="ltr" class="zcl-ip">' . esc_html( '' === (string) $r['ip'] ? '—' : $r['ip'] ) . '</td></tr>';
		}
		echo '</tbody></table></div></div>';
	}

	zad_cl_geo_box();
	echo '<p class="zcl-note">تُحذف السجلات الأقدم من 12 شهراً تلقائياً. الجدول: <code>' . esc_html( $t ) . '</code>.</p></div>';
}

/** صندوق حالة قاعدة المواقع + اختبار IP + سطر الإسناد المطلوب. */
function zad_cl_geo_box() {
	$st   = (array) get_option( 'zad_cl_geo_status', array() );
	$file = zad_cl_geo_file();
	$ok   = zad_cl_geo_file_ok();
	$next = wp_next_scheduled( 'zad_cl_geo_update_event' );
	echo '<div class="zcl-box zcl-geo"><h3>قاعدة المواقع الجغرافية</h3>';
	echo '<p>' . ( $ok ? '✅ جاهزة — آخر تحديث: ' . esc_html( zad_cl_fmt_time( gmdate( 'Y-m-d H:i:s', filemtime( $file ) ) ) ) . ' · ' . esc_html( size_format( filesize( $file ) ) ) : '⚠ لم تُنزَّل بعد. يُستعمل ترويسة Cloudflare (CF-IPCountry) للبلد لو وُجدت، والمدينة تبقى «—».' ) . '</p>';
	if ( ! empty( $st['msg'] ) ) { echo '<p class="' . ( ! empty( $st['ok'] ) ? '' : 'zcl-err' ) . '">آخر محاولة: ' . esc_html( zad_cl_fmt_time( gmdate( 'Y-m-d H:i:s', (int) $st['time'] ) ) ) . ' — ' . esc_html( $st['msg'] ) . '</p>'; }
	if ( $next ) { echo '<p>التحديث التلقائي القادم: ' . esc_html( zad_cl_fmt_time( gmdate( 'Y-m-d H:i:s', $next ) ) ) . ' (شهرياً بـ WP-Cron)</p>'; }
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline">' . wp_nonce_field( 'zad_cl_geo', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="zad_cl_geo_update"><button class="button">' . ( $ok ? 'تحديث القاعدة الآن' : 'تنزيل القاعدة الآن' ) . '</button> <small>(قد يستغرق دقائق؛ الحجم نحو 100 ميجا بعد فك الضغط)</small></form>';
	// اختبار IP
	// phpcs:ignore WordPress.Security.NonceVerification
	$test = isset( $_GET['geo_ip'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['geo_ip'] ) ) ) : '';
	echo '<form method="get" class="zcl-ipt"><input type="hidden" name="page" value="zad-click-log"><label>اختبار IP<input type="text" name="geo_ip" dir="ltr" value="' . esc_attr( $test ) . '" placeholder="8.8.8.8"></label> <button class="button">فحص</button>';
	if ( $test ) {
		if ( filter_var( $test, FILTER_VALIDATE_IP ) ) {
			$g = zad_cl_geo_lookup( $test );
			echo ' <b>' . esc_html( zad_cl_country_name( $g['country'] ) ) . ' / ' . esc_html( $g['city'] ?: '—' ) . '</b> <small>(لا يُحفظ هذا الـIP)</small>';
		} else {
			echo ' <span class="zcl-err">IP غير صالح</span>';
		}
	}
	echo '</form>';
	echo '<p class="zcl-attr"><a href="https://db-ip.com" target="_blank" rel="noopener">IP Geolocation by DB-IP</a> — قاعدة DB-IP Lite City تحت رخصة <a href="https://creativecommons.org/licenses/by/4.0/" target="_blank" rel="noopener">CC BY 4.0</a>. القراءة بمكتبة MaxMind DB Reader (Apache-2.0).</p></div>';
}

add_action( 'admin_post_zad_cl_geo_update', function () {
	if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'غير مسموح', '', array( 'response' => 403 ) ); }
	check_admin_referer( 'zad_cl_geo' );
	zad_cl_geo_update( true );
	wp_safe_redirect( admin_url( 'admin.php?page=zad-click-log' ) );
	exit;
} );

/* ---------------- تصدير CSV ---------------- */
add_action( 'admin_post_zad_cl_csv', function () {
	if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'غير مسموح', '', array( 'response' => 403 ) ); }
	check_admin_referer( 'zad_cl_csv' );
	global $wpdb;
	$t = zad_cl_table();
	$f = zad_cl_filters();
	list( $w, $a ) = zad_cl_where( $f );
	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="zad-clicks-' . $f['from'] . '_' . $f['to'] . '.csv"' );
	$o = fopen( 'php://output', 'w' );
	fwrite( $o, "\xEF\xBB\xBF" ); // BOM ليفتح Excel العربي صحيحاً
	$safe = function ( $v ) { $v = (string) $v; return ( '' !== $v && in_array( $v[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) ? "'" . $v : $v; };
	fputcsv( $o, array( 'id', 'الوقت (الرياض)', 'الوقت (UTC)', 'النوع', 'post_id', 'رابط الصفحة', 'مكان الزر', 'الجهاز', 'المصدر', 'Country code', 'Country', 'City' ) );
	$last = 0;
	for ( $i = 0; $i < 100; $i++ ) { // حتى 100 ألف صف على دفعات
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE {$w} AND id > %d ORDER BY id ASC LIMIT 1000", array_merge( $a, array( $last ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $rows ) { break; }
		foreach ( $rows as $r ) {
			$last = (int) $r['id'];
			fputcsv( $o, array( $r['id'], zad_cl_fmt_time( $r['created_at'] ), $r['created_at'], $safe( zad_cl_label( 'type', $r['type'] ) ), $r['post_id'], $safe( $r['page_url'] ), $safe( zad_cl_label( 'btn', $r['btn'] ) ), $safe( zad_cl_label( 'device', $r['device'] ) ), $safe( zad_cl_label( 'source', $r['source'] ) ), $r['country'], $safe( zad_cl_country_name( $r['country'] ) ), $safe( $r['city'] ) ) );
		}
	}
	fclose( $o );
	exit;
} );
