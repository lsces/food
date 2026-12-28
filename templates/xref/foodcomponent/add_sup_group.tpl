{* Add form for a component's Supplier tab (liberty_xref_group.template 'sup'): choose the supplier, give its product code, price
   and note. Only the supplier item is offered, not every item of the group, and its fields are the supplier fields file. Posts to
   liberty's add_xref.php (fAddXref), in the add dialog or on a page of its own. $errors and $postedRow come from add_xref.php. *}
{strip}
<div class="edit food">
	{if !$dialog|default:false}
	<div class="header">
		<h1>{tr}Add Supplier{/tr}: {$gContent->getTitle()|escape}</h1>
	</div>
	{/if}

	<div class="body">
		{formfeedback error=$errors}

		{form id="addSupplierForm" ipackage="liberty" ifile="add_xref.php"}
			<input type="hidden" name="content_id" value="{$gContent->mContentId}" />
			<input type="hidden" name="group" value="{$group}" />
			<input type="hidden" name="item" value="SUP" />
			{if $dialog|default:false}<input type="hidden" name="dialog" value="1" />{/if}

			{if $postedRow}
				{xref_item_form content=$gContent item='SUP' template='sup' row=$postedRow xid='sup_'}
			{else}
				{xref_item_form content=$gContent item='SUP' template='sup' xid='sup_'}
			{/if}

			<div class="form-group submit">
				<input type="submit" class="btn btn-default" name="fCancel" value="{tr}Cancel{/tr}" />
				<input type="submit" class="btn btn-primary" name="fAddXref" value="{tr}Save{/tr}" />
			</div>
		{/form}
	</div>
</div>
{/strip}
