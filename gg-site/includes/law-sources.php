<?php
/**
 * Acts and Rules: reading the law from the official public sources.
 *   GST          - CBIC tax information site (the anonymous visitor token it gives every browser)
 *   Income tax   - Income Tax Department
 *   Other Acts   - India Code
 * Only public law is read. Nothing from this website is sent to them.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const GGS_LAW_GST = 1000001;

/** Acts shown with fixed addresses. CBIC's GST Acts and Rules are added from CBIC's own list. */
function ggs_law_fixed_books() {
	$ic = function ( $head, $name, $act, $about ) {
		return array( 'src' => 'ic', 'head' => $head, 'name' => $name, 'act' => $act, 'about' => $about );
	};
	return array(
		'income-tax-act-2025' => array( 'src' => 'itd', 'head' => 'income-tax', 'name' => 'Income-tax Act, 2025', 'cat' => 8325573, 'rules' => 16666527, 'about' => 'The law of direct tax from tax year 2026-27, with the Income-tax Rules, 2026. It replaces the 1961 Act for income from 1 April 2026.' ),
		'income-tax-act-1961' => array( 'src' => 'itd', 'head' => 'income-tax', 'name' => 'Income-tax Act, 1961', 'cat' => 4209131, 'rules' => 6388690, 'about' => 'The earlier law, with the Income-tax Rules, 1962. It still governs FY 2025-26 and earlier years, including their assessments and appeals.' ),
		'black-money-act'     => $ic( 'income-tax', 'Black Money and Imposition of Tax Act, 2015', 'AC_CEN_2_2_00045_201522_1517807328155', 'Deals with undisclosed foreign income and assets of residents.' ),
		'benami-act'          => $ic( 'income-tax', 'Prohibition of Benami Property Transactions Act, 1988', 'AC_CEN_2_2_00032_198845_1517807326369', 'Property held in one name but paid for by another.' ),
		'companies-act-2013'  => $ic( 'mca-roc', 'Companies Act, 2013', 'AC_CEN_22_29_00008_201318_1517807327856', 'Incorporation, management, accounts, audit and winding up of companies.' ),
		'llp-act-2008'        => $ic( 'mca-roc', 'Limited Liability Partnership Act, 2008', 'AC_CEN_22_29_00007_200906_1517807325904', 'Formation and compliance of limited liability partnerships.' ),
		'partnership-act'     => $ic( 'mca-roc', 'Indian Partnership Act, 1932', 'AC_CEN_22_0_00012_193209_1523350631460', 'Rights and duties of partners and registration of firms.' ),
		'fema-1999'           => $ic( 'finance', 'Foreign Exchange Management Act, 1999', 'AC_CEN_2_45_00004_199942_1517807323986', 'Foreign exchange, foreign investment and remittances.' ),
		'ibc-2016'            => $ic( 'finance', 'Insolvency and Bankruptcy Code, 2016', 'AC_CEN_2_11_00055_201631_1517807328273', 'Insolvency of companies, firms and individuals.' ),
		'pmla-2002'           => $ic( 'finance', 'Prevention of Money-Laundering Act, 2002', 'AC_CEN_2_2_00035_200315_1517807326550', 'Money-laundering offences and reporting duties.' ),
		'negotiable-instruments-act' => $ic( 'finance', 'Negotiable Instruments Act, 1881', 'AC_CEN_2_33_00042_00042_1523271998701', 'Cheques, bills of exchange and promissory notes, including cheque bounce.' ),
		'sebi-act-1992'       => $ic( 'finance', 'Securities and Exchange Board of India Act, 1992', 'AC_CEN_2_11_00014_199215_1517807319932', 'The securities market regulator and its powers.' ),
		'sarfaesi-act-2002'   => $ic( 'finance', 'SARFAESI Act, 2002', 'AC_CEN_2_11_00037_200254_1517807324604', 'Securitisation and enforcement of security interest by lenders.' ),
		'code-on-wages-2019'  => $ic( 'labour-law', 'Code on Wages, 2019', 'AC_CEN_6_0_00035_201929_1608714855550', 'Minimum wages, payment of wages, bonus and equal pay.' ),
		'industrial-relations-code-2020' => $ic( 'labour-law', 'Industrial Relations Code, 2020', 'AC_CEN_6_0_00038_2020-35_1764741523513', 'Trade unions, standing orders, disputes, lay-off and retrenchment.' ),
		'code-on-social-security-2020' => $ic( 'labour-law', 'Code on Social Security, 2020', 'AC_CEN_6_0_00036_202036_1623221080799', 'PF, ESI, gratuity, maternity benefit and gig workers.' ),
		'occupational-safety-code-2020' => $ic( 'labour-law', 'Occupational Safety, Health and Working Conditions Code, 2020', 'AC_CEN_6_0_00037_2020-37_1764583355013', 'Safety, health, working hours and leave at the workplace.' ),
		'evidence-bsa-2023'   => $ic( 'others', 'Bharatiya Sakshya Adhiniyam, 2023 (Evidence Act)', 'AC_CEN_5_23_00049_2023-47_1719292804654', 'The law of evidence that replaced the Indian Evidence Act, 1872.' ),
		'chartered-accountants-act' => $ic( 'others', 'Chartered Accountants Act, 1949', 'AC_CEN_22_29_00001_194938_1517807318353', 'The profession of chartered accountancy and the ICAI.' ),
		'msmed-act-2006'      => $ic( 'others', 'Micro, Small and Medium Enterprises Development Act, 2006', 'AC_CEN_46_77_00002_200627_1517807324919', 'MSMEs, including delayed payments to micro and small suppliers.' ),
		'contract-act'        => $ic( 'others', 'Indian Contract Act, 1872', 'AC_CEN_3_20_00035_187209_1523268996428', 'Formation and performance of contracts.' ),
		'sale-of-goods-act'   => $ic( 'others', 'Sale of Goods Act, 1930', 'AC_CEN_3_20_00059_193003_1523350185738', 'Contracts for the sale of goods.' ),
		'trusts-act'          => $ic( 'others', 'Indian Trusts Act, 1882', 'AC_CEN_3_20_00041_188202_1523272124725', 'Private trusts and trustees.' ),
		'societies-act'       => $ic( 'others', 'Societies Registration Act, 1860', 'AC_CEN_22_0_00011_186021_1523266592429', 'Registration of literary, scientific and charitable societies.' ),
		'transfer-of-property-act' => $ic( 'others', 'Transfer of Property Act, 1882', 'AC_CEN_3_20_00042_188204_1523272233671', 'Sale, mortgage, lease and gift of property.' ),
		'stamp-act'           => $ic( 'others', 'Indian Stamp Act, 1899', 'AC_CEN_2_2_00036_189902_1523339055436', 'Stamp duty on instruments.' ),
		'registration-act'    => $ic( 'others', 'Registration Act, 1908', 'AC_CEN_18_43_00004_190816_1523340837338', 'Registration of documents.' ),
	);
}

function ggs_law_base( $src ) {
	$base = array(
		'cbic' => 'https://taxinformation.cbic.gov.in',
		'itd'  => 'https://www.incometaxindia.gov.in',
		'ic'   => 'https://indiacode.gov.in',
	);
	return apply_filters( 'ggs_law_base', $base[ $src ], $src );
}

/* ---------------------------------------------------------------- HTTP */

/**
 * Some government sites leave out their middle certificate. Rather than switch checking off,
 * fetch that certificate from the address the site's own certificate names and check the whole
 * chain as usual against the trusted list that comes with WordPress.
 */
function ggs_law_ca_with_intermediate( $url ) {
	$host = wp_parse_url( $url, PHP_URL_HOST );
	if ( ! $host || ! preg_match( '/\.(gov|nic)\.in$/', $host ) || ! function_exists( 'openssl_x509_parse' ) ) {
		return '';
	}
	$ctx = stream_context_create( array( 'ssl' => array( 'capture_peer_cert' => true, 'verify_peer' => false, 'verify_peer_name' => false, 'SNI_enabled' => true, 'peer_name' => $host ) ) );
	$s   = @stream_socket_client( 'ssl://' . $host . ':443', $en, $es, 20, STREAM_CLIENT_CONNECT, $ctx ); // phpcs:ignore
	if ( ! $s ) {
		return '';
	}
	$p = stream_context_get_params( $s );
	fclose( $s ); // phpcs:ignore
	$cert  = isset( $p['options']['ssl']['peer_certificate'] ) ? openssl_x509_parse( $p['options']['ssl']['peer_certificate'] ) : false;
	$extra = '';
	for ( $i = 0; $cert && $i < 3; $i++ ) {
		if ( empty( $cert['extensions']['authorityInfoAccess'] ) || ! preg_match( '/CA Issuers - URI:(\S+)/', $cert['extensions']['authorityInfoAccess'], $m ) ) {
			break;
		}
		$r = wp_safe_remote_get( $m[1], array( 'timeout' => 20 ) );
		if ( is_wp_error( $r ) || 200 !== wp_remote_retrieve_response_code( $r ) ) {
			break;
		}
		$body = wp_remote_retrieve_body( $r );
		$pem  = false !== strpos( $body, 'BEGIN CERTIFICATE' ) ? $body : "-----BEGIN CERTIFICATE-----\n" . chunk_split( base64_encode( $body ), 64, "\n" ) . "-----END CERTIFICATE-----\n";
		$cert = openssl_x509_parse( $pem );
		if ( ! $cert || $cert['subject'] === $cert['issuer'] ) {
			break; // A root must already be trusted; never add one.
		}
		$extra .= trim( $pem ) . "\n";
	}
	if ( '' === $extra ) {
		return '';
	}
	$file = trailingslashit( get_temp_dir() ) . 'ggs-law-ca-' . md5( $host . wp_salt() ) . '.pem';
	// phpcs:ignore WordPress.WP.AlternativeFunctions
	file_put_contents( $file, file_get_contents( ABSPATH . WPINC . '/certificates/ca-bundle.crt' ) . "\n" . $extra );
	return $file;
}

/** One request, tried up to three times. Returns array( status, body ). */
function ggs_law_http( $url, $method = 'GET', $headers = array() ) {
	static $ca = array();
	$host = (string) wp_parse_url( $url, PHP_URL_HOST );
	$args = array( 'method' => $method, 'timeout' => 60, 'headers' => $headers, 'limit_response_size' => 30 * MB_IN_BYTES );
	$err  = '';
	for ( $i = 0; $i < 3; $i++ ) {
		if ( ! empty( $ca[ $host ] ) ) {
			$args['sslcertificates'] = $ca[ $host ];
		}
		$r = wp_remote_request( $url, $args );
		if ( ! is_wp_error( $r ) ) {
			$code = (int) wp_remote_retrieve_response_code( $r );
			if ( $code < 500 ) {
				return array( $code, wp_remote_retrieve_body( $r ) );
			}
			$err = $host . ' answered ' . $code;
		} else {
			$err = $host . ': ' . $r->get_error_message();
			if ( ! isset( $ca[ $host ] ) && preg_match( '/certificate|SSL|cURL error (35|51|60)/i', $err ) ) {
				$ca[ $host ] = ggs_law_ca_with_intermediate( $url );
				continue;
			}
		}
		sleep( $i + 1 );
	}
	throw new RuntimeException( $err );
}

function ggs_law_json( $url, $headers = array() ) {
	list( $code, $body ) = ggs_law_http( $url, 'GET', $headers + array( 'Accept' => 'application/json' ) );
	if ( $code < 200 || $code >= 300 ) {
		throw new RuntimeException( wp_parse_url( $url, PHP_URL_HOST ) . ' answered ' . $code );
	}
	$j = json_decode( $body, true );
	if ( ! is_array( $j ) ) {
		throw new RuntimeException( wp_parse_url( $url, PHP_URL_HOST ) . ' sent an unexpected answer' );
	}
	return $j;
}

/* ---------------------------------------------------------------- CBIC (GST) */

function ggs_law_cbic( $path, $again = false ) {
	$token = get_transient( 'ggs_law_cbic_token' );
	if ( ! $token ) {
		list( $code, $body ) = ggs_law_http( ggs_law_base( 'cbic' ) . '/api/authenticate-token', 'POST', array( 'Content-Length' => '0' ) );
		$j = json_decode( $body, true );
		if ( $code >= 300 || empty( $j['id_token'] ) ) {
			throw new RuntimeException( 'CBIC site did not give a visitor token (' . $code . ')' );
		}
		$token = $j['id_token'];
		set_transient( 'ggs_law_cbic_token', $token, 20 * MINUTE_IN_SECONDS );
	}
	list( $code, $body ) = ggs_law_http( ggs_law_base( 'cbic' ) . $path, 'GET', array( 'Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json, text/html' ) );
	if ( 401 === $code && ! $again ) {
		delete_transient( 'ggs_law_cbic_token' );
		return ggs_law_cbic( $path, true );
	}
	if ( $code >= 300 ) {
		throw new RuntimeException( 'CBIC site answered ' . $code );
	}
	return $body;
}

function ggs_law_cbic_list( $path ) {
	$j = json_decode( ggs_law_cbic( $path ), true );
	if ( ! is_array( $j ) || ( $j && ! isset( $j[0] ) ) ) {
		throw new RuntimeException( 'CBIC site sent an unexpected answer' );
	}
	return $j;
}

/* ---------------------------------------------------------------- Income Tax Department */

function ggs_law_itd_url( $filter, $size, $page, $fields ) {
	return ggs_law_base( 'itd' ) . '/o/headless-delivery/v1.0/sites/20117/structured-contents?flatten=true&fields=' . $fields . '&pageSize=' . $size . '&page=' . $page . '&filter=' . rawurlencode( $filter );
}

function ggs_law_itd_cat( $c ) {
	return 'taxonomyCategoryIds/any(x:x eq ' . (int) $c . ')';
}

/** The Act is kept once for each Finance Act year: the newest year that has sections. */
function ggs_law_itd_section_filter( $book ) {
	$years = ggs_law_json( ggs_law_base( 'itd' ) . '/o/c/yearassetcategories/?pageSize=-1&sort=year:desc' );
	foreach ( array_slice( isset( $years['items'] ) ? $years['items'] : array(), 0, 5 ) as $y ) {
		$filter = ggs_law_itd_cat( $book['cat'] ) . ' and ' . ggs_law_itd_cat( $y['assetCategoryID'] ) . ' and contentStructureId eq 35412';
		$j      = ggs_law_json( ggs_law_itd_url( $filter, 1, 1, 'id' ) );
		if ( isset( $j['totalCount'] ) && $j['totalCount'] > 100 ) {
			return array( $filter, (string) $y['year'] );
		}
	}
	throw new RuntimeException( 'no sections found on the Income Tax site' );
}

function ggs_law_field( $item, $name ) {
	foreach ( isset( $item['contentFields'] ) ? $item['contentFields'] : array() as $f ) {
		if ( $f['name'] === $name && isset( $f['contentFieldValue']['data'] ) ) {
			return (string) $f['contentFieldValue']['data'];
		}
	}
	return '';
}

/* ---------------------------------------------------------------- India Code */

/** One page of one collection (sections, schedules, rules) of an Act. Returns array( items, pages ). */
function ggs_law_ic_page( $book, $collection, $page ) {
	$j = ggs_law_json( ggs_law_base( 'ic' ) . '/server/api/discover/search/objects?page=' . (int) $page . '&size=100&f.identifier_collection=' . $collection . ',equals&f.act_id=' . rawurlencode( $book['act'] ) . ',equals' );
	if ( ! isset( $j['_embedded']['searchResult'] ) ) {
		throw new RuntimeException( 'India Code sent an unexpected answer' );
	}
	$r     = $j['_embedded']['searchResult'];
	$items = array();
	foreach ( isset( $r['_embedded']['objects'] ) ? $r['_embedded']['objects'] : array() as $o ) {
		if ( isset( $o['_embedded']['indexableObject'] ) ) {
			$items[] = $o['_embedded']['indexableObject'];
		}
	}
	return array( $items, isset( $r['page']['totalPages'] ) ? (int) $r['page']['totalPages'] : 1 );
}

function ggs_law_md( $item, $name ) {
	return isset( $item['metadata'][ 'dc.' . $name ][0]['value'] ) ? (string) $item['metadata'][ 'dc.' . $name ][0]['value'] : '';
}

/* ---------------------------------------------------------------- text */

/** Keep only plain formatting. Footnote numbers become superscript. */
function ggs_law_clean( $html ) {
	$s = preg_replace( '/<!--.*?-->/s', '', str_replace( "\r", '', (string) $html ) );
	$s = preg_replace( '/<(script|style|head|title|iframe|object|svg|math|template)\b.*?<\/\1\s*>/is', '', $s );
	if ( preg_match( '/<body\b[^>]*>(.*)<\/body>/is', $s, $m ) ) {
		$s = $m[1];
	}
	$s = preg_replace( '/<a\b[^>]*ShowFootnote[^>]*>(.*?)<\/a>/is', '<sup>$1</sup>', $s );
	$s = preg_replace( array( '/<sup>\s*<sup>/i', '/<\/sup>\s*<\/sup>/i', '/<hr\b[^>]*border:\s*none[^>]*>/i' ), array( '<sup>', '</sup>', '' ), $s );
	$s = preg_replace( '/<(div|p)\b[^>]*class="footprint"/i', '<hr>$0', $s, 1 );

	$keep = array_flip( array( 'p', 'br', 'sup', 'sub', 'strong', 'b', 'em', 'i', 'u', 'table', 'tbody', 'thead', 'tr', 'td', 'th', 'ol', 'ul', 'li', 'hr', 'h1', 'h2', 'h3', 'h4' ) );
	$text = function ( $t ) {
		return preg_replace( '/\s+/', ' ', str_replace( array( '<', '>' ), array( '&lt;', '&gt;' ), preg_replace( '/<![^>]*>/', '', $t ) ) );
	};
	$re    = '/<\/?([a-zA-Z][a-zA-Z0-9-]*)((?:\s+[^\s"\'<>\/=]+(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s"\'<>]+))?)*)\s*\/?>/';
	$found = preg_match_all( $re, $s, $tags, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );
	$out   = '';
	$last  = 0;
	for ( $i = 0; $i < (int) $found; $i++ ) {
		list( $whole, $at ) = $tags[ $i ][0];
		$out  .= $text( substr( $s, $last, $at - $last ) );
		$last  = $at + strlen( $whole );
		$close = '/' === $whole[1];
		$tag   = strtolower( $tags[ $i ][1][0] );
		$tag   = 'div' === $tag ? 'p' : $tag;
		if ( ! isset( $keep[ $tag ] ) ) {
			continue;
		}
		$a = '';
		if ( ! $close && ( 'td' === $tag || 'th' === $tag ) ) {
			foreach ( array( 'colspan', 'rowspan' ) as $k ) {
				if ( preg_match( '/' . $k . '\s*=\s*["\']?(\d{1,2})/i', $tags[ $i ][2][0], $v ) ) {
					$a .= ' ' . $k . '="' . $v[1] . '"';
				}
			}
		}
		$out .= $close ? "</$tag>" : "<$tag$a>";
	}
	$out .= $text( substr( $s, $last ) );
	$out  = preg_replace( array( '/<p>(\s|&nbsp;)*<\/p>/', '/<p>\s*(?=<p>)/', '/<\/p>\s*(?=<\/p>)/' ), '', $out );
	return trim( wp_check_invalid_utf8( $out, true ) );
}

/** All the words: what decides whether the official text changed. */
function ggs_law_words( $html ) {
	return trim( preg_replace( '/\s+/', ' ', str_replace( '&nbsp;', ' ', preg_replace( '/<[^>]+>/', ' ', (string) $html ) ) ) );
}
