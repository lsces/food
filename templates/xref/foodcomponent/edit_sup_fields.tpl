{* Fields for a food SUP row on foodcomponent: what the generic add and edit pages (liberty add_xref.tpl and edit_xref_page.tpl, also the dialog)
   show inside their form: the supplier picker, product code (the barcode), price, note. A barcode already held by another
   component is listed above them. $xid, when given, prefixes the element ids. *}
{strip}
{assign var=xid value=$xid|default:''}
{include file="bitpackage:food/barcode_holders.tpl"}
{include file="bitpackage:liberty/xref/edit_link_picker_inc.tpl"}

<div class="form-group">
	{formlabel label="Product Code" for="`$xid`xkey"}
	{forminput}
		<input type="text" class="form-control input-small" name="xkey" id="{$xid}xkey" value="{$xrefInfo.xkey|escape}" />
	{/forminput}
</div>

<div class="form-group">
	{formlabel label="Price" for="`$xid`xkey_ext"}
	{forminput}
		<input type="text" class="form-control input-small" name="xkey_ext" id="{$xid}xkey_ext" value="{$xrefInfo.xkey_ext|escape}" />
	{/forminput}
</div>

<div class="form-group">
	{formlabel label="Note" for="`$xid`edit"}
	{forminput}
		<input type="text" class="form-control" name="edit" id="{$xid}edit" value="{$xrefInfo.data|escape}" />
	{/forminput}
</div>
{/strip}
