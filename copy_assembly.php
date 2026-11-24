<?php
/**
 * Copy a FoodAssembly's ingredient list onto a new date — for a recurring pattern
 * (e.g. the same three-item Breakfast most days) where re-adding each ingredient
 * by hand every time is pure friction. Meal type stays the same as the source;
 * only the date is chosen. Time-of-day is preserved from the source meal, just
 * moved onto the new calendar date, so a 07:30 Breakfast copies to another 07:30
 * Breakfast rather than landing at midnight.
 *
 * Each ingredient has a tick box (all ticked to start) so a line that changes from day
 * to day, like the morning fruit, can be left out of the copy and added by hand in
 * edit_assembly.php, which is where the copy redirects to.
 *
 * Same day-uniqueness rule as changeMealType()/changeEventTime()/createForDay()
 * applies here too — copying onto a date that already has this meal type errors
 * rather than silently creating a second one.
 *
 * @package food
 */

namespace Bitweaver\Food;

use Bitweaver\KernelTools;
use Bitweaver\HttpStatusCodes;

require_once '../kernel/includes/setup_inc.php';

global $gBitSystem, $gBitSmarty;

$gBitSystem->verifyPackage( 'food' );

$source = new FoodAssembly( !empty( $_REQUEST['content_id'] ) ? (int)$_REQUEST['content_id'] : null );
$source->load();

if( !$source->isValid() ) {
	$gBitSystem->fatalError( KernelTools::tra( 'No meal exists with the given ID' ), null, null, HttpStatusCodes::HTTP_NOT_FOUND );
}

$source->verifyViewPermission();
$gBitSystem->verifyPermission( 'p_food_create' );

$mealType  = $source->getMealType();
$sourceItems = $source->getItems();
$errors = [];

// Which source lines to copy, by liberty_xref xref_id — all ticked on first load, the
// submitted ticks afterwards (sticky on a failed attempt). Only ids that are really
// one of this meal's own lines count, so a doctored request can't pull in anything else.
$sourceIds = array_map( fn( $i ) => (int)$i['xref_id'], $sourceItems );
if( !empty( $_REQUEST['save'] ) ) {
	$selectedIds = array_values( array_intersect( $sourceIds, array_map( 'intval', (array)( $_REQUEST['include'] ?? [] ) ) ) );
} else {
	$selectedIds = $sourceIds;
}

if( !empty( $_REQUEST['save'] ) ) {
	$dateStr = trim( $_REQUEST['date'] ?? '' );
	$newDay  = $dateStr ? strtotime( $dateStr ) : false;
	if( !$mealType ) {
		$errors['meal_type'] = 'This meal has no items to copy.';
	} elseif( !$selectedIds ) {
		$errors['items'] = 'Tick at least one item to copy.';
	} elseif( $newDay === false ) {
		$errors['date'] = 'Please choose a valid date.';
	} else {
		$newDayStart = strtotime( gmdate( 'Y-m-d 00:00:00', $newDay ) );
		$timeOfDay   = (int)$source->getField( 'event_time' ) % 86400;
		$newEventTime = $newDayStart + $timeOfDay;

		$taken = FoodAssembly::mealTypesTakenOnDay( $newEventTime );
		if( in_array( $mealType, $taken, true ) ) {
			$errors['date'] = FoodAssembly::mealTypeLabel( $mealType ).' already exists for this day.';
		} else {
			$new = new FoodAssembly();
			$title = FoodAssembly::mealTypeLabel( $mealType ).' — '.gmdate( 'Y-m-d', $newDayStart );
			// store() takes &$pParamHash by reference — must be a named variable,
			// not a literal array, or it fatals.
			$pHash = [ 'title' => $title, 'event_time' => $newEventTime ];
			if( $new->store( $pHash ) ) {
				$movement = new FoodMovement();
				foreach( $sourceItems as $item ) {
					if( !in_array( (int)$item['xref_id'], $selectedIds, true ) ) {
						continue;
					}
					// Applied before addItem() itself — mirrors add_assembly_item.php's
					// own REM decrement (a copied meal eats ingredients the same as one
					// built by hand), clamped by adjustComponentRem() (empty pantry, or
					// its dust threshold — see that method's docblock). The actual delta
					// applied is passed into addItem() so it can stash it on the line
					// (xkey_ext) for an accurate later restock — see addItem()'s
					// $pRemRestockAmount docblock.
					$actualDelta = $movement->adjustComponentRem( (int)$item['component_content_id'], -(float)$item['quantity'] );
					$new->addItem(
						$mealType, (int)$item['component_content_id'], (int)$item['quantity'], (int)$item['xorder'],
						null, null, -$actualDelta
					);
				}
				header( 'Location: '.FOOD_PKG_URL.'edit_assembly.php?content_id='.$new->mContentId );
				die;
			}
			$errors = $new->mErrors;
		}
	}
}

// Presets the date field rather than leaving it blank — most of the time only the
// day itself needs changing (the common case is copying yesterday's Breakfast
// forward to today), so default to the day after the source meal's own date.
// Sticky on a failed attempt (e.g. the day-uniqueness error) — re-shows whatever
// was actually submitted rather than resetting back to the default.
$dateValue = trim( $_REQUEST['date'] ?? '' );
if( $dateValue === '' ) {
	$dateValue = gmdate( 'Y-m-d', strtotime( '+1 day', (int)$source->getField( 'event_time' ) ) );
}

$gBitSmarty->assign( 'gContent',    $source );
$gBitSmarty->assign( 'mealLabel',   FoodAssembly::mealTypeLabel( $mealType ?? '' ) );
foreach( $sourceItems as &$item ) {
	$item['selected'] = in_array( (int)$item['xref_id'], $selectedIds, true );
}
unset( $item );
$gBitSmarty->assign( 'items',       $sourceItems );
$gBitSmarty->assign( 'dateValue',   $dateValue );
$gBitSmarty->assign( 'errors',      $errors );

$gBitSystem->display( 'bitpackage:food/copy_assembly.tpl', KernelTools::tra( 'Copy' ).' '.FoodAssembly::mealTypeLabel( $mealType ?? '' ), [ 'display_mode' => 'edit' ] );
