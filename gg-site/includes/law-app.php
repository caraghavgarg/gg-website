<?php
/**
 * The website as a phone app: "Install app" puts an icon on the home screen that opens Acts and Rules.
 * Pages of law already opened can be read again without internet.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function ggs_app_url( $what ) {
	return add_query_arg( 'ggs_app', $what, home_url( '/' ) );
}

add_action( 'wp_head', function () {
	echo '<link rel="manifest" href="' . esc_url( ggs_app_url( 'manifest' ) ) . '">' . "\n";
	echo '<meta name="theme-color" content="#28292c"><link rel="apple-touch-icon" href="' . esc_url( GGS_URL . 'assets/app/icon-192.png' ) . '">' . "\n";
} );

add_action( 'init', function () {
	$what = isset( $_GET['ggs_app'] ) ? sanitize_key( $_GET['ggs_app'] ) : ''; // phpcs:ignore
	if ( 'manifest' === $what ) {
		header( 'Content-Type: application/manifest+json; charset=utf-8' );
		$icons = array();
		foreach ( array( 192, 512 ) as $s ) {
			$icons[] = array( 'src' => GGS_URL . 'assets/app/icon-' . $s . '.png', 'sizes' => $s . 'x' . $s, 'type' => 'image/png', 'purpose' => 'any maskable' );
		}
		echo wp_json_encode( array( 'name' => 'GG Acts and Rules', 'short_name' => 'GG Law', 'description' => 'Acts, Rules and notifications by Garg Garg & Associates', 'id' => '/law/', 'start_url' => ggs_law_url(), 'scope' => home_url( '/' ), 'display' => 'standalone', 'background_color' => '#28292c', 'theme_color' => '#28292c', 'icons' => $icons ) );
		exit;
	}
	if ( 'sw' === $what ) {
		header( 'Content-Type: application/javascript; charset=utf-8' );
		header( 'Cache-Control: no-cache' );
		do_action( 'litespeed_control_set_nocache', 'gg-site app' );
		$law = wp_parse_url( home_url( '/law/' ), PHP_URL_PATH );
		?>
/* Network first. Only public law pages and the files that style them are kept; forms and the admin never. */
const KEEP = 'gg-law-1', LAW = <?php echo wp_json_encode( $law ); ?>;
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', e => e.waitUntil(self.clients.claim()));
self.addEventListener('fetch', e => {
	const r = e.request, u = new URL(r.url);
	if (r.method !== 'GET' || u.origin !== location.origin) return;
	const page = r.mode === 'navigate', law = u.pathname.startsWith(LAW);
	const asset = /\/wp-content\/(themes\/gg-theme|plugins\/gg-site)\//.test(u.pathname);
	if (!page && !asset) return;
	e.respondWith(fetch(r).then(res => {
		if (res.ok && !res.redirected && (law || asset) && !/pdf/.test(res.headers.get('content-type') || '')) {
			const copy = res.clone(); e.waitUntil(caches.open(KEEP).then(c => c.put(r, copy)));
		}
		return res;
	}).catch(() => caches.match(r).then(hit => hit || new Response('<meta charset="utf-8"><meta name="viewport" content="width=device-width"><body style="font:16px sans-serif;padding:24px"><h1>No internet</h1><p>This page has not been opened on this phone before.</p><p><a href="' + LAW + '">Acts and Rules</a></p>', { headers: { 'content-type': 'text/html' } }))));
});
		<?php
		exit;
	}
}, 40 );

add_action( 'wp_footer', function () {
	echo '<script>if("serviceWorker" in navigator){navigator.serviceWorker.register(' . wp_json_encode( ggs_app_url( 'sw' ) ) . ',{scope:' . wp_json_encode( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) ) . '}).catch(function(){});}</script>';
} );

/** "Install app" button, with the manual way for phones that give no button (iPhone). */
function ggs_law_app_button() {
	return '<div class="gg-app"><button type="button" class="gg-btn gg-btn--gold" id="gg-install" hidden>Install app on this phone</button>'
		. '<p class="gg-note" id="gg-install-how">To keep this on your phone: on Android open the browser menu (⋮) and choose “Install app” or “Add to Home screen”; on iPhone tap Share, then “Add to Home Screen”.</p></div>'
		. '<script>(function(){var b=document.getElementById("gg-install"),how=document.getElementById("gg-install-how"),ask=null;'
		. 'if(window.matchMedia("(display-mode: standalone)").matches){how.hidden=true;return;}'
		. 'window.addEventListener("beforeinstallprompt",function(e){e.preventDefault();ask=e;b.hidden=false;});'
		. 'b.addEventListener("click",function(){if(ask){ask.prompt();ask=null;b.hidden=true;}});'
		. 'window.addEventListener("appinstalled",function(){b.hidden=true;how.hidden=true;});})();</script>';
}
