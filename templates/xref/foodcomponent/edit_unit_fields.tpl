{* Fields for a component's WT (weight) or VOL (volume) record: the amount in one pantry unit, and the optional
   "Counted as" note. Each value in its own box, labelled for what it is:
     Weight/Volume per unit (xkey)  - grams or millilitres in ONE unit (a pack, a tin, an item); a count is
                                      converted to this
     Counted as (xkey_ext)          - when filled in, the component is counted in whole units (pantry list, receipts,
                                      meals) and this is the label for one ("Ready Meal", "2 portions per pack");
                                      `item` is the plain placeholder. Empty = tracked by weight/volume only.
   The record's free-text `data` is not shown or touched. *}
{strip}
{assign var=xid value=$xid|default:''}
{if $xrefInfo.xref_id|default:''}
<div class="form-group">
	{formlabel label="Measured by"}
	{forminput}
		<label class="radio-inline"><input type="radio" name="measured_as" value="WT"{if $xrefInfo.item eq 'WT'} checked="checked"{/if} /> {tr}Weight (g){/tr}</label>
		<label class="radio-inline"><input type="radio" name="measured_as" value="VOL"{if $xrefInfo.item eq 'VOL'} checked="checked"{/if} /> {tr}Volume (ml){/tr}</label>
		{formhelp note="Changing this replaces the stored record with the other kind; the old one goes to History."}
	{/forminput}
</div>
{/if}
<div class="form-group">
	{formlabel label=$xrefInfo.template_title for="`$xid`xkey"}
	{forminput}
		<input type="text" class="form-control input-small" name="xkey" id="{$xid}xkey" value="{$xrefInfo.xkey|escape}" />
		{formhelp note="The amount in one pantry unit - one pack, tin or item. A count is converted to this."}
	{/forminput}
</div>

<div class="form-group">
	{formlabel label="Counted as" for="`$xid`xkey_ext"}
	{forminput}
		<input type="text" class="form-control" name="xkey_ext" id="{$xid}xkey_ext" value="{$xrefInfo.xkey_ext|escape}" />
		{formhelp note="Fill in to count this item in whole units rather than g/ml, e.g. Ready Meal or 2 portions per pack (item will do). Leave empty to track by weight or volume only."}
	{/forminput}
</div>
{/strip}
