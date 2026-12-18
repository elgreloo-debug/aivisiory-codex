<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
foreach([['Дом на море','Скидки на кофе',1],['Автомобиль','Машина',0]] as [$anchor,$title,$expected]){
    $data=['html'=>'<a href="/item">'.$anchor.'</a>','target_titles'=>[['url'=>'https://example.org/item','title'=>$title]]];
    $r=AIVisiory\ServiceWorkbench\Executor::run('internal_links',$data,7,'ru',['url'=>'https://example.org/page']);
    $actual=array_column($r['checks'],null,'code')['E09']['evidence']['common_word_count'];
    if($actual!==$expected)throw new RuntimeException('Review semantic counterexamples again');
    echo "$anchor / $title -> $actual\n";
}
