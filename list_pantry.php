<?php
/**
 * FoodComponents currently in the pantry — REM > 0. Unlike stock/list_stock.php,
 * this doesn't aggregate from movement history: Food's REM is a stored/mutable
 * value, kept in sync by FoodMovement::adjustComponentRem(),
 * so it's a plain read of the REM xref.
 *
 * @package food
 */
namespace Bitweaver\Food;

use Bitweaver\BitBase;
use Bitweaver\Liberty\LibertyContent;
use Bitweaver\Liberty\LibertyInlineSave;
use Bitweaver\Liberty\LibertyXref;

require_once '../kernel/includes/setup_inc.php';

global $gBitSystem, $gBitSmarty, $gBitDb, $gBitThemes;

$gBitSystem->verifyPackage( 'food' );
$gBitSystem->verifyPermission( 'p_food_view' );

// edit=y + update permission unlocks the per-row Clear button, the same switch as health's list_item.php; requested
// without permission it silently degrades to view-only rather than error, since it is a URL switch a viewer could
// stumble onto.
$editRequested = !empty( $_REQUEST['edit'] );
$canEditMode   = $gBitUser->hasPermission( 'p_food_update' );
$editMode      = $editRequested && $canEditMode;

// Quantity box (edit mode): one row's stock set from what was typed, in the units the list shows (a count for a
// counted item, g/ml otherwise); FoodComponent::storeStockQuantity() converts a count to g/ml. A value that is not a
// non-negative number is ignored (the box also carries a pattern, so the browser refuses it first).
// Posted by script (LibertyInlineSave.js) the answer is JSON for the row; posted plainly it redirects as before. A
// value of 0 takes the item out of the pantry, so the row goes.
if( !empty( $_POST['save_qty'] ) && is_numeric( $_POST['save_qty'] ) ) {
	if( LibertyInlineSave::wants() ) {
		if( !$gBitUser->hasPermission( 'p_food_update' ) ) {
			LibertyInlineSave::reply( false, null, false, 'You may not change stock.' );
		}
		$saved = FoodComponent::storeStockQuantity( (int)$_POST['save_qty'], (string)( $_POST['qty'] ?? '' ) );
		$shown = FoodComponent::stockDisplayFor( (int)$_POST['save_qty'] );
		if( !$saved ) {
			LibertyInlineSave::reply( false, null, false, 'Not saved: enter a number, 0 or more.' );
		}
		LibertyInlineSave::reply( true, $shown, $shown !== null && (float)$shown <= 0, '' );
	}
	$gBitSystem->verifyPermission( 'p_food_update' );
	FoodComponent::storeStockQuantity( (int)$_POST['save_qty'], (string)( $_POST['qty'] ?? '' ) );
	header( 'Location: '.FOOD_PKG_URL.'list_pantry.php'.( !empty( $_SERVER['QUERY_STRING'] ) ? '?'.$_SERVER['QUERY_STRING'] : '' ) );
	die;
}

// Clear button — zero an item's REM when it was never recorded as used (stock that
// never cleared through a meal). Goes through the xref helper, not raw SQL, so the
// change keeps its history row.
if( !empty( $_POST['clear_rem'] ) && is_numeric( $_POST['clear_rem'] ) ) {
	$gBitSystem->verifyPermission( 'p_food_update' );
	$clearId = (int)$_POST['clear_rem'];
	if( $gBitDb->getOne( "SELECT COUNT(*) FROM `".BIT_DB_PREFIX."liberty_content` WHERE `content_id` = ? AND `content_type_guid` = 'foodcomponent'", [ $clearId ] ) ) {
		LibertyContent::upsertXrefByContentId( $clearId, 'REM', [ 'xkey' => '0' ] );
	}
	header( 'Location: '.FOOD_PKG_URL.'list_pantry.php'.( !empty( $_SERVER['QUERY_STRING'] ) ? '?'.$_SERVER['QUERY_STRING'] : '' ) );
	die;
}

$find =trim( $_REQUEST['find'] ?? '' );
$bindVars = [];
$findSql = '';
if( $find !== '' ) {
	$findSql = " AND UPPER(lc.`title`) LIKE ?";
	$bindVars[] = '%'.strtoupper( $find ).'%';
}

// Shop filter — same 'sup' param / SUP-xref join as list_components.php's own filter.
$supId = !empty( $_REQUEST['sup'] ) ? (int)$_REQUEST['sup'] : 0;
$supSql = '';
if( $supId ) {
	$supSql = " AND EXISTS (
		SELECT 1 FROM `".BIT_DB_PREFIX."liberty_xref` sx
		WHERE sx.`content_id` = lc.`content_id` AND sx.`item` = 'SUP' AND sx.`xref` = ? AND ".LibertyXref::currentSql( 'sx' )."
	)";
	$bindVars[] = $supId;
}

$listHash = $_REQUEST;
if( empty( $listHash['max_records'] ) ) {
	$listHash['max_records'] = 20;
}
BitBase::prepGetList( $listHash );
$maxRecords = $listHash['max_records'];
$offset     = $listHash['offset'];

// SGL/WT/VOL redesign (2026-08-22) — see Claude memory project_food_package_scoping's
// "SGL/WT/VOL pantry-display redesign" entry. SGL is no longer a competing quantity
// type, it's an independent display-mode flag: SGL-flagged components show REM as a
// derived count (REM ÷ their own WT/VOL value), everything else shows REM directly as
// g/ml. base_value pulled raw (not CAST in SQL) since a WT/VOL row can legitimately
// have a NULL xkey ("tracked by weight, real figure never entered") — validated
// numeric in PHP rather than risking a Firebird CAST error on that gap.
//
// Since 2026-10 the count flag and its note are one thing: the WT/VOL row's xkey_ext
// ("Counted as": "Ready Meal", "2 portions per pack"). A component with a note is counted
// (REM shown as a count), one without is shown as g/ml. The note is shown as its own column.
// The names has_sgl/sgl_note are kept for the templates and the lookup JSON that use them.
$rows = $gBitDb->getAll(
	"SELECT lc.`content_id`, lc.`title`, CAST(rem.`xkey` AS DOUBLE PRECISION) AS quantity,
			base.`item` AS base_item, base.`xkey` AS base_value_raw,
			base.`xkey_ext` AS sgl_note,
			(SELECT FIRST 1 shop.`title` FROM `".BIT_DB_PREFIX."liberty_xref` sx
			 INNER JOIN `".BIT_DB_PREFIX."liberty_content` shop ON ( shop.`content_id` = sx.`xref` )
			 WHERE sx.`content_id` = lc.`content_id` AND sx.`item` = 'SUP' AND ".LibertyXref::currentSql( 'sx' ).") AS supplier_title
		FROM `".BIT_DB_PREFIX."liberty_content` lc
		JOIN `".BIT_DB_PREFIX."liberty_xref` rem ON ( rem.`content_id` = lc.`content_id` AND rem.`item` = 'REM' )
		LEFT JOIN `".BIT_DB_PREFIX."liberty_xref` base ON ( base.`content_id` = lc.`content_id` AND base.`item` IN ('WT','VOL') AND ".LibertyXref::currentSql( 'base' )." )
	 WHERE lc.`content_type_guid` = 'foodcomponent'
	   AND rem.`xkey` SIMILAR TO '[0-9]+([.][0-9]+)?' AND CAST(rem.`xkey` AS DOUBLE PRECISION) > 0
	   $findSql
	   $supSql
	 ORDER BY lc.`title`",
	$bindVars
);
$listHash['cant'] = count( $rows );
$rows = array_slice( $rows, $offset, $maxRecords );
foreach( $rows as &$row ) {
	$baseValue = is_numeric( $row['base_value_raw'] ?? null ) ? (float)$row['base_value_raw'] : null;
	$row['has_sgl'] = FoodComponent::countNote( [ 'xkey_ext' => $row['sgl_note'] ?? '' ] ) !== '' ? 1 : 0;
	if( !empty( $row['has_sgl'] ) && $baseValue > 0 ) {
		$count = $row['quantity'] / $baseValue;
		$countStr = number_format( $count, 1, '.', '' );
		if( str_ends_with( $countStr, '.0' ) ) {
			$countStr = substr( $countStr, 0, -2 );
		}
		$row['display_quantity'] = $countStr;
		$row['display_unit']     = '';
	} else {
		$row['display_quantity'] = $row['quantity'];
		$row['display_unit']     = match( $row['base_item'] ) { 'WT' => 'g', 'VOL' => 'ml', default => '' };
	}
	$row['note'] = $row['sgl_note'] ?? '';
	$urlHash = [ 'content_id' => $row['content_id'] ];
	$row['display_url'] = FoodComponent::getDisplayUrlFromHash( $urlHash );
}
unset( $row );

$listHash['page_records'] = count( $rows );
if( $find !== '' ) $listHash['listInfo']['parameters']['find'] = $find;
if( $supId )        $listHash['listInfo']['parameters']['sup']  = $supId;
if( $editMode )     $listHash['listInfo']['parameters']['edit'] = 'y';
BitBase::postGetList( $listHash );

$gBitThemes->loadJavascript( LIBERTY_PKG_PATH.'scripts/LibertyInlineSave.js', true );
$gBitSmarty->assign( 'pantryList', $rows );
$gBitSmarty->assign( 'canEditMode',   $canEditMode );
$gBitSmarty->assign( 'editRequested', $editRequested );
$gBitSmarty->assign( 'editMode',      $editMode );
$gBitSmarty->assign( 'listInfo',   $listHash['listInfo'] );
$gBitSmarty->assign( 'find',       $find );

// Shop filter dropdown — same shops query as list_components.php/edit_movement.php's own.
$shops = FoodComponent::listShops();
$gBitSmarty->assign( 'shops',        $shops );
$gBitSmarty->assign( 'selectedShop', $supId );

$gBitSmarty->assign( 'gDefaultCenter', 'bitpackage:food/list_pantry.tpl' );
$gBitSystem->display( 'bitpackage:kernel/dynamic.tpl', 'Pantry', [ 'display_mode' => 'list' ] );
