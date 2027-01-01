<?php
/**
 * Acts and Rules kept on this website.
 * A copy of each Act and its Rules is stored in the database, refreshed every day at 2:50 PM (India time)
 * and whenever an administrator presses "Sync now". Work is done in short turns so shared hosting
 * never times out. A failed or short answer from a source never wipes the saved copy.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/law-sources.php';

const GGS_LAW_DB    = '1';
const GGS_LAW_JOB   = 'ggs_law_job';
const GGS_LAW_BOOKS = 'ggs_law_books';
const GGS_LAW_LOCK  = 'ggs_law_lock';

function ggs_law_table() {
	global $wpdb;
	return $wpdb->prefix . 'ggs_law';
}

add_action( 'init', function () {
	if ( GGS_LAW_DB === get_option( 'ggs_law_db' ) ) {
		return;
	}
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( 'CREATE TABLE ' . ggs_law_table() . " (
  id bigint(20) unsigned NOT NULL auto_increment,
  book varchar(80) NOT NULL,
  kind varchar(10) NOT NULL,
  ikey varchar(80) NOT NULL,
  num varchar(80) NOT NULL default '',
  name text NOT NULL,
  chapter varchar(255) NOT NULL default '',
  ord int(11) NOT NULL default 0,
  html mediumtext NOT NULL,
  prev mediumtext NOT NULL,
  changed varchar(20) NOT NULL default '',
  ref varchar(500) NOT NULL default '',
  run bigint(20) NOT NULL default 0,
  PRIMARY KEY  (id),
  UNIQUE KEY item (book,ikey),
  KEY list (book,kind,ord)
) " . $wpdb->get_charset_collate() . ';' );
	update_option( 'ggs_law_db', GGS_LAW_DB );
}, 5 );

/** Fixed books plus the GST books found on CBIC, each with what was saved last time. */
function ggs_law_books() {
	$saved = get_option( GGS_LAW_BOOKS, array() );
	$out   = array();
	foreach ( ggs_law_fixed_books() as $id => $b ) {
		$out[ $id ] = $b + ( isset( $saved[ $id ] ) ? $saved[ $id ] : array() );
	}
	foreach ( $saved as $id => $b ) {
		if ( isset( $b['src'] ) && 'cbic' === $b['src'] ) {
			$out[ $id ] = $b;
		}
	}
	return $out;
}

function ggs_law_book_set( $id, $data ) {
	$saved        = get_option( GGS_LAW_BOOKS, array() );
	$saved[ $id ] = $data + ( isset( $saved[ $id ] ) ? $saved[ $id ] : array() );
	update_option( GGS_LAW_BOOKS, $saved, false );
}

/* ---------------------------------------------------------------- saving */

function ggs_law_row( $book, $ikey ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . ggs_law_table() . ' WHERE book = %s AND ikey = %s', $book, $ikey ), ARRAY_A ); // phpcs:ignore
}

/**
 * Insert or update one section, rule or document. $html null leaves the text alone.
 * Changed wording keeps the earlier text and the date.
 */
function ggs_law_save( $book, $ikey, $data, $html, &$job ) {
	global $wpdb;
	$old  = ggs_law_row( $book, $ikey );
	$data = array_map( function ( $v ) {
		return is_string( $v ) ? wp_check_invalid_utf8( $v, true ) : $v;
	}, $data );
	if ( null !== $html && ( '' !== ggs_law_words( $html ) || ! $old || '' === ggs_law_words( $old['html'] ) ) ) {
		if ( $old && '' !== ggs_law_words( $old['html'] ) && ggs_law_words( $old['html'] ) !== ggs_law_words( $html ) ) {
			$data['prev']    = $old['html'];
			$data['changed'] = wp_date( 'Y-m-d', null, new DateTimeZone( 'Asia/Kolkata' ) );
			$job['changed']++;
		}
		$data['html'] = $html;
	}
	$data['run'] = $job['run'];
	if ( $old ) {
		$ok = $wpdb->update( ggs_law_table(), $data, array( 'id' => $old['id'] ) );
	} else {
		$ok = $wpdb->insert( ggs_law_table(), $data + array( 'book' => $book, 'ikey' => $ikey, 'html' => '', 'prev' => '', 'name' => '' ) );
		$job['added']++;
	}
	if ( false === $ok ) {
		throw new RuntimeException( 'could not save to the database: ' . $wpdb->last_error );
	}
}

function ggs_law_num( $s, $n = 80 ) {
	return mb_substr( trim( preg_replace( '/\s+/', ' ', (string) $s ) ), 0, $n );
}

/** A stable address part for a section number: s12a, r3, s12a-2 for a repeat. */
function ggs_law_key( $prefix, $no, &$used ) {
	$base = $prefix . ( strtolower( preg_replace( '/[^A-Za-z0-9]/', '', preg_replace( '/^(section|rule)\s+/i', '', $no ) ) ) ?: 'x' );
	$key  = $base;
	for ( $n = 2; isset( $used[ $key ] ); $n++ ) {
		$key = $base . '-' . $n;
	}
	$used[ $key ] = 1;
	return $key;
}

/* ---------------------------------------------------------------- the update job */

function ggs_law_job() {
	wp_cache_delete( GGS_LAW_JOB, 'options' );
	return get_option( GGS_LAW_JOB, array() ) + array( 'running' => false, 'queue' => array(), 'done' => 0, 'errors' => array(), 'bad' => array(), 'seen' => array(), 'step' => '', 'run' => 0, 'added' => 0, 'changed' => 0, 'started' => '', 'finished' => '', 'by' => '' );
}

function ggs_law_job_set( $job ) {
	update_option( GGS_LAW_JOB, $job, false );
}

/** Start an update unless one is already running. */
function ggs_law_start( $by ) {
	$job = ggs_law_job();
	if ( $job['running'] && ! empty( $job['beat'] ) && time() - $job['beat'] < 2 * HOUR_IN_SECONDS ) {
		ggs_law_next();
		return;
	}
	$queue = array( array( 'cbic' ) );
	foreach ( ggs_law_fixed_books() as $id => $b ) {
		// Income-tax notifications only ever come from the office PC.
		if ( 'itddocs' !== $b['src'] && ( 'itd' !== $b['src'] || ! ggs_law_pc_on() ) ) {
			$queue[] = array( $b['src'], $id );
		}
	}
	// The office PC cannot be called from here: it looks for this note every 10 minutes.
	if ( ggs_law_pc_on() && 'Sync now' === $by ) {
		update_option( GGS_LAW_PC_ASK, time(), false );
	}
	ggs_law_job_set( array( 'running' => true, 'queue' => $queue, 'done' => 0, 'errors' => array(), 'bad' => array(), 'seen' => array(), 'step' => 'Starting', 'run' => time(), 'beat' => time(), 'added' => 0, 'changed' => 0, 'started' => wp_date( 'd-m-Y g:i A', null, new DateTimeZone( 'Asia/Kolkata' ) ), 'finished' => '', 'by' => $by ) );
	ggs_law_next();
}

/** Ask WordPress to run the next turn straight away. */
function ggs_law_next() {
	if ( ! wp_next_scheduled( 'ggs_law_turn' ) ) {
		wp_schedule_single_event( time(), 'ggs_law_turn' );
	}
	spawn_cron();
}

/** One turn: as many steps as fit in about 20 seconds. */
function ggs_law_turn( $seconds = 20 ) {
	// add_option is atomic, so only one turn runs at a time. A turn that died is ignored after 10 minutes.
	if ( ! add_option( GGS_LAW_LOCK, time(), '', false ) ) {
		wp_cache_delete( GGS_LAW_LOCK, 'options' );
		if ( time() - (int) get_option( GGS_LAW_LOCK ) < 600 ) {
			return;
		}
		update_option( GGS_LAW_LOCK, time(), false );
	}
	if ( function_exists( 'set_time_limit' ) ) {
		@set_time_limit( 300 ); // phpcs:ignore
	}
	$end = time() + $seconds;
	try {
		$job = ggs_law_job();
		while ( $job['running'] && $job['queue'] ) {
			$task = array_shift( $job['queue'] );
			// Saved before the step runs, so a step that kills the request is not repeated for ever.
			$job['beat'] = time();
			ggs_law_job_set( $job );
			try {
				ggs_law_step( $task, $job );
			} catch ( Throwable $e ) {
				// One section's text failing does not make the list of sections incomplete.
				if ( isset( $task[1] ) && 'cbic-text' !== $task[0] ) {
					$job['bad'][ $task[1] ] = 1;
				}
				if ( count( $job['errors'] ) < 60 ) {
					$books           = ggs_law_books();
					$what            = isset( $task[1], $books[ $task[1] ] ) ? $books[ $task[1] ]['name'] : 'GST list';
					$job['errors'][] = $what . ( isset( $task[3] ) && 'cbic-text' === $task[0] ? ' ' . $task[3] : '' ) . ': ' . $e->getMessage();
				}
			}
			$job['done']++;
			// "Stop" may have been pressed while this step ran.
			$now = ggs_law_job();
			if ( ! $now['running'] || $now['run'] !== $job['run'] ) {
				return;
			}
			ggs_law_job_set( $job );
			if ( time() >= $end ) {
				break;
			}
		}
		if ( $job['running'] && ! $job['queue'] ) {
			$job['running']  = false;
			$job['step']     = 'Finished';
			$job['finished'] = wp_date( 'd-m-Y g:i A', null, new DateTimeZone( 'Asia/Kolkata' ) );
			$job['seen']     = array();
			ggs_law_job_set( $job );
			do_action( 'litespeed_purge_all' );
		}
	} finally {
		delete_option( GGS_LAW_LOCK );
	}
	if ( ggs_law_job()['running'] ) {
		ggs_law_next();
	}
}
add_action( 'ggs_law_turn', 'ggs_law_turn' );

function ggs_law_step( $task, &$job ) {
	$type  = $task[0];
	$id    = isset( $task[1] ) ? $task[1] : '';
	$books = ggs_law_books();
	if ( 'cbic' === $type ) {
		$job['step'] = 'GST: list of Acts and Rules';
		ggs_law_cbic_books( $job );
		return;
	}
	if ( empty( $books[ $id ] ) ) {
		return;
	}
	$b           = $books[ $id ];
	$job['step'] = $b['name'];
	if ( 'cbic-book' === $type ) {
		ggs_law_cbic_book( $id, $b, $job );
	} elseif ( 'cbic-text' === $type ) {
		$html = ggs_law_clean( ggs_law_cbic( '/content/html/' . implode( '/', array_map( 'rawurlencode', explode( '/', $task[2] ) ) ) ) );
		if ( preg_match( '/<title>\s*Tax Portal/i', $html ) || strlen( ggs_law_words( $html ) ) < 3 ) {
			throw new RuntimeException( 'no text came back' );
		}
		$row = ggs_law_row( $id, $task[4] );
		if ( $row ) {
			ggs_law_save( $id, $task[4], array(), $html, $job );
		}
	} elseif ( 'itd' === $type ) {
		list( $filter, $year ) = ggs_law_itd_section_filter( $b );
		ggs_law_book_set( $id, array( 'upto' => $year ) );
		array_unshift( $job['queue'], array( 'itd-page', $id, 'sec', $filter, 1 ), array( 'itd-page', $id, 'rule', ggs_law_itd_cat( $b['rules'] ) . ' and contentStructureId eq 36100', 1 ), array( 'finish', $id ) );
	} elseif ( 'itd-page' === $type ) {
		ggs_law_itd_page( $id, $task[2], $task[3], $task[4], $job );
	} elseif ( 'ic' === $type ) {
		array_unshift( $job['queue'], array( 'ic-page', $id, 'SECTION', 0 ), array( 'ic-page', $id, 'SCHEDULE', 0 ), array( 'ic-page', $id, 'RULE', 0 ), array( 'finish', $id ) );
	} elseif ( 'ic-page' === $type ) {
		ggs_law_ic_step( $id, $b, $task[2], $task[3], $job );
	} elseif ( 'cbicdocs' === $type ) {
		$tasks = array();
		foreach ( array( 'Central Tax', 'Central Tax (Rate)', 'Integrated Tax', 'Integrated Tax (Rate)', 'Union Territory Tax', 'Union Territory Tax (Rate)', 'Compensation Cess', 'Compensation Cess (Rate)' ) as $c ) {
			$tasks[] = array( 'cbic-docs', $id, 'notification', $c );
		}
		foreach ( array( 'circular', 'instruction', 'order' ) as $t ) {
			$tasks[] = array( 'cbic-docs', $id, $t, '' );
		}
		$tasks[]      = array( 'finish', $id );
		$job['queue'] = array_merge( $tasks, $job['queue'] );
	} elseif ( 'cbic-docs' === $type ) {
		ggs_law_cbic_docs( $id, $task[2], $task[3], $job );
	} elseif ( 'finish' === $type ) {
		ggs_law_finish( $id, $job );
	}
}

/** GST: CBIC's own list of Acts and Rules becomes one book each. */
function ggs_law_cbic_books( &$job ) {
	$found = array();
	foreach ( array( 'act' => '/api/cbic-act-msts/fetchActs/' . GGS_LAW_GST, 'rule' => '/api/cbic-rule-msts/fetchRules/' . GGS_LAW_GST ) as $kind => $path ) {
		foreach ( ggs_law_cbic_list( $path ) as $x ) {
			$name = ggs_law_num( 'act' === $kind ? $x['actName'] : $x['ruleDocName'], 200 );
			$id   = 'gst-' . $kind . '-' . (int) $x['id'];
			$found[ $id ] = array( 'src' => 'cbic', 'head' => 'gst', 'name' => $name, 'kind' => 'act' === $kind ? 'sec' : 'rule', 'cbic' => (int) $x['id'], 'about' => 'act' === $kind ? 'Goods and Services Tax law as consolidated by CBIC, with its amendment footnotes.' : 'Rules made under the GST law, as consolidated by CBIC.' );
		}
	}
	$tasks = array();
	foreach ( $found as $id => $b ) {
		ggs_law_book_set( $id, $b );
		$tasks[] = array( 'cbic-book', $id );
	}
	$job['queue'] = array_merge( $tasks, $job['queue'] );
}

function ggs_law_cbic_book( $id, $b, &$job ) {
	$n = (int) $b['cbic'];
	if ( 'sec' === $b['kind'] ) {
		$chs  = ggs_law_cbic_list( '/api/cbic-act-chapter-msts/chapterListByActId/' . $n );
		$secs = ggs_law_cbic_list( '/api/cbic-act-section-msts/viewAllSectionByActId/' . $n );
	} else {
		$chs  = ggs_law_cbic_list( '/api/cbic-rule-chapter-msts/findChapterByRuleId/' . $n );
		$secs = ggs_law_cbic_list( '/api/cbic-rule-section-msts/findSectionByRuleId/' . $n );
	}
	$ch = array();
	foreach ( $chs as $c ) {
		$ch[ $c['id'] ] = $c;
	}
	$list = array();
	foreach ( $secs as $s ) {
		$path = str_replace( '\\', '/', (string) ( isset( $s['contentFilePath'] ) ? $s['contentFilePath'] : '' ) );
		if ( ( isset( $s['isActive'] ) && 'N' === $s['isActive'] ) || ! preg_match( '/^tax_repository\/[^?#%]+\.html?$/i', $path ) || false !== strpos( $path, '..' ) ) {
			continue;
		}
		$cid    = 'sec' === $b['kind'] ? ( isset( $s['chapterId']['id'] ) ? $s['chapterId']['id'] : 0 ) : ( isset( $s['cbicRuleChapterMst']['id'] ) ? $s['cbicRuleChapterMst']['id'] : 0 );
		$c      = isset( $ch[ $cid ] ) ? $ch[ $cid ] : array();
		$list[] = array(
			'order' => array( isset( $c['orderId'] ) ? (int) $c['orderId'] : 0, isset( $s['orderId'] ) ? (int) $s['orderId'] : 0 ),
			'num'   => ggs_law_num( isset( $s['sectionNo'] ) ? $s['sectionNo'] : '' ),
			'name'  => ggs_law_num( isset( $s['sectionName'] ) ? $s['sectionName'] : '', 400 ),
			'ch'    => ggs_law_num( trim( ( isset( $c['chapterNo'] ) ? $c['chapterNo'] : '' ) . ' ' . ( isset( $c['chapterName'] ) ? $c['chapterName'] : '' ) ), 250 ),
			'path'  => $path,
			'key'   => 'c' . (int) $s['id'],
		);
	}
	if ( ! $list ) {
		throw new RuntimeException( 'no sections came back' );
	}
	usort( $list, function ( $a, $z ) {
		return $a['order'] <=> $z['order'];
	} );
	$tasks = array();
	foreach ( $list as $i => $s ) {
		ggs_law_save( $id, $s['key'], array( 'kind' => $b['kind'], 'num' => $s['num'], 'name' => $s['name'], 'chapter' => $s['ch'], 'ord' => $i ), null, $job );
		$tasks[] = array( 'cbic-text', $id, $s['path'], $s['num'], $s['key'] );
		$job['seen'][ $id ][ $b['kind'] ] = $i + 1;
	}
	$tasks[]      = array( 'finish', $id );
	$job['queue'] = array_merge( $tasks, $job['queue'] );
}

/** One document in a list of notifications, circulars and the like. Newest sorts first. */
function ggs_law_doc( $id, $key, $type, $number, $subject, $date, $ref, &$job ) {
	$date = substr( (string) $date, 0, 10 );
	$ts   = preg_match( '/^\d{4}-\d\d-\d\d$/', $date ) ? strtotime( $date . ' UTC' ) : 0;
	$name = ggs_law_num( trim( $number . ( '' !== trim( $number ) && '' !== trim( $subject ) ? ' - ' : '' ) . $subject ), 700 );
	ggs_law_save( $id, $key, array( 'kind' => 'doc', 'num' => $ts ? $date : '', 'name' => $name, 'chapter' => ucfirst( $type ), 'ord' => $ts ? -(int) floor( $ts / DAY_IN_SECONDS ) : 0, 'ref' => mb_substr( $ref, 0, 500 ) ), null, $job );
}

function ggs_law_cbic_docs( $id, $type, $category, &$job ) {
	$paths = array(
		'notification' => '/api/cbic-notification-msts/fetchNotificationByCategory/' . GGS_LAW_GST . '/' . rawurlencode( $category ),
		'circular'     => '/api/cbic-circular-msts/fetchAllCircularsByTaxId/' . GGS_LAW_GST,
		'instruction'  => '/api/cbic-instruction-msts?size=5000',
		'order'        => '/api/cbic-order-msts?size=5000',
	);
	foreach ( ggs_law_cbic_list( $paths[ $type ] ) as $r ) {
		$path = str_replace( '\\', '/', (string) ( isset( $r['docFilePath'] ) ? $r['docFilePath'] : '' ) );
		$gst  = ( isset( $r['tax']['id'] ) && GGS_LAW_GST === $r['tax']['id'] ) || 0 === stripos( $path, 'tax_repository/gst/' );
		// The instruction and order lists also carry customs and excise.
		if ( ( isset( $r['isActive'] ) && 'N' === $r['isActive'] ) || ( ( 'instruction' === $type || 'order' === $type ) && ! $gst ) ) {
			continue;
		}
		if ( ! preg_match( '/^tax_repository\/[^?#%]+\.pdf$/i', $path ) || false !== strpos( $path, '..' ) ) {
			$path = '';
		}
		$date = ! empty( $r[ $type . 'Dt' ] ) ? $r[ $type . 'Dt' ] : ( isset( $r['issueDt'] ) ? $r['issueDt'] : '' );
		ggs_law_doc( $id, $type[0] . (int) $r['id'], $type, isset( $r[ $type . 'No' ] ) ? $r[ $type . 'No' ] : '', isset( $r[ $type . 'Name' ] ) ? $r[ $type . 'Name' ] : '', $date, $path, $job );
	}
}

/** Income tax: 200 sections or rules at a time, text included. */
function ggs_law_itd_page( $id, $kind, $filter, $page, &$job ) {
	$j = ggs_law_json( ggs_law_itd_url( $filter, 200, $page, 'id,title,contentFields' ) );
	if ( ! isset( $j['items'] ) || ! is_array( $j['items'] ) ) {
		throw new RuntimeException( 'the Income Tax site sent an unexpected answer' );
	}
	$used = isset( $job['seen'][ $id ]['used'] ) ? $job['seen'][ $id ]['used'] : array();
	$sec  = 'sec' === $kind;
	foreach ( $j['items'] as $i ) {
		$no = ggs_law_num( ggs_law_field( $i, $sec ? 'sectionNumber' : 'ruleNumber' ) );
		if ( '' === $no && ! $sec ) {
			$no = ggs_law_num( preg_replace( '/^rule\s*-?\s*/i', '', isset( $i['title'] ) ? $i['title'] : '' ) );
		}
		if ( '' === $no ) {
			continue;
		}
		$foot = ggs_law_field( $i, 'footnotes' );
		$key  = ggs_law_key( $sec ? 's' : 'r', $no, $used );
		// The site lists items in no useful order, so the order comes from the number itself.
		preg_match( '/^(\d+)([A-Za-z]*)/', $no, $m );
		$ord = $m ? (int) $m[1] * 1000 + ( '' === $m[2] ? 0 : min( 999, 26 * ( strlen( $m[2] ) - 1 ) + ord( strtoupper( substr( $m[2], -1 ) ) ) - 64 ) ) : 999999999;
		ggs_law_save( $id, $key, array(
			'kind'    => $kind,
			'num'     => $no,
			'name'    => ggs_law_num( ggs_law_field( $i, $sec ? 'sectionShortDescription' : 'ruleShortDescription' ), 400 ),
			'chapter' => ggs_law_num( ggs_law_field( $i, $sec ? 'chapterTitle' : 'subjectTitle' ), 250 ),
			'ord'     => $ord,
		), ggs_law_clean( ggs_law_field( $i, 'documentContent' ) . ( $foot ? '<hr>' . $foot : '' ) ), $job );
		$job['seen'][ $id ][ $kind ] = ( isset( $job['seen'][ $id ][ $kind ] ) ? $job['seen'][ $id ][ $kind ] : 0 ) + 1;
	}
	$job['seen'][ $id ]['used'] = $used;
	if ( $page * 200 < (int) ( isset( $j['totalCount'] ) ? $j['totalCount'] : 0 ) && $page < 60 ) {
		array_unshift( $job['queue'], array( 'itd-page', $id, $kind, $filter, $page + 1 ) );
	}
}

/** Other Acts: sections with text from India Code; schedules and rules as its PDF documents. */
function ggs_law_ic_step( $id, $b, $coll, $page, &$job ) {
	list( $items, $pages ) = ggs_law_ic_page( $b, $coll, $page );
	foreach ( $items as $it ) {
		$uuid = isset( $it['uuid'] ) && preg_match( '/^[0-9a-f-]{36}$/i', $it['uuid'] ) ? $it['uuid'] : '';
		if ( 'SECTION' === $coll ) {
			$no = rtrim( ggs_law_num( ggs_law_md( $it, 'identifier.section_number' ) ), '.' );
			if ( '' === $no || 'true' === ggs_law_md( $it, 'identifier.repealed' ) ) {
				continue;
			}
			$used = isset( $job['seen'][ $id ]['used'] ) ? $job['seen'][ $id ]['used'] : array();
			$key  = ggs_law_key( 's', $no, $used );
			$job['seen'][ $id ]['used'] = $used;
			$foot = ggs_law_md( $it, 'identifier.section_footnote' );
			ggs_law_save( $id, $key, array( 'kind' => 'sec', 'num' => $no, 'name' => rtrim( ggs_law_num( ggs_law_md( $it, 'title' ), 400 ), '.' ), 'ord' => (int) ggs_law_md( $it, 'identifier.order_number' ) ), ggs_law_clean( ggs_law_md( $it, 'identifier.section_page_note' ) . ( $foot ? '<hr>' . $foot : '' ) ), $job );
			$kind = 'sec';
		} else {
			if ( ! $uuid ) {
				continue;
			}
			$kind = 'RULE' === $coll ? 'rule' : 'sched';
			$date = substr( ggs_law_md( $it, 'date.issued' ), 0, 10 );
			$ts   = preg_match( '/^\d{4}-\d\d-\d\d$/', $date ) ? strtotime( $date . ' UTC' ) : 0;
			ggs_law_save( $id, 'd' . $uuid, array( 'kind' => $kind, 'num' => $ts ? $date : '', 'name' => ggs_law_num( ggs_law_md( $it, 'title' ), 500 ), 'ord' => $ts ? -(int) floor( $ts / DAY_IN_SECONDS ) : 0, 'ref' => $uuid ), null, $job );
		}
		$job['seen'][ $id ][ $kind ] = ( isset( $job['seen'][ $id ][ $kind ] ) ? $job['seen'][ $id ][ $kind ] : 0 ) + 1;
	}
	if ( $page + 1 < $pages && $page < 100 ) {
		array_unshift( $job['queue'], array( 'ic-page', $id, $coll, $page + 1 ) );
	}
}

/**
 * After a book has been read completely: remove entries the source no longer lists, but only when
 * nothing failed and about as many came back as are saved. Then note the date.
 */
function ggs_law_finish( $id, &$job ) {
	global $wpdb;
	$t = ggs_law_table();
	// Lists of notifications only ever grow: nothing is removed from them.
	$docs = isset( ggs_law_books()[ $id ]['src'] ) && false !== strpos( ggs_law_books()[ $id ]['src'], 'docs' );
	if ( empty( $job['bad'][ $id ] ) && ! $docs ) {
		foreach ( array( 'sec', 'rule', 'sched' ) as $kind ) {
			$had = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE book = %s AND kind = %s", $id, $kind ) ); // phpcs:ignore
			$got = isset( $job['seen'][ $id ][ $kind ] ) ? $job['seen'][ $id ][ $kind ] : 0;
			if ( $got && $got >= 0.8 * $had ) {
				$wpdb->query( $wpdb->prepare( "DELETE FROM $t WHERE book = %s AND kind = %s AND run <> %d", $id, $kind, $job['run'] ) ); // phpcs:ignore
			} elseif ( $had ) {
				$job['errors'][]    = ggs_law_books()[ $id ]['name'] . ': far fewer items came back than last time, so the old copy is kept';
				$job['bad'][ $id ] = 1;
			}
		}
	}
	$count = array( 'sec' => 0, 'rule' => 0, 'sched' => 0, 'doc' => 0 );
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT kind, COUNT(*) n FROM $t WHERE book = %s GROUP BY kind", $id ), ARRAY_A ) as $r ) { // phpcs:ignore
		$count[ $r['kind'] ] = (int) $r['n'];
	}
	$data = array( 'count' => $count );
	if ( empty( $job['bad'][ $id ] ) && array_sum( $count ) ) {
		$data['updated'] = wp_date( 'd-m-Y', null, new DateTimeZone( 'Asia/Kolkata' ) );
	}
	ggs_law_book_set( $id, $data );
	unset( $job['seen'][ $id ] );
}

/* ---------------------------------------------------------------- every day at 2:50 PM, India time */

function ggs_law_next_daily() {
	$tz = new DateTimeZone( 'Asia/Kolkata' );
	$at = new DateTime( 'today 14:50', $tz );
	if ( $at->getTimestamp() <= time() ) {
		$at->modify( '+1 day' );
	}
	return $at->getTimestamp();
}

add_action( 'init', function () {
	if ( ! wp_next_scheduled( 'ggs_law_daily' ) ) {
		wp_schedule_event( ggs_law_next_daily(), 'daily', 'ggs_law_daily' );
	}
	// If a turn was lost (server restart, time-out), carry on.
	$job = get_option( GGS_LAW_JOB );
	if ( ! empty( $job['running'] ) && ! wp_next_scheduled( 'ggs_law_turn' ) && time() - (int) get_option( GGS_LAW_LOCK ) > 600 ) {
		wp_schedule_single_event( time() + 60, 'ggs_law_turn' );
	}
}, 20 );
add_action( 'ggs_law_daily', function () {
	ggs_law_start( 'Daily 2:50 PM' );
} );
register_deactivation_hook( GGS_DIR . 'gg-site.php', function () {
	wp_clear_scheduled_hook( 'ggs_law_daily' );
	wp_clear_scheduled_hook( 'ggs_law_turn' );
} );

/* ---------------------------------------------------------------- admin page: Sync now */

add_action( 'admin_menu', function () {
	add_menu_page( 'Acts & Rules', 'Acts & Rules', 'manage_options', 'ggs-law', 'ggs_law_admin', 'dashicons-book-alt', 27 );
} );

function ggs_law_status_html() {
	$job  = ggs_law_job();
	$next = wp_next_scheduled( 'ggs_law_daily' );
	$tz   = new DateTimeZone( 'Asia/Kolkata' );
	$o    = '<p><b>Status:</b> ';
	if ( $job['running'] ) {
		$o .= 'Updating now: ' . esc_html( $job['step'] ) . ' (' . (int) $job['done'] . ' steps done, ' . count( $job['queue'] ) . ' waiting)';
	} elseif ( $job['finished'] ) {
		$o .= 'Last update finished ' . esc_html( $job['finished'] ) . ' (' . esc_html( $job['by'] ) . '). New entries: ' . (int) $job['added'] . ', changed wording: ' . (int) $job['changed'] . '.';
	} else {
		$o .= 'Never updated yet. Press Sync now.';
	}
	$o .= '<br><b>Next automatic update:</b> ' . ( $next ? esc_html( wp_date( 'd-m-Y g:i A', $next, $tz ) ) : 'not scheduled' ) . '</p>';
	if ( $job['errors'] ) {
		$o .= '<div class="notice notice-warning inline"><p><b>Could not be read (the earlier copy is kept):</b></p><ul style="list-style:disc;margin-left:20px">';
		foreach ( $job['errors'] as $e ) {
			$o .= '<li>' . esc_html( $e ) . '</li>';
		}
		$o .= '</ul></div>';
	}
	$o .= ggs_law_pc_status_html();
	$o .= '<table class="widefat striped" style="max-width:900px"><thead><tr><th>Act</th><th>Sections</th><th>Rules</th><th>Documents</th><th>Updated on</th></tr></thead><tbody>';
	foreach ( ggs_law_books() as $id => $b ) {
		$c  = isset( $b['count'] ) ? $b['count'] : array( 'sec' => 0, 'rule' => 0 );
		$d  = isset( $c['doc'] ) ? $c['doc'] : 0;
		$n  = $c['sec'] + $c['rule'] + $d;
		$o .= '<tr><td>' . ( $n ? '<a href="' . esc_url( ggs_law_url( $id ) ) . '">' . esc_html( $b['name'] ) . '</a>' : esc_html( $b['name'] ) ) . '</td><td>' . (int) $c['sec'] . '</td><td>' . (int) $c['rule'] . '</td><td>' . (int) $d . '</td><td>' . esc_html( isset( $b['updated'] ) ? $b['updated'] : '-' ) . '</td></tr>';
	}
	return $o . '</tbody></table>';
}

function ggs_law_admin() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$nonce = wp_create_nonce( 'ggs_law' );
	echo '<div class="wrap"><h1>Acts &amp; Rules</h1>';
	echo '<p>The Acts and Rules on this website are refreshed every day at 2:50 PM (India time) from CBIC, the Income Tax Department and India Code.</p>';
	echo '<p><button class="button button-primary" data-law="start">Sync now</button> <button class="button" data-law="stop">Stop</button> <button class="button" data-law="test">Test the sources</button> <span id="ggs-law-msg"></span></p>';
	echo '<div id="ggs-law-status">' . ggs_law_status_html() . '</div>'; // phpcs:ignore
	ggs_law_pc_settings_html();
	echo '<h2>So that 2:50 PM is kept on time</h2><p>WordPress runs timed work only when someone visits the website. In the hosting control panel, under Cron Jobs, add this to run every 5 minutes:</p>';
	echo '<p><code>wget -q -O /dev/null "' . esc_url( site_url( 'wp-cron.php?doing_wp_cron' ) ) . '"</code></p></div>';
	?>
	<script>
	(function(){
		var msg=document.getElementById('ggs-law-msg'),box=document.getElementById('ggs-law-status'),timer=null,busy=false;
		function call(what){
			var d=new FormData();d.append('action','ggs_law');d.append('what',what);d.append('_wpnonce',<?php echo wp_json_encode( $nonce ); ?>);
			return fetch(ajaxurl,{method:'POST',body:d,credentials:'same-origin'}).then(function(r){return r.json();});
		}
		function show(j){
			if(j&&j.data){box.innerHTML=j.data.html;msg.textContent=j.data.msg||'';}
			clearTimeout(timer);
			if(j&&j.data&&j.data.running){timer=setTimeout(tick,1500);}
		}
		// While this page is open it also pushes the work along.
		function tick(){if(busy){return;}busy=true;call('turn').then(function(j){busy=false;show(j);}).catch(function(){busy=false;timer=setTimeout(tick,10000);});}
		document.querySelectorAll('[data-law]').forEach(function(b){b.addEventListener('click',function(){
			msg.textContent='Please wait…';
			call(b.getAttribute('data-law')).then(show).catch(function(){msg.textContent='The website did not answer. Reload the page.';});
		});});
		<?php echo ggs_law_job()['running'] ? 'tick();' : ''; ?>
	})();
	</script>
	<?php
}

add_action( 'wp_ajax_ggs_law', function () {
	if ( ! current_user_can( 'manage_options' ) || ! check_ajax_referer( 'ggs_law', false, false ) ) {
		wp_send_json_error( null, 403 );
	}
	$what = isset( $_POST['what'] ) ? sanitize_key( $_POST['what'] ) : '';
	$msg  = '';
	if ( 'start' === $what ) {
		ggs_law_start( 'Sync now' );
	} elseif ( 'stop' === $what ) {
		$job            = ggs_law_job();
		$job['running'] = false;
		$job['queue']   = array();
		$job['step']    = 'Stopped';
		ggs_law_job_set( $job );
	} elseif ( 'turn' === $what ) {
		ggs_law_turn( 15 );
	} elseif ( 'test' === $what ) {
		$msg = ggs_law_test();
	}
	wp_send_json_success( array( 'html' => ggs_law_status_html(), 'running' => ggs_law_job()['running'], 'msg' => $msg ) );
} );

/** Can the hosting server reach each source? */
function ggs_law_test() {
	$tests = array(
		'CBIC (GST)' => function () {
			return count( ggs_law_cbic_list( '/api/cbic-act-msts/fetchActs/' . GGS_LAW_GST ) ) . ' Acts';
		},
		'Income Tax Department' => function () {
			return 'year ' . ggs_law_itd_section_filter( ggs_law_fixed_books()['income-tax-act-2025'] )[1];
		},
		'India Code' => function () {
			return count( ggs_law_ic_page( ggs_law_fixed_books()['companies-act-2013'], 'SECTION', 0 )[0] ) . ' sections';
		},
	);
	$out = array();
	foreach ( $tests as $name => $fn ) {
		try {
			$out[] = $name . ': OK, ' . $fn();
		} catch ( Throwable $e ) {
			$out[] = $name . ': FAILED, ' . $e->getMessage();
		}
	}
	return implode( ' | ', $out );
}
