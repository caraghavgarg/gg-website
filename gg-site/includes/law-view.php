<?php
/**
 * Acts and Rules: the public pages.
 *   /law/{act}/             contents of one Act with its Rules
 *   /law/{act}/{item}/      one section or rule
 *   /law/{act}/{item}/      for a document (PDF), the PDF itself, served from this website's address
 *   /law/?q=words           search
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function ggs_law_url( $book = '', $item = '' ) {
	if ( ! get_option( 'permalink_structure' ) ) {
		return add_query_arg( array_filter( array( 'ggs_law' => $book ?: '1', 'ggs_item' => $item ) ), home_url( '/' ) );
	}
	return home_url( '/law/' . ( $book ? $book . '/' : '' ) . ( $item ? $item . '/' : '' ) );
}

add_filter( 'query_vars', function ( $v ) {
	return array_merge( $v, array( 'ggs_law', 'ggs_item' ) );
} );

add_action( 'init', function () {
	add_rewrite_rule( '^law/?$', 'index.php?ggs_law=1', 'top' );
	add_rewrite_rule( '^law/([a-z0-9-]+)/?$', 'index.php?ggs_law=$matches[1]', 'top' );
	add_rewrite_rule( '^law/([a-z0-9-]+)/([a-z0-9-]+)/?$', 'index.php?ggs_law=$matches[1]&ggs_item=$matches[2]', 'top' );
	if ( GGS_VER !== get_option( 'ggs_law_rewrite' ) ) {
		flush_rewrite_rules( false );
		update_option( 'ggs_law_rewrite', GGS_VER );
	}
}, 30 );

/** Books of one head that have something to show. */
function ggs_law_ready( $head ) {
	return array_filter( ggs_law_books(), function ( $b ) use ( $head ) {
		return $b['head'] === $head && ! empty( $b['count'] ) && array_sum( $b['count'] );
	} );
}

/**
 * Is an official-site card replaced by what is on this website? $need is a list of "book" or "book:rule"
 * that must all be here; "*" or "*:rule" means any book of that head.
 */
function ggs_law_covers( $head, $need ) {
	$ready = ggs_law_ready( $head );
	foreach ( explode( ' ', $need ) as $n ) {
		list( $id, $kind ) = array_pad( explode( ':', $n ), 2, '' );
		$have              = false;
		foreach ( '*' === $id ? $ready : array_intersect_key( $ready, array( $id => 1 ) ) as $b ) {
			// A list of notifications does not stand in for an Act.
			$have = $have || ( $kind ? ! empty( $b['count'][ $kind ] ) : ! empty( $b['count']['sec'] ) || ! empty( $b['count']['rule'] ) );
		}
		if ( ! $have ) {
			return false;
		}
	}
	return true;
}

// The overview page was written when everything linked out.
add_filter( 'the_content', function ( $html ) {
	if ( is_page( 'acts-rules' ) && array_filter( ggs_law_books(), function ( $b ) { return ! empty( $b['count'] ); } ) ) {
		$html = str_replace( 'linked to the official government sources', 'refreshed daily from the official sources', $html );
	}
	return $html;
} );

/** Cards for the "Act & Rules" block of a head page. */
function ggs_law_cards( $head ) {
	$out = array();
	foreach ( ggs_law_ready( $head ) as $id => $b ) {
		$bits = array();
		if ( $b['count']['sec'] ) {
			$bits[] = $b['count']['sec'] . ( 1 === $b['count']['sec'] ? ' section' : ' sections' );
		}
		if ( $b['count']['rule'] ) {
			$bits[] = $b['count']['rule'] . ( 'ic' === $b['src'] ? ' rule document' : ' rule' ) . ( 1 === $b['count']['rule'] ? '' : 's' );
		}
		if ( ! empty( $b['updated'] ) ) {
			$bits[] = 'updated ' . $b['updated'];
		}
		if ( ! empty( $b['count']['doc'] ) ) {
			array_unshift( $bits, number_format_i18n( $b['count']['doc'] ) . ' documents' );
		}
		$path  = wp_parse_url( ggs_law_url( $id ), PHP_URL_PATH );
		$base  = untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
		$query = wp_parse_url( ggs_law_url( $id ), PHP_URL_QUERY );
		$out[] = array( $b['name'], implode( ', ', $bits ), substr( $path, strlen( $base ) ) . ( $query ? '?' . $query : '' ) );
	}
	return $out;
}

/** Search box plus, for administrators, the way to Sync now. */
function ggs_law_tools( $book = '' ) {
	$o = '<form class="gg-law-search" method="get" action="' . esc_url( get_option( 'permalink_structure' ) ? ggs_law_url( $book ) : home_url( '/' ) ) . '">';
	if ( ! get_option( 'permalink_structure' ) ) {
		$o .= '<input type="hidden" name="ggs_law" value="' . esc_attr( $book ?: '1' ) . '">';
	}
	$o .= '<input type="search" name="q" placeholder="Search words or section number" aria-label="Search" value="' . esc_attr( ggs_law_q() ) . '"> <button class="gg-btn gg-btn--gold" type="submit">Search</button>';
	if ( current_user_can( 'manage_options' ) ) {
		$o .= ' <a class="gg-text-link" href="' . esc_url( admin_url( 'admin.php?page=ggs-law' ) ) . '">Sync now →</a>';
	}
	return $o . '</form>';
}

function ggs_law_q() {
	return isset( $_GET['q'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_GET['q'] ) ), 0, 100 ) : ''; // phpcs:ignore
}

function ggs_law_label( $row ) {
	$n = $row['num'];
	if ( '' !== $n && ! preg_match( '/^(section|rule|schedule)/i', $n ) ) {
		$n = ( 'rule' === $row['kind'] ? 'Rule ' : 'Section ' ) . $n;
	}
	return trim( $n . ( '' !== $n && '' !== $row['name'] ? '. ' : '' ) . $row['name'] );
}

function ggs_law_search( $q, $book ) {
	global $wpdb;
	$t     = ggs_law_table();
	$where = array();
	$args  = array();
	foreach ( array_slice( preg_split( '/\s+/', $q, -1, PREG_SPLIT_NO_EMPTY ), 0, 6 ) as $w ) {
		$like    = '%' . $wpdb->esc_like( $w ) . '%';
		$where[] = '(num LIKE %s OR name LIKE %s OR html LIKE %s)';
		array_push( $args, $like, $like, $like );
	}
	if ( $book ) {
		$where[] = 'book = %s';
		$args[]  = $book;
	}
	if ( ! $where ) {
		return array();
	}
	$first  = '%' . $wpdb->esc_like( $q ) . '%';
	$args[] = $q;
	$args[] = $first;
	return $wpdb->get_results( $wpdb->prepare( "SELECT book, kind, ikey, num, name FROM $t WHERE " . implode( ' AND ', $where ) . ' ORDER BY (num = %s) DESC, (name LIKE %s) DESC, book, ord LIMIT 60', $args ), ARRAY_A ); // phpcs:ignore
}

/** Notifications and circulars, newest first, 100 to a page; of one list or of all. */
function ggs_law_docs_html( $book, $q ) {
	global $wpdb;
	$t     = ggs_law_table();
	$books = ggs_law_books();
	$where = array( "kind = 'doc'", $book ? $wpdb->prepare( 'book = %s', $book ) : "book IN ('gst-updates','income-tax-updates')" );
	foreach ( array_slice( preg_split( '/\s+/', $q, -1, PREG_SPLIT_NO_EMPTY ), 0, 6 ) as $w ) {
		$like    = '%' . $wpdb->esc_like( $w ) . '%';
		$where[] = $wpdb->prepare( '(name LIKE %s OR chapter LIKE %s)', $like, $like );
	}
	$page = isset( $_GET['pg'] ) ? max( 1, min( 500, (int) $_GET['pg'] ) ) : 1; // phpcs:ignore
	$rows = $wpdb->get_results( "SELECT book, ikey, num, name, chapter, ref FROM $t WHERE " . implode( ' AND ', $where ) . ' ORDER BY ord, id DESC LIMIT 101 OFFSET ' . ( 100 * ( $page - 1 ) ), ARRAY_A ); // phpcs:ignore
	$o    = ggs_law_tools( $book ?: 'updates' ) . '<ul>';
	foreach ( array_slice( $rows, 0, 100 ) as $r ) {
		$label = $r['chapter'] . ': ' . $r['name'];
		$o    .= '<li>' . ( '' !== $r['ref'] ? '<a href="' . esc_url( ggs_law_url( $r['book'], $r['ikey'] ) ) . '">' . esc_html( $label ) . '</a>' : esc_html( $label ) );
		$o    .= ' <small>' . esc_html( $r['num'] ? mysql2date( 'd-m-Y', $r['num'] ) : '' ) . ( $book || empty( $books[ $r['book'] ] ) ? '' : ' · ' . esc_html( 'gst-updates' === $r['book'] ? 'GST' : 'Income tax' ) ) . '</small></li>';
	}
	$o   .= '</ul>' . ( $rows ? '' : '<p>Nothing found.</p>' );
	$base = ggs_law_url( $book ?: 'updates' );
	$base = $q ? add_query_arg( 'q', rawurlencode( $q ), $base ) : $base;
	$o   .= '<nav class="gg-chips">' . ( $page > 1 ? '<a href="' . esc_url( add_query_arg( 'pg', $page - 1, $base ) ) . '">← Newer</a>' : '' ) . ( count( $rows ) > 100 ? '<a href="' . esc_url( add_query_arg( 'pg', $page + 1, $base ) ) . '">Older →</a>' : '' ) . '</nav>';
	return $o;
}

/** Returns array( title, subtitle, breadcrumbs, body ) or null when there is no such page. */
function ggs_law_page( $bid, $item ) {
	global $wpdb;
	$t     = ggs_law_table();
	$books = ggs_law_books();
	$q     = ggs_law_q();
	$heads = ggs_hub_data()['pages'];
	$crumb = array( 'Acts & Rules' => home_url( '/acts-rules/' ) );
	$hits  = function ( $rows ) use ( $books, $q ) {
		$o = '<h2>Results for “' . esc_html( $q ) . '”</h2><ul>';
		foreach ( $rows as $r ) {
			if ( isset( $books[ $r['book'] ] ) ) {
				$o .= '<li><a href="' . esc_url( ggs_law_url( $r['book'], $r['ikey'] ) ) . '">' . esc_html( ggs_law_label( $r ) ) . '</a> <small>' . esc_html( $books[ $r['book'] ]['name'] ) . '</small></li>';
			}
		}
		return $o . '</ul>' . ( $rows ? '' : '<p>Nothing found.</p>' );
	};
	if ( 'updates' === $bid ) {
		return array( 'Latest notifications and circulars', '', $crumb, ggs_law_docs_html( '', $q ) );
	}
	if ( '1' === $bid ) {
		$body = ggs_law_tools() . '<p><a class="gg-btn gg-btn--gold" href="' . esc_url( ggs_law_url( 'updates' ) ) . '">Latest notifications and circulars</a></p>' . ggs_law_app_button();
		if ( $q ) {
			$body .= $hits( ggs_law_search( $q, '' ) );
		}
		foreach ( $heads as $key => $h ) {
			$cards = ggs_law_cards( $key );
			if ( $cards ) {
				$body .= '<h2>' . esc_html( $h['title'] ) . '</h2><div class="gg-cards">' . implode( '', array_map( 'ggs_hub_card', $cards ) ) . '</div>';
			}
		}
		return array( 'Bare Acts and Rules', '', $crumb, $body );
	}
	if ( empty( $books[ $bid ] ) ) {
		return null;
	}
	$b = $books[ $bid ];
	if ( isset( $heads[ $b['head'] ] ) ) {
		$crumb[ $heads[ $b['head'] ]['title'] ] = home_url( '/' . $b['head'] . '/' );
	}
	$source = array( 'cbic' => 'CBIC', 'cbicdocs' => 'CBIC', 'itd' => 'the Income Tax Department', 'itddocs' => 'the Income Tax Department', 'ic' => 'India Code' )[ $b['src'] ];
	$note   = '<p class="gg-note">Copied from ' . $source . ( empty( $b['updated'] ) ? '' : ' on ' . esc_html( $b['updated'] ) ) . '. For reference only: rely on the Official Gazette for any legal purpose. Notes and arrangement © Garg Garg &amp; Associates.</p>';

	if ( $item ) {
		$row = ggs_law_row( $bid, $item );
		if ( ! $row ) {
			return null;
		}
		$crumb[ $b['name'] ] = ggs_law_url( $bid );
		$nav                 = '';
		foreach ( array( '<' => '← Previous', '>' => 'Next →' ) as $op => $label ) {
			$dir = '<' === $op ? 'DESC' : 'ASC';
			$n   = $wpdb->get_row( $wpdb->prepare( "SELECT ikey, num, name, kind FROM $t WHERE book = %s AND kind = %s AND (ord $op %d OR (ord = %d AND id $op %d)) ORDER BY ord $dir, id $dir LIMIT 1", $bid, $row['kind'], $row['ord'], $row['ord'], $row['id'] ), ARRAY_A ); // phpcs:ignore
			if ( $n ) {
				$nav .= '<a href="' . esc_url( ggs_law_url( $bid, $n['ikey'] ) ) . '" title="' . esc_attr( ggs_law_label( $n ) ) . '">' . $label . '</a>';
			}
		}
		$body = '<nav class="gg-chips"><a href="' . esc_url( ggs_law_url( $bid ) ) . '">Contents</a>' . $nav . '</nav>';
		if ( '' !== $row['chapter'] ) {
			$body .= '<p class="gg-lead">' . esc_html( $row['chapter'] ) . '</p>';
		}
		$body .= '<div class="gg-law-text">' . ( '' !== $row['html'] ? wp_kses_post( $row['html'] ) : '<p>The text has not been received from ' . esc_html( $source ) . ' yet.</p>' ) . '</div>';
		if ( '' !== $row['changed'] && '' !== $row['prev'] ) {
			$body .= '<details><summary>Wording changed on ' . esc_html( mysql2date( 'd-m-Y', $row['changed'] ) ) . ': see the earlier wording</summary><div class="gg-law-text">' . wp_kses_post( $row['prev'] ) . '</div></details>';
		}
		return array( ggs_law_label( $row ), $b['name'], $crumb, $body . '<nav class="gg-chips">' . $nav . '</nav>' . $note );
	}

	if ( false !== strpos( $b['src'], 'docs' ) ) {
		return array( $b['name'], '', $crumb, '<p class="gg-lead">' . esc_html( $b['about'] ) . '</p>' . ggs_law_docs_html( $bid, $q ) . $note );
	}
	$body = ggs_law_tools( $bid ) . '<p class="gg-lead">' . esc_html( $b['about'] ) . '</p>';
	if ( $q ) {
		$body .= $hits( ggs_law_search( $q, $bid ) );
	}
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT kind, ikey, num, name, chapter, ref, changed FROM $t WHERE book = %s ORDER BY kind = 'sched', kind = 'rule', ord, id", $bid ), ARRAY_A ); // phpcs:ignore
	$kind = '';
	$ch   = null;
	$open = false;
	$recent = wp_date( 'Y-m-d', time() - 30 * DAY_IN_SECONDS );
	foreach ( $rows as $r ) {
		if ( $r['kind'] !== $kind ) {
			$kind  = $r['kind'];
			$body .= ( $open ? '</ul>' : '' ) . '<h2 id="' . esc_attr( $kind ) . '">' . array( 'sec' => 'Sections', 'rule' => 'Rules', 'sched' => 'Schedules' )[ $kind ] . '</h2>';
			$ch    = null;
			$open  = false;
		}
		if ( $r['chapter'] !== $ch || ! $open ) {
			$ch    = $r['chapter'];
			$body .= ( $open ? '</ul>' : '' ) . ( '' !== $ch ? '<h3>' . esc_html( $ch ) . '</h3>' : '' ) . '<ul>';
			$open  = true;
		}
		$label = '' !== $r['ref'] ? $r['name'] . ( '' !== $r['num'] ? ' (' . mysql2date( 'd-m-Y', $r['num'] ) . ')' : '' ) . ' – PDF' : ggs_law_label( $r );
		$body .= '<li><a href="' . esc_url( ggs_law_url( $bid, $r['ikey'] ) ) . '">' . esc_html( $label ) . '</a>' . ( $r['changed'] > $recent ? ' <small>changed ' . esc_html( mysql2date( 'd-m-Y', $r['changed'] ) ) . '</small>' : '' ) . '</li>';
	}
	$body .= ( $open ? '</ul>' : '' ) . ( $rows ? '' : '<p>This Act is being copied. Please check again shortly.</p>' ) . $note;
	return array( $b['name'], '', $crumb, $body );
}

/** A schedule or rule that India Code keeps as a PDF: passed through, not stored (hosting space). */
function ggs_law_pdf( $row ) {
	$j    = ggs_law_json( ggs_law_base( 'ic' ) . '/server/api/core/items/' . rawurlencode( $row['ref'] ) . '/bundles?size=20&embed=bitstreams' );
	$uuid = '';
	foreach ( isset( $j['_embedded']['bundles'] ) ? $j['_embedded']['bundles'] : array() as $x ) {
		if ( 'ORIGINAL' === $x['name'] && isset( $x['_embedded']['bitstreams']['_embedded']['bitstreams'][0]['uuid'] ) ) {
			$uuid = $x['_embedded']['bitstreams']['_embedded']['bitstreams'][0]['uuid'];
		}
	}
	if ( ! preg_match( '/^[0-9a-f-]{36}$/i', $uuid ) ) {
		throw new RuntimeException( 'no PDF' );
	}
	list( $code, $body ) = ggs_law_http( ggs_law_base( 'ic' ) . '/server/api/core/bitstreams/' . $uuid . '/content' );
	if ( $code >= 300 || 0 !== strpos( $body, '%PDF-' ) ) {
		throw new RuntimeException( 'no PDF' );
	}
	return $body;
}

function ggs_law_cbic_pdf( $row ) {
	$j   = json_decode( ggs_law_cbic( '/content/pdf/' . implode( '/', array_map( 'rawurlencode', explode( '/', $row['ref'] ) ) ) ), true );
	$pdf = isset( $j['data'] ) ? (string) base64_decode( $j['data'] ) : '';
	if ( 0 !== strpos( $pdf, '%PDF-' ) ) {
		throw new RuntimeException( 'no PDF' );
	}
	return $pdf;
}

add_action( 'template_redirect', function () {
	$bid = (string) get_query_var( 'ggs_law' );
	if ( '' === $bid ) {
		return;
	}
	$bid  = sanitize_key( $bid );
	$item = sanitize_key( (string) get_query_var( 'ggs_item' ) );
	if ( $item ) {
		$row = ggs_law_row( $bid, $item );
		$src = isset( ggs_law_books()[ $bid ]['src'] ) ? ggs_law_books()[ $bid ]['src'] : '';
		// The hosting server cannot fetch from the Income Tax site, so its documents open there.
		if ( $row && 'itddocs' === $src && '' !== $row['ref'] ) {
			wp_redirect( ggs_law_base( 'itd' ) . $row['ref'] ); // phpcs:ignore WordPress.Security.SafeRedirect
			exit;
		}
		if ( $row && '' !== $row['ref'] ) {
			try {
				$pdf = 'cbicdocs' === $src ? ggs_law_cbic_pdf( $row ) : ggs_law_pdf( $row );
			} catch ( Throwable $e ) {
				wp_die( 'This document could not be fetched just now. Please try again later.', 'Not available', array( 'response' => 502, 'back_link' => true ) );
			}
			status_header( 200 );
			header( 'Content-Type: application/pdf' );
			header( 'Content-Disposition: inline; filename="' . $bid . '.pdf"' );
			header( 'X-Content-Type-Options: nosniff' );
			echo $pdf; // phpcs:ignore
			exit;
		}
	}
	$page = ggs_law_page( $bid, $item );
	global $wp_query;
	if ( ! $page ) {
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
		return;
	}
	list( $title, $sub, $crumb, $body ) = $page;
	$wp_query->is_404  = false;
	$wp_query->is_home = false;
	status_header( 200 );
	add_filter( 'pre_get_document_title', function () use ( $title, $sub ) {
		return $title . ( $sub ? ' | ' . $sub : '' ) . ' | ' . get_bloginfo( 'name' );
	} );
	get_header();
	if ( function_exists( 'ggt_page_hero' ) ) {
		ggt_page_hero( $title, $sub, $crumb );
	} else {
		echo '<h1>' . esc_html( $title ) . '</h1>';
	}
	echo '<style>.gg-law-search{display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin-bottom:20px}.gg-law-search input[type=search]{flex:1 1 260px;max-width:420px;padding:10px 12px}.entry .gg-law-text table{display:block;overflow-x:auto}.entry .gg-law-text td{border:1px solid var(--rule-soft);vertical-align:top}.entry .gg-law-text ul,.entry .gg-law-text ol{list-style:revert;padding-left:1.4em}.entry .gg-law-text li::before{display:none}.entry .gg-law-text ul li,.entry .gg-law-text ol li{padding:4px 0;border:0}.entry details{margin:24px 0}.entry h3{margin-top:1.4em;font-size:1rem}</style>';
	echo '<div class="content-area"><div class="wrap entry">' . $body . '</div></div>'; // phpcs:ignore
	get_footer();
	exit;
} );
