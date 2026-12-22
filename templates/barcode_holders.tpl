{if !empty($gContent->mBarcodeHolders)}
	<ul class="barcode-holders">
		{foreach $gContent->mBarcodeHolders as $holder}
			<li><a href="{$holder.url|escape}">{$holder.title|escape}</a>: {$holder.shop|escape}{if !empty($holder.price)} {$holder.price|escape}{/if}{if !empty($holder.note)} ({$holder.note|escape}){/if}</li>
		{/foreach}
	</ul>
{/if}
