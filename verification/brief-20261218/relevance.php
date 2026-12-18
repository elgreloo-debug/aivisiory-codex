<?php
declare(strict_types=1);
require_once 'src/ServiceWorkbench/Store.php';
use AIVisiory\ServiceWorkbench\Executor;
foreach([['Дом на море','Скидки на кофе',[],1],['Автомобиль','Машина',[],1],['Автомобиль','Машина',['Автомобиль'],0],['Купить','Купить кофе',[],0],['Купить','Купить кофе',['Купить кофе'],1]] as [$anchor,$title,$allowed,$expected]){
 $target=['url'=>'https://example.org/shop','title'=>$title];
 if($allowed)$target['approved_labels']=$allowed;
 $data=['html'=>'<main><p><a href="/shop">'.$anchor.'</a></p></main>','target_titles'=>[$target]];
 $result=Executor::run('internal_links',$data,7,'ru',['url'=>'https://example.org/page']);
 $check=array_column($result['checks'],null,'code')['E09'];
 $n=$check['evidence']['review_anchors'];
 if($n!==$expected)throw new RuntimeException('Reassess E09 examples');
 echo $anchor,' / ',$title,' · ',json_encode($allowed,JSON_UNESCAPED_UNICODE),' · ',$check['status'],"\n";
}
