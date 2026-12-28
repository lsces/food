{strip}
<div class="listing food">
	<header>
		<div class="floaticon hidden-print">
			<form class="minifind" action="{$smarty.const.FOOD_PKG_URL}list_pantry.php" method="get">
				<div class="form-inline">
					<div class="form-group" style="position:relative">
						<input class="form-control input-sm" type="text" name="find" id="find" autocomplete="off" placeholder="{tr}Pantry{/tr}" value="{$find|escape}" />
						<ul id="comp_dropdown" class="dropdown-menu"
							style="display:none;position:absolute;width:390px;z-index:1000;max-height:220px;overflow-y:auto"></ul>
					</div>
					<div class="form-group">
						<select class="form-control input-sm" name="sup" id="sup" onchange="this.form.submit()">
							<option value="">{tr}Any shop{/tr}</option>
							{foreach $shops as $shop}
								<option value="{$shop.content_id}"{if $selectedShop eq $shop.content_id} selected="selected"{/if}>{$shop.title|escape}</option>
							{/foreach}
						</select>
					</div>
					<button type="submit" class="btn btn-default btn-sm">{tr}Search{/tr}</button>
					{if $editRequested}<input type="hidden" name="edit" value="y" />{/if}
					{if $canEditMode}<button type="submit" class="btn btn-default btn-sm" name="edit" value="{if $editRequested}{else}y{/if}">{if $editRequested}{tr}Exit Edit{/tr}{else}{tr}Edit{/tr}{/if}</button>{/if}
				</div>
			</form>
		</div>
		<h1>{tr}Pantry{/tr}</h1>
	</header>

	<section class="body">
		<table class="table table-striped table-hover">
			<thead>
				<tr>
					<th>{tr}Food Item{/tr}</th>
					<th>{tr}In stock{/tr}</th>
					<th>{tr}Note{/tr}</th>
					{if $editMode}<th>{tr}Action{/tr}</th>{/if}
				</tr>
			</thead>
			<tbody>
				{foreach from=$pantryList item=p}
					<tr>
						<td><a href="{$p.display_url|escape}">{$p.title|escape}</a>{if $p.supplier_title} [{$p.supplier_title|escape}]{/if}</td>
						{if $editMode}
						<td class="text-nowrap">
							{form class="form-inline" action="{$smarty.server.REQUEST_URI|escape}" data-inline-save="1"}
								<input type="hidden" name="save_qty" value="{$p.content_id}" />
								<input type="text" inputmode="decimal" class="input-sm" size="6" name="qty" value="{$p.display_quantity|escape}" pattern="[0-9]+([.][0-9]+)?" required="required" />{$p.display_unit|escape}
								<button type="submit" class="btn btn-link btn-xs" title="{tr}Save quantity{/tr}">{biticon ipackage="icons" iname="document-save" iexplain="Save quantity"}</button>
							{/form}
						</td>
						{else}
						<td>{$p.display_quantity|escape}{$p.display_unit|escape}</td>
						{/if}
						<td>{$p.note|escape}</td>
						{if $editMode}
						<td>
							{form class="form-inline" action="{$smarty.server.REQUEST_URI|escape}"}
								<input type="hidden" name="clear_rem" value="{$p.content_id}" />
								<button type="submit" class="btn btn-link btn-xs" title="{tr}Clear from pantry{/tr}" onclick="return confirm('{tr}Clear this item from the pantry? Use this for stock that was used but never recorded.{/tr}');">{biticon ipackage="icons" iname="edit-clear" iexplain="Clear from pantry"}</button>
							{/form}
						</td>
						{/if}
					</tr>
				{foreachelse}
					<tr><td colspan="4" class="norecords">{tr}Nothing currently tracked as in stock.{/tr}</td></tr>
				{/foreach}
			</tbody>
		</table>

		{pagination find=$find|default:'' sup=$selectedShop|default:''}
	</section>
</div>
{/strip}
<script>
(function($) {
	// Same look-ahead as list_components.tpl (lookup_component.php, here limited to items with stock remaining): a click goes to the item.
	var timer;
	var seq = 0;
	var $input = $('#find');
	var $dd    = $('#comp_dropdown');

	$input.on('input', function() {
		var q = $(this).val();
		clearTimeout(timer);
		$dd.hide().empty();
		if (q.length < 2) return;
		var reqId = ++seq;
		timer = setTimeout(function() {
			var shopId = $('#sup').val();
			$.getJSON('{$smarty.const.FOOD_PKG_URL}includes/lookup_component.php', {ldelim}q: q, shop: shopId, pantry: 1{rdelim}, function(data) {
				if (reqId !== seq) return; // a newer request has since superseded this one
				$dd.empty();
				if (!data.length) return;
				$.each(data, function(i, row) {
					var label = row.supplier ? row.title + ' [' + row.supplier + ']' : row.title;
					$dd.append($('<li>').append(
						$('<a>').attr('href', row.display_url).text(label)
					));
				});
				$dd.show();
			});
		}, 250);
	});

	// mousedown, not click: mousedown fires before the input's blur, so
	// preventDefault here stops focus (and the dropdown-hiding blur handler
	// below) from ever landing on the anchor first — same reasoning as
	// edit_movement.tpl/add_assembly_item.tpl's own mousedown handlers, just
	// navigating here instead of filling a field.
	$(document).on('mousedown', '#comp_dropdown a', function(e) {
		e.preventDefault();
		window.location = $(this).attr('href');
	});

	$input.on('blur', function() { setTimeout(function() { $dd.hide(); }, 150); });

	$input.on('keydown', function(e) {
		if (!$dd.is(':visible')) return;
		var $links = $dd.find('a'), idx = $links.index($dd.find('li.active a'));
		if (e.key === 'ArrowDown') { e.preventDefault(); $links.parent().removeClass('active'); $links.eq(idx + 1 < $links.length ? idx + 1 : 0).parent().addClass('active'); }
		else if (e.key === 'ArrowUp') { e.preventDefault(); $links.parent().removeClass('active'); $links.eq(idx > 0 ? idx - 1 : $links.length - 1).parent().addClass('active'); }
		else if (e.key === 'Enter') { var $a = $dd.find('li.active a'); if ($a.length) { e.preventDefault(); window.location = $a.attr('href'); } }
		else if (e.key === 'Escape') { $dd.hide(); }
	});
}(jQuery));
</script>
