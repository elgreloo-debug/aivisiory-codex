<?php
// View partial. Direct HTTP requests cannot disclose data or invoke queries.
if(!isset($paging,$pageKey,$navLabel,$link,$e,$ui)){http_response_code(404);exit;}
$prefix=$pageKey==='audit_page'?'audit_':'';
$first=$paging['offset'];
$end=$first+count($paging['items']);
$prev=$first>0?$link([
    $pageKey=>max(1,$paging['page']-1),
    $prefix.'before_id'=>$paging['items'][0]['id'],
    $prefix.'after_id'=>null,
]):null;
$next=$end<$paging['total']?$link([
    $pageKey=>min($paging['pages'],$paging['page']+1),
    $prefix.'before_id'=>null,
    $prefix.'after_id'=>$paging['items'][array_key_last($paging['items'])]['id'],
]):null;
?>
<nav aria-label="<?=$e($navLabel)?>" class="refund-pagination">
<p><?=$e($ui[$prefix===''?14:15])?> <?=$e($end?$first+1:0)?>–<?=$e($end)?> / <?=$e($paging['total'])?></p>
<?php if($prev!==null):?><a rel="prev" href="<?=$e($prev)?>"><?=$e($ui[7])?></a><?php endif;?>
<?php if($next!==null):?><a rel="next" href="<?=$e($next)?>"><?=$e($ui[8])?></a><?php endif;?>
</nav>
