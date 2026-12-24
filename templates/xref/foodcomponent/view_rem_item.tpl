{* Row view for a component's Remaining stock (REM). REM is always stored in g/ml; a counted component (its WT/VOL
   record has a "Counted as" note and a portion weight) is shown as a count with the weight beside it, as the pantry
   list shows it. xrefProtected leaves the Edit icon and hides Archive and Delete: the stock record is corrected, never
   archived or removed. *}
{strip}
{assign var=xrefProtected value=true}
{assign var=stockUnit value=$gContent->getStockUnit()}
<td>{$xrefInfo.xref_title|escape}</td>
<td>
	{if $xrefInfo.xkey ne ''}
		{if $stockUnit.counted}
			{($xrefInfo.xkey/$stockUnit.portion)|round:1} ({$xrefInfo.xkey|escape}{$stockUnit.unit})
		{else}
			{$xrefInfo.xkey|escape}{$stockUnit.unit}
		{/if}
	{/if}
</td>
<td>{if $stockUnit.counted}{tr}Counted as{/tr}: {$stockUnit.note|escape}{/if}{if $xrefInfo.xkey_ext ne ''} {$xrefInfo.xkey_ext|escape}{/if}</td>
{include file="bitpackage:liberty/xref/dates_cell.tpl"}
{include file="bitpackage:liberty/xref/action_icons.tpl"}
{/strip}
