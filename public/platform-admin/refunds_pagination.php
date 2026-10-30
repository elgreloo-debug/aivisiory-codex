<?php
// View partial. Direct HTTP requests cannot disclose data or invoke queries.
if(!isset($paging,$pageKey,$navLabel,$link,$e,$ui)){http_response_code(404);exit;}
?>
<nav aria-label="<?=$e($navLabel)?>" class="refund-pagination"><p><?=$e($ui[9])?> <?=$e($paging['page'])?> / <?=$e($paging['pages'])?> · <?=$e($paging['total'])?></p><?php if($paging['page']>1):?><a rel="prev" href="<?=$e($link([$pageKey=>$paging['page']-1]))?>"><?=$e($ui[7])?></a><?php endif;?> <?php if($paging['page']<$paging['pages']):?><a rel="next" href="<?=$e($link([$pageKey=>$paging['page']+1]))?>"><?=$e($ui[8])?></a><?php endif;?></nav>
