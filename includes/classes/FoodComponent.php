<?php
/**
 * A single food ingredient — imported from Samsung Health's food_info.csv.
 *
 * Stored as a pure liberty_content record (content_type_guid='foodcomponent'), no
 * companion schema table — content_id is the only identifier (see Claude memory
 * feedback_content_id_only). Nutrition facts live in the 'nutrition' xref group;
 * the Samsung datauuid used for re-import dedupe lives in the package-level
 * 'external' xref group ('DUID' item), not a schema column.
 *
 * @package food
 */
namespace Bitweaver\Food;

use Bitweaver\BitBase;
use Bitweaver\KernelTools;
use Bitweaver\Liberty\LibertyContent;
use Bitweaver\Liberty\LibertyXref;

defined( 'FOODCOMPONENT_CONTENT_TYPE_GUID' ) || define( 'FOODCOMPONENT_CONTENT_TYPE_GUID', 'foodcomponent' );

#[\AllowDynamicProperties]
class FoodComponent extends LibertyContent {
	/** @var array[] the rows holding a barcode that storeXref() refused, for the form to link to */
	public array $mBarcodeHolders = [];


	/**
	 * The "selected list" of nutrition fields shown together wherever a nutrition
	 * summary is needed (view_day.php's meal/day totals and per-item rows, view_
	 * assembly.php, view_component.php, and any future consumer) — matches UK
	 * front-of-pack label order (Energy/Fat/Saturates/Carbohydrate/Sugars/Fibre/
	 * Protein/Sodium), with 5AD (five-a-day) appended last. FAT_TOTAL/FAT_SAT are
	 * the only two sub-fields pulled out of FAT's json-list blob; VIT/MIN are
	 * deliberately excluded (detail-level, not headline nutrition).
	 *
	 * 'format' picks how formatNutrition() renders the value — three genuinely
	 * different kinds of number share this one list, not just a mass/non-mass split:
	 *   'mg'       — genuine mg-mass values, >=1000mg renders as "X.Xg" (formatMg()).
	 *   'kcal'     — CAL only; energy, not a mass, never goes through formatMg().
	 *   'portions' — 5AD only; NOT a per-100g additive nutrient like the other eight
	 *                (see scaleNutrition()'s special case for the actual formula) —
	 *                a fixed portion-size adjustment factor, so it needs 2 decimal
	 *                places, not formatMg()'s mg/g rounding or CAL's whole-number one.
	 */
	public const NUTRITION_SUMMARY_FIELDS = [
		'CAL'       => [ 'label' => 'Energy',       'format' => 'kcal' ],
		'FAT_TOTAL' => [ 'label' => 'Fat',          'format' => 'mg' ],
		'FAT_SAT'   => [ 'label' => 'Saturates',    'format' => 'mg' ],
		'CARB'      => [ 'label' => 'Carbohydrate', 'format' => 'mg' ],
		'SUGR'      => [ 'label' => 'Sugars',       'format' => 'mg' ],
		'FIBR'      => [ 'label' => 'Fibre',        'format' => 'mg' ],
		'PROT'      => [ 'label' => 'Protein',      'format' => 'mg' ],
		'SOD'       => [ 'label' => 'Sodium',       'format' => 'mg' ],
		'5AD'       => [ 'label' => 'Five-a-day',   'format' => 'portions' ],
	];

	/**
	 * @param int|null $pDummy      Unused — LibertyBase::getNewObject() (the default
	 *                              factory behind getLibertyObject()/lookup()) always
	 *                              calls `new $class(null, $contentId)`, content_id in
	 *                              the second slot. Food never had a real second id
	 *                              (unlike Stock's now-retired component_id), this
	 *                              param exists purely to match that contract.
	 * @param int|null $pContentId  liberty_content.content_id to load.
	 */
	public function __construct( $pDummy = null, $pContentId = null ) {
		parent::__construct();
		$this->mContentTypeGuid = FOODCOMPONENT_CONTENT_TYPE_GUID;
		$this->mContentId = (int)( $pContentId ?? $pDummy );

		$this->registerContentType(
			FOODCOMPONENT_CONTENT_TYPE_GUID, [
				'content_type_guid' => FOODCOMPONENT_CONTENT_TYPE_GUID,
				'content_name' => 'Component',
				'content_name_plural' => 'Components',
				'handler_class' => 'FoodComponent',
				'handler_package' => 'food',
				'handler_file' => 'FoodComponent.php',
				'maintainer_url' => 'https://www.bitweaver.org',
		], );

		// Permission setup
		$this->mViewContentPerm   = 'p_food_view';
		$this->mCreateContentPerm = 'p_food_create';
		$this->mUpdateContentPerm = 'p_food_update';
		$this->mAdminContentPerm  = 'p_food_admin';
		$this->mExpungeContentPerm = 'p_food_expunge';
	}

	/**
	 * @param  array $pLookupHash  Must contain 'content_id'.
	 * @return static|null         Loaded object, or null if not found.
	 */
	public static function lookup( $pLookupHash ) {
		$ret = null;
		$lookupContentId = null;
		if( !empty($pLookupHash['content_id']) && is_numeric($pLookupHash['content_id']) ) {
			$lookupContentId = (int)$pLookupHash['content_id'];
		}
		if( static::verifyId( $lookupContentId ) ) {
			$ret = static::getLibertyObject( $lookupContentId, FOODCOMPONENT_CONTENT_TYPE_GUID );
		}
		return $ret;
	}

	/**
	 * Why a Supplier row's barcode (the row's Product Code) cannot be saved, or '' when it can. A barcode is digits only, 8 or
	 * 13 of them (EAN-8, EAN-13; a UPC-A code is stored as EAN-13 with a leading 0) with a correct check digit, and it is on one live row only: a maker's
	 * barcode sits on the maker's own Supplier row, so any other live Supplier row holding it is refused, with its component named.
	 *
	 * @param string $pCode       the barcode as typed, trimmed by the caller
	 * @param int    $pXrefId     the row being saved (0 for a new row), which does not count against itself
	 * @return string  error text, or '' when the barcode is acceptable
	 */
	public static function barcodeError( string $pCode, int $pXrefId = 0 ): string {
		if( !preg_match( '/^[0-9]{8}$|^[0-9]{13}$/', $pCode ) ) {
			return KernelTools::tra( 'A barcode is 8 or 13 digits, nothing else (a 12-digit UPC-A code takes a leading 0). Leave the Product Code empty if there is none.' );
		}
		$digits = array_reverse( str_split( $pCode ) );
		$sum    = 0;
		foreach( $digits as $i => $digit ) {
			if( $i > 0 ) {
				$sum += (int)$digit * ( ( $i % 2 ) ? 3 : 1 );
			}
		}
		if( ( ( 10 - $sum % 10 ) % 10 ) !== (int)$digits[0] ) {
			return KernelTools::tra( 'The check digit of that barcode is wrong, so a digit has been mistyped or lost.' );
		}
		$other = self::barcodeHolders( $pCode, $pXrefId );
		if( $other ) {
			return sprintf( KernelTools::tra( 'That barcode is already on %s. A barcode is on one row only: use that component, put the barcode on the maker\'s own row, or merge the two components.' ), implode( ', ', array_map( fn( $r ) => '"'.$r['title'].'"', $other ) ) );
		}
		return '';
	}

	/**
	 * The live Supplier rows holding a barcode, so a refused save can point at them.
	 *
	 * @param string $pCode    the barcode
	 * @param int    $pXrefId  a row to leave out (the one being edited), 0 for none
	 * @return array[]  {content_id, title, shop, price, note, url} rows
	 */
	public static function barcodeHolders( string $pCode, int $pXrefId = 0 ): array {
		global $gBitDb;
		$rows = $gBitDb->getAll(
			"SELECT x.`content_id`, lc.`title`, s.`title` AS shop, x.`xkey_ext` AS price, x.`data` AS note
			   FROM `".BIT_DB_PREFIX."liberty_xref` x
			   JOIN `".BIT_DB_PREFIX."liberty_content` lc ON lc.`content_id` = x.`content_id`
			   LEFT JOIN `".BIT_DB_PREFIX."liberty_content` s ON s.`content_id` = x.`xref`
			  WHERE x.`item` = 'SUP' AND ".LibertyXref::currentSql( 'x' )." AND x.`xref_id` <> ? AND x.`xkey` = ?",
			[ $pXrefId, $pCode ]
		) ?: [];
		foreach( $rows as &$row ) {
			$row = array_change_key_case( $row, CASE_LOWER );
			$row['url'] = static::getDisplayUrlFromHash( $row );
		}
		return $rows;
	}

	/**
	 * Saves an xref row, refusing a Supplier row whose barcode fails barcodeError(). Every save path goes through here (Add
	 * Supplier, the generic add and edit row pages); a Local Import writes through LibertyXref itself and is not checked.
	 *
	 * @param array &$pParamHash see LibertyXref::verify()
	 * @return bool true on success
	 */
	/**
	 * A supplier row links to a shop: say where liberty's link picker searches for one (the businesses holding the food list entry).
	 */
	public function enrichXrefDisplay( array &$pXrefInfo ): void {
		parent::enrichXrefDisplay( $pXrefInfo );
		if( ( $pXrefInfo['template'] ?? '' ) === 'sup' ) {
			$pXrefInfo['lookup'] = [
				'url'    => CONTACT_PKG_URL.'includes/lookup_contact.php',
				'params' => [ 'list' => 'food' ],
				'label'  => 'Supplier',
				'help'   => 'A shop in the food supplier list. Not listed yet? Add it as a business Contact first, with the food list entry.',
			];
		}
	}

	/** The supplier group's own add form (add_sup_group.tpl) is a plain form, so the add dialog can show it. */
	public function xrefAddInDialog( ?string $pTemplate = null ): bool {
		return $pTemplate === 'sup';
	}

	public function storeXref( &$pParamHash ): bool {
		$item = (string)( $pParamHash['item'] ?? '' );
		if( $item === '' && BitBase::verifyId( $pParamHash['xref_id'] ?? null ) ) {
			$item = (string)$this->mDb->getOne( "SELECT `item` FROM `".BIT_DB_PREFIX."liberty_xref` WHERE `xref_id` = ?", [ (int)$pParamHash['xref_id'] ] );
		}
		if( $item === 'SUP' && !self::verifyId( $pParamHash['xref'] ?? 0 ) && !self::verifyId( $pParamHash['xref_id'] ?? 0 ) ) {
			// a new supplier row without a supplier means nothing, whichever page or dialog it came from
			$this->mErrors['supplier'] = KernelTools::tra( 'Please select a supplier.' );
			return false;
		}
		if( $item === 'SUP' && isset( $pParamHash['xkey'] ) ) {
			$code = trim( (string)$pParamHash['xkey'] );
			if( $code !== '' && ( $error = self::barcodeError( $code, (int)( $pParamHash['xref_id'] ?? 0 ) ) ) !== '' ) {
				$this->mErrors['sup_barcode'] = $error;
				$this->mBarcodeHolders = self::barcodeHolders( $code, (int)( $pParamHash['xref_id'] ?? 0 ) );
				return false;
			}
		}
		$measuredAs = (string)( $pParamHash['measured_as'] ?? '' );
		unset( $pParamHash['measured_as'] );
		if( in_array( $item, [ 'WT', 'VOL' ], true ) && in_array( $measuredAs, [ 'WT', 'VOL' ], true ) && $measuredAs !== $item
			&& BitBase::verifyId( $pParamHash['xref_id'] ?? null ) ) {
			// edit_unit_fields.tpl lets a stored weight become a volume (or the reverse). WT and VOL are VERSIONED and EXCLUSIVE, so
			// this is a save of the other item: the old row is archived (History keeps the weight it was) and the new one is live
			$pParamHash['item']     = $measuredAs;
			$pParamHash['fAddXref'] = 1;
			unset( $pParamHash['xref_id'] );
			$item = $measuredAs;
		}
		if( isset( $pParamHash['sod_salt'] ) || isset( $pParamHash['sod_sodium'] ) ) {
			// the SOD form (edit_sod_fields.tpl) takes the UK-label salt figure or sodium directly
			$pParamHash['xkey'] = self::sodiumFromForm( (string)( $pParamHash['sod_salt'] ?? '' ), (string)( $pParamHash['sod_sodium'] ?? '' ) );
			unset( $pParamHash['sod_salt'], $pParamHash['sod_sodium'] );
		}
		if( $item === 'REM' && isset( $pParamHash['xkey'] ) && trim( (string)$pParamHash['xkey'] ) !== '' ) {
			// The 'rem' item template (edit_rem_fields.tpl) posts a counted component's Remaining stock as a count
			// (REM itself is g/ml) and says so by also posting xkey_shown, the count as displayed. Any other form
			// posts grams and is saved as typed. Movements, meals and the pantry write REM through
			// upsertXrefByContentId() and never come this way. A box left as displayed keeps the stored weight, so
			// editing only the notes does not round the stock.
			$unit = self::stockUnitFor( (int)( $pParamHash['content_id'] ?? $this->mContentId ) );
			if( $unit['counted'] && isset( $pParamHash['xkey_shown'] ) ) {
				$typed = trim( (string)$pParamHash['xkey'] );
				if( trim( (string)$pParamHash['xkey_shown'] ) === $typed ) {
					unset( $pParamHash['xkey'] );
				} elseif( !preg_match( '/^[0-9]+([.][0-9]+)?$/', $typed ) ) {
					$this->mErrors['rem_count'] = KernelTools::tra( 'Remaining stock must be a number of items, for example 2 or 0.5.' );
					return false;
				} else {
					$pParamHash['xkey'] = rtrim( rtrim( number_format( (float)$typed * $unit['portion'], 2, '.', '' ), '0' ), '.' );
				}
			}
			unset( $pParamHash['xkey_shown'] );
		}
		return parent::storeXref( $pParamHash );
	}

	/**
	 * Sodium in mg per 100 g from the SOD form: the UK label's salt in grams when given (sodium = salt / 2.5), else the sodium typed.
	 *
	 * @return string  mg, or the sodium as typed ('' when neither was given)
	 */
	public static function sodiumFromForm( string $pSalt, string $pSodium ): string {
		$salt = trim( $pSalt );
		if( $salt !== '' && is_numeric( $salt ) ) {
			return (string)(int)round( (float)$salt / 2.5 * 1000 );
		}
		return trim( $pSodium );
	}

	/**
	 * The shops Food offers: contactbusiness records holding the 'food' list entry FOOD (liberty_xref_list, see the
	 * xref item 'food' on contactbusiness), not every contact tagged Supplier.
	 *
	 * @return array[]  {content_id, title} rows, ordered by title
	 */
	public static function listShops(): array {
		return LibertyContent::listContentByXrefItem( 'food', 'contactbusiness', 'FOOD' );
	}

	/**
	 * Find an existing component by its Samsung Health datauuid, via the 'DUID'
	 * xref item rather than a schema column — used by the food_info importer to
	 * decide upsert vs insert.
	 *
	 * @param  string $pDatauuid
	 * @return int|null  content_id if found, else null.
	 */
	public static function lookupByDatauuid( string $pDatauuid ): ?int {
		global $gBitDb;
		// liberty_xref itself has no x_group column (only liberty_xref_item does) —
		// join to scope the 'DUID' item lookup to foodcomponent rather than matching
		// any content type's same-named item. datauuid is a 36-char UUID, which
		// exceeds xkey's 32-char limit (Firebird fatal, not a silent truncation) —
		// stored/matched via xkey_ext instead, see ImportFoodInfo.php::foodStoreXref.
		$contentId = $gBitDb->getOne(
			"SELECT x.`content_id` FROM `".BIT_DB_PREFIX."liberty_xref` x
				JOIN `".BIT_DB_PREFIX."liberty_xref_item` s ON s.`item` = x.`item` AND s.`content_type_guid` = '".FOODCOMPONENT_CONTENT_TYPE_GUID."'
				WHERE x.`item` = 'DUID' AND x.`xkey_ext` = ?",
			[ $pDatauuid ]
		);
		return $contentId ? (int)$contentId : null;
	}

	/**
	 * Load component data into $this->mInfo from liberty_content.
	 *
	 * @return int|null  Row count (> 0) on success, or null if mContentId is not set.
	 */
	public function load() {
		if( $this->verifyId( $this->mContentId ) ) {
			$selectSql = $joinSql = $whereSql = '';
			$bindVars = [];

			$whereSql = " WHERE lc.`content_id` = ? AND lc.`content_type_guid` = '".FOODCOMPONENT_CONTENT_TYPE_GUID."'";
			$bindVars[] = $this->mContentId;

			$this->getServicesSql( 'content_load_sql_function', $selectSql, $joinSql, $whereSql, $bindVars, $this );

			$sql = "SELECT lc.* $selectSql
						, uue.`login` AS `modifier_user`, uue.`real_name` AS `modifier_real_name`
						, uuc.`login` AS `creator_user`, uuc.`real_name` AS `creator_real_name`
					FROM `".BIT_DB_PREFIX."liberty_content` lc
						LEFT JOIN `".BIT_DB_PREFIX."users_users` uue ON (uue.`user_id` = lc.`modifier_user_id`)
						LEFT JOIN `".BIT_DB_PREFIX."users_users` uuc ON (uuc.`user_id` = lc.`user_id`) $joinSql
					$whereSql";
			if( $this->mInfo = $this->mDb->getRow( $sql, $bindVars ) ) {
				$this->mContentId       = $this->mInfo['content_id'];
				$this->mContentTypeGuid = $this->mInfo['content_type_guid'];
				$this->mInfo['creator'] = $this->mInfo['creator_real_name'] ?? $this->mInfo['creator_user'];
				$this->mInfo['editor']  = $this->mInfo['modifier_real_name'] ?? $this->mInfo['modifier_user'];
				LibertyContent::load();
			}
			return count( $this->mInfo );
		}
		return null;
	}

	/**
	 * Validate $pParamHash before storing — requires a non-empty title.
	 *
	 * @param  array $pParamHash  Data to validate; modified in place.
	 * @return bool
	 */
	protected function verifyComponentData( array &$pParamHash ): bool {
		$pParamHash['content_type_guid'] = FOODCOMPONENT_CONTENT_TYPE_GUID;
		if( $this->isValid() ) {
			$pParamHash['content_id'] = $this->mContentId;
		}
		// Notes is always plain text, never rich HTML — forced regardless of the
		// site's default_format (bithtml), since there's no CKEditor on this field,
		// just a bare textarea. 'simpletext' is the actual registered plugin guid
		// (liberty/plugins/format.simpletext.php) — its verify_function stores 'edit'
		// as-is (no wrapping needed), its load_function does nl2br(htmlentities()) at
		// display time, so plain multi-line notes render safely without needing HTML
		// hand-written into the stored data.
		$pParamHash['format_guid'] = 'simpletext';
		if( empty( $pParamHash['title'] ) ) {
			$this->mErrors['title'] = 'A title is required.';
		}
		return count( $this->mErrors ) == 0;
	}

	/**
	 * Persist component data inside a transaction via LibertyContent::store().
	 *
	 * @param  array $pParamHash  Data to persist; modified in place.
	 * @return bool
	 */
	public function store( array &$pParamHash ): bool {
		if( $this->verifyComponentData( $pParamHash ) ) {
			$this->StartTrans();
			if( LibertyContent::store( $pParamHash ) ) {
				$this->mContentId          = $pParamHash['content_id'];
				$this->mInfo['content_id'] = $this->mContentId;
				$this->CompleteTrans();
			} else {
				$this->mDb->RollbackTrans();
			}
		}
		return count( $this->mErrors ) == 0;
	}

	/**
	 * The "counted as" note on a component's weight/volume row (its WT or VOL row's `xkey_ext`), or '' when
	 * the component is not counted. A note IS the flag: a component with one can be entered and shown as a
	 * count of whole units ("2 portions per pack", "Ready Meal"; `item` where there is nothing better to say),
	 * one without is tracked by weight/volume only. This replaced the component-level `SGL` row (2026-10).
	 *
	 * @param array|null $pBaseRow  the row LibertyContent::lookupXrefByItem( $id, ['WT','VOL'], 'foodcomponent' ) returned
	 */
	public static function countNote( ?array $pBaseRow ): string {
		return trim( (string)( $pBaseRow['xkey_ext'] ?? '' ) );
	}

	/**
	 * How this component's Remaining stock is measured, for the REM item templates: the WT/VOL record's unit
	 * ('g' or 'ml'), its per-unit amount (the portion weight) and its "Counted as" note. A component is counted when
	 * it has a note and a portion weight; REM itself is always stored in g/ml.
	 *
	 * @return array{counted: bool, portion: float, note: string, unit: string}
	 */
	public function getStockUnit(): array {
		return $this->isValid() ? self::stockUnitFor( (int)$this->mContentId ) : self::stockUnitFor( 0 );
	}

	/**
	 * getStockUnit() for a component given by id, without loading it.
	 *
	 * @return array{counted: bool, portion: float, note: string, unit: string}
	 */
	public static function stockUnitFor( int $pContentId ): array {
		$base    = $pContentId ? LibertyContent::lookupXrefByItem( $pContentId, [ 'WT', 'VOL' ], FOODCOMPONENT_CONTENT_TYPE_GUID ) : null;
		$portion = is_numeric( $base['xkey'] ?? null ) ? (float)$base['xkey'] : 0.0;
		$note    = self::countNote( $base );
		return [
			'counted' => $note !== '' && $portion > 0,
			'portion' => $portion,
			'note'    => $note,
			'unit'    => match( $base['item'] ?? '' ) { 'WT' => 'g', 'VOL' => 'ml', default => '' },
		];
	}

	/**
	 * Set a component's Remaining stock from what was typed in the stock box: a count for a counted component,
	 * grams or ml for any other. REM is stored in g/ml, so a count is multiplied by the portion weight. Only an
	 * existing REM row is changed, through the xref helper. A value of 0 takes the component out of the pantry.
	 *
	 * @param int    $pContentId  the component
	 * @param string $pValue      a non-negative number, as typed
	 * @return bool  false when the value is not a sensible number, or the component has no REM row
	 */
	public static function storeStockQuantity( int $pContentId, string $pValue ): bool {
		$pValue = trim( $pValue );
		if( !preg_match( '/^[0-9]+([.][0-9]+)?$/', $pValue ) || (float)$pValue > 10000000 ) {
			return false;
		}
		if( !LibertyContent::lookupXrefByItem( $pContentId, 'REM', FOODCOMPONENT_CONTENT_TYPE_GUID ) ) {
			return false;
		}
		$unit  = self::stockUnitFor( $pContentId );
		$value = (float)$pValue * ( $unit['counted'] ? $unit['portion'] : 1.0 );
		return LibertyContent::upsertXrefByContentId( $pContentId, 'REM', [ 'xkey' => rtrim( rtrim( number_format( $value, 2, '.', '' ), '0' ), '.' ) ] );
	}

	/**
	 * A component's Remaining stock as the pantry shows it: a count (one decimal, trailing .0 dropped) for a counted
	 * component, g/ml as stored for any other. Null when there is no REM row.
	 */
	public static function stockDisplayFor( int $pContentId ): ?string {
		$rem = LibertyContent::lookupXrefByItem( $pContentId, 'REM', FOODCOMPONENT_CONTENT_TYPE_GUID );
		if( !$rem || !is_numeric( $rem['xkey'] ?? null ) ) {
			return null;
		}
		$unit = self::stockUnitFor( $pContentId );
		if( !$unit['counted'] ) {
			return (string)(float)$rem['xkey'];
		}
		$count = number_format( (float)$rem['xkey'] / $unit['portion'], 1, '.', '' );
		return str_ends_with( $count, '.0' ) ? substr( $count, 0, -2 ) : $count;
	}

	/**
	 * @param  array $pParamHash  Must contain 'content_id'; used to build the URL.
	 * @return string
	 */
	public static function getDisplayUrlFromHash( &$pParamHash ) {
		global $gBitSystem;
		$ret = '';
		if( static::verifyId( $pParamHash['content_id'] ?? 0 ) ) {
			$ret = FOOD_PKG_URL;
			$ret .= $gBitSystem->isFeatureActive( 'pretty_urls' )
				? 'component/'.$pParamHash['content_id']
				: 'view_component.php?content_id='.$pParamHash['content_id'];
		}
		return $ret;
	}

	/** @return string  Display URL for this component. */
	public function getDisplayUrl() {
		return static::getDisplayUrlFromHash( $this->mInfo );
	}

	/**
	 * Overrides LibertyContent's default (which points at a plain 'edit.php' every
	 * package is assumed to have) — Food has more than one content type
	 * (FoodComponent/FoodAssembly), same reason Stock overrides this on each of its
	 * own content classes rather than relying on the generic default.
	 *
	 * @return string  URL to edit_component.php for this component.
	 */
	public function getEditUrl( $pContentId = null, $pMixed = null ): string {
		if( $this->verifyId( $this->mContentId ) ) {
			return FOOD_PKG_URL.'edit_component.php?content_id='.$this->mContentId;
		}
		return FOOD_PKG_URL.'edit_component.php';
	}

	/**
	 * @return bool TRUE when mContentId refers to a real liberty_content row of this
	 *              content type — not just an id that looks syntactically valid.
	 */
	public function isValid() {
		if( !@$this->verifyId( $this->mContentId ) ) {
			return false;
		}
		return (bool)$this->mDb->getOne(
			"SELECT 1 FROM `".BIT_DB_PREFIX."liberty_content` WHERE `content_id` = ? AND `content_type_guid` = ?",
			[ $this->mContentId, FOODCOMPONENT_CONTENT_TYPE_GUID ]
		);
	}

	/**
	 * Return a paged, keyed list of components — every FoodComponent.
	 *
	 * Recognised filter keys: search (title match), sup (supplier content_id — only
	 * components with a matching SUP xref), sort_mode.
	 * Sets $pListHash['cant'] on return.
	 *
	 * @param  array $pListHash  Filter and pagination params; modified in place.
	 * @return array             content_id-keyed result rows.
	 */
	public function getList( &$pListHash ) {
		// Set before prepGetList() runs — it defaults an empty sort_mode to
		// last_modified_desc itself, so checking/setting after would always be too
		// late to have any effect.
		if( empty( $pListHash['sort_mode'] ) ) {
			$pListHash['sort_mode'] = 'title_asc';
		}
		LibertyContent::prepGetList( $pListHash );
		$ret = $bindVars = [];
		$selectSql = $whereSql = $joinSql = '';

		$whereSql .= " AND lc.`content_type_guid` = '".FOODCOMPONENT_CONTENT_TYPE_GUID."'";

		if( !empty( $pListHash['search'] ) ) {
			$term = '%'.strtoupper( $pListHash['search'] ).'%';
			$whereSql .= " AND (UPPER(lc.`title`) LIKE ? OR UPPER(lc.`data`) LIKE ?) ";
			$bindVars[] = $term;
			$bindVars[] = $term;
		}

		if( $this->verifyId( $pListHash['sup'] ?? 0 ) ) {
			$whereSql .= " AND EXISTS (
				SELECT 1 FROM `".BIT_DB_PREFIX."liberty_xref` sx
				WHERE sx.`content_id` = lc.`content_id` AND sx.`item` = 'SUP' AND sx.`xref` = ? AND ".LibertyXref::currentSql( 'sx' )."
			)";
			$bindVars[] = (int)$pListHash['sup'];
		}

		$this->getServicesSql( 'content_list_sql_function', $selectSql, $joinSql, $whereSql, $bindVars );

		$selectSql .= ", (SELECT FIRST 1 shop.`title` FROM `".BIT_DB_PREFIX."liberty_xref` sx
			INNER JOIN `".BIT_DB_PREFIX."liberty_content` shop ON ( shop.`content_id` = sx.`xref` )
			WHERE sx.`content_id` = lc.`content_id` AND sx.`item` = 'SUP' AND ".LibertyXref::currentSql( 'sx' )." ) AS `supplier_title`";

		$orderby = !empty( $pListHash['sort_mode'] )
			? " ORDER BY ".$this->mDb->convertSortmode( $pListHash['sort_mode'] )
			: " ORDER BY lc.`title`";

		if( !empty( $whereSql ) ) {
			$whereSql = substr_replace( $whereSql, ' WHERE ', 0, 4 );
		}

		$pListHash['cant'] = (int)$this->mDb->getOne(
			"SELECT COUNT(DISTINCT lc.`content_id`)
			 FROM `".BIT_DB_PREFIX."liberty_content` lc
				INNER JOIN `".BIT_DB_PREFIX."users_users` uu ON (uu.`user_id` = lc.`user_id`) $joinSql
			$whereSql",
			$bindVars
		);

		$query = "SELECT lc.`content_id` AS `hash_key`, lc.*, uu.`login`, uu.`real_name` $selectSql
				FROM `".BIT_DB_PREFIX."liberty_content` lc
					INNER JOIN `".BIT_DB_PREFIX."users_users` uu ON (uu.`user_id` = lc.`user_id`) $joinSql
				$whereSql $orderby";
		if( $rows = $this->mDb->query( $query, $bindVars, $pListHash['max_records'], $pListHash['offset'] ) ) {
			foreach( $rows as $row ) {
				$row['display_url'] = static::getDisplayUrlFromHash( $row );
				$ret[$row['hash_key']] = $row;
			}
		}
		LibertyContent::postGetList( $pListHash );
		return $ret;
	}

	/**
	 * Merge this component into $pTargetContentId — for retiring an accidental
	 * duplicate (e.g. two "Pulled BBQ Chicken" entries) once the good copy has
	 * been identified by hand. Re-points every Xref row that
	 * references this component (`xref` = $this->mContentId — a FoodAssembly
	 * ingredient line, a FoodMovement quantity line, or anything else that
	 * happens to link here) onto the target instead, then permanently deletes
	 * this component.
	 *
	 * Safe as a blanket re-point with no content-type scoping needed: content_id
	 * is a single global sequence across every content type in this DB, so a
	 * `xref = $this->mContentId` match can never accidentally catch an
	 * unrelated reference — anything storing this exact id was always a
	 * reference to this specific component, regardless of which package/item
	 * wrote it.
	 *
	 * Does NOT try to reconcile this component's own attached xrefs (nutrition/
	 * quantity/supplier/external) with the target's — those are the duplicate's
	 * own data, discarded permanently along with it via the normal
	 * expunge()/LibertyContent::expunge() cleanup (which already deletes every
	 * xref row owned by this content_id). Caller is responsible for having
	 * already confirmed the target is the one to keep.
	 *
	 * @param  int $pTargetContentId
	 * @return bool  FALSE if this component isn't valid, the target id isn't a
	 *               real FoodComponent, or target == source — see $this->mErrors.
	 */
	public function mergeInto( int $pTargetContentId ): bool {
		if( !$this->isValid() ) {
			$this->mErrors['merge'] = 'This component is not valid.';
			return false;
		}
		if( !$this->verifyId( $pTargetContentId ) || $pTargetContentId === $this->mContentId ) {
			$this->mErrors['merge'] = 'Enter a different, valid component content_id to merge into.';
			return false;
		}
		$targetValid = (bool)$this->mDb->getOne(
			"SELECT 1 FROM `".BIT_DB_PREFIX."liberty_content` WHERE `content_id` = ? AND `content_type_guid` = ?",
			[ $pTargetContentId, FOODCOMPONENT_CONTENT_TYPE_GUID ]
		);
		if( !$targetValid ) {
			$this->mErrors['merge'] = 'Target content_id is not a valid component.';
			return false;
		}

		$this->StartTrans();
		// Per-row via LibertyXref::store(), NOT a single blanket UPDATE — a raw
		// UPDATE skips last_update_date entirely (verify() only stamps it through
		// the normal insert/update path), same standing rule as
		// feedback_no_raw_sql_hacks/FoodAssembly::changeMealType()'s identical
		// per-row pattern. xorder must be passed explicitly on every call or
		// verify() zeroes it (it defaults xref_store['xorder']=0 unconditionally,
		// only overridden when the caller provides one) — confirmed necessary via
		// this exact gotcha already documented on StockMovement's rescaling
		// methods.
		$rows = $this->mDb->getAll(
			"SELECT `xref_id`, `content_id`, `item`, `xorder` FROM `".BIT_DB_PREFIX."liberty_xref` WHERE `xref` = ?",
			[ $this->mContentId ]
		);
		foreach( $rows as $row ) {
			$xref = new LibertyXref();
			$pHash = [
				'xref_id'    => $row['xref_id'],
				'content_id' => $row['content_id'],
				'item'       => $row['item'],
				'xorder'     => (int)$row['xorder'],
				'xref'       => $pTargetContentId,
			];
			$xref->store( $pHash );
		}
		$this->expunge();
		$this->CompleteTrans();
		return true;
	}

	/**
	 * How many xref rows on other content point at this component: the lines of meals and receipts that use it. A
	 * component with none can be deleted outright; one with some has to be merged into another instead, which
	 * repoints them.
	 */
	public function getReferenceCount(): int {
		if( !$this->isValid() ) {
			return 0;
		}
		return (int)$this->mDb->getOne(
			"SELECT COUNT(*) FROM `".BIT_DB_PREFIX."liberty_xref` WHERE `xref` = ? AND `content_id` <> ?",
			[ $this->mContentId, $this->mContentId ]
		);
	}

	/**
	 * Delete this component and its own rows (supplier, nutrition, stock), but only when nothing refers to it - see
	 * getReferenceCount(). Otherwise nothing is touched and mErrors['delete'] says how many references stop it.
	 *
	 * @return bool true when deleted
	 */
	public function deleteIfUnused(): bool {
		if( !$this->isValid() ) {
			$this->mErrors['delete'] = KernelTools::tra( 'This component is not valid.' );
			return false;
		}
		$references = $this->getReferenceCount();
		if( $references > 0 ) {
			$this->mErrors['delete'] = sprintf( KernelTools::tra( 'This food item is used on %d meal or receipt lines, so it cannot be deleted. Merge it into the right item instead, which moves those lines.' ), $references );
			return false;
		}
		return (bool)$this->expunge();
	}

	/**
	 * Batch per-100g lookup of NUTRITION_SUMMARY_FIELDS for a set of components — one
	 * query regardless of how many components, avoiding an N+1 per ingredient row.
	 * FAT's json-list blob is decoded here so callers never need to know it's a
	 * compound field — FAT_TOTAL/FAT_SAT come back as plain scalars like every other
	 * field. 5AD comes back as its raw stored adjustment factor (see
	 * admin/schema_inc.php's own comment) — NOT a per-100g nutrient amount, despite
	 * living in this same batch structure for convenience; scaleNutrition() below
	 * knows to treat it differently.
	 *
	 * @param int[] $pContentIds
	 * @return array<int,array<string,float>>  content_id => field => value. Every
	 *         requested content_id gets all 9 keys, defaulting to 0.0 for whichever
	 *         fields that component has no xref row for (for 5AD, 0.0 correctly
	 *         means "not flagged, doesn't count towards five-a-day").
	 */
	public static function getNutritionBatch( array $pContentIds ): array {
		global $gBitDb;
		$fieldKeys = array_keys( self::NUTRITION_SUMMARY_FIELDS );
		$ret = [];
		foreach( $pContentIds as $contentId ) {
			$ret[(int)$contentId] = array_fill_keys( $fieldKeys, 0.0 );
		}
		if( !$pContentIds ) {
			return $ret;
		}
		$placeholders = implode( ',', array_fill( 0, count( $pContentIds ), '?' ) );
		$rows = $gBitDb->getAll(
			"SELECT x.`content_id`, x.`item`, x.`xkey`, x.`data`
				FROM `".BIT_DB_PREFIX."liberty_xref` x
				JOIN `".BIT_DB_PREFIX."liberty_xref_item` s ON s.`item` = x.`item` AND s.`content_type_guid` = '".FOODCOMPONENT_CONTENT_TYPE_GUID."'
				WHERE x.`content_id` IN ($placeholders) AND x.`item` IN ('CAL','PROT','CARB','FIBR','SUGR','SOD','FAT','5AD') AND ".LibertyXref::currentSql( 'x' ),
			array_map( 'intval', $pContentIds )
		);
		foreach( $rows as $row ) {
			$contentId = (int)$row['content_id'];
			if( $row['item'] === 'FAT' ) {
				$fat = json_decode( (string)$row['data'], true ) ?: [];
				$ret[$contentId]['FAT_TOTAL'] = (float)( $fat['total_mg'] ?? 0 );
				$ret[$contentId]['FAT_SAT']   = (float)( $fat['saturated_mg'] ?? 0 );
			} else {
				$ret[$contentId][$row['item']] = (float)$row['xkey'];
			}
		}
		return $ret;
	}

	/**
	 * Scale a per-100g nutrition set (from getNutritionBatch()) to an actual gram
	 * quantity — for the eight additive nutrients this is the obvious value*grams/100.
	 * 5AD is deliberately different: it's not a per-100g amount, it's a density
	 * factor — portions per standard 80g serving of this exact food/dish (see
	 * admin/schema_inc.php) — so running it through the same linear scaling would be
	 * wrong. Portions contributed by eating $pGrams is ($pGrams/80)*factor; 0 (not
	 * flagged) correctly gives 0 portions. Once computed, portions ARE additive like
	 * everything else — sumNutrition() needs no special case, only this one scaling
	 * step does.
	 *
	 * **Revised 2026-09-03** — flipped from the original grams/(80*factor) formula
	 * (factor = true_portion_g/80, so smaller meant "more concentrated") to this
	 * multiplicative one, because the original required entering the RECIPROCAL of
	 * the natural quantity for a mixed dish and kept causing real data-entry
	 * mistakes. Under this formula the factor reads naturally in both directions: a
	 * salad that's half real veg by weight is `0.5` (not `2`); a ready meal that's
	 * only ~20% relevant is `0.2` (not `5`); a concentrated whole food like dried
	 * fruit, where a smaller-than-80g serving already counts as a full portion, is
	 * correspondingly *above* 1 (e.g. ~2.5) rather than below it. All existing xref
	 * rows were data-migrated to match at the same time this formula changed — see
	 * food.md's matching dated entry, don't re-derive from the old formula.
	 */
	public static function scaleNutrition( array $pPer100g, float $pGrams ): array {
		$ret = [];
		foreach( $pPer100g as $key => $val ) {
			if( $key === '5AD' ) {
				$ret[$key] = $pGrams * $val / 80;
			} else {
				$ret[$key] = (float)$val * $pGrams / 100;
			}
		}
		return $ret;
	}

	/** Sum any number of raw nutrition sets (e.g. several ingredients into a meal total). */
	public static function sumNutrition( array ...$pSets ): array {
		$ret = array_fill_keys( array_keys( self::NUTRITION_SUMMARY_FIELDS ), 0.0 );
		foreach( $pSets as $set ) {
			foreach( $set as $key => $val ) {
				$ret[$key] = ( $ret[$key] ?? 0.0 ) + $val;
			}
		}
		return $ret;
	}

	/**
	 * Format a raw nutrition set (scaleNutrition()/sumNutrition() output) into
	 * display strings, per NUTRITION_SUMMARY_FIELDS's 'format': 'mg' through
	 * formatMg() (>=1000mg -> "X.Xg"), 'kcal' as plain rounded kcal, 'portions'
	 * (5AD) to 2 decimal places — a whole-number round would silently destroy the
	 * whole point of a fractional adjustment factor like dried fruit's 0.375.
	 */
	public static function formatNutrition( array $pValues ): array {
		$ret = [];
		foreach( self::NUTRITION_SUMMARY_FIELDS as $key => $meta ) {
			$val = $pValues[$key] ?? 0.0;
			$ret[$key] = match( $meta['format'] ) {
				'mg'       => self::formatMg( $val ),
				'portions' => number_format( $val, 2 ),
				default    => round( $val ).' kcal',
			};
		}
		return $ret;
	}

	/**
	 * Milligrams -> grams as a bare numeric string, no unit suffix (3 decimal
	 * places, trailing zeros trimmed) — e.g. 17300 -> "17.3", 800 -> "0.8",
	 * 45 -> "0.045". Shared by formatMg() (adds 'g' for display) and
	 * edit_nutrition.php's own form-value conversion — same rounding either
	 * side of a save round-trip, one place to get it right.
	 */
	public static function mgToG( $pMg ): string {
		$str = rtrim( rtrim( number_format( (float)$pMg / 1000, 3, '.', '' ), '0' ), '.' );
		return $str === '' ? '0' : $str;
	}

	/**
	 * >=1000mg switches to grams (1500 -> "1.5g"), otherwise plain rounded mg
	 * (250 -> "250mg"). Only for genuine mg-mass values — see NUTRITION_SUMMARY_FIELDS'
	 * 'mass' flag; CAL (kcal, not a mass) must never be passed through this.
	 *
	 * 2026-08-22: briefly changed to always-grams, reverted the same day — this
	 * summary-bar behaviour was never the complaint (the author: "not unhappy about
	 * the 700mg in the totals bar"). The actual ask was the Nutrition tab's raw
	 * per-row xref display, see FoodComponent::formatMgThreshold() and
	 * view_nutrition_group.tpl.
	 */
	public static function formatMg( $pMg ): string {
		$mg = (float)$pMg;
		if( abs( $mg ) >= 1000 ) {
			return number_format( $mg / 1000, 1 ).'g';
		}
		return round( $mg ).'mg';
	}
}
