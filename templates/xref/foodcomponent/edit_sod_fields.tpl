{* Fields for a component's SOD (sodium per 100 g). The UK label gives salt, so either can be entered: salt, when given, is
   converted (salt / 2.5 = sodium) by FoodComponent::sodiumFromForm() and the Sodium box is ignored. *}
{strip}
{assign var=xid value=$xid|default:''}
<div class="form-group">
	{formlabel label="Salt (g)" for="`$xid`sod_salt"}
	{forminput}
		<input type="text" class="form-control input-small" name="sod_salt" id="{$xid}sod_salt" value="" />
		{formhelp note="UK label value. If filled in, this is used and converted (salt / 2.5 = sodium) and the Sodium box is ignored."}
	{/forminput}
</div>

<div class="form-group">
	{formlabel label="Sodium (mg)" for="`$xid`sod_sodium"}
	{forminput}
		<input type="text" class="form-control input-small" name="sod_sodium" id="{$xid}sod_sodium" value="{$xrefInfo.xkey|escape}" />
		{formhelp note="Used only if Salt is left blank."}
	{/forminput}
</div>

<div class="form-group">
	{formlabel label="Notes" for="`$xid`xkey_ext"}
	{forminput}
		<input type="text" class="form-control input-small" name="xkey_ext" id="{$xid}xkey_ext" value="{$xrefInfo.xkey_ext|escape}" />
	{/forminput}
</div>
{/strip}
