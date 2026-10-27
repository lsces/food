{* Row view for a component's WT/VOL record: the amount with its unit, and the "Counted as" note. *}
{strip}
<td>{$xrefInfo.xref_title|escape}</td>
<td>{if $xrefInfo.xkey ne ''}{$xrefInfo.xkey|escape} {if $xrefInfo.item eq 'WT'}g{elseif $xrefInfo.item eq 'VOL'}ml{/if}{/if}</td>
<td>{if $xrefInfo.xkey_ext ne ''}{tr}Counted as{/tr}: {$xrefInfo.xkey_ext|escape}{/if}</td>
{include file="bitpackage:liberty/xref/dates_cell.tpl"}
{include file="bitpackage:liberty/xref/action_icons.tpl"}
{/strip}
