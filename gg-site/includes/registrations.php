<?php
/**
 * Registration intake: [gg_registration type="company|llp|partnership|proprietorship|trust|society|gst"]
 * Clients fill grouped tabs and upload documents. Each submission is saved privately
 * (wp-content/uploads/gg-registrations/<ref>/, closed to the web), listed under
 * Registrations in the dashboard, and the office gets an email with a link that
 * only a logged-in administrator can open. Nothing generated is sent to the client.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once GGS_DIR . 'includes/registrations-data.php';
require_once GGS_DIR . 'includes/registrations-docs.php';

const GGS_REG_TYPES = array( 'company', 'llp', 'partnership', 'proprietorship', 'trust', 'society', 'gst' );
const GGS_REG_EXT   = array( 'pdf', 'jpg', 'jpeg', 'png' );

/* ---------------------------------------------------------------- storage */

function ggs_reg_dir( $ref = '' ) {
	$up   = wp_upload_dir();
	$base = trailingslashit( $up['basedir'] ) . 'gg-registrations';
	if ( ! is_dir( $base ) ) {
		wp_mkdir_p( $base );
	}
	if ( ! file_exists( $base . '/.htaccess' ) ) {
		file_put_contents( $base . '/.htaccess', "<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Deny from all\n</IfModule>\nOptions -Indexes\n" ); // phpcs:ignore
		file_put_contents( $base . '/index.html', '' ); // phpcs:ignore
	}
	if ( '' === $ref ) {
		return $base;
	}
	$dir = $base . '/' . sanitize_file_name( $ref );
	if ( ! is_dir( $dir ) ) {
		wp_mkdir_p( $dir );
		file_put_contents( $dir . '/index.html', '' ); // phpcs:ignore
	}
	return $dir;
}

add_action( 'init', function () {
	register_post_type( 'gg_registration', array(
		'labels'          => array( 'name' => 'Registrations', 'singular_name' => 'Registration', 'menu_name' => 'Registrations' ),
		'public'          => false,
		'show_ui'         => true,
		'show_in_menu'    => true,
		'menu_icon'       => 'dashicons-portfolio',
		'menu_position'   => 26,
		'supports'        => array( 'title' ),
		'capability_type' => 'post',
		'capabilities'    => array( 'create_posts' => 'do_not_allow' ),
		'map_meta_cap'    => true,
	) );
} );

/* ---------------------------------------------------------------- form */

function ggs_reg_limits() {
	$file  = (int) min( wp_max_upload_size(), 8 * MB_IN_BYTES );
	$post  = wp_convert_hr_to_bytes( (string) ini_get( 'post_max_size' ) );
	$total = $post > 0 ? (int) ( $post * 0.9 ) : 60 * MB_IN_BYTES;
	return array( $file, $total );
}

function ggs_reg_field_html( $f, $name, $id ) {
	$req   = ! empty( $f['req'] );
	$star  = $req ? ' <span class="rq" aria-hidden="true">*</span>' : '';
	$attrs = ' name="' . esc_attr( $name ) . '" id="' . esc_attr( $id ) . '"' . ( $req ? ' required' : '' ) . ' data-k="' . esc_attr( $f['k'] ) . '"';
	if ( ! empty( $f['max'] ) ) {
		$attrs .= ' maxlength="' . (int) $f['max'] . '"';
	}
	if ( ! empty( $f['pattern'] ) ) {
		$attrs .= ' pattern="' . esc_attr( $f['pattern'] ) . '"';
	}
	$show = ! empty( $f['show'] ) ? ' data-show="' . esc_attr( wp_json_encode( $f['show'] ) ) . '"' : '';
	$wide = in_array( $f['t'], array( 'textarea', 'checkboxes' ), true ) ? ' rg-wide' : '';
	$o    = '<div class="rg-field rg-' . esc_attr( $f['t'] ) . $wide . '"' . $show . '>';
	switch ( $f['t'] ) {
		case 'textarea':
			$o .= '<label for="' . esc_attr( $id ) . '">' . esc_html( $f['l'] ) . $star . '</label><textarea rows="3"' . $attrs . '></textarea>';
			break;
		case 'select':
			$o .= '<label for="' . esc_attr( $id ) . '">' . esc_html( $f['l'] ) . $star . '</label><select' . $attrs . '><option value="">Select</option>';
			foreach ( $f['o'] as $opt ) {
				$o .= '<option>' . esc_html( $opt ) . '</option>';
			}
			$o .= '</select>';
			break;
		case 'checkboxes':
			$o .= '<fieldset' . ( $req ? ' data-req="1"' : '' ) . ' data-k="' . esc_attr( $f['k'] ) . '"><legend>' . esc_html( $f['l'] ) . $star . '</legend>';
			foreach ( $f['o'] as $opt ) {
				$o .= '<label class="rg-chk"><input type="checkbox" name="' . esc_attr( $name ) . '[]" value="' . esc_attr( $opt ) . '"> ' . esc_html( $opt ) . '</label>';
			}
			$o .= '</fieldset>';
			break;
		case 'file':
			$o .= '<label for="' . esc_attr( $id ) . '">' . esc_html( $f['l'] ) . $star . '</label><input type="file" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"' . $attrs . ( ! empty( $f['img'] ) ? ' data-img="1"' : '' ) . '><small class="rg-fhint"></small>';
			break;
		default:
			$type = in_array( $f['t'], array( 'email', 'tel', 'date', 'number' ), true ) ? $f['t'] : 'text';
			$step = 'number' === $type ? ' min="0" step="' . esc_attr( $f['step'] ?? '1' ) . '"' : '';
			$mode = 'tel' === $type ? ' inputmode="tel"' : '';
			$o   .= '<label for="' . esc_attr( $id ) . '">' . esc_html( $f['l'] ) . $star . '</label><input type="' . $type . '"' . $attrs . $step . $mode . ' autocomplete="off">';
	}
	if ( ! empty( $f['h'] ) ) {
		$o .= '<small class="rg-hint">' . esc_html( $f['h'] ) . '</small>';
	}
	return $o . '</div>';
}

/** "Keep these ready" list built from the required uploads. */
function ggs_reg_ready_list( $def ) {
	$per = array();
	$off = array();
	foreach ( $def['tabs'] as $t ) {
		if ( ! empty( $t['group'] ) ) {
			foreach ( $t['group']['f'] as $f ) {
				if ( 'file' === $f['t'] ) {
					$per[] = $f['l'] . ( empty( $f['req'] ) && false === strpos( $f['l'], '(' ) ? ' (if any)' : '' );
				}
			}
			$who = strtolower( $t['l'] );
		} else {
			foreach ( $t['f'] as $f ) {
				if ( 'file' === $f['t'] && ! empty( $f['req'] ) ) {
					$off[] = $f['l'];
				}
			}
		}
	}
	$o  = '<div class="rg-ready"><h2>Before you start, keep these ready</h2><div class="rg-ready-cols"><div><h3>For each of the ' . esc_html( $who ?? 'people' ) . '</h3><ul>';
	foreach ( $per as $x ) {
		$o .= '<li>' . esc_html( $x ) . '</li>';
	}
	$o .= '</ul></div><div><h3>For the office</h3><ul>';
	foreach ( $off as $x ) {
		$o .= '<li>' . esc_html( $x ) . '</li>';
	}
	$o .= '<li>Name and contact of the owner of the premises</li></ul><p class="rg-note">A clear photo from your phone is fine. It takes about 10–15 minutes. Nothing is saved until you press Submit, so keep this page open.</p></div></div></div>';
	return $o;
}

function ggs_reg_person_html( $type, $tab, $i ) {
	$g = $tab['group'];
	$o = '<div class="rg-person" data-i="' . esc_attr( $i ) . '"><div class="rg-ph"><b>' . esc_html( $g['one'] ) . ' <span class="rg-n">' . ( is_numeric( $i ) ? (int) $i + 1 : '' ) . '</span></b>'
		. ( $g['max'] > 1 ? '<button type="button" class="rg-del" aria-label="Remove this ' . esc_attr( strtolower( $g['one'] ) ) . '">Remove</button>' : '' ) . '</div><div class="rg-grid">';
	foreach ( $g['f'] as $f ) {
		$o .= ggs_reg_field_html( $f, 'p[' . $i . '][' . $f['k'] . ']', 'rg-p' . $i . '-' . $f['k'] );
	}
	return $o . '</div></div>';
}

add_shortcode( 'gg_registration', function ( $atts ) {
	ggs_no_page_cache();
	$a     = shortcode_atts( array( 'type' => '' ), $atts );
	$type  = sanitize_key( $a['type'] );
	$forms = ggs_reg_forms();
	if ( ! isset( $forms[ $type ] ) ) {
		return '';
	}
	$def = $forms[ $type ];
	wp_enqueue_style( 'ggs-reg', GGS_URL . 'assets/registration.css', array(), GGS_VER );
	wp_enqueue_script( 'ggs-reg', GGS_URL . 'assets/registration.js', array(), GGS_VER, true );
	list( $max_file, $max_total ) = ggs_reg_limits();

	$status = isset( $_GET['reg'] ) ? sanitize_key( wp_unslash( $_GET['reg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	if ( 'sent' === $status ) {
		$ref = isset( $_GET['ref'] ) ? sanitize_text_field( wp_unslash( $_GET['ref'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		return '<div class="gg-alert gg-alert--ok rg-done" role="status"><h2>Thank you, your details have reached our office.</h2><p>Your reference number is <b>' . esc_html( $ref ) . '</b>. A confirmation has been sent to your email, with the list of any details or documents still pending. You can send those to us later.</p><p><a class="gg-btn gg-btn--orange" href="' . esc_url( get_permalink() ) . '">Submit another</a></p></div>';
	}
	$errs = array(
		'human' => 'The answer to the check question was not right. Please fill the form again.',
		'limit' => 'Too many submissions from this connection. Please call or email us.',
		'error' => 'Something was missing or a file was not accepted. Please check the form and try again.',
		'format' => 'Some entries were not in the right format (PAN, mobile number or profit / share percentages). Please correct them and submit again.',
		'size'  => 'The files were too large to upload together. Please use smaller scans or photos and try again.',
	);
	$msg = isset( $errs[ $status ] ) ? '<div class="gg-alert gg-alert--err" role="alert">' . esc_html( $errs[ $status ] ) . '</div>' : '';

	$ts = time();
	$qa = wp_rand( 2, 9 );
	$qb = wp_rand( 1, 9 );
	$hc = wp_hash( ( $qa + $qb ) . '|' . $ts . '|ggs-human' );

	$tabs   = $def['tabs'];
	$tabs[] = array( 'k' => 'contact', 'l' => 'Your contact', 'must' => 1, 'note' => 'We need these to reach you. Everything else can be sent later.', 'f' => array(
		array( 'k' => 'c_name', 'l' => 'Your name', 't' => 'text', 'req' => 1 ),
		array( 'k' => 'c_mobile', 'l' => 'Mobile / WhatsApp', 't' => 'tel', 'req' => 1, 'h' => 'Indian number: 10 digits. Outside India: + country code, then the number.' ),
		array( 'k' => 'c_email', 'l' => 'Email (confirmation comes here)', 't' => 'email', 'req' => 1 ),
		array( 'k' => 'c_city', 'l' => 'City', 't' => 'text' ),
		array( 'k' => 'c_notes', 'l' => 'Anything else we should know', 't' => 'textarea' ),
	) );

	ob_start();
	echo '<div id="registration"></div>' . $msg; // phpcs:ignore
	echo ggs_reg_ready_list( $def ); // phpcs:ignore
	?>
	<form class="rg-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" novalidate autocomplete="off"
		data-maxfile="<?php echo (int) $max_file; ?>" data-maxtotal="<?php echo (int) $max_total; ?>">
		<input type="hidden" name="action" value="ggs_registration">
		<input type="hidden" name="reg_type" value="<?php echo esc_attr( $type ); ?>">
		<input type="hidden" name="_ggs_nonce" value="<?php echo esc_attr( wp_create_nonce( 'ggs_registration' ) ); ?>">
		<input type="hidden" name="ts" value="<?php echo esc_attr( $ts ); ?>">
		<input type="hidden" name="hc" value="<?php echo esc_attr( $hc ); ?>">
		<input type="hidden" name="back" value="<?php echo esc_url( get_permalink() ); ?>">
		<input type="hidden" name="app" value="<?php echo esc_attr( isset( $_GET['app'] ) ? sanitize_text_field( wp_unslash( $_GET['app'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification ?>">
		<input type="hidden" name="app_t" value="<?php echo esc_attr( isset( $_GET['t'] ) ? sanitize_text_field( wp_unslash( $_GET['t'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification ?>">
		<div class="gg-hp" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>

		<ol class="rg-steps" role="tablist">
			<?php foreach ( $tabs as $n => $t ) : ?>
				<li><button type="button" role="tab" data-step="<?php echo (int) $n; ?>" aria-selected="<?php echo 0 === $n ? 'true' : 'false'; ?>"><span><?php echo (int) $n + 1; ?></span><?php echo esc_html( $t['l'] ); ?></button></li>
			<?php endforeach; ?>
			<li><button type="button" role="tab" data-step="<?php echo count( $tabs ); ?>" aria-selected="false"><span><?php echo count( $tabs ) + 1; ?></span>Pending list</button></li>
			<li><button type="button" role="tab" data-step="<?php echo count( $tabs ) + 1; ?>" aria-selected="false"><span><?php echo count( $tabs ) + 2; ?></span>Review &amp; submit</button></li>
		</ol>

		<?php foreach ( $tabs as $n => $t ) : ?>
			<section class="rg-pane" data-pane="<?php echo (int) $n; ?>" <?php echo $n ? 'hidden' : ''; ?><?php echo empty( $t['must'] ) ? '' : ' data-must="1"'; ?>>
				<h2><?php echo esc_html( $t['l'] ); ?></h2>
				<?php if ( ! empty( $t['note'] ) ) : ?><p class="rg-note"><?php echo esc_html( $t['note'] ); ?></p><?php endif; ?>
				<?php if ( ! empty( $t['group'] ) ) : $g = $t['group']; ?>
					<div class="rg-people" data-min="<?php echo (int) $g['min']; ?>" data-max="<?php echo (int) $g['max']; ?>" data-one="<?php echo esc_attr( $g['one'] ); ?>">
						<?php for ( $i = 0; $i < max( 1, (int) $g['min'] ); $i++ ) { echo ggs_reg_person_html( $type, $t, $i ); } // phpcs:ignore ?>
					</div>
					<template class="rg-tpl"><?php echo ggs_reg_person_html( $type, $t, '__I__' ); // phpcs:ignore ?></template>
					<?php if ( $g['max'] > 1 ) : ?><button type="button" class="gg-btn gg-btn--line rg-add">+ Add <?php echo esc_html( strtolower( $g['one'] ) ); ?></button><?php endif; ?>
				<?php else : ?>
					<div class="rg-grid"><?php foreach ( $t['f'] as $f ) { echo ggs_reg_field_html( $f, 'e[' . $f['k'] . ']', 'rg-e-' . $f['k'] ); } // phpcs:ignore ?></div>
				<?php endif; ?>
				<div class="rg-nav">
					<?php if ( $n ) : ?><button type="button" class="gg-btn gg-btn--line rg-prev">← Back</button><?php endif; ?>
					<button type="button" class="gg-btn gg-btn--orange rg-next">Next →</button>
				</div>
			</section>
		<?php endforeach; ?>

		<section class="rg-pane" data-pane="<?php echo count( $tabs ); ?>" data-pending="1" hidden>
			<h2>Pending list</h2>
			<p class="rg-note">Don't have everything right now? That's fine. You can submit today with whatever you have. We will email you this list, and you can send the remaining details and documents to us later by email or WhatsApp.</p>
			<div class="rg-pending"></div>
			<div class="rg-nav">
				<button type="button" class="gg-btn gg-btn--line rg-prev">← Back</button>
				<button type="button" class="gg-btn gg-btn--orange rg-next">Next →</button>
			</div>
		</section>

		<section class="rg-pane" data-pane="<?php echo count( $tabs ) + 1; ?>" hidden>
			<h2>Review &amp; submit</h2>
			<div class="rg-review"></div>
			<p class="rg-note">Files: PDF, JPG or PNG, up to <?php echo esc_html( size_format( $max_file ) ); ?> each. Photos are made smaller automatically before upload.</p>
			<?php if ( ! empty( $def['note'] ) ) : ?><p class="rg-note"><?php echo esc_html( $def['note'] ); ?></p><?php endif; ?>
			<label class="gg-human"><span class="lbl">Please confirm you are human: what is <?php echo (int) $qa; ?> + <?php echo (int) $qb; ?>? <span aria-hidden="true">*</span></span><input type="text" name="human" inputmode="numeric" pattern="[0-9]*" maxlength="2" required autocomplete="off"></label>
			<label class="rg-chk rg-consent"><input type="checkbox" name="consent" value="1" required> I confirm the details are correct and agree that <?php echo esc_html( ggs_setting( 'firm_name' ) ); ?> may use these details and documents only to prepare and file this registration. They are kept privately and not shared with anyone else.</label>
			<div class="rg-nav">
				<button type="button" class="gg-btn gg-btn--line rg-prev">← Back</button>
				<button type="submit" class="gg-btn gg-btn--orange rg-submit">Submit details and documents</button>
			</div>
			<p class="rg-progress" hidden>Uploading… please keep this page open.</p>
		</section>
	</form>
	<?php
	return ob_get_clean();
} );

/* ---------------------------------------------------------------- receive */

function ggs_reg_ref( $type ) {
	$codes = array( 'company' => 'CO', 'llp' => 'LLP', 'partnership' => 'PF', 'proprietorship' => 'PR', 'trust' => 'TR', 'society' => 'SO', 'gst' => 'GST' );
	return 'GG-' . $codes[ $type ] . '-' . wp_date( 'ymd' ) . '-' . strtoupper( wp_generate_password( 4, false, false ) );
}

/** Indian mobile: 10 digits starting 6-9. Outside India: +country code then number. */
function ggs_reg_phone_ok( $v ) {
	$v = preg_replace( '/[\s\-().]/', '', (string) $v );
	if ( '' !== $v && '+' === $v[0] ) {
		$d = substr( $v, 1 );
		if ( ! ctype_digit( $d ) ) {
			return false;
		}
		return 0 === strpos( $d, '91' ) ? (bool) preg_match( '/^[6-9]\d{9}$/', substr( $d, 2 ) ) : (bool) preg_match( '/^[1-9]\d{7,14}$/', $d );
	}
	return (bool) preg_match( '/^(?:[6-9]\d{9}|91[6-9]\d{9}|0[6-9]\d{9})$/', $v );
}

function ggs_reg_pan_ok( $v ) {
	return (bool) preg_match( '/^[A-Z]{5}[0-9]{4}[A-Z]$/', strtoupper( trim( (string) $v ) ) );
}

/** Format checks on what was typed (blank values are allowed; they go to the pending list). */
function ggs_reg_formats_ok( $data ) {
	$e = $data['entity'];
	foreach ( array( 'entity_mobile', 'c_mobile' ) as $k ) {
		if ( ! empty( $e[ $k ] ) && ! ggs_reg_phone_ok( $e[ $k ] ) ) {
			return false;
		}
	}
	if ( ! empty( $e['pan_no'] ) && ! ggs_reg_pan_ok( $e['pan_no'] ) ) {
		return false;
	}
	$sum   = 0;
	$blank = 0;
	$has   = false;
	foreach ( $data['people'] as $p ) {
		if ( ! empty( $p['mobile'] ) && ! ggs_reg_phone_ok( $p['mobile'] ) ) {
			return false;
		}
		if ( ! empty( $p['pan_no'] ) && ! ggs_reg_pan_ok( $p['pan_no'] ) ) {
			return false;
		}
		if ( array_key_exists( 'share', $p ) ) {
			$has = true;
			if ( '' === (string) $p['share'] ) {
				++$blank;
			} else {
				$sum += (float) $p['share'];
			}
		}
	}
	if ( $has && ( $sum > 100.001 || ( 0 === $blank && count( $data['people'] ) > 1 && abs( $sum - 100 ) > 0.001 ) ) ) {
		return false;
	}
	return true;
}

function ggs_reg_clean( $v ) {
	if ( is_array( $v ) ) {
		return array_values( array_filter( array_map( 'sanitize_text_field', array_map( 'wp_unslash', $v ) ), 'strlen' ) );
	}
	return sanitize_textarea_field( wp_unslash( (string) $v ) );
}

/** Save one uploaded file; returns the stored file name or '' (with $bad set on a rejected file). */
function ggs_reg_take_file( $tmp, $orig, $err, $size, $dir, $base, &$bad ) {
	if ( UPLOAD_ERR_NO_FILE === $err || '' === (string) $tmp ) {
		return '';
	}
	list( $max_file ) = ggs_reg_limits();
	if ( UPLOAD_ERR_OK !== $err || ! is_uploaded_file( $tmp ) || $size > $max_file + 1024 ) {
		$bad = true;
		return '';
	}
	$check = wp_check_filetype_and_ext( $tmp, $orig, array( 'pdf' => 'application/pdf', 'jpg|jpeg' => 'image/jpeg', 'png' => 'image/png' ) );
	$ext   = strtolower( (string) $check['ext'] );
	if ( ! in_array( $ext, GGS_REG_EXT, true ) ) {
		$bad = true;
		return '';
	}
	$name = sanitize_file_name( $base ) . '.' . $ext;
	if ( ! move_uploaded_file( $tmp, $dir . '/' . $name ) ) {
		$bad = true;
		return '';
	}
	return $name;
}

function ggs_reg_handle() {
	$type = isset( $_POST['reg_type'] ) ? sanitize_key( wp_unslash( $_POST['reg_type'] ) ) : '';
	$back = isset( $_POST['back'] ) ? esc_url_raw( wp_unslash( $_POST['back'] ) ) : home_url( '/' );
	$go   = function ( $s, $extra = array() ) use ( $back ) {
		wp_safe_redirect( add_query_arg( array_merge( array( 'reg' => $s ), $extra ), $back ) . '#registration' );
		exit;
	};
	// A request bigger than post_max_size arrives empty.
	if ( empty( $_POST ) && isset( $_SERVER['CONTENT_LENGTH'] ) && (int) $_SERVER['CONTENT_LENGTH'] > 0 ) {
		$ref = wp_get_referer();
		wp_safe_redirect( add_query_arg( 'reg', 'size', $ref ? $ref : home_url( '/' ) ) );
		exit;
	}
	$forms = ggs_reg_forms();
	if ( ! isset( $forms[ $type ] ) || ! isset( $_POST['_ggs_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_ggs_nonce'] ) ), 'ggs_registration' ) ) {
		$go( 'error' );
	}
	if ( ! empty( $_POST['website'] ) ) {
		$go( 'sent', array( 'ref' => 'received' ) );
	}
	$ts    = isset( $_POST['ts'] ) ? (int) $_POST['ts'] : 0;
	$human = isset( $_POST['human'] ) ? preg_replace( '/\D/', '', sanitize_text_field( wp_unslash( $_POST['human'] ) ) ) : '';
	$hc    = isset( $_POST['hc'] ) ? sanitize_text_field( wp_unslash( $_POST['hc'] ) ) : '';
	if ( '' === $human || ! hash_equals( wp_hash( (int) $human . '|' . $ts . '|ggs-human' ), $hc ) ) {
		$go( 'human' );
	}
	if ( time() - $ts < 20 || empty( $_POST['consent'] ) ) {
		$go( 'error' );
	}
	$ip_key = 'ggs_reg_' . md5( (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ) );
	$count  = (int) get_transient( $ip_key );
	if ( $count >= 5 ) {
		$go( 'limit' );
	}

	$def = $forms[ $type ];
	$ref = ggs_reg_ref( $type );
	$dir = ggs_reg_dir( $ref );
	$bad = false;

	// Entity, office and contact fields.
	$data   = array( 'ref' => $ref, 'type' => $type, 'form' => $def['title'], 'received' => wp_date( 'Y-m-d H:i' ), 'entity' => array(), 'people' => array(), 'files' => array() );
	$e_in   = isset( $_POST['e'] ) && is_array( $_POST['e'] ) ? $_POST['e'] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$people = isset( $_POST['p'] ) && is_array( $_POST['p'] ) ? $_POST['p'] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$ef     = $_FILES['e'] ?? array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$pf     = $_FILES['p'] ?? array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$missing = 0;

	foreach ( $def['tabs'] as $tab ) {
		if ( ! empty( $tab['group'] ) ) {
			$n = 0;
			foreach ( $people as $idx => $row ) {
				if ( $n >= $tab['group']['max'] || ! is_array( $row ) ) {
					break;
				}
				$p = array();
				foreach ( $tab['group']['f'] as $f ) {
					if ( 'file' === $f['t'] ) {
						$stored = ggs_reg_take_file(
							$pf['tmp_name'][ $idx ][ $f['k'] ] ?? '', $pf['name'][ $idx ][ $f['k'] ] ?? '', $pf['error'][ $idx ][ $f['k'] ] ?? UPLOAD_ERR_NO_FILE, $pf['size'][ $idx ][ $f['k'] ] ?? 0,
							$dir, sprintf( 'P%d-%s-%s', $n + 1, preg_replace( '/^f_/', '', $f['k'] ), sanitize_title( (string) ( $row['name'] ?? '' ) ) ), $bad
						);
						$p[ $f['k'] ] = $stored;
						if ( $stored ) {
							$data['files'][] = $stored;
						}
					} else {
						$p[ $f['k'] ] = ggs_reg_clean( $row[ $f['k'] ] ?? '' );
						if ( 'pan_no' === $f['k'] ) {
							$p['pan_no'] = strtoupper( trim( $p['pan_no'] ) );
						}
					}
				}
				if ( '' === ( $p['name'] ?? '' ) ) {
					continue;
				}
				$data['people'][] = $p;
				$n++;
			}
			if ( $n < $tab['group']['min'] ) {
				$data['short'] = ( $tab['group']['min'] - $n );
			}
		} else {
			foreach ( $tab['f'] as $f ) {
				if ( 'file' === $f['t'] ) {
					$stored = ggs_reg_take_file( $ef['tmp_name'][ $f['k'] ] ?? '', $ef['name'][ $f['k'] ] ?? '', $ef['error'][ $f['k'] ] ?? UPLOAD_ERR_NO_FILE, $ef['size'][ $f['k'] ] ?? 0, $dir, 'Office-' . preg_replace( '/^f_/', '', $f['k'] ), $bad );
					$data['entity'][ $f['k'] ] = $stored;
					if ( $stored ) {
						$data['files'][] = $stored;
					}
				} else {
					$data['entity'][ $f['k'] ] = ggs_reg_clean( $e_in[ $f['k'] ] ?? '' );
					if ( in_array( $f['k'], array( 'pan_no', 'bank_ifsc', 'old_gstin' ), true ) ) {
						$data['entity'][ $f['k'] ] = strtoupper( trim( $data['entity'][ $f['k'] ] ) );
					}
				}
			}
		}
	}
	foreach ( array( 'c_name', 'c_mobile', 'c_email', 'c_city', 'c_notes' ) as $k ) {
		$data['entity'][ $k ] = ggs_reg_clean( $e_in[ $k ] ?? '' );
	}
	$email = sanitize_email( $data['entity']['c_email'] );
	if ( '' === $data['entity']['c_name'] || ! is_email( $email ) || '' === $data['entity']['c_mobile'] ) {
		ggs_reg_rmdir( $dir );
		$go( 'error' );
	}
	if ( ! ggs_reg_formats_ok( $data ) ) {
		ggs_reg_rmdir( $dir );
		$go( 'format' );
	}
	$data['bad_files'] = $bad;
	// Link made by staff in the office portal: keep the application number and its token.
	$app = isset( $_POST['app'] ) ? sanitize_text_field( wp_unslash( $_POST['app'] ) ) : '';
	if ( preg_match( '/^GGA-\d{6}-[A-Z0-9]{4}$/', $app ) ) {
		$data['app']   = $app;
		$data['app_t'] = isset( $_POST['app_t'] ) ? sanitize_text_field( wp_unslash( $_POST['app_t'] ) ) : '';
	}
	$data['pending']   = ggs_reg_pending( $def, $data );
	file_put_contents( $dir . '/details.json', wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ); // phpcs:ignore
	file_put_contents( $dir . '/details.html', ggs_reg_summary_html( $data, true ) ); // phpcs:ignore
	if ( function_exists( 'ggs_reg_make_documents' ) ) {
		ggs_reg_make_documents( $data, $dir );
	}

	$title = ggs_reg_entity_name( $data );
	$post  = wp_insert_post( array(
		'post_type'   => 'gg_registration',
		'post_status' => 'private',
		'post_title'  => $ref . ' · ' . $def['short'] . ' · ' . $title,
	) );
	update_post_meta( $post, '_ggr', array( 'ref' => $ref, 'type' => $type, 'key' => wp_generate_password( 24, false, false ), 'client' => $data['entity']['c_name'], 'email' => $email, 'mobile' => $data['entity']['c_mobile'], 'pending' => array_sum( array_map( 'count', $data['pending'] ) ) ) );
	set_transient( $ip_key, $count + 1, HOUR_IN_SECONDS );

	ggs_reg_notify( $post, $data );
	$go( 'sent', array( 'ref' => $ref ) );
}
add_action( 'admin_post_nopriv_ggs_registration', 'ggs_reg_handle' );
add_action( 'admin_post_ggs_registration', 'ggs_reg_handle' );

function ggs_reg_rmdir( $dir ) {
	foreach ( (array) glob( $dir . '/*' ) as $f ) {
		if ( is_dir( $f ) ) {
			ggs_reg_rmdir( $f );
		} else {
			@unlink( $f ); // phpcs:ignore
		}
	}
	@rmdir( $dir ); // phpcs:ignore
}

function ggs_reg_entity_name( $data ) {
	$e = $data['entity'];
	foreach ( array( 'name1', 'firm_name', 'trade_name', 'trust_name', 'society_name' ) as $k ) {
		if ( ! empty( $e[ $k ] ) ) {
			return $e[ $k ];
		}
	}
	return $data['entity']['c_name'];
}

/* ---------------------------------------------------------------- summary & mail */

function ggs_reg_label_map( $type ) {
	$forms = ggs_reg_forms();
	$map   = array( 'c_name' => 'Contact name', 'c_mobile' => 'Contact mobile', 'c_email' => 'Contact email', 'c_city' => 'City', 'c_notes' => 'Notes' );
	$pmap  = array();
	foreach ( $forms[ $type ]['tabs'] as $t ) {
		if ( ! empty( $t['group'] ) ) {
			foreach ( $t['group']['f'] as $f ) {
				$pmap[ $f['k'] ] = $f['l'];
			}
		} else {
			foreach ( $t['f'] as $f ) {
				$map[ $f['k'] ] = $f['l'];
			}
		}
	}
	return array( $map, $pmap );
}

function ggs_reg_summary_html( $data, $standalone = false ) {
	list( $map, $pmap ) = ggs_reg_label_map( $data['type'] );
	$cell = function ( $v ) {
		return is_array( $v ) ? esc_html( implode( ', ', $v ) ) : nl2br( esc_html( (string) $v ) );
	};
	$tr = 'style="border-bottom:1px solid #ddd"';
	$th = 'style="text-align:left;padding:6px 10px;background:#f4f4f2;width:38%;vertical-align:top;font-weight:600"';
	$td = 'style="padding:6px 10px;vertical-align:top"';
	$o  = '<h2 style="font:600 18px Arial,sans-serif;margin:16px 0 8px">' . esc_html( $data['form'] ) . ' · ' . esc_html( $data['ref'] ) . '</h2><p style="font:13px Arial,sans-serif;color:#555">Received ' . esc_html( $data['received'] ) . '</p>';
	if ( isset( $data['pending'] ) ) {
		$o .= ggs_reg_pending_html( $data['pending'] );
	}
	$o .= '<table style="border-collapse:collapse;width:100%;font:14px Arial,sans-serif">';
	foreach ( $data['entity'] as $k => $v ) {
		if ( '' === $v || array() === $v ) {
			continue;
		}
		$o .= '<tr ' . $tr . '><th ' . $th . '>' . esc_html( $map[ $k ] ?? $k ) . '</th><td ' . $td . '>' . ( 0 === strpos( $k, 'f_' ) ? 'File: ' . esc_html( $v ) : $cell( $v ) ) . '</td></tr>';
	}
	$o .= '</table>';
	foreach ( $data['people'] as $i => $p ) {
		$o .= '<h3 style="font:600 16px Arial,sans-serif;margin:18px 0 6px">' . ( $i + 1 ) . '. ' . esc_html( $p['name'] ) . ' <span style="font-weight:400;color:#555">(' . esc_html( $p['role'] ?? '' ) . ')</span></h3><table style="border-collapse:collapse;width:100%;font:14px Arial,sans-serif">';
		foreach ( $p as $k => $v ) {
			if ( '' === $v || in_array( $k, array( 'name', 'role' ), true ) ) {
				continue;
			}
			$o .= '<tr ' . $tr . '><th ' . $th . '>' . esc_html( $pmap[ $k ] ?? $k ) . '</th><td ' . $td . '>' . ( 0 === strpos( $k, 'f_' ) ? 'File: ' . esc_html( $v ) : $cell( $v ) ) . '</td></tr>';
		}
		$o .= '</table>';
	}
	if ( ! empty( $data['bad_files'] ) ) {
		$o .= '<p style="color:#b00;font:600 14px Arial,sans-serif">Note: one or more uploaded files were not accepted (wrong type or too large). Ask the client for them.</p>';
	}
	if ( $standalone ) {
		$o = '<!DOCTYPE html><html><head><meta charset="utf-8"><title>' . esc_html( $data['ref'] ) . '</title></head><body style="max-width:900px;margin:20px auto;padding:0 16px">' . $o . '</body></html>';
	}
	return $o;
}

function ggs_reg_zip_url( $post_id ) {
	$m = get_post_meta( $post_id, '_ggr', true );
	return add_query_arg( array( 'action' => 'ggs_reg_zip', 'id' => $post_id, 'k' => $m['key'] ?? '' ), admin_url( 'admin-post.php' ) );
}

function ggs_reg_notify( $post_id, $data ) {
	$to  = array_filter( array_map( 'trim', explode( ',', ggs_setting( 'structure_emails' ) ) ), 'is_email' );
	$e   = $data['entity'];
	$sub = 'New ' . $data['form'] . ' details: ' . ggs_reg_entity_name( $data ) . ' (' . $data['ref'] . ')' . ( ! empty( $data['pending'] ) ? ' – items pending' : ' – complete' );
	$btn = '<p style="margin:18px 0"><a href="' . esc_url( ggs_reg_zip_url( $post_id ) ) . '" style="background:#f36a17;color:#fff;padding:10px 18px;text-decoration:none;font:600 14px Arial,sans-serif;border-radius:3px">Download details and documents (zip)</a></p>'
		. '<p style="font:12px Arial,sans-serif;color:#666">The link works only when you are signed in to the website as administrator. Documents are not attached to this email to keep them private. ' . count( $data['files'] ) . ' file(s) received.</p>';
	$body = '<div style="max-width:820px">' . $btn . ggs_reg_summary_html( $data ) . $btn . '</div>';
	$headers = array( 'Content-Type: text/html; charset=UTF-8' );
	if ( is_email( $e['c_email'] ) ) {
		$headers[] = 'Reply-To: ' . $e['c_name'] . ' <' . $e['c_email'] . '>';
	}
	if ( $to ) {
		wp_mail( $to, $sub, $body, $headers );
	}
	// Short acknowledgement to the client: no documents, no drafts.
	if ( is_email( $e['c_email'] ) ) {
		$firm = ggs_setting( 'firm_name' );
		$ack  = '<div style="font:15px/1.5 Arial,sans-serif;max-width:620px"><p>Dear ' . esc_html( $e['c_name'] ) . ',</p><p>Thank you. We have received the details and documents for <b>' . esc_html( $data['form'] ) . ' – ' . esc_html( ggs_reg_entity_name( $data ) ) . '</b>.</p><p>Your reference number is <b>' . esc_html( $data['ref'] ) . '</b>.</p>'
			. ( ! empty( $data['pending'] ) ? '<p>The following details and documents are still pending. Please send them to us by replying to this email or on WhatsApp at ' . esc_html( ggs_setting( 'phone' ) ) . ', quoting your reference number:</p>' . ggs_reg_pending_html( $data['pending'] ) : '<p>We have received all the required details and documents.</p>' )
			. '<p>Our team will review everything and contact you if anything more is needed.</p><p>Regards,<br>' . esc_html( $firm ) . '<br>' . esc_html( ggs_setting( 'phone' ) ) . ' · ' . esc_html( ggs_setting( 'email' ) ) . '</p></div>';
		$subject = ( ! empty( $data['pending'] ) ? 'Pending documents – ' : 'We have received your details – ' ) . $data['ref'];
		wp_mail( $e['c_email'], $subject, $ack, array( 'Content-Type: text/html; charset=UTF-8', 'Reply-To: ' . ggs_reg_reply_to() ) );
	}
}

/* ---------------------------------------------------------------- download (admin only) */

function ggs_reg_zip() {
	$id = isset( $_GET['id'] ) ? (int) $_GET['id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification
	if ( ! is_user_logged_in() ) {
		wp_safe_redirect( wp_login_url( add_query_arg( array( 'action' => 'ggs_reg_zip', 'id' => $id, 'k' => sanitize_text_field( wp_unslash( $_GET['k'] ?? '' ) ) ), admin_url( 'admin-post.php' ) ) ) ); // phpcs:ignore
		exit;
	}
	$m = get_post_meta( $id, '_ggr', true );
	$k = isset( $_GET['k'] ) ? sanitize_text_field( wp_unslash( $_GET['k'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	if ( ! current_user_can( 'manage_options' ) || ! is_array( $m ) || ! hash_equals( (string) $m['key'], $k ) ) {
		wp_die( 'Not allowed.', 403 );
	}
	$dir = ggs_reg_dir( $m['ref'] );
	if ( ! class_exists( 'ZipArchive' ) ) {
		wp_die( 'This server cannot make zip files.' );
	}
	$tmp = wp_tempnam( $m['ref'] . '.zip' );
	$z   = new ZipArchive();
	$z->open( $tmp, ZipArchive::OVERWRITE );
	$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) );
	foreach ( $it as $file ) {
		$rel = ltrim( str_replace( $dir, '', $file->getPathname() ), '/\\' );
		if ( 'index.html' === basename( $rel ) ) {
			continue;
		}
		$z->addFile( $file->getPathname(), $m['ref'] . '/' . str_replace( '\\', '/', $rel ) );
	}
	$z->close();
	nocache_headers();
	header( 'Content-Type: application/zip' );
	header( 'Content-Disposition: attachment; filename="' . $m['ref'] . '.zip"' );
	header( 'Content-Length: ' . filesize( $tmp ) );
	readfile( $tmp ); // phpcs:ignore
	@unlink( $tmp ); // phpcs:ignore
	exit;
}
add_action( 'admin_post_ggs_reg_zip', 'ggs_reg_zip' );
add_action( 'admin_post_nopriv_ggs_reg_zip', 'ggs_reg_zip' );

/* ---------------------------------------------------------------- dashboard */

add_filter( 'manage_gg_registration_posts_columns', function () {
	return array( 'cb' => '<input type="checkbox">', 'title' => 'Registration', 'client' => 'Client', 'files' => 'Files', 'date' => 'Received' );
} );
add_action( 'manage_gg_registration_posts_custom_column', function ( $col, $id ) {
	$m = get_post_meta( $id, '_ggr', true );
	if ( 'client' === $col && is_array( $m ) ) {
		echo ( ! empty( $m['pending'] ) ? '<b style="color:#b26a00">' . (int) $m['pending'] . ' item(s) pending</b><br>' : '<b style="color:#1f7a3a">Complete</b><br>' );
		echo esc_html( $m['client'] ) . '<br><a href="mailto:' . esc_attr( $m['email'] ) . '">' . esc_html( $m['email'] ) . '</a> · ' . esc_html( $m['mobile'] );
	}
	if ( 'files' === $col && is_array( $m ) ) {
		echo '<a class="button" href="' . esc_url( ggs_reg_zip_url( $id ) ) . '">Download zip</a>';
	}
}, 10, 2 );
add_filter( 'post_row_actions', function ( $actions, $post ) {
	if ( 'gg_registration' === $post->post_type ) {
		unset( $actions['inline hide-if-no-js'] );
	}
	return $actions;
}, 10, 2 );

add_action( 'add_meta_boxes_gg_registration', function () {
	add_meta_box( 'ggs_reg_view', 'Details received', function ( $post ) {
		$m = get_post_meta( $post->ID, '_ggr', true );
		if ( ! is_array( $m ) ) {
			return;
		}
		$file = ggs_reg_dir( $m['ref'] ) . '/details.json';
		$data = file_exists( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null; // phpcs:ignore
		echo '<p><a class="button button-primary" href="' . esc_url( ggs_reg_zip_url( $post->ID ) ) . '">Download details, documents and drafts (zip)</a></p>';
		if ( $data ) {
			echo ggs_reg_summary_html( $data ); // phpcs:ignore
		}
	}, 'gg_registration', 'normal', 'high' );
} );

/** Deleting a registration permanently also deletes its private folder. */
add_action( 'before_delete_post', function ( $id ) {
	if ( 'gg_registration' !== get_post_type( $id ) ) {
		return;
	}
	$m = get_post_meta( $id, '_ggr', true );
	if ( is_array( $m ) && ! empty( $m['ref'] ) ) {
		ggs_reg_rmdir( ggs_reg_dir( $m['ref'] ) );
	}
} );

/* ---------------------------------------------------------------- pages & menu */

const GGS_REG_SLUGS = array( 'company' => 'company', 'llp' => 'llp', 'partnership' => 'partnership-deed', 'proprietorship' => 'proprietorship', 'trust' => 'trust', 'society' => 'society', 'gst' => 'gst-registration' );

add_shortcode( 'gg_registration_hub', function () {
	wp_enqueue_style( 'ggs-reg', GGS_URL . 'assets/registration.css', array(), GGS_VER );
	$o = '<div class="rg-hub">';
	foreach ( ggs_reg_forms() as $type => $d ) {
		$page = get_page_by_path( 'registration/' . GGS_REG_SLUGS[ $type ] );
		if ( ! $page ) {
			continue;
		}
		$o .= '<a class="rg-card" href="' . esc_url( get_permalink( $page ) ) . '"><b>' . esc_html( $d['short'] ) . '</b><span>' . esc_html( $d['intro'] ) . '</span><em>Start →</em></a>';
	}
	return $o . '</div><p class="rg-note">Not sure which one suits you? See <a href="' . esc_url( home_url( '/business-structures/' ) ) . '">Starting a Business</a> or <a href="' . esc_url( home_url( '/contact/' ) ) . '">ask us</a>.</p>';
} );

function ggs_reg_install_pages() {
	$parent = get_page_by_path( 'registration' );
	$pid    = $parent ? $parent->ID : wp_insert_post( array(
		'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Registration', 'post_name' => 'registration',
		'post_content' => "<!-- wp:paragraph -->\n<p>Start your new business or organisation with us. Choose the type below, fill in the details step by step and upload the documents. Our team prepares everything and gets in touch with you.</p>\n<!-- /wp:paragraph -->\n<!-- wp:shortcode -->\n[gg_registration_hub]\n<!-- /wp:shortcode -->",
	) );
	$ids = array( 'parent' => $pid );
	foreach ( ggs_reg_forms() as $type => $d ) {
		$slug = GGS_REG_SLUGS[ $type ];
		$page = get_page_by_path( 'registration/' . $slug );
		$info = ! empty( $d['info'] ) ? home_url( '/' . $d['info'] . '/' ) : '';
		$body = "<!-- wp:paragraph -->\n<p>" . esc_html( $d['intro'] ) . ( $info ? ' <a href="' . esc_url( $info ) . '">Read about ' . esc_html( $d['short'] ) . ': benefits and what to know first.</a>' : '' ) . "</p>\n<!-- /wp:paragraph -->\n<!-- wp:shortcode -->\n[gg_registration type=\"" . $type . "\"]\n<!-- /wp:shortcode -->";
		if ( $page ) {
			$ids[ $type ] = $page->ID;
			continue;
		}
		$ids[ $type ] = wp_insert_post( array(
			'post_type' => 'page', 'post_status' => 'publish', 'post_parent' => $pid, 'menu_order' => count( $ids ),
			'post_title' => $d['title'], 'post_name' => $slug, 'post_content' => $body,
		) );
	}
	return $ids;
}

/** Adds "Registration" with its pages to a menu, just before Contact. */
function ggs_reg_add_menu( $menu_id ) {
	foreach ( (array) wp_get_nav_menu_items( $menu_id ) as $it ) {
		if ( 'Registration' === $it->title && 0 === (int) $it->menu_item_parent ) {
			return;
		}
	}
	$ids  = ggs_reg_install_pages();
	$head = ggs_menu_add( $menu_id, array( 'menu-item-title' => 'Registration', 'menu-item-object' => 'page', 'menu-item-object-id' => $ids['parent'], 'menu-item-type' => 'post_type', 'menu-item-description' => 'Start a business' ) );
	foreach ( ggs_reg_forms() as $type => $d ) {
		ggs_menu_add( $menu_id, array( 'menu-item-title' => $d['short'], 'menu-item-object' => 'page', 'menu-item-object-id' => $ids[ $type ], 'menu-item-type' => 'post_type' ), $head );
	}
	// Keep Contact last.
	$max = 0;
	$contact = 0;
	foreach ( (array) wp_get_nav_menu_items( $menu_id ) as $it ) {
		$max = max( $max, (int) $it->menu_order );
		if ( 0 === (int) $it->menu_item_parent && 'Contact' === $it->title ) {
			$contact = (int) $it->ID;
		}
	}
	if ( $contact ) {
		wp_update_post( array( 'ID' => $contact, 'menu_order' => $max + 1 ) );
	}
}

add_action( 'admin_init', function () {
	if ( (int) get_option( 'ggs_reg_ver' ) >= 1 || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	update_option( 'ggs_reg_ver', 1 );
	$menu = wp_get_nav_menu_object( 'Main Menu' );
	if ( $menu ) {
		ggs_reg_add_menu( $menu->term_id );
	} else {
		ggs_reg_install_pages();
	}
} );

/** GST form (2.11.0): make its page on sites where the six earlier pages exist, and add it to the menu. */
add_action( 'init', function () {
	if ( (int) get_option( 'ggs_reg_ver' ) !== 1 || ! get_page_by_path( 'registration' ) ) {
		return;
	}
	if ( ! add_option( 'ggs_reg_gst', 1 ) ) {
		return; // Another request is doing it at this moment.
	}
	update_option( 'ggs_reg_ver', 2 );
	$ids  = ggs_reg_install_pages();
	$menu = wp_get_nav_menu_object( 'Main Menu' );
	if ( ! $menu || empty( $ids['gst'] ) || ! function_exists( 'ggs_menu_add' ) ) {
		return;
	}
	$head = 0;
	foreach ( (array) wp_get_nav_menu_items( $menu->term_id ) as $it ) {
		if ( (int) $it->object_id === (int) $ids['gst'] ) {
			return;
		}
		if ( 'Registration' === $it->title && 0 === (int) $it->menu_item_parent ) {
			$head = (int) $it->ID;
		}
	}
	if ( $head ) {
		ggs_menu_add( $menu->term_id, array( 'menu-item-title' => 'GST', 'menu-item-object' => 'page', 'menu-item-object-id' => $ids['gst'], 'menu-item-type' => 'post_type' ), $head );
	}
}, 20 );

/* ---------------------------------------------------------------- pending list */

function ggs_reg_shown( $f, $values ) {
	if ( empty( $f['show'] ) ) {
		return true;
	}
	foreach ( $f['show'] as $k => $allowed ) {
		if ( ! in_array( (string) ( $values[ $k ] ?? '' ), (array) $allowed, true ) ) {
			return false;
		}
	}
	return true;
}

/** Required details and documents the client did not give, grouped by section. */
function ggs_reg_pending( $def, $data ) {
	$out = array();
	foreach ( $def['tabs'] as $tab ) {
		if ( ! empty( $tab['group'] ) ) {
			$g = $tab['group'];
			foreach ( $data['people'] as $i => $p ) {
				$miss = array();
				foreach ( $g['f'] as $f ) {
					if ( empty( $f['req'] ) || ! ggs_reg_shown( $f, $p ) || ( isset( $p[ $f['k'] ] ) && '' !== $p[ $f['k'] ] && array() !== $p[ $f['k'] ] ) ) {
						continue;
					}
					$miss[] = ( 'file' === $f['t'] ? 'Document: ' : '' ) . $f['l'];
				}
				if ( $miss ) {
					$out[ $g['one'] . ' ' . ( $i + 1 ) . ': ' . $p['name'] ] = $miss;
				}
			}
			$short = (int) $g['min'] - count( $data['people'] );
			if ( $short > 0 ) {
				$out[ $tab['l'] ][] = 'Details and documents of ' . $short . ' more ' . strtolower( $g['one'] ) . ( $short > 1 ? 's' : '' ) . ' (at least ' . (int) $g['min'] . ' needed)';
			}
		} else {
			$miss = array();
			foreach ( $tab['f'] as $f ) {
				$v = $data['entity'][ $f['k'] ] ?? '';
				if ( empty( $f['req'] ) || ! ggs_reg_shown( $f, $data['entity'] ) || ( '' !== $v && array() !== $v ) ) {
					continue;
				}
				$miss[] = ( 'file' === $f['t'] ? 'Document: ' : '' ) . $f['l'];
			}
			if ( $miss ) {
				$out[ $tab['l'] ] = $miss;
			}
		}
	}
	if ( ! empty( $data['bad_files'] ) ) {
		$out['Files not accepted'][] = 'One or more files could not be accepted (only PDF, JPG or PNG up to 8 MB). Please send them again.';
	}
	return $out;
}

function ggs_reg_pending_html( $pending ) {
	if ( ! $pending ) {
		return '<p style="font:14px Arial,sans-serif;color:#1f7a3a"><b>Nothing pending.</b> All required details and documents were received.</p>';
	}
	$o = '<div style="font:14px Arial,sans-serif;border-left:4px solid #e5a33d;background:#fff8ec;padding:10px 16px;margin:12px 0"><p style="margin:0 0 8px"><b>Pending details and documents</b></p>';
	foreach ( $pending as $sec => $items ) {
		$o .= '<p style="margin:8px 0 4px"><b>' . esc_html( $sec ) . '</b></p><ul style="margin:0 0 6px;padding-left:20px">';
		foreach ( $items as $it ) {
			$o .= '<li>' . esc_html( $it ) . '</li>';
		}
		$o .= '</ul>';
	}
	return $o . '</div>';
}

/** Client replies go to every office address in Settings → GG Site → "Business structure enquiry emails". */
function ggs_reg_reply_to() {
	$to = array_filter( array_map( 'trim', explode( ',', (string) ggs_setting( 'structure_emails' ) ) ), 'is_email' );
	if ( ! $to ) {
		$to = array( ggs_setting( 'email' ) );
	}
	return implode( ', ', $to );
}
