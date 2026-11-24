{strip}
<div class="edit food">
	<div class="header">
		<div class="floaticon">
			<a title="{tr}Back to meal{/tr}" href="view_assembly.php?content_id={$gContent->mContentId}">{biticon ipackage="icons" iname="go-previous" iexplain="Back to meal"}</a>
		</div>
		<h1>{tr}Copy{/tr} {$mealLabel|escape} {tr}to another date{/tr}</h1>
	</div>
	<div class="body">
		{formfeedback error=$errors}

		{if $items}
			{form id="copyAssemblyForm"}
				<input type="hidden" name="content_id" value="{$gContent->mContentId}" />
				<div class="form-group">
					{formlabel label="Items to copy"}
					{forminput}
						{foreach $items as $i}
							<div class="checkbox">
								<label>
									<input type="checkbox" name="include[]" value="{$i.xref_id|escape}"{if $i.selected} checked="checked"{/if} />
									{$i.component_title|escape} &mdash; {$i.quantity|escape}{$i.quantity_unit|escape}
								</label>
							</div>
						{/foreach}
						{formhelp note="Untick anything that changes from day to day; add it afterwards by editing the new meal."}
					{/forminput}
				</div>
				<div class="form-group">
					{formlabel label="Date" for="date"}
					{forminput}
						<input type="date" class="form-control input-small" name="date" id="date" value="{$dateValue|escape}" required="required" />
						{formhelp note="Same time of day as this meal, on the date you pick here."}
					{/forminput}
				</div>
				<div class="form-group submit">
					<input type="submit" class="btn btn-primary" name="save" value="{tr}Copy{/tr}" />
				</div>
			{/form}
		{else}
			<p>{tr}This meal has no ingredients to copy.{/tr}</p>
		{/if}
	</div>
</div>
{/strip}
