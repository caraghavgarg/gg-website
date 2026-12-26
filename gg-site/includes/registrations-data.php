<?php
/**
 * What each registration form asks for. Field types: text, email, tel, date, number,
 * textarea, select, file, checkboxes. 'req' marks required fields; 'show' shows a field
 * only when another field in the same group has one of the listed values.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function ggs_reg_office_fields( $entity ) {
	return array(
		array( 'k' => 'office_address', 'l' => 'Full address of the ' . $entity . "'s office", 't' => 'textarea', 'req' => 1 ),
		array( 'k' => 'office_pin', 'l' => 'PIN code', 't' => 'text', 'req' => 1, 'max' => 6, 'pattern' => '[0-9]{6}' ),
		array( 'k' => 'office_owner', 'l' => 'The office premises are', 't' => 'select', 'req' => 1, 'o' => array( 'Owned by a director / partner / proprietor / trustee', 'Owned by a relative', 'Rented', 'Other' ) ),
		array( 'k' => 'office_owner_name', 'l' => 'Name of the owner of the premises', 't' => 'text', 'req' => 1 ),
		array( 'k' => 'f_utility', 'l' => 'Latest electricity or water bill of the premises (not older than 2 months)', 't' => 'file', 'req' => 1, 'h' => 'The bill can be in the owner\'s name.' ),
		array( 'k' => 'f_noc', 'l' => 'No-objection letter / consent from the owner (if you have it; we can draft it)', 't' => 'file' ),
		array( 'k' => 'f_rent', 'l' => 'Rent agreement', 't' => 'file', 'show' => array( 'office_owner' => array( 'Rented' ) ) ),
	);
}

/** KYC uploads asked from every person. */
function ggs_reg_kyc( $extra = array() ) {
	return array_merge( array(
		array( 'k' => 'f_pan', 'l' => 'PAN card', 't' => 'file', 'req' => 1 ),
		array( 'k' => 'f_aadhaar', 'l' => 'Aadhaar card (both sides)', 't' => 'file', 'req' => 1 ),
		array( 'k' => 'f_photo', 'l' => 'Passport-size photograph', 't' => 'file', 'req' => 1, 'img' => 1 ),
	), $extra );
}

function ggs_reg_person_basic( $role_label, $roles ) {
	return array(
		array( 'k' => 'role', 'l' => $role_label, 't' => 'select', 'req' => 1, 'o' => $roles ),
		array( 'k' => 'name', 'l' => 'Full name (exactly as on PAN)', 't' => 'text', 'req' => 1, 'h' => 'Spelling must match the PAN card.' ),
		array( 'k' => 'rel', 'l' => 'Relation', 't' => 'select', 'req' => 1, 'o' => array( 'Son of', 'Daughter of', 'Wife of' ) ),
		array( 'k' => 'father', 'l' => "Father's name (husband's name for a married woman, if preferred)", 't' => 'text', 'req' => 1 ),
		array( 'k' => 'dob', 'l' => 'Date of birth', 't' => 'date', 'req' => 1 ),
		array( 'k' => 'email', 'l' => 'Email (OTP will come here)', 't' => 'email', 'req' => 1 ),
		array( 'k' => 'mobile', 'l' => 'Mobile (OTP will come here)', 't' => 'tel', 'req' => 1, 'h' => 'Indian number: 10 digits. Outside India: + country code, then the number (e.g. +1 2025550123).' ),
		array( 'k' => 'pan_no', 'l' => 'PAN number', 't' => 'text', 'req' => 1, 'max' => 10, 'pattern' => '[A-Za-z]{5}[0-9]{4}[A-Za-z]', 'h' => '10 characters, for example ABCDE1234F.' ),
		array( 'k' => 'address', 'l' => 'Residential address', 't' => 'textarea', 'req' => 1 ),
	);
}

function ggs_reg_mca_person( $is_llp ) {
	return array(
		array( 'k' => 'nationality', 'l' => 'Nationality', 't' => 'select', 'req' => 1, 'o' => array( 'Indian', 'Foreign national' ) ),
		array( 'k' => 'din', 'l' => 'DIN / DPIN (if already allotted)', 't' => 'text', 'max' => 8, 'h' => 'Leave blank if the person has never been a director or designated partner.' ),
		array( 'k' => 'occupation', 'l' => 'Occupation', 't' => 'select', 'req' => 1, 'o' => array( 'Business', 'Service / Job', 'Professional', 'Homemaker', 'Student', 'Other' ) ),
		array( 'k' => 'education', 'l' => 'Education / qualification', 't' => 'text', 'req' => 1 ),
		array( 'k' => 'birth_city', 'l' => 'Place of birth: city / town', 't' => 'text', 'req' => 1 ),
		array( 'k' => 'birth_district', 'l' => 'Place of birth: district', 't' => 'text', 'req' => 1 ),
		array( 'k' => 'other_entities', 'l' => 'Already a director or partner in other companies / LLPs? Write their names (or leave blank)', 't' => 'textarea' ),
		array( 'k' => 'share', 'l' => $is_llp ? 'Share in contribution (%)' : 'Shareholding (%)', 't' => 'number', 'req' => 1, 'step' => '0.01', 'h' => $is_llp ? 'Shares of all partners together should be 100.' : 'Write 0 for a director who holds no shares. All shareholders together should be 100.' ),
	);
}

function ggs_reg_forms() {
	$company_people = array_merge(
		ggs_reg_person_basic( 'Role', array( 'Director and shareholder', 'Director only', 'Shareholder only' ) ),
		ggs_reg_mca_person( false ),
		ggs_reg_kyc( array(
			array( 'k' => 'f_passport', 'l' => 'Passport (compulsory if the person holds one)', 't' => 'file' ),
			array( 'k' => 'f_bank', 'l' => 'Bank statement or passbook (not older than 2 months)', 't' => 'file', 'req' => 1, 'h' => 'The bill can be in the owner\'s name.' ),
			array( 'k' => 'f_sign', 'l' => 'Signature on plain white paper (scan or photo)', 't' => 'file', 'req' => 1, 'img' => 1 ),
		) )
	);
	$llp_people = array_merge(
		ggs_reg_person_basic( 'Role', array( 'Designated partner', 'Partner' ) ),
		ggs_reg_mca_person( true ),
		ggs_reg_kyc( array(
			array( 'k' => 'f_passport', 'l' => 'Passport (compulsory if the person holds one)', 't' => 'file' ),
			array( 'k' => 'f_bank', 'l' => 'Bank statement or passbook (not older than 2 months)', 't' => 'file', 'req' => 1, 'h' => 'The bill can be in the owner\'s name.' ),
			array( 'k' => 'f_sign', 'l' => 'Signature on plain white paper (scan or photo)', 't' => 'file', 'req' => 1, 'img' => 1 ),
		) )
	);
	$mca_entity = function ( $what, $is_llp ) {
		$f = array(
			array( 'k' => 'name1', 'l' => 'Proposed name: first choice', 't' => 'text', 'req' => 1, 'h' => 'For example: Shree Ram Agro Foods. We check availability before filing.' ),
			array( 'k' => 'name2', 'l' => 'Proposed name: second choice', 't' => 'text', 'req' => 1, 'h' => 'A backup name, in case the first is not available.' ),
			array( 'k' => 'name_meaning', 'l' => 'Meaning / significance of the name (if it is a coined word)', 't' => 'text' ),
			array( 'k' => 'activity', 'l' => 'Main business activity (what the ' . $what . ' will do)', 't' => 'textarea', 'req' => 1 ),
		);
		if ( $is_llp ) {
			$f[] = array( 'k' => 'capital', 'l' => 'Total contribution of partners (₹)', 't' => 'number', 'req' => 1 );
		} else {
			$f[] = array( 'k' => 'kind', 'l' => 'Type of company', 't' => 'select', 'req' => 1, 'o' => array( 'Private Limited Company', 'One Person Company (OPC)', 'Section 8 (non-profit) Company', 'Not sure, please advise' ) );
			$f[] = array( 'k' => 'capital', 'l' => 'Authorised share capital (₹)', 't' => 'number', 'req' => 1, 'h' => 'The upper limit of capital. Most small companies start with ₹1,00,000.' );
			$f[] = array( 'k' => 'paidup', 'l' => 'Paid-up share capital to be subscribed (₹)', 't' => 'number', 'req' => 1, 'h' => 'The money the shareholders will actually put in at the start. It cannot be more than the authorised capital.' );
		}
		$f[] = array( 'k' => 'entity_email', 'l' => 'A separate email ID for the ' . $what . ' (OTP will come here)', 't' => 'email', 'req' => 1 );
		$f[] = array( 'k' => 'entity_mobile', 'l' => 'A separate mobile number for the ' . $what . ' (OTP will come here)', 't' => 'tel', 'req' => 1, 'h' => 'Indian number: 10 digits. Outside India: + country code, then the number (e.g. +1 2025550123).' );
		return $f;
	};
	$simple_person = function ( $roles, $extra = array() ) {
		return array_merge( ggs_reg_person_basic( 'Role', $roles ), $extra, ggs_reg_kyc() );
	};

	$not_prop = array( 'Partnership firm', 'LLP', 'Private limited company', 'One Person Company', 'Public limited company', 'HUF', 'Trust', 'Society / AOP', 'Other' );

	return array(
		'company' => array(
			'title' => 'Company Registration', 'short' => 'Company', 'info' => 'business-structures/company',
			'intro' => 'Private limited company, One Person Company or Section 8 company. Fill in the details and upload the documents of every director and shareholder.',
			'tabs' => array(
				array( 'k' => 'entity', 'l' => 'Company details', 'f' => $mca_entity( 'company', false ) ),
				array( 'k' => 'people', 'l' => 'Directors & shareholders', 'group' => array( 'one' => 'Person', 'min' => 1, 'max' => 15, 'f' => $company_people ), 'note' => 'A private company needs at least 2 directors and 2 shareholders (an OPC needs 1). The same person can be both. Shareholding of all shareholders should total 100%.' ),
				array( 'k' => 'office', 'l' => 'Registered office', 'f' => ggs_reg_office_fields( 'company' ) ),
			),
			'note' => 'Foreign nationals: identity and address proofs, and all documents signed for incorporation, must be notarised and apostilled.',
		),
		'llp' => array(
			'title' => 'LLP Registration', 'short' => 'LLP', 'info' => 'business-structures/llp',
			'intro' => 'Limited Liability Partnership. Fill in the details and upload the documents of every partner.',
			'tabs' => array(
				array( 'k' => 'entity', 'l' => 'LLP details', 'f' => $mca_entity( 'LLP', true ) ),
				array( 'k' => 'people', 'l' => 'Partners', 'group' => array( 'one' => 'Partner', 'min' => 2, 'max' => 15, 'f' => $llp_people ), 'note' => 'An LLP needs at least 2 designated partners, one of whom must be resident in India. Contribution shares should total 100%.' ),
				array( 'k' => 'office', 'l' => 'Registered office', 'f' => ggs_reg_office_fields( 'LLP' ) ),
			),
			'note' => 'Foreign nationals: identity and address proofs, and all documents signed for incorporation, must be notarised and apostilled.',
		),
		'partnership' => array(
			'title' => 'Partnership Deed', 'short' => 'Partnership Deed', 'info' => 'business-structures/partnership-firm',
			'intro' => 'We draft the partnership deed and help with PAN, registration of the firm and GST. Fill in the firm and partner details below.',
			'tabs' => array(
				array( 'k' => 'entity', 'l' => 'Firm details', 'f' => array(
					array( 'k' => 'firm_name', 'l' => 'Name of the firm', 't' => 'text', 'req' => 1 ),
					array( 'k' => 'activity', 'l' => 'Nature of business', 't' => 'textarea', 'req' => 1 ),
					array( 'k' => 'start', 'l' => 'Date of starting the partnership', 't' => 'date', 'req' => 1 ),
					array( 'k' => 'capital', 'l' => 'Total capital to be introduced (₹)', 't' => 'number' ),
					array( 'k' => 'bank_op', 'l' => 'Bank account to be operated by', 't' => 'select', 'req' => 1, 'o' => array( 'Any one partner', 'Any two partners jointly', 'All partners jointly', 'Named partner(s) – write in remarks' ) ),
					array( 'k' => 'interest', 'l' => 'Interest on partners\' capital', 't' => 'select', 'req' => 1, 'o' => array( 'No interest', '12% per year (maximum allowed for tax)', 'Other rate – write in remarks' ) ),
					array( 'k' => 'salary', 'l' => 'Salary / remuneration to working partners', 't' => 'select', 'req' => 1, 'o' => array( 'Yes, as allowed under the Income-tax Act', 'No' ) ),
					array( 'k' => 'duration', 'l' => 'Duration', 't' => 'select', 'req' => 1, 'o' => array( 'Partnership at will', 'For a fixed period / project' ) ),
					array( 'k' => 'register', 'l' => 'Also register the firm with the Registrar of Firms?', 't' => 'select', 'req' => 1, 'o' => array( 'Yes', 'No', 'Please advise' ) ),
					array( 'k' => 'remarks', 'l' => 'Any other terms you want in the deed', 't' => 'textarea' ),
				) ),
				array( 'k' => 'people', 'l' => 'Partners', 'group' => array( 'one' => 'Partner', 'min' => 2, 'max' => 20, 'f' => $simple_person( array( 'Working partner', 'Sleeping partner' ), array(
					array( 'k' => 'capital_share', 'l' => 'Capital contribution (₹)', 't' => 'number' ),
					array( 'k' => 'share', 'l' => 'Profit / loss share (%)', 't' => 'number', 'req' => 1, 'step' => '0.01' ),
				) ) ), 'note' => 'Profit shares of all partners should total 100%.' ),
				array( 'k' => 'office', 'l' => 'Place of business', 'f' => ggs_reg_office_fields( 'firm' ) ),
			),
		),
		'proprietorship' => array(
			'title' => 'Proprietorship Registration', 'short' => 'Proprietorship', 'info' => 'business-structures/proprietorship',
			'intro' => 'A proprietorship is set up through the registrations the business needs. Tell us about the owner and the business, and tick what you need.',
			'tabs' => array(
				array( 'k' => 'entity', 'l' => 'Business details', 'f' => array(
					array( 'k' => 'trade_name', 'l' => 'Trade name of the business', 't' => 'text', 'req' => 1 ),
					array( 'k' => 'activity', 'l' => 'Nature of business', 't' => 'textarea', 'req' => 1 ),
					array( 'k' => 'start', 'l' => 'Date of starting business', 't' => 'date' ),
					array( 'k' => 'turnover', 'l' => 'Expected yearly turnover (₹)', 't' => 'number' ),
					array( 'k' => 'needs', 'l' => 'Registrations you need', 't' => 'checkboxes', 'req' => 1, 'o' => array( 'GST registration', 'Udyam (MSME) registration', 'Shop & Establishment licence', 'Import Export Code (IEC)', 'Current account opening support', 'FSSAI (food) licence' ) ),
				) ),
				array( 'k' => 'people', 'l' => 'Proprietor', 'group' => array( 'one' => 'Proprietor', 'min' => 1, 'max' => 1, 'f' => $simple_person( array( 'Proprietor' ), array(
					array( 'k' => 'f_bank', 'l' => 'Cancelled cheque or bank passbook / statement', 't' => 'file' ),
				) ) ), 'note' => 'A proprietorship has one owner only; the business uses the proprietor\'s own PAN.' ),
				array( 'k' => 'office', 'l' => 'Place of business', 'f' => ggs_reg_office_fields( 'business' ) ),
			),
		),
		'trust' => array(
			'title' => 'Trust Registration', 'short' => 'Trust', 'info' => 'business-structures/trust-society',
			'intro' => 'We draft the trust deed, register it, and can also apply for income-tax registration and 80G. Fill in the trust, settlor and trustee details.',
			'tabs' => array(
				array( 'k' => 'entity', 'l' => 'Trust details', 'f' => array(
					array( 'k' => 'trust_name', 'l' => 'Proposed name of the trust', 't' => 'text', 'req' => 1 ),
					array( 'k' => 'kind', 'l' => 'Type of trust', 't' => 'select', 'req' => 1, 'o' => array( 'Charitable', 'Religious', 'Educational', 'Charitable and religious', 'Private / family trust' ) ),
					array( 'k' => 'objects', 'l' => 'Objects: what the trust will do', 't' => 'textarea', 'req' => 1 ),
					array( 'k' => 'corpus', 'l' => 'Initial corpus / settlement amount (₹)', 't' => 'number', 'req' => 1 ),
					array( 'k' => 'it_reg', 'l' => 'Also apply for income-tax registration (and 80G)?', 't' => 'select', 'req' => 1, 'o' => array( 'Yes', 'No', 'Please advise' ) ),
				) ),
				array( 'k' => 'people', 'l' => 'Settlor & trustees', 'group' => array( 'one' => 'Person', 'min' => 2, 'max' => 15, 'f' => $simple_person( array( 'Settlor (author of the trust)', 'Settlor and trustee', 'Managing trustee', 'Trustee' ), array(
					array( 'k' => 'occupation', 'l' => 'Occupation', 't' => 'text', 'req' => 1 ),
				) ) ), 'note' => 'A trust needs a settlor and at least 2 trustees. Two witnesses will also sign at registration.' ),
				array( 'k' => 'office', 'l' => 'Registered office', 'f' => ggs_reg_office_fields( 'trust' ) ),
			),
		),
		'society' => array(
			'title' => 'Society Registration', 'short' => 'Society', 'info' => 'business-structures/trust-society',
			'intro' => 'Registration under the Haryana Registration and Regulation of Societies Act, 2012 (or the law of your State). Fill in the society and member details.',
			'tabs' => array(
				array( 'k' => 'entity', 'l' => 'Society details', 'f' => array(
					array( 'k' => 'society_name', 'l' => 'Proposed name of the society', 't' => 'text', 'req' => 1 ),
					array( 'k' => 'objects', 'l' => 'Aims and objects', 't' => 'textarea', 'req' => 1 ),
					array( 'k' => 'area', 'l' => 'Area of operation', 't' => 'select', 'req' => 1, 'o' => array( 'District', 'State', 'All India' ) ),
					array( 'k' => 'fee', 'l' => 'Membership / admission fee (₹)', 't' => 'number' ),
					array( 'k' => 'it_reg', 'l' => 'Also apply for income-tax registration (and 80G)?', 't' => 'select', 'req' => 1, 'o' => array( 'Yes', 'No', 'Please advise' ) ),
				) ),
				array( 'k' => 'people', 'l' => 'Members & office-bearers', 'group' => array( 'one' => 'Member', 'min' => 7, 'max' => 30, 'f' => $simple_person( array( 'President', 'Vice-President', 'Secretary', 'Joint Secretary', 'Treasurer', 'Executive member', 'Member' ), array(
					array( 'k' => 'occupation', 'l' => 'Occupation', 't' => 'text', 'req' => 1 ),
				) ) ), 'note' => 'A society needs at least 7 founding members. Office-bearers form the governing body.' ),
				array( 'k' => 'office', 'l' => 'Registered office', 'f' => ggs_reg_office_fields( 'society' ) ),
			),
		),
		'gst' => array(
			'title' => 'GST Registration', 'short' => 'GST', 'info' => '',
			'intro' => 'New GST registration for a shop, office, factory or online business. Fill in the business and owner details and upload the documents. Our office files the application.',
			'tabs' => array(
				array( 'k' => 'entity', 'l' => 'Business details', 'f' => array(
					array( 'k' => 'constitution', 'l' => 'Type of business', 't' => 'select', 'req' => 1, 'o' => array( 'Proprietorship', 'Partnership firm', 'LLP', 'Private limited company', 'One Person Company', 'Public limited company', 'HUF', 'Trust', 'Society / AOP', 'Other' ) ),
					array( 'k' => 'app_name', 'l' => 'Legal name (exactly as on the PAN card)', 't' => 'text', 'req' => 1, 'h' => 'For a proprietorship, write the owner\'s own name as on PAN.' ),
					array( 'k' => 'trade_name', 'l' => 'Trade name (name on the shop board)', 't' => 'text', 'req' => 1, 'h' => 'If there is no separate name, write the legal name again.' ),
					array( 'k' => 'pan_no', 'l' => 'PAN of the business', 't' => 'text', 'req' => 1, 'max' => 10, 'pattern' => '[A-Za-z]{5}[0-9]{4}[A-Za-z]', 'h' => 'For a proprietorship, the owner\'s own PAN.' ),
					array( 'k' => 'f_biz_pan', 'l' => 'PAN card of the firm / company / other entity', 't' => 'file', 'req' => 1, 'show' => array( 'constitution' => $not_prop ) ),
					array( 'k' => 'f_constitution', 'l' => 'Partnership deed / incorporation certificate / trust deed / registration certificate', 't' => 'file', 'req' => 1, 'show' => array( 'constitution' => $not_prop ) ),
					array( 'k' => 'activity', 'l' => 'What will you sell, or which service will you give?', 't' => 'textarea', 'req' => 1, 'h' => 'List the main goods or services, up to five. We find the HSN / SAC codes.' ),
					array( 'k' => 'nature', 'l' => 'Kind of work', 't' => 'checkboxes', 'req' => 1, 'o' => array( 'Retail', 'Wholesale', 'Factory / manufacturing', 'Services', 'Office / sales office', 'Warehouse / godown', 'Works contract', 'Import', 'Export', 'Online selling (Amazon, Flipkart etc.)' ) ),
					array( 'k' => 'start', 'l' => 'Date of starting the business', 't' => 'date', 'req' => 1 ),
					array( 'k' => 'reason', 'l' => 'Why do you need GST?', 't' => 'select', 'req' => 1, 'o' => array( 'Sales are above the limit', 'Sales to other States', 'Selling online', 'Own wish (voluntary)', 'Took over a running business', 'Not sure, please advise' ) ),
					array( 'k' => 'turnover', 'l' => 'Expected yearly sales (₹)', 't' => 'number' ),
					array( 'k' => 'composition', 'l' => 'Composition scheme (small fixed tax, no tax shown on bills)?', 't' => 'select', 'req' => 1, 'o' => array( 'No', 'Yes', 'Please advise' ) ),
					array( 'k' => 'old_gstin', 'l' => 'Other GST numbers on the same PAN, if any', 't' => 'text' ),
				) ),
				array( 'k' => 'people', 'l' => 'Owners & signatory', 'group' => array( 'one' => 'Person', 'min' => 1, 'max' => 10, 'f' => $simple_person( array( 'Proprietor', 'Partner', 'Designated partner', 'Director', 'Karta', 'Trustee', 'President / Secretary', 'Authorised signatory' ), array(
					array( 'k' => 'gender', 'l' => 'Gender', 't' => 'select', 'req' => 1, 'o' => array( 'Male', 'Female', 'Other' ) ),
					array( 'k' => 'signs', 'l' => 'Will this person sign the GST application?', 't' => 'select', 'req' => 1, 'o' => array( 'Yes', 'No' ), 'h' => 'The GST OTPs come to this person\'s mobile and email.' ),
					array( 'k' => 'din', 'l' => 'DIN (only for directors and designated partners)', 't' => 'text', 'max' => 8 ),
				) ) ), 'note' => 'Proprietorship: only the owner. Firm: every partner. Company or LLP: every director or designated partner. The mobile number linked with Aadhaar is needed at the time of filing.' ),
				array( 'k' => 'office', 'l' => 'Place of business', 'f' => array_merge( ggs_reg_office_fields( 'business' ), array(
					array( 'k' => 'office_city', 'l' => 'City / town / village', 't' => 'text', 'req' => 1 ),
					array( 'k' => 'office_district', 'l' => 'District', 't' => 'text', 'req' => 1 ),
					array( 'k' => 'office_state', 'l' => 'State', 't' => 'text', 'req' => 1 ),
					array( 'k' => 'f_shop', 'l' => 'Photo of the shop / office with the name board', 't' => 'file' ),
					array( 'k' => 'more_places', 'l' => 'Other places (godown, branch): full addresses', 't' => 'textarea' ),
				) ) ),
				array( 'k' => 'bank', 'l' => 'Bank account', 'note' => 'You can leave this blank now and send it after the GST number comes.', 'f' => array(
					array( 'k' => 'bank_ac', 'l' => 'Account number', 't' => 'text', 'max' => 20 ),
					array( 'k' => 'bank_ifsc', 'l' => 'IFSC', 't' => 'text', 'max' => 11 ),
					array( 'k' => 'bank_type', 'l' => 'Type of account', 't' => 'select', 'o' => array( 'Current', 'Savings', 'Cash credit', 'Overdraft' ) ),
					array( 'k' => 'f_cheque', 'l' => 'Cancelled cheque or first page of the passbook', 't' => 'file' ),
				) ),
			),
		),
	);
}
