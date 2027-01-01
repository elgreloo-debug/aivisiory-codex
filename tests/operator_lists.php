<?php
declare(strict_types=1);
use AIVisiory\Finance\OperatorWalletQuery as Query;
use AIVisiory\Platform\{OperatorList,SupportQueue};
require_once __DIR__.'/../src/Platform/OperatorList.php';
require_once __DIR__.'/../src/Platform/SupportQueue.php';
require_once __DIR__.'/../src/Finance/OperatorWalletQuery.php';

function operatorCheck(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);}
foreach(['0'=>'0.00','9'=>'0.09','125'=>'1.25','-3'=>'-0.03','18446744073709551615'=>'184467440737095516.15'] as $cents=>$label)
 operatorCheck(OperatorList::money($cents)===$label.' USD','exact cents');
foreach([['sort'=>[]],['audit_sort'=>'email'],['audit_order'=>'asc;'],['sort'=>'id DESC'],['sort'=>'charged','after_id'=>'3'],
 ['audit_before_id'=>1,'audit_sort'=>'amount']] as $input){
 try{Query::filters($input);throw new RuntimeException('invalid filter accepted');}catch(InvalidArgumentException){}
}
foreach([['sort'=>'id;'],['sort'=>[]],['sort'=>'subject','prev'=>'["4"]']] as $input){
 try{new SupportQueue($input);throw new RuntimeException('invalid sort accepted');}catch(InvalidArgumentException){}
}
foreach(['ru'=>'Показать ещё','uk'=>'Показати ще','en'=>'Show more'] as $lang=>$more){
 foreach(['audit','refunds','support'] as $kind){
  $p=$kind==='audit'?'audit_':'';
  $params=['lang'=>$lang,$p.'q'=>'"><img src=x>',$p.'order'=>'asc',$p.'page'=>2];
  $data=['offset'=>20,'page'=>2,'items'=>[['id'=>7]],'total'=>61,'through'=>77];
  $view=OperatorList::walletPage($data,$params,$kind==='audit');
  operatorCheck($view['next'][$p.'after_id']===7&&$view['prev'][$p.'before_id']===7,'ID cursors');
  $query=$params+[$p.'sort'=>'amount'];
  $view=OperatorList::walletPage($data,$query,$kind==='audit');
  operatorCheck(!isset($view['next'][$p.'after_id'])&&$view['next'][$p.'page']===3,'non-ID traversal');
  $args=[$kind,$lang,$view,['caption'=>'label','nav'=>'nav','empty'=>'empty'],['amount'=>'Amount','link'=>'Manage'],static fn()=>'<td>demo</td>'];
  $full=OperatorList::render(...[...$args,false]);
  $partial=OperatorList::render(...[...$args,true]);
  operatorCheck(!str_contains($full,'<img')&&str_contains($full,$partial)&&str_contains($partial,$more),'localized result');
  operatorCheck(!str_contains($partial,'<form')&&!str_contains($partial,'<script')&&substr_count($partial,'data-grid-sort=')===1,'pure fragment');
 }
}
echo "PASS platform lists, exact integer money, safe filters, cursor compatibility and three locales\n";
