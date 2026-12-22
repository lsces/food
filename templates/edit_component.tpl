{strip}
<div class="edit food">
	<header>
		{if $gContent->isValid()}
			<div class="floaticon">
				<a title="{tr}Back to food item{/tr}" href="view_component.php?content_id={$gContent->mContentId}">{biticon ipackage="icons" iname="go-previous" iexplain="Back to food item"}</a>
				{if $gContent->hasExpungePermission()}
					<a title="{tr}Delete Food Item{/tr}" href="{$smarty.const.FOOD_PKG_URL}edit_component.php?content_id={$gContent->mContentId}&amp;delete=1" onclick="return confirm('{tr}Are you sure you want to delete this food item, with its suppliers, nutrition and stock? Only an item no meal or receipt uses can be deleted.{/tr}')">{biticon ipackage="icons" iname="user-trash" iexplain="Delete Food Item"}</a>
				{/if}
				{if $gContent->isFlaggedForReview()}
					<a title="{tr}Mark review done{/tr}" href="edit_component.php?content_id={$gContent->mContentId}&amp;clear_review=1">{biticon ipackage="icons" iname="dialog-ok-apply" iexplain="Mark review done"}</a>
				{/if}
			</div>
		{/if}
		<h1>{tr}Edit Food Item{/tr}{if $gContent->isValid()}: {$gContent->getTitle()|escape}{/if}</h1>
	</header>
	<div class="body">
		{formfeedback error=$errors}
		{form id="editComponentForm"}
			<input type="hidden" name="content_id" value="{$gContent->mContentId|escape}" />

			<div class="form-group">
				{formlabel label="Title" for="title"}
				{forminput}
					<input type="text" class="form-control" name="title" id="title" value="{$gContent->getTitle()|escape}"{if !$gContent->isValid()} autocomplete="off"{/if} />
					{if !$gContent->isValid()}
						<div id="similar_items" hidden>
							<strong>{tr}Already in the list:{/tr}</strong>
							<ul class="list-unstyled"></ul>
						</div>
					{/if}
				{/forminput}
			</div>

			<div class="form-group">
				{formlabel label="Notes" for="component-notes"}
				{forminput}
					<textarea name="edit" class="form-control" id="component-notes" rows="4">{$gContent->mInfo.data|escape}</textarea>
				{/forminput}
			</div>

			<div class="form-group submit">
				<input type="submit" class="btn btn-primary" name="save" value="{tr}Save details{/tr}" />
			</div>
		{/form}

		{if $gXrefInfo && $gXrefInfo->mGroups}
			{jstabs}
				{foreach $gXrefInfo->mGroups as $group}
					{include file=$gContent->getXrefListTemplate($group->mTemplate) xrefGroup=$group allow_edit=true allow_add=true}
				{/foreach}
			{/jstabs}
		{/if}

		{if $gContent->isValid() && $gContent->hasExpungePermission()}
			<fieldset class="merge-duplicate">
				<legend>{tr}Merge duplicate{/tr}</legend>
				{form id="mergeComponentForm"}
					<input type="hidden" name="content_id" value="{$gContent->mContentId}" />
					<div class="form-inline">
						<div class="form-group">
							{formlabel label="Merge into content_id" for="merge_target_id"}
							{forminput}
								<input type="text" class="form-control input-small" name="merge_target_id" id="merge_target_id" placeholder="{tr}e.g. 97{/tr}" />
							{/forminput}
						</div>
						<button type="submit" class="btn btn-danger" name="fMerge" value="1">{tr}Merge and delete this{/tr}</button>
					</div>
					{formhelp note="Repoints every reference to THIS food item (meals, receipts) onto the target, then permanently deletes this one. Enter the good copy's content_id — no search yet, check its URL/edit page for the number."}
				{/form}
			</fieldset>
		{/if}
	</div>
</div>
{/strip}
{if !$gContent->isValid()}
<script>
(function($) {
	// A new item: the same lookup_component.php search as the list page, shown as plain links under the title, so an
	// item that is already there (a different pack, a near spelling) is seen before a second one is created.
	var timer, seq = 0;
	var $input = $('#title');
	var $box   = $('#similar_items');
	var $list  = $box.find('ul');
	function show(q) {
		var reqId = ++seq;
		$.getJSON('{$smarty.const.FOOD_PKG_URL}includes/lookup_component.php', {ldelim}q: q{rdelim}, function(data) {
			if (reqId !== seq) return;
			$list.empty();
			$.each(data, function(i, row) {
				$list.append($('<li>').append($('<a>').attr('href', row.display_url).text(row.supplier ? row.title + ' [' + row.supplier + ']' : row.title)));
			});
			$box.prop('hidden', !data.length);
		});
	}
	$input.on('input', function() {
		var q = $(this).val();
		clearTimeout(timer);
		if (q.length < 3) { $box.prop('hidden', true); return; }
		timer = setTimeout(function() { show(q); }, 250);
	});
	if ($input.val().length >= 3) { show($input.val()); }
}(jQuery));
</script>
{/if}

