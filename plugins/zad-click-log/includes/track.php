<?php
defined( 'ABSPATH' ) || exit;
/**
 * التسجيل: سكربت صغير على الواجهة (navigator.sendBeacon) + معالج POST على admin-ajax (لا يمر بالكاش).
 * الفلاتر على السيرفر: بوتات، مدير مسجّل دخول، تكرار خلال 60 ثانية، حد 30/ساعة لكل ip_hash.
 */

/* ---------------- الواجهة: السكربت الصغير ---------------- */
add_action( 'wp_footer', function () {
	if ( is_admin() || is_feed() || is_robots() || ( is_user_logged_in() && current_user_can( 'manage_options' ) ) ) { return; }
	$post_id = is_singular() ? (int) get_queried_object_id() : 0;
	$cfg     = wp_json_encode( array( 'a' => admin_url( 'admin-ajax.php' ), 'p' => $post_id ) );
	?>
<script id="zad-cl">(function(){var C=<?php echo $cfg; // phpcs:ignore WordPress.Security.EscapeOutput ?>,R='';
try{R=sessionStorage.getItem('zcl_ref');if(R===null){R='';if(document.referrer){var a=document.createElement('a');a.href=document.referrer;var h=a.hostname||'';if(h&&h.replace(/^www\./,'')!==location.hostname.replace(/^www\./,''))R=h}sessionStorage.setItem('zcl_ref',R);document.cookie='zcl_ref='+encodeURIComponent(R)+';path=/;SameSite=Lax'}}catch(e){R=''}
document.addEventListener('click',function(e){var el=e.target&&e.target.closest?e.target.closest('[data-ev],[data-wa],a[href^="tel:"],a[href*="wa.me/"],a[href*="whatsapp.com"]'):null;if(!el)return;
var ev=(el.getAttribute('data-ev')||'').toLowerCase(),h=(el.getAttribute('href')||'').toLowerCase(),t='';
if(ev.indexOf('whats')>-1||h.indexOf('wa.me/')>-1||h.indexOf('whatsapp.com')>-1||el.hasAttribute('data-wa'))t='whatsapp';else if(ev.indexOf('call')>-1||h.indexOf('tel:')===0)t='call';
if(!t)return;var u=location.pathname;try{u=decodeURI(u)}catch(x){}
var f=new FormData();f.append('action','zad_cl_track');f.append('t',t);f.append('b',el.getAttribute('data-src')||'page');f.append('p',C.p);f.append('u',u);f.append('r',R);
try{if(!(navigator.sendBeacon&&navigator.sendBeacon(C.a,f)))fetch(C.a,{method:'POST',body:f,keepalive:true,credentials:'same-origin'})}catch(x){}},true)})();</script>
	<?php
}, 100 );

/* ---------------- السيرفر ---------------- */

/** هل العنوان داخل نطاق CIDR (IPv4 أو IPv6)؟ */
function zad_cl_ip_in_cidr( $ip, $cidr ) {
	list( $net, $bits ) = array_pad( explode( '/', $cidr, 2 ), 2, null );
	$a = @inet_pton( $ip ); $n = @inet_pton( $net );
	if ( false === $a || false === $n || strlen( $a ) !== strlen( $n ) ) { return false; }
	$bits = (int) $bits; $bytes = intdiv( $bits, 8 ); $rem = $bits % 8;
	if ( $bytes && 0 !== strncmp( $a, $n, $bytes ) ) { return false; }
	if ( $rem ) { $mask = ( 0xFF << ( 8 - $rem ) ) & 0xFF; if ( ( ord( $a[ $bytes ] ) & $mask ) !== ( ord( $n[ $bytes ] ) & $mask ) ) { return false; } }
	return true;
}

/** هل الطلب وصل فعلاً من Cloudflare؟ (وإلا ترويسات CF-* مزيّفة ولا يُوثق بها.) النطاقات من cloudflare.com/ips ويمكن تعديلها بالفلتر. */
function zad_cl_from_cloudflare() {
	$ra = isset( $_SERVER['REMOTE_ADDR'] ) ? trim( (string) $_SERVER['REMOTE_ADDR'] ) : '';
	if ( '' === $ra || ! filter_var( $ra, FILTER_VALIDATE_IP ) ) { return false; }
	$ranges = (array) apply_filters( 'zad_cl_cloudflare_ranges', array(
		'173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
		'197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
		'2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
	) );
	foreach ( $ranges as $r ) { if ( zad_cl_ip_in_cidr( $ra, $r ) ) { return true; } }
	return false;
}

/** IP الزائر. ترويسة CF-Connecting-IP لا تُقبل إلا لو REMOTE_ADDR من نطاقات Cloudflare (وإلا انتحال). يُحفظ في عمود ip لعرضه للمدير فقط، ويُستعمل للفلترة والموقع. */
function zad_cl_client_ip() {
	$ip = '';
	if ( ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) && zad_cl_from_cloudflare() ) {
		$v = trim( sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) );
		if ( filter_var( $v, FILTER_VALIDATE_IP ) ) { $ip = $v; }
	}
	if ( '' === $ip && ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
		$v = trim( sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) );
		if ( filter_var( $v, FILTER_VALIDATE_IP ) ) { $ip = $v; }
	}
	return (string) apply_filters( 'zad_cl_client_ip', $ip );
}

function zad_cl_ip_hash( $ip ) {
	return substr( hash_hmac( 'sha256', (string) $ip, wp_salt( 'auth' ) ), 0, 32 );
}

function zad_cl_is_bot( $ua ) {
	$ua = trim( (string) $ua );
	if ( '' === $ua || strlen( $ua ) < 12 ) { return true; }
	return (bool) preg_match( '/bot|crawl|spider|slurp|scrape|fetch|monitor|uptime|pingdom|headless|phantom|lighthouse|pagespeed|gtmetrix|facebookexternalhit|whatsapp\/|telegrambot|preview|curl|wget|python|java\/|go-http|okhttp|libwww|httpclient|axios|node-fetch|postman|http_request|apache-httpclient|ahrefs|semrush|mj12|dotbot|petalbot|bytespider|yandex|baidu|bingpreview|google-read-aloud|chrome-lighthouse|siteaudit/i', $ua );
}

function zad_cl_device( $ua ) {
	return preg_match( '/Mobi|Android|iPhone|iPad|iPod|Windows Phone|Opera Mini|BlackBerry/i', (string) $ua ) ? 'mobile' : 'desktop';
}

/** google | ai | referral | direct من اسم موقع المُحيل. */
function zad_cl_classify_source( $host ) {
	$host = strtolower( trim( (string) $host ) );
	$host = preg_replace( '/^www\./', '', $host );
	if ( '' === $host || ! preg_match( '/^[a-z0-9.-]+$/', $host ) ) { return 'direct'; }
	$own = preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
	if ( $host === $own ) { return 'direct'; }
	if ( preg_match( '/(^|\.)(chatgpt\.com|openai\.com|perplexity\.ai|claude\.ai|copilot\.microsoft\.com|gemini\.google\.com|bard\.google\.com|you\.com|poe\.com|deepseek\.com|chat\.deepseek\.com|grok\.com|x\.ai|meta\.ai|phind\.com|kagi\.com|mistral\.ai|duck\.ai)$/', $host ) ) { return 'ai'; }
	if ( preg_match( '/(^|\.)google\.[a-z.]{2,6}$/', $host ) || 'goo.gl' === $host ) { return 'google'; }
	return 'referral';
}

/**
 * يسجّل ضغطة بعد كل الفلاتر.
 *
 * @return string ok | bot | admin | dup | limit | bad
 */
function zad_cl_record( $type, $btn, $post_id, $url, $ref_host ) {
	global $wpdb;
	if ( ! in_array( $type, array( 'whatsapp', 'call', 'form' ), true ) ) { return 'bad'; }
	$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
	if ( zad_cl_is_bot( $ua ) ) { return 'bot'; }
	if ( is_user_logged_in() && current_user_can( 'manage_options' ) ) { return 'admin'; }
	$ip = zad_cl_client_ip();
	if ( '' === $ip ) { return 'bad'; }

	$btn = substr( preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $btn ) ), 0, 40 );
	if ( '' === $btn ) { $btn = 'page'; }
	$post_id = absint( $post_id );
	if ( $post_id && ! get_post_status( $post_id ) ) { $post_id = 0; }
	$path = (string) wp_parse_url( (string) $url, PHP_URL_PATH );
	$path = preg_replace( '/[\x00-\x1F\x7F]/u', '', rawurldecode( $path ) );
	$path = '' === $path ? '/' : ( '/' === $path[0] ? $path : '/' . $path );
	$path = function_exists( 'mb_substr' ) ? mb_substr( $path, 0, 480 ) : substr( $path, 0, 480 );

	// سقف عام لكل الموقع بالساعة (حماية من الإغراق بعناوين كثيرة).
	$gk = 'zad_cl_g_' . gmdate( 'YmdH' );
	if ( (int) get_transient( $gk ) >= (int) apply_filters( 'zad_cl_global_hourly_cap', 3000 ) ) { return 'limit'; }

	$t   = zad_cl_table();
	$iph = zad_cl_ip_hash( $ip );
	$now = gmdate( 'Y-m-d H:i:s' );

	// تكرار: نفس الجهاز على نفس الزر خلال 60 ثانية.
	$dup = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t} WHERE ip_hash = %s AND type = %s AND btn = %s AND post_id = %d AND created_at >= %s LIMIT 1", $iph, $type, $btn, $post_id, gmdate( 'Y-m-d H:i:s', time() - 60 ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( $dup ) { return 'dup'; }
	// حد أقصى 30 تسجيل في الساعة لكل ip_hash.
	$n = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE ip_hash = %s AND created_at >= %s", $iph, gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( $n >= 30 ) { return 'limit'; }

	$geo = zad_cl_geo_lookup( $ip );
	$ok  = $wpdb->insert(
		$t,
		array(
			'created_at' => $now,
			'type'       => $type,
			'post_id'    => $post_id,
			'page_url'   => $path,
			'btn'        => $btn,
			'device'     => zad_cl_device( $ua ),
			'source'     => zad_cl_classify_source( $ref_host ),
			'country'    => $geo['country'],
			'city'       => substr( $geo['city'], 0, 100 ),
			'ip_hash'    => $iph,
			'ip'         => apply_filters( 'zad_cl_store_ip', true ) ? substr( $ip, 0, 45 ) : '',
		),
		array( '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
	);
	if ( $ok ) { set_transient( $gk, (int) get_transient( $gk ) + 1, 2 * HOUR_IN_SECONDS ); do_action( 'zad_cl_recorded', $type ); }
	return $ok ? 'ok' : 'bad';
}

/** طلب الـbeacon من الواجهة. */
function zad_cl_ajax_track() {
	nocache_headers();
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { status_header( 405 ); exit; }
	// الطلب لازم يجي من نفس الموقع لو المتصفح بعت Origin.
	if ( ! empty( $_SERVER['HTTP_ORIGIN'] ) ) {
		$o   = strtolower( (string) wp_parse_url( sanitize_text_field( wp_unslash( $_SERVER['HTTP_ORIGIN'] ) ), PHP_URL_HOST ) );
		$own = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		if ( preg_replace( '/^www\./', '', $o ) !== preg_replace( '/^www\./', '', $own ) ) { status_header( 403 ); exit; }
	}
	// phpcs:disable WordPress.Security.NonceVerification
	zad_cl_record(
		isset( $_POST['t'] ) ? sanitize_key( wp_unslash( $_POST['t'] ) ) : '',
		isset( $_POST['b'] ) ? sanitize_text_field( wp_unslash( $_POST['b'] ) ) : '',
		isset( $_POST['p'] ) ? absint( $_POST['p'] ) : 0,
		isset( $_POST['u'] ) ? sanitize_text_field( wp_unslash( $_POST['u'] ) ) : '',
		isset( $_POST['r'] ) ? sanitize_text_field( wp_unslash( $_POST['r'] ) ) : ''
	);
	// phpcs:enable
	status_header( 204 );
	exit;
}
add_action( 'wp_ajax_nopriv_zad_cl_track', 'zad_cl_ajax_track' );
add_action( 'wp_ajax_zad_cl_track', 'zad_cl_ajax_track' );

/** نموذج الطلب (الثيم ينادي zad_lead_created بعد حفظ الطلب): يُسجَّل بنوع form دون أي تعديل في الثيم. */
add_action( 'zad_lead_created', function ( $lead_id, $data ) {
	$data = is_array( $data ) ? $data : array();
	$ref  = isset( $_COOKIE['zcl_ref'] ) ? sanitize_text_field( rawurldecode( wp_unslash( $_COOKIE['zcl_ref'] ) ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	zad_cl_record( 'form', 'quote-form', (int) ( $data['page_id'] ?? 0 ), (string) ( $data['source'] ?? '' ), $ref );
}, 10, 2 );
