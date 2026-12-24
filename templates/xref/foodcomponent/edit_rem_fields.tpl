{* Fields for a component's Remaining stock (REM). REM is stored in g/ml. For a counted component (its WT/VOL record
   has a "Counted as" note and a portion weight) the box takes a count, fractions allowed, and FoodComponent::
   storeXref() saves it as count x portion weight; xkey_shown is the count as displayed, so an untouched box leaves
   the stored weight alone. For any other component the box is the plain weight or volume. Notes (xkey_ext) carries
   the REVIEW marker as before. *}
{strip}
{assign var=xid value=$xid|default:''}
{assign var=stockUnit value=$gContent->getStockUnit()}
<div class="form-group">
	{formlabel label=$xrefInfo.template_title for="`$xid`xkey"}
	{forminput}
		{if $stockUnit.counted}
			{assign var=shownCount value=''}
			{if isset($xrefInfo.xkey_shown)}
				{* the form came back after a refused save: show what was typed, keep the count first shown *}
				{assign var=shownCount value=$xrefInfo.xkey_shown}
				{assign var=boxValue value=$xrefInfo.xkey}
			{else}
				{if $xrefInfo.xkey ne ''}{assign var=shownCount value=($xrefInfo.xkey/$stockUnit.portion)|round:1}{/if}
				{assign var=boxValue value=$shownCount}
			{/if}
			<input type="text" class="form-control input-small" name="xkey" id="{$xid}xkey" value="{$boxValue|escape}" />
			<input type="hidden" name="xkey_shown" value="{$shownCount|escape}" />
			{formhelp note="A count of the item (`$stockUnit.note`), fractions allowed. One is `$stockUnit.portion``$stockUnit.unit`; the stock is saved as the weight."}
		{else}
			<input type="text" class="form-control input-small" name="xkey" id="{$xid}xkey" value="{$xrefInfo.xkey|escape}" />
			{formhelp note="The weight in grams, or volume in millilitres."}
		{/if}
	{/forminput}
</div>

<div class="form-group">
	{formlabel label="Notes" for="`$xid`xkey_ext"}
	{forminput}
		<input type="text" class="form-control input-small" name="xkey_ext" id="{$xid}xkey_ext" value="{$xrefInfo.xkey_ext|escape}" />
	{/forminput}
</div>
{/strip}
