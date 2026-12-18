<?php
declare(strict_types=1);
use AIVisiory\ServiceWorkbench\{Executor,View,ServiceInputProtocol};
require_once __DIR__.'/../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/support/ServiceCases32.php';
$cases=cases32();
foreach(['en','ru','ua'] as $lang){
    $ctx=['url'=>'https://example.org/page'];
    $ctx['report']=['id'=>1,'created_at'=>'2026-10-26 10:00:00','result'=>Executor::run('page_seo',$cases['page_seo/base'],7,$lang,$ctx)];
    $ctx['records']=[['id'=>1,'service_id'=>'page_seo']];
    foreach($cases as $name=>$data){
        $id=explode('/',$name)[0];
        $r=Executor::run($id,ServiceInputProtocol::normalize($id,$data),7,$lang,$ctx);
        if($r['service']!==$id||$r['status']!=='PARTIAL'||$r['project_id']!==7)throw new RuntimeException("$name identity");
        $html=View::render(['id'=>2,'created_at'=>'2026-10-26 10:00:00','result'=>$r],$lang);
        if(trim(strip_tags($html))==='')throw new RuntimeException("$name empty view");
        foreach($r['recommendations'] as $rec){
            if(!isset($rec['recommendation_id'],$rec['evidence'],$rec['verification_method'])||$rec['project_id']!==7)throw new RuntimeException("$name recommendation");
        }
        echo "PASS $lang $name\n";
    }
}
