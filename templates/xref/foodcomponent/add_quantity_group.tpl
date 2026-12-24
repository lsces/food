{* Add form for a component's 'quantity' tab (liberty_xref_group.template 'quantity' on foodcomponent).
   The generic form listed every record type separately. Here a component is MEASURED either by weight or by
   volume - one choice, with its per-unit amount and the optional "Counted as" note - and its REMAINING stock is
   a separate entry. Choosing weight when volume is stored (or the other way round) replaces it: WT and VOL are
   mutually exclusive records (multiple=-2), so saving one evicts the other. The old pack-size record (PCK, read
   by nothing) and the retired component count record (SGL) are not offered. Posts back to liberty's
   add_xref.php (fAddXref) like every other add form. $xrefTypeList.list is the set of records that can still be
   added. *}
{literal}
<script>//<![CDATA[
function updateQuantityPanel() {
	var select = document.getElementById('qty_choice');
	if( !select ) { return; }
	document.querySelectorAll('div.qty-panel').forEach(function(div) {
		var on = ( div.getAttribute('data-choice') === select.value );
		div.style.display = on ? 'block' : 'none';
		div.querySelectorAll('input, select, textarea').forEach(function(el) { el.disabled = !on; });
	});
}
document.addEventListener('DOMContentLoaded', function() {
	var select = document.getElementById('qty_choice');
	if( select ) { select.addEventListener('change', updateQuantityPanel); }
	updateQuantityPanel();
});
//]]></script>
{/literal}
{strip}
{assign var=hasWt value=isset($xrefTypeList.list.WT)}
{assign var=hasVol value=isset($xrefTypeList.list.VOL)}
{assign var=hasUnit value=false}
{if $hasWt || $hasVol}{assign var=hasUnit value=true}{/if}
{assign var=hasRem value=isset($xrefTypeList.list.REM)}
{assign var=stockUnit value=$gContent->getStockUnit()}
<div class="edit liberty">
	<div class="header">
		<h1>{tr}Add Quantity{/tr}: {$gContent->getTitle()|escape}</h1>
	</div>

	<div class="body">
		{formfeedback error=$errors}

		{form id="addXrefForm"}
			<input type="hidden" name="content_id" value="{$gContent->mContentId}" />
			<input type="hidden" name="group"  value="{$group}" />

			{if $hasUnit && $hasRem}
			<div class="form-group">
				{formlabel label="Add" for="qty_choice"}
				{forminput}
					<select name="qty_choice" id="qty_choice" class="form-control input-small">
						<option value="unit"{if $smarty.request.item eq 'REM'} {else} selected="selected"{/if}>{tr}Weight or volume per unit{/tr}</option>
						<option value="rem"{if $smarty.request.item eq 'REM'} selected="selected"{/if}>{tr}Remaining stock{/tr}</option>
					</select>
				{/forminput}
			</div>
			{/if}

			{if $hasUnit}
			<div class="qty-panel" data-choice="unit">
				<div class="form-group">
					{formlabel label="Measured by"}
					{forminput}
						{if $hasWt}<label class="radio-inline"><input type="radio" name="item" value="WT"{if $smarty.request.item ne 'VOL'} checked="checked"{/if} /> {tr}Weight (g){/tr}</label>{/if}
						{if $hasVol}<label class="radio-inline"><input type="radio" name="item" value="VOL"{if $smarty.request.item eq 'VOL' || !$hasWt} checked="checked"{/if} /> {tr}Volume (ml){/tr}</label>{/if}
						{formhelp note="A component is measured by weight or by volume, not both: saving one replaces the other."}
					{/forminput}
				</div>

				<div class="form-group">
					{formlabel label="Amount per unit" for="qty_unit_xkey"}
					{forminput}
						<input type="text" class="form-control input-small" name="xkey" id="qty_unit_xkey" value="{$smarty.request.xkey|default:''|escape}" />
						{formhelp note="The grams or millilitres in one pantry unit - one pack, tin or item. A count is converted to this."}
					{/forminput}
				</div>

				<div class="form-group">
					{formlabel label="Counted as" for="qty_unit_xkey_ext"}
					{forminput}
						<input type="text" class="form-control" name="xkey_ext" id="qty_unit_xkey_ext" value="{$smarty.request.xkey_ext|default:''|escape}" />
						{formhelp note="Fill in to count this item in whole units rather than g/ml, e.g. Ready Meal or 2 portions per pack (item will do). Leave empty to track by weight or volume only."}
					{/forminput}
				</div>
			</div>
			{/if}

			{if $hasRem}
			<div class="qty-panel" data-choice="rem">
				<input type="hidden" name="item" value="REM"{if $hasUnit} disabled="disabled"{/if} />
				<div class="form-group">
					{formlabel label="Remaining stock" for="qty_rem_xkey"}
					{forminput}
						<input type="text" class="form-control input-small" name="xkey" id="qty_rem_xkey" value="{$smarty.request.xkey|default:''|escape}"{if $hasUnit} disabled="disabled"{/if} />
						{if $stockUnit.counted}
							{formhelp note="What is left in the pantry now, as a count of the item, fractions allowed. It is saved as the weight."}
						{else}
							{formhelp note="What is left in the pantry now, in the same unit as the weight or volume (grams or millilitres)."}
						{/if}
					{/forminput}
				</div>
			</div>
			{/if}

			{if !$hasUnit && !$hasRem}
				<p>{tr}Nothing more can be added here: this item already has its weight or volume and its remaining stock. Edit the existing records instead.{/tr}</p>
			{/if}

			<div class="form-group submit">
				<input type="submit" class="btn btn-default" name="fCancel" value="{tr}Cancel{/tr}" />
				{if $hasUnit || $hasRem}<input type="submit" class="btn btn-primary" name="fAddXref" value="{tr}Save{/tr}" />{/if}
			</div>
		{/form}
	</div><!-- end .body -->
</div><!-- end .liberty -->
{/strip}
