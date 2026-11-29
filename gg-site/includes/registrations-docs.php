<?php
/**
 * Draft documents made from a registration submission. Written as Word (.docx)
 * files into the submission's private "Drafts" folder. They reach only the office
 * (dashboard / admin-only zip); nothing here is ever sent to the client.
 * Every draft must be checked by the office before it is signed.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ---------------------------------------------------------------- tiny .docx writer */

function ggs_docx_x( $s ) {
	return htmlspecialchars( (string) $s, ENT_XML1 | ENT_QUOTES, 'UTF-8' );
}

/** Text with **bold** parts → Word runs. */
function ggs_docx_runs( $text, $size = 22, $italic = false ) {
	$out  = '';
	$bold = false;
	foreach ( explode( '**', (string) $text ) as $i => $part ) {
		if ( '' !== $part ) {
			$lines = explode( "\n", $part );
			$rpr   = '<w:rPr><w:rFonts w:ascii="Times New Roman" w:hAnsi="Times New Roman" w:cs="Times New Roman"/>' . ( $bold ? '<w:b/>' : '' ) . ( $italic ? '<w:i/>' : '' ) . '<w:sz w:val="' . $size . '"/></w:rPr>';
			foreach ( $lines as $j => $ln ) {
				$out .= '<w:r>' . $rpr . ( $j ? '<w:br/>' : '' ) . '<w:t xml:space="preserve">' . ggs_docx_x( $ln ) . '</w:t></w:r>';
			}
		}
		$bold = ! $bold;
	}
	return $out;
}

function ggs_docx_p( $text, $align = 'both', $size = 22, $after = 160, $italic = false ) {
	return '<w:p><w:pPr><w:spacing w:after="' . $after . '" w:line="300" w:lineRule="auto"/><w:jc w:val="' . $align . '"/></w:pPr>' . ggs_docx_runs( $text, $size, $italic ) . '</w:p>';
}

function ggs_docx_table( $rows, $widths = array() ) {
	$b = '<w:tblBorders>';
	foreach ( array( 'top', 'left', 'bottom', 'right', 'insideH', 'insideV' ) as $s ) {
		$b .= '<w:' . $s . ' w:val="single" w:sz="4" w:space="0" w:color="444444"/>';
	}
	$b  .= '</w:tblBorders>';
	$o   = '<w:tbl><w:tblPr><w:tblW w:w="5000" w:type="pct"/>' . $b . '<w:tblCellMar><w:left w:w="80" w:type="dxa"/><w:right w:w="80" w:type="dxa"/></w:tblCellMar></w:tblPr>';
	foreach ( $rows as $ri => $row ) {
		$o .= '<w:tr>';
		foreach ( $row as $ci => $cell ) {
			$w   = isset( $widths[ $ci ] ) ? '<w:tcW w:w="' . (int) $widths[ $ci ] . '" w:type="pct"/>' : '';
			$txt = 0 === $ri ? '**' . $cell . '**' : $cell;
			$o  .= '<w:tc><w:tcPr>' . $w . '</w:tcPr><w:p><w:pPr><w:spacing w:before="40" w:after="40"/></w:pPr>' . ggs_docx_runs( $txt, 20 ) . '</w:p></w:tc>';
		}
		$o .= '</w:tr>';
	}
	return $o . '</w:tbl>' . ggs_docx_p( '', 'left', 12, 60 );
}

/**
 * Blocks: ['h', text] title · ['c', text] centred · ['p', text] · ['r', text] right ·
 * ['i', text] small italic · ['t', rows, widths] table · ['page'] page break.
 */
function ggs_docx_write( $path, $blocks ) {
	$body = '';
	foreach ( $blocks as $b ) {
		switch ( $b[0] ) {
			case 'h':
				$body .= ggs_docx_p( '**' . $b[1] . '**', 'center', 28, 120 );
				break;
			case 'c':
				$body .= ggs_docx_p( $b[1], 'center', 22, 120 );
				break;
			case 'r':
				$body .= ggs_docx_p( $b[1], 'right', 22, 120 );
				break;
			case 'l':
				$body .= ggs_docx_p( $b[1], 'left', 22, 120 );
				break;
			case 'i':
				$body .= ggs_docx_p( $b[1], 'left', 18, 120, true );
				break;
			case 't':
				$body .= ggs_docx_table( $b[1], $b[2] ?? array() );
				break;
			case 'page':
				$body .= '<w:p><w:r><w:br w:type="page"/></w:r></w:p>';
				break;
			default:
				$body .= ggs_docx_p( $b[1] );
		}
	}
	$doc = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>' . $body
		. '<w:sectPr><w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="1134" w:right="1134" w:bottom="1134" w:left="1418" w:header="708" w:footer="708" w:gutter="0"/></w:sectPr></w:body></w:document>';
	$z = new ZipArchive();
	if ( true !== $z->open( $path, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
		return false;
	}
	$z->addFromString( '[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>' );
	$z->addFromString( '_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>' );
	$z->addFromString( 'word/document.xml', $doc );
	$z->close();
	return true;
}

/* ---------------------------------------------------------------- helpers */

function ggs_d( $v, $blank = '____________' ) {
	$v = is_array( $v ) ? implode( ', ', $v ) : trim( (string) $v );
	return '' === $v ? $blank : $v;
}

function ggs_inr( $n ) {
	$n = (string) (int) preg_replace( '/[^\d]/', '', (string) $n );
	if ( strlen( $n ) <= 3 ) {
		return '₹' . $n;
	}
	$last = substr( $n, -3 );
	$rest = substr( $n, 0, -3 );
	return '₹' . preg_replace( '/\B(?=(\d{2})+(?!\d))/', ',', $rest ) . ',' . $last;
}

function ggs_dmy( $iso ) {
	return preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', (string) $iso, $m ) ? $m[3] . '/' . $m[2] . '/' . $m[1] : ggs_d( $iso );
}

function ggs_who( $p ) {
	return ggs_d( $p['name'] ) . ', ' . strtolower( ggs_d( $p['rel'] ?? '', 'son/daughter/wife of' ) ) . ' ' . ggs_d( $p['father'] ?? '' ) . ', aged about ' . ggs_age( $p['dob'] ?? '' ) . ' years, resident of ' . ggs_d( str_replace( "\n", ', ', $p['address'] ?? '' ) );
}

function ggs_age( $dob ) {
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $dob ) ) {
		return '__';
	}
	return (string) (int) floor( ( time() - strtotime( $dob ) ) / ( 365.25 * DAY_IN_SECONDS ) );
}

function ggs_sign_block( $name, $title = '' ) {
	return array( 'r', "\n\n(Signature)\n" . $name . ( $title ? "\n" . $title : '' ) );
}

function ggs_place_date() {
	return array( 'l', "Place: ____________\nDate: ____________" );
}

/* ---------------------------------------------------------------- common documents */

function ggs_doc_noc( $data, $entity_word, $entity_name, $signatories ) {
	$e = $data['entity'];
	return array(
		array( 'h', 'NO OBJECTION CERTIFICATE' ),
		array( 'c', '(Consent of the owner for use of premises as the ' . ( 'business' === $entity_word || 'firm' === $entity_word ? 'principal place of business' : 'registered office' ) . ')' ),
		array( 'l', "To,\nThe Registrar / Concerned Authority" ),
		array( 'p', 'I, **' . ggs_d( $e['office_owner_name'] ?? '' ) . '**, am the owner of the premises situated at **' . ggs_d( str_replace( "\n", ', ', $e['office_address'] ?? '' ) ) . ', PIN ' . ggs_d( $e['office_pin'] ?? '' ) . '**.' ),
		array( 'p', 'I hereby give my consent and have no objection to the use of the above premises as the ' . ( in_array( $entity_word, array( 'business', 'firm' ), true ) ? 'principal place of business' : 'registered office' ) . ' of **' . $entity_name . '**' . ( $signatories ? ', through ' . $signatories : '' ) . ', and to its use for all official and statutory correspondence of the ' . $entity_word . '.' ),
		array( 'p', 'I also have no objection to the ' . $entity_word . ' getting the above address registered with the Ministry of Corporate Affairs, the GST department, the Income Tax Department, banks and other authorities.' ),
		array( 'p', 'A copy of the latest electricity / water bill of the premises is enclosed.' ),
		ggs_place_date(),
		ggs_sign_block( ggs_d( $e['office_owner_name'] ?? '' ), 'Owner of the premises' ),
	);
}

function ggs_particulars_rows( $p, $din_label, $last_label ) {
	return array(
		array( 'S. No.', 'Particulars', 'Details' ),
		array( '1', $din_label, ggs_d( $p['din'] ?? '', 'To be allotted' ) ),
		array( '2', 'Name (in full)', ggs_d( strtoupper( $p['name'] ?? '' ) ) ),
		array( '3', "Father's name (in full)", ggs_d( $p['father'] ?? '' ) ),
		array( '4', 'Address', ggs_d( str_replace( "\n", ', ', $p['address'] ?? '' ) ) ),
		array( '5', 'E-mail id', ggs_d( $p['email'] ?? '' ) ),
		array( '6', 'Mobile no.', ggs_d( $p['mobile'] ?? '' ) ),
		array( '7', 'Income-tax PAN', ggs_d( strtoupper( $p['pan_no'] ?? '' ) ) ),
		array( '8', 'Occupation', ggs_d( $p['occupation'] ?? '' ) ),
		array( '9', 'Date of birth', ggs_dmy( $p['dob'] ?? '' ) ),
		array( '10', 'Nationality', ggs_d( $p['nationality'] ?? '' ) ),
		array( '11', $last_label, ggs_d( $p['other_entities'] ?? '', 'Nil' ) ),
		array( '12', 'Membership number and certificate of practice number of professional institute (if applicable)', 'Not applicable' ),
	);
}

/**
 * Consent of a director / subscriber to apply for and use his or her DSC for
 * incorporation, with the token kept in the firm's custody until handed over
 * to the holder personally.
 */
function ggs_doc_dsc_consent( $p, $company ) {
	$firm = ggs_d( ggs_setting( 'firm_name' ), 'Garg Garg & Associates' );
	$addr = str_replace( "\n", ', ', (string) ggs_setting( 'address' ) );
	$role = strtolower( ggs_d( $p['role'] ?? '', 'director / subscriber' ) );
	$nm   = ggs_d( $p['name'] );
	return array(
		array( 'h', 'CONSENT AND AUTHORISATION' ),
		array( 'c', '**Application, use and safe custody of Digital Signature Certificate (DSC)**' ),
		array( 'l', "To,\n" . $firm . ", Chartered Accountants\n" . $addr ),
		array( 'l', '**Subject: Consent to apply for and use my DSC for incorporation of ' . $company . '**' ),
		array( 'p', 'I, **' . ggs_who( $p ) . '**, holding PAN **' . ggs_d( strtoupper( $p['pan_no'] ?? '' ) ) . '**, mobile ' . ggs_d( $p['mobile'] ?? '' ) . ' and e-mail ' . ggs_d( $p['email'] ?? '' ) . ', am a proposed ' . $role . ' of **' . $company . '**. I hereby give my consent and authorise you as follows:' ),
		array( 'p', '1. **Application for DSC** – to apply on my behalf to a licensed Certifying Authority for a Class 3 Digital Signature Certificate in my name, using the documents and details given by me. I shall personally complete the verification (OTP, video / mobile / e-mail verification) required by the Certifying Authority.' ),
		array( 'p', '2. **Use of DSC** – to use my DSC to sign and file, on the MCA portal, SPICe+ Part A and Part B (INC-32), eMoA (INC-33), eAoA (INC-34), AGILE-PRO-S (INC-35), INC-9, DIR-2 and every resubmission, attachment or linked application required for the incorporation of the above company, including PAN, TAN, GSTIN, EPFO, ESIC and bank account applications made through these forms.' ),
		array( 'p', '3. **Safe custody** – the DSC token, along with its PIN, shall be kept in your safe custody until I personally take possession of it. It shall be handed over only to me in person, or to a person authorised by me in writing, against written acknowledgement.' ),
		array( 'p', '4. **No other use** – the DSC shall not be used for any purpose other than the incorporation of the above company without my further written consent.' ),
		array( 'p', '5. I confirm that the information and documents given by me are true and correct, and I shall be responsible for the contents of the forms signed with my DSC on the basis of that information.' ),
		array( 'p', '6. This consent shall remain valid until the company is incorporated and the DSC is handed over to me, unless withdrawn earlier by me in writing.' ),
		array( 'l', "Place: ____________          Date: ____________" ),
		ggs_sign_block( $nm, 'Proposed ' . $role ),
		array( 'p', '**Acknowledgement of receipt of DSC** (to be filled at the time of handover)' ),
		array( 'p', 'I, ' . $nm . ', have personally received my DSC token, Serial No. ____________, valid up to ____________, from ' . $firm . ' on ____________, in good condition.' ),
		array( 'r', "(Signature)\n" . $nm ),
	);
}

/* ---------------------------------------------------------------- company */

function ggs_docs_company( $data ) {
	$e     = $data['entity'];
	$name  = ggs_d( strtoupper( $e['name1'] ?? '' ) ) . ' (proposed)';
	$docs  = array();
	$dirs  = array_filter( $data['people'], function ( $p ) {
		return false !== stripos( $p['role'] ?? '', 'director' );
	} );
	foreach ( $dirs as $p ) {
		$docs[ 'DIR-2 Consent - ' . $p['name'] ] = array(
			array( 'h', 'Form DIR-2' ),
			array( 'c', '**Consent to act as a director of a company**' ),
			array( 'c', '[Pursuant to section 152(5) and rule 8 of the Companies (Appointment and Qualification of Directors) Rules, 2014]' ),
			array( 'l', "To,\nThe Board of Directors\n" . $name . "\n" . ggs_d( str_replace( "\n", ', ', $e['office_address'] ?? '' ) ) . ' – ' . ggs_d( $e['office_pin'] ?? '' ) ),
			array( 'l', '**Subject: Consent to act as a director**' ),
			array( 'p', 'I, **' . ggs_d( $p['name'] ) . '**, hereby give my consent to act as director of **' . $name . '** pursuant to sub-section (5) of section 152 of the Companies Act, 2013 and certify that I am not disqualified to become a director under the Companies Act, 2013.' ),
			array( 't', ggs_particulars_rows( $p, 'Director Identification Number (DIN)', 'List of companies in which I am already a director, and the companies in which I am managing director, CEO, whole-time director, secretary, CFO or manager' ), array( 8, 42, 50 ) ),
			array( 'p', '**Declaration**' ),
			array( 'p', '(i) I have not been convicted of any offence in connection with the promotion, formation or management of any company or LLP, and have not been found guilty of any fraud or misfeasance or of any breach of duty to any company under the Companies Act, 2013 or any previous company law in the last five years. I further declare that if appointed, my total directorships in all companies shall not exceed the prescribed number of companies in which a person can be a director.' ),
			array( 'p', '(ii) [Keep the applicable statement and delete the other] I am not required to obtain security clearance from the Ministry of Home Affairs, Government of India for appointment as director / I have obtained security clearance from the Ministry of Home Affairs, Government of India, vide reference no. ________ dated ________.' ),
			ggs_place_date(),
			ggs_sign_block( ggs_d( $p['name'] ), 'DIN: ' . ggs_d( $p['din'] ?? '', 'To be allotted' ) ),
			array( 'i', 'Enclosures: (1) Proof of identity – PAN card; (2) Proof of residence – Aadhaar card / bank statement.' ),
		);
	}
	foreach ( $data['people'] as $p ) {
		$docs[ 'DSC Consent - ' . $p['name'] ] = ggs_doc_dsc_consent( $p, $name );
	}
	$docs['NOC from owner - Registered office'] = ggs_doc_noc( $data, 'company', $name, 'its directors' );

	// Name application, capital and subscription details for SPICe+ Part A / Part B.
	$rows = array( array( 'S. No.', 'Name', 'Role', 'PAN', 'DIN', 'Share %', 'No. of shares (₹10 each)' ) );
	$paid = (int) preg_replace( '/\D/', '', (string) ( $e['paidup'] ?? 0 ) );
	foreach ( $data['people'] as $i => $p ) {
		$pct    = (float) ( $p['share'] ?? 0 );
		$shares = $paid ? (int) round( $paid / 10 * $pct / 100 ) : '';
		$rows[] = array( (string) ( $i + 1 ), ggs_d( $p['name'] ), ggs_d( $p['role'] ?? '' ), ggs_d( strtoupper( $p['pan_no'] ?? '' ) ), ggs_d( $p['din'] ?? '', 'New' ), $pct ? rtrim( rtrim( number_format( $pct, 2 ), '0' ), '.' ) . '%' : '–', (string) $shares );
	}
	$docs['SPICe+ data sheet'] = array(
		array( 'h', 'SPICe+ (INC-32) – DATA SHEET' ),
		array( 'c', 'For office use: details received from the client for filing' ),
		array( 't', array(
			array( 'Item', 'Details' ),
			array( 'Type of company', ggs_d( $e['kind'] ?? '' ) ),
			array( 'Proposed name – first choice', ggs_d( $e['name1'] ?? '' ) ),
			array( 'Proposed name – second choice', ggs_d( $e['name2'] ?? '' ) ),
			array( 'Significance of the name', ggs_d( $e['name_meaning'] ?? '' ) ),
			array( 'Main business activity', ggs_d( $e['activity'] ?? '' ) ),
			array( 'Authorised capital', ggs_inr( $e['capital'] ?? 0 ) ),
			array( 'Paid-up capital', ggs_inr( $e['paidup'] ?? 0 ) ),
			array( 'Company e-mail', ggs_d( $e['entity_email'] ?? '' ) ),
			array( 'Company mobile', ggs_d( $e['entity_mobile'] ?? '' ) ),
			array( 'Registered office', ggs_d( str_replace( "\n", ', ', $e['office_address'] ?? '' ) ) . ' – ' . ggs_d( $e['office_pin'] ?? '' ) ),
			array( 'Premises', ggs_d( $e['office_owner'] ?? '' ) . ' (owner: ' . ggs_d( $e['office_owner_name'] ?? '' ) . ')' ),
		), array( 35, 65 ) ),
		array( 'p', '**Subscribers and directors**' ),
		array( 't', $rows ),
		array( 'i', 'eMoA (INC-33), eAoA (INC-34), AGILE-PRO-S (INC-35) and INC-9 are generated on the MCA portal after Part B. Attach DIR-2 of each director, the NOC and the utility bill of the registered office, and identity and address proofs.' ),
	);
	$docs['Draft main object clause'] = array(
		array( 'h', 'DRAFT MAIN OBJECT (for eMoA – INC-33, clause III(a))' ),
		array( 'p', 'To carry on in India or elsewhere the business of ' . ggs_d( rtrim( (string) ( $e['activity'] ?? '' ), '.' ) ) . ', and to manufacture, buy, sell, import, export, trade, process, distribute and otherwise deal in all goods, materials and services connected with or incidental to the said business, either on its own account or as agent, and to do all such other things as are incidental or conducive to the attainment of the above object.' ),
		array( 'i', 'Check the wording against the activity code (NIC) chosen in SPICe+ before filing.' ),
	);
	return $docs;
}

/* ---------------------------------------------------------------- LLP */

function ggs_docs_llp( $data ) {
	$e    = $data['entity'];
	$name = ggs_d( strtoupper( $e['name1'] ?? '' ) ) . ' (proposed)';
	$addr = ggs_d( str_replace( "\n", ', ', $e['office_address'] ?? '' ) ) . ' – ' . ggs_d( $e['office_pin'] ?? '' );
	$docs = array();
	foreach ( $data['people'] as $p ) {
		$docs[ 'Form 9 Consent - ' . $p['name'] ] = array(
			array( 'h', 'Form 9' ),
			array( 'c', '**Consent to act as a designated partner / partner of a Limited Liability Partnership**' ),
			array( 'c', '[Pursuant to section 7(3) of the Limited Liability Partnership Act, 2008 and rules 7 and 10(8) of the Limited Liability Partnership Rules, 2009]' ),
			array( 'l', "To,\n" . $name . "\nLLPIN: To be allotted\n" . $addr ),
			array( 'p', 'I, **' . ggs_d( $p['name'] ) . '**, hereby give my consent to act as **' . strtolower( ggs_d( $p['role'] ?? 'partner' ) ) . '** of **' . $name . '** pursuant to sub-section (3) of section 7 of the Limited Liability Partnership Act, 2008 and certify that I am not disqualified to become a ' . strtolower( ggs_d( $p['role'] ?? 'partner' ) ) . ' under the Limited Liability Partnership Act, 2008.' ),
			array( 't', ggs_particulars_rows( $p, 'Designated Partner Identification Number (DPIN / DIN)', 'Name of the firm, LLP, company or body corporate whose nominee I am (if applicable)' ), array( 8, 42, 50 ) ),
			array( 'p', '**Declaration**' ),
			array( 'p', 'I have not been convicted of any offence in connection with the promotion, formation or management of any limited liability partnership, and have not been found guilty of any fraud or misfeasance or of any breach of duty to any limited liability partnership in the last five years.' ),
			ggs_place_date(),
			ggs_sign_block( ggs_d( $p['name'] ), ggs_d( $p['role'] ?? '' ) ),
			array( 'i', 'Enclosures: (1) Proof of identity – PAN card; (2) Proof of address – Aadhaar card / bank statement.' ),
		);
	}
	$rows = array( array( 'S. No.', 'Name of partner', 'Designation', 'Signature', 'Witness: name, address, profession and membership no.', 'Signature of witness' ) );
	foreach ( $data['people'] as $i => $p ) {
		$rows[] = array( (string) ( $i + 1 ), ggs_d( $p['name'] ), ggs_d( $p['role'] ?? '' ), '', '', '' );
	}
	$docs['Subscribers sheet'] = array(
		array( 'h', 'SUBSCRIBERS\' SHEET' ),
		array( 'c', $name ),
		array( 'p', 'We, the several persons whose names are subscribed below, are desirous of being formed into a Limited Liability Partnership under the Limited Liability Partnership Act, 2008, and we respectively agree to contribute to the LLP in the proportion set against our respective names in the incorporation document, and consent to act as partners / designated partners as stated below.' ),
		array( 't', $rows, array( 6, 20, 14, 14, 32, 14 ) ),
		ggs_place_date(),
	);
	$o = array( array( 'S. No.', 'Name of partner / designated partner', 'CIN / LLPIN', 'Name of company / LLP' ) );
	$n = 0;
	foreach ( $data['people'] as $p ) {
		if ( '' !== trim( (string) ( $p['other_entities'] ?? '' ) ) ) {
			$o[] = array( (string) ++$n, ggs_d( $p['name'] ), '', ggs_d( $p['other_entities'] ) );
		}
	}
	if ( $n ) {
		$docs['Details of other LLPs and companies'] = array(
			array( 'h', 'DETAIL OF LLP(S) AND / OR COMPANY(S) IN WHICH PARTNER / DESIGNATED PARTNER IS A DIRECTOR / PARTNER' ),
			array( 't', $o, array( 8, 32, 20, 40 ) ),
			ggs_place_date(),
			ggs_sign_block( 'Designated Partner' ),
		);
	}
	$docs['NOC from owner - Registered office'] = ggs_doc_noc( $data, 'LLP', $name, 'its designated partners' );
	$docs['Draft LLP Agreement'] = ggs_doc_llp_agreement( $data, $name );
	return $docs;
}

function ggs_doc_llp_agreement( $data, $name ) {
	$e     = $data['entity'];
	$b     = array( array( 'h', 'LIMITED LIABILITY PARTNERSHIP AGREEMENT' ), array( 'c', 'of ' . $name ) );
	$b[]   = array( 'p', 'This Limited Liability Partnership Agreement is made at ____________ on this ____ day of ____________, 20__ between:' );
	foreach ( $data['people'] as $i => $p ) {
		$b[] = array( 'p', ( $i + 1 ) . '. **' . ggs_d( $p['name'] ) . '**, ' . substr( ggs_who( $p ), strlen( ggs_d( $p['name'] ) ) + 2 ) . ', PAN ' . ggs_d( strtoupper( $p['pan_no'] ?? '' ) ) . ' (hereinafter referred to as the "Partner No. ' . ( $i + 1 ) . '");' );
	}
	$cap  = (int) preg_replace( '/\D/', '', (string) ( $e['capital'] ?? 0 ) );
	$rows = array( array( 'Partner', 'Designation', 'Contribution (₹)', 'Share in profit / loss' ) );
	foreach ( $data['people'] as $p ) {
		$pct    = (float) ( $p['share'] ?? 0 );
		$rows[] = array( ggs_d( $p['name'] ), ggs_d( $p['role'] ?? '' ), $cap ? ggs_inr( round( $cap * $pct / 100 ) ) : '', rtrim( rtrim( number_format( $pct, 2 ), '0' ), '.' ) . '%' );
	}
	$dps = implode( ', ', array_map( function ( $p ) {
		return $p['name'];
	}, array_filter( $data['people'], function ( $p ) {
		return 'Designated partner' === ( $p['role'] ?? '' );
	} ) ) );
	$clauses = array(
		'**1. Name.** The LLP shall carry on business in the name and style of ' . $name . ' or such other name as the partners may decide and as approved by the Registrar.',
		'**2. Registered office.** The registered office of the LLP shall be at ' . ggs_d( str_replace( "\n", ', ', $e['office_address'] ?? '' ) ) . ' – ' . ggs_d( $e['office_pin'] ?? '' ) . ', or at such other place as the partners may decide from time to time.',
		'**3. Business.** The business of the LLP shall be ' . ggs_d( rtrim( (string) ( $e['activity'] ?? '' ), '.' ) ) . ', and such other business as the partners may decide with mutual consent.',
		'**4. Contribution.** The total contribution of the partners is ' . ggs_inr( $cap ) . ', contributed as shown below. Further contribution, if required, shall be brought in by the partners in their profit sharing ratio or as they mutually agree.',
	);
	foreach ( $clauses as $c ) {
		$b[] = array( 'p', $c );
	}
	$b[]  = array( 't', $rows, array( 34, 22, 22, 22 ) );
	$more = array(
		'**5. Profit and loss.** The profit or loss of the LLP after providing for all expenses, interest and remuneration, if any, shall be shared by the partners in the ratio shown above.',
		'**6. Designated partners.** ' . ( $dps ? $dps : '____________' ) . ' shall be the designated partners of the LLP and shall be responsible for the compliances required under the Limited Liability Partnership Act, 2008.',
		'**7. Interest and remuneration.** The partners may be paid interest on their contribution and remuneration for services rendered, at such rates as the partners may decide in writing, within the limits allowed under the Income-tax law.',
		'**8. Bank accounts.** The bank accounts of the LLP shall be operated by any of the designated partners, or as the partners may decide by resolution.',
		'**9. Books of account.** Proper books of account shall be kept at the registered office on accrual basis according to the double-entry system. The financial year of the LLP shall end on 31st March. Accounts shall be audited where required under the law.',
		'**10. Meetings and decisions.** Matters shall be decided by a majority of the partners, except admission of a new partner, change in the business or in this Agreement, which shall need the consent of all the partners.',
		'**11. Admission and cessation.** A new partner may be admitted with the consent of all existing partners. A partner may retire by giving three months\' written notice. The LLP shall not be dissolved by the death, retirement or insolvency of a partner; the amount due to such partner or his legal heirs shall be settled as per the books of account.',
		'**12. Duties of partners.** Every partner shall act in good faith, devote attention to the business of the LLP, and shall not, without the consent of the other partners, carry on any competing business or use the property or name of the LLP for personal purposes.',
		'**13. Indemnity.** The LLP shall indemnify its partners in respect of payments made and personal liabilities incurred in the ordinary and proper conduct of its business.',
		'**14. Disputes.** Any dispute between the partners shall be referred to arbitration under the Arbitration and Conciliation Act, 1996.',
		'**15. Matters not provided.** Matters not provided for in this Agreement shall be governed by the Limited Liability Partnership Act, 2008 and the rules made under it, including the provisions of the First Schedule to the extent not excluded here.',
	);
	foreach ( $more as $c ) {
		$b[] = array( 'p', $c );
	}
	$b[] = array( 'p', 'IN WITNESS WHEREOF the partners have signed this Agreement on the day, month and year first written above.' );
	$sig = array( array( 'Name', 'Signature' ) );
	foreach ( $data['people'] as $p ) {
		$sig[] = array( ggs_d( $p['name'] ) . "\n" . ggs_d( $p['role'] ?? '' ), '' );
	}
	$b[] = array( 't', $sig, array( 60, 40 ) );
	$b[] = array( 'l', "Witnesses:\n1. ____________________\n2. ____________________" );
	$b[] = array( 'i', 'File Form 3 (LLP Agreement) within 30 days of incorporation; stamp duty as per the State Stamp Act.' );
	return $b;
}

/* ---------------------------------------------------------------- partnership firm */

function ggs_docs_partnership( $data ) {
	$e    = $data['entity'];
	$firm = ggs_d( strtoupper( $e['firm_name'] ?? '' ) );
	$addr = ggs_d( str_replace( "\n", ', ', $e['office_address'] ?? '' ) ) . ' – ' . ggs_d( $e['office_pin'] ?? '' );
	$b    = array( array( 'h', 'PARTNERSHIP DEED' ), array( 'c', 'M/s ' . $firm ) );
	$b[]  = array( 'p', 'This Deed of Partnership is made and executed at ____________ on this ____ day of ____________, 20__ between:' );
	foreach ( $data['people'] as $i => $p ) {
		$b[] = array( 'p', ( $i + 1 ) . '. **' . ggs_who( $p ) . '**, PAN ' . ggs_d( strtoupper( $p['pan_no'] ?? '' ) ) . ' (hereinafter called the "' . ( $i + 1 ) . ( 1 === $i + 1 ? 'st' : ( 2 === $i + 1 ? 'nd' : ( 3 === $i + 1 ? 'rd' : 'th' ) ) ) . ' Party");' );
	}
	$b[] = array( 'p', 'The parties have agreed to carry on business in partnership with effect from **' . ggs_dmy( $e['start'] ?? '' ) . '** on the following terms and conditions:' );
	$cap  = (int) preg_replace( '/\D/', '', (string) ( $e['capital'] ?? 0 ) );
	$rows = array( array( 'Partner', 'Working / sleeping', 'Capital (₹)', 'Profit / loss share' ) );
	foreach ( $data['people'] as $p ) {
		$rows[] = array( ggs_d( $p['name'] ), ggs_d( $p['role'] ?? '' ), ggs_d( isset( $p['capital_share'] ) && '' !== $p['capital_share'] ? ggs_inr( $p['capital_share'] ) : '' ), rtrim( rtrim( number_format( (float) ( $p['share'] ?? 0 ), 2 ), '0' ), '.' ) . '%' );
	}
	$interest = (string) ( $e['interest'] ?? '' );
	$c = array(
		'**1. Name.** The business of the partnership shall be carried on in the name and style of **M/s ' . $firm . '**.',
		'**2. Place of business.** The principal place of business shall be at ' . $addr . '. The firm may open branches at other places as the partners decide.',
		'**3. Business.** The business of the firm shall be ' . ggs_d( rtrim( (string) ( $e['activity'] ?? '' ), '.' ) ) . ', and any other business the partners may agree upon.',
		'**4. Duration.** ' . ( 'Partnership at will' === ( $e['duration'] ?? '' ) ? 'The partnership shall be at will.' : 'The partnership is for ____________ (period / project).' ),
		'**5. Capital and profit sharing.** The capital shall be contributed and the net profit or loss shall be shared by the partners as under:',
	);
	foreach ( $c as $x ) {
		$b[] = array( 'p', $x );
	}
	$b[] = array( 't', $rows, array( 34, 22, 22, 22 ) );
	$more = array(
		'**6. Interest on capital.** ' . ( 0 === strpos( $interest, 'No' ) ? 'No interest shall be paid on the capital of the partners.' : ( 0 === strpos( $interest, '12' ) ? 'Interest at 12% per annum (simple) shall be allowed on the capital of each partner, or at such lower rate as is allowed as a deduction under the Income-tax law.' : 'Interest on capital shall be allowed at ____% per annum, within the limits allowed under the Income-tax law.' ) ),
		'**7. Remuneration.** ' . ( 0 === strpos( (string) ( $e['salary'] ?? '' ), 'Yes' ) ? 'The working partners shall be entitled to remuneration as decided by the partners from time to time, within the limits allowed as a deduction under the Income-tax law, and in the proportion of their profit share unless otherwise agreed.' : 'No remuneration shall be paid to the partners.' ),
		'**8. Bank account.** The bank account(s) of the firm shall be opened in the name of the firm and operated by ' . strtolower( ggs_d( $e['bank_op'] ?? '' ) ) . '.',
		'**9. Books of account.** Proper books of account shall be maintained at the principal place of business, open to inspection by every partner. The accounts shall be closed on 31st March every year.',
		'**10. Duties.** Every partner shall be just and faithful to the others, shall not carry on any competing business, and shall not, without the consent of the others, stand surety, lend the firm\'s money or borrow on the firm\'s credit.',
		'**11. Retirement and death.** A partner may retire by giving one month\'s written notice. The death or retirement of a partner shall not dissolve the firm; the remaining partners may continue the business, and the amount due to the retiring partner or the legal heirs shall be settled as per the books.',
		'**12. Admission.** A new partner may be admitted with the consent of all the partners.',
		'**13. Arbitration.** Disputes between the partners shall be referred to arbitration under the Arbitration and Conciliation Act, 1996.',
		'**14. Other matters.** Matters not provided here shall be governed by the Indian Partnership Act, 1932.',
	);
	if ( ! empty( $e['remarks'] ) ) {
		$more[] = '**15. Other terms.** ' . $e['remarks'];
	}
	foreach ( $more as $x ) {
		$b[] = array( 'p', $x );
	}
	$b[] = array( 'p', 'IN WITNESS WHEREOF the parties have signed this deed on the date first written above.' );
	$sig = array( array( 'Partner', 'Signature' ) );
	foreach ( $data['people'] as $p ) {
		$sig[] = array( ggs_d( $p['name'] ), '' );
	}
	$b[] = array( 't', $sig, array( 60, 40 ) );
	$b[] = array( 'l', "Witnesses:\n1. ____________________\n2. ____________________" );
	$b[] = array( 'i', 'Execute on non-judicial stamp paper of the value prescribed in the State; registration with the Registrar of Firms: ' . ggs_d( $e['register'] ?? '' ) . '.' );
	return array( 'Draft Partnership Deed' => $b, 'NOC from owner - Place of business' => ggs_doc_noc( $data, 'firm', 'M/s ' . $firm, 'its partners' ) );
}

/* ---------------------------------------------------------------- proprietorship */

function ggs_docs_proprietorship( $data ) {
	$e = $data['entity'];
	$p = $data['people'][0] ?? array( 'name' => '' );
	return array( 'NOC from owner - Place of business' => ggs_doc_noc( $data, 'business', 'M/s ' . ggs_d( $e['trade_name'] ?? '' ) . ' (proprietor: ' . ggs_d( $p['name'] ) . ')', '' ) );
}

/* ---------------------------------------------------------------- trust */

function ggs_docs_trust( $data ) {
	$e        = $data['entity'];
	$name     = ggs_d( strtoupper( $e['trust_name'] ?? '' ) );
	$settlors = array_filter( $data['people'], function ( $p ) {
		return 0 === stripos( $p['role'] ?? '', 'Settlor' );
	} );
	$settlor  = $settlors ? reset( $settlors ) : ( $data['people'][0] ?? array( 'name' => '' ) );
	$b   = array( array( 'h', 'TRUST DEED' ), array( 'c', $name ) );
	$b[] = array( 'p', 'This Deed of Trust is made at ____________ on this ____ day of ____________, 20__ by **' . ggs_who( $settlor ) . '**, PAN ' . ggs_d( strtoupper( $settlor['pan_no'] ?? '' ) ) . ' (hereinafter called the "Settlor/Author", which expression shall include his/her successors and assigns).' );
	$b[] = array( 'p', 'WHEREAS the Settlor is desirous of creating a public ' . strtolower( ggs_d( $e['kind'] ?? 'charitable' ) ) . ' trust for the objects mentioned below, and has set apart a sum of **' . ggs_inr( $e['corpus'] ?? 0 ) . '** as the initial corpus of the trust, which the trustees named below have agreed to hold upon trust on the terms of this deed.' );
	$b[] = array( 'p', 'NOW THIS DEED WITNESSES AS FOLLOWS:' );
	$c = array(
		'**1. Name.** The trust shall be called "' . $name . '".',
		'**2. Office.** The registered office of the trust shall be at ' . ggs_d( str_replace( "\n", ', ', $e['office_address'] ?? '' ) ) . ' – ' . ggs_d( $e['office_pin'] ?? '' ) . ', or such other place as the trustees may decide.',
		'**3. Objects.** The objects of the trust, to be carried out without any distinction of caste, creed or religion, are: ' . ggs_d( $e['objects'] ?? '' ),
		'**4. Trust property.** The corpus of ' . ggs_inr( $e['corpus'] ?? 0 ) . ', together with all donations, grants and properties received from time to time, shall be the trust property and shall be applied only for the objects of the trust.',
		'**5. Trustees.** The first trustees of the trust shall be the persons named in the Schedule. The number of trustees shall not be less than two. Vacancies shall be filled by the remaining trustees.',
		'**6. Powers.** The trustees shall have power to receive donations and grants, open and operate bank accounts, invest funds in the modes permitted by law, acquire and manage property, appoint staff, and do all things necessary for the objects of the trust.',
		'**7. Bar on private benefit.** No part of the income or property of the trust shall be used for the benefit of the Settlor, any trustee or their relatives, except reasonable reimbursement of expenses.',
		'**8. Accounts.** Proper books of account shall be maintained and audited every year. The financial year shall end on 31st March.',
		'**9. Meetings.** The trustees shall meet at least twice a year. Decisions shall be taken by majority; the Managing Trustee shall have a casting vote.',
		'**10. Irrevocability.** This trust is irrevocable. Its objects may be amended only in furtherance of its charitable purposes and as permitted by law.',
		'**11. Dissolution.** If the trust is dissolved, its remaining assets shall be transferred to another trust or institution having similar objects and registered under the Income-tax law, and shall not go to the Settlor, trustees or their relatives.',
	);
	foreach ( $c as $x ) {
		$b[] = array( 'p', $x );
	}
	$rows = array( array( 'S. No.', 'Name, father\'s name and address', 'Designation', 'Signature' ) );
	foreach ( $data['people'] as $i => $p ) {
		$rows[] = array( (string) ( $i + 1 ), ggs_d( $p['name'] ) . ', ' . strtolower( ggs_d( $p['rel'] ?? '', 's/d/w of' ) ) . ' ' . ggs_d( $p['father'] ?? '' ) . ', ' . ggs_d( str_replace( "\n", ', ', $p['address'] ?? '' ) ), ggs_d( $p['role'] ?? '' ), '' );
	}
	$b[] = array( 'p', '**Schedule – Settlor and first trustees**' );
	$b[] = array( 't', $rows, array( 7, 51, 22, 20 ) );
	$b[] = array( 'l', "Witnesses:\n1. ____________________\n2. ____________________" );
	$b[] = array( 'i', 'Register with the Sub-Registrar under the Registration Act, 1908 on stamp paper as per the State Stamp Act. Income-tax registration: ' . ggs_d( $e['it_reg'] ?? '' ) . '.' );
	return array( 'Draft Trust Deed' => $b, 'NOC from owner - Registered office' => ggs_doc_noc( $data, 'trust', $name, 'its trustees' ) );
}

/* ---------------------------------------------------------------- society */

function ggs_docs_society( $data ) {
	$e    = $data['entity'];
	$name = ggs_d( strtoupper( $e['society_name'] ?? '' ) );
	$b    = array( array( 'h', 'MEMORANDUM OF ASSOCIATION' ), array( 'c', $name ) );
	$b[]  = array( 'p', '**1. Name.** The name of the society shall be "' . $name . '".' );
	$b[]  = array( 'p', '**2. Registered office.** ' . ggs_d( str_replace( "\n", ', ', $e['office_address'] ?? '' ) ) . ' – ' . ggs_d( $e['office_pin'] ?? '' ) . '.' );
	$b[]  = array( 'p', '**3. Area of operation.** ' . ggs_d( $e['area'] ?? '' ) . '.' );
	$b[]  = array( 'p', '**4. Aims and objects.** ' . ggs_d( $e['objects'] ?? '' ) );
	$b[]  = array( 'p', '**5.** The income and property of the society shall be applied solely towards its aims and objects, and no part shall be paid or transferred to its members by way of profit or dividend.' );
	$gb   = array( array( 'S. No.', 'Name', 'Father\'s name', 'Address', 'Occupation', 'Designation', 'Signature' ) );
	$all  = array( array( 'S. No.', 'Name', 'Father\'s name', 'Address', 'Occupation', 'Signature' ) );
	$n    = 0;
	foreach ( $data['people'] as $i => $p ) {
		$row   = array( (string) ( $i + 1 ), ggs_d( $p['name'] ), ggs_d( $p['father'] ?? '' ), ggs_d( str_replace( "\n", ', ', $p['address'] ?? '' ) ), ggs_d( $p['occupation'] ?? '' ) );
		$all[] = array_merge( $row, array( '' ) );
		if ( 'Member' !== ( $p['role'] ?? '' ) ) {
			$gb[] = array( (string) ++$n, $row[1], $row[2], $row[3], $row[4], ggs_d( $p['role'] ?? '' ), '' );
		}
	}
	$b[] = array( 'p', '**6. Governing body.** The names, addresses, occupations and designations of the members of the first governing body, to whom the management of the society is entrusted, are:' );
	$b[] = array( 't', $gb );
	$b[] = array( 'p', 'We, the persons whose names and addresses are given below, are desirous of forming a society under the Haryana Registration and Regulation of Societies Act, 2012 in pursuance of this Memorandum of Association.' );
	$b[] = array( 't', $all );
	$b[] = array( 'l', "Witnesses:\n1. ____________________\n2. ____________________" );
	$b[] = array( 'i', 'Prepare the Rules and Regulations (bye-laws) and the affidavits / documents prescribed by the Registrar of Societies before filing. Income-tax registration: ' . ggs_d( $e['it_reg'] ?? '' ) . '.' );
	return array( 'Draft Memorandum of Association' => $b, 'NOC from owner - Registered office' => ggs_doc_noc( $data, 'society', $name, 'its governing body' ) );
}

/* ---------------------------------------------------------------- entry point */

function ggs_reg_make_documents( $data, $dir ) {
	if ( ! class_exists( 'ZipArchive' ) ) {
		return;
	}
	$fn = 'ggs_docs_' . $data['type'];
	if ( ! function_exists( $fn ) ) {
		return;
	}
	$out = $dir . '/Drafts';
	wp_mkdir_p( $out );
	foreach ( $fn( $data ) as $title => $blocks ) {
		ggs_docx_write( $out . '/' . sanitize_file_name( $title ) . '.docx', $blocks );
	}
}
