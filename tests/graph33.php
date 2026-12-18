<?php
declare(strict_types=1);
use AIVisiory\ServiceWorkbench\{Executor,View,Pdf};
use AIVisiory\Seo\GraphAdvice;
require_once __DIR__.'/../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/support/Graph33.php';
function verifyGraph33(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
$cases=graph33();
$root=$cases['base']['root'];
$run=fn($input,$lang)=>Executor::run('technical_seo',['site_graph'=>$input],7,$lang,['url'=>$root]);
foreach(['en','ru','ua'] as $lang){
    foreach($cases as $key=>$input){
        $r=$run($input,$lang);
        $checks=array_column($r['checks'],null,'code');
        $expected=match($key){
            'base'=>[6,5,3,3,1,1],'fixed'=>[6,7,4,2,0,0],
            'open'=>[6,6,3,3,null,null],'empty'=>[0,0,0,0,null,null]
        };
        $detail=$r['detail'];
        verifyGraph33(array_values($detail['metrics'])===$expected,"$key metrics");
        $empty=$key==='empty';$fixed=$key==='fixed';
        $unreachable=$empty?[]:array_map(fn($v)=>$root.$v,$fixed?['d','e']:['c','d','e']);
        $depth=$empty?[]:[$root=>0,$root.'a'=>1,$root.'b'=>$fixed?1:2];
        if($fixed)$depth[$root.'c']=2;
        $saved=['id'=>42,'created_at'=>'2026-11-07 12:00:00','result'=>$r];
        $html=html_entity_decode(strip_tags(View::render($saved,$lang)),ENT_QUOTES|ENT_HTML5,'UTF-8');
        $file=tempnam(sys_get_temp_dir(),'graph');
        try{
            file_put_contents($file,Pdf::render($saved,$lang));
            $pdf=shell_exec('pdftotext '.escapeshellarg($file).' -');
        }finally{unlink($file);}
        $compact=fn($v)=>preg_replace('/[\s\p{Z}\x{ad}]+/u','',$v);
        foreach(GraphAdvice::dictionary($lang) as $id=>$texts){
            $c=$checks[$id];$e=$c['evidence'];
            $state=$empty?'NOT_MEASURED':'OBSERVED';
            if(in_array($id,['A19','E06','A30','B20'],true))
                $state=match($key){'open','empty'=>'NOT_MEASURED','base'=>'NEEDS_REVIEW','fixed'=>'OBSERVED'};
            verifyGraph33($c['status']===$state&&$c['source']==='USER_IMPORTED_DATA'&&$e['observed_at']===$input['observed_at']
                &&$e['input_sha256']===hash('sha256',json_encode($input,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_PRESERVE_ZERO_FRACTION)),"$key $id origin");
            if(in_array($id,['A18','E07'],true))verifyGraph33($e['shortest_depth_by_url']===$depth&&$e['unreachable_urls']===$unreachable,$id);
            if(in_array($id,['A19','E06'],true))verifyGraph33($e['zero_inlink_nonroot_urls']===($expected[4]===null?null:($fixed?[]:[$root.'c'])),$id);
            if(in_array($id,['A30','B20'],true))verifyGraph33($e['equal_hash_groups']===($expected[5]===null?null:($fixed?[]:[hash('sha256','b')=>[$root.'b',$root.'c']])),$id);
            if($id==='E10'){
                $rows=$e['link_distribution'];
                verifyGraph33(count($rows)===$expected[0],$id);
                if(!$empty)foreach([''=>[0,$fixed?2:1],'a'=>[1,1],'b'=>[$fixed?2:1,$fixed?1:0],'c'=>[$fixed?1:0,1],'d'=>[1,1],'e'=>[1,1]] as $u=>$pair)
                    verifyGraph33(array_values($rows[$root.$u])===[...$pair,$depth[$root.$u]??null],"$id $u");
            }
            foreach([$html,$pdf] as $output)verifyGraph33(str_contains($output,$id)&&str_contains($compact($output),$compact($texts[$state])),"$key $lang $id output");
        }
        echo "PASS $key $lang graph, seven observations, HTML and PDF\n";
    }
}
foreach(['GRAPH_ORIGIN_MISMATCH','DUPLICATE_GRAPH_PAGE','GRAPH_ROOT_MISSING','GRAPH_SOURCE_MISSING','INVALID_GRAPH_HASH','UNKNOWN_GRAPH_FIELD','INVALID_GRAPH_COMPLETENESS'] as $error){
    $bad=$cases['base'];
    switch($error){
        case 'GRAPH_ORIGIN_MISMATCH':$bad['edges'][0]['to']='https://example.net/';break;
        case 'DUPLICATE_GRAPH_PAGE':$bad['pages'][]=$bad['pages'][0];break;
        case 'GRAPH_ROOT_MISSING':array_shift($bad['pages']);break;
        case 'GRAPH_SOURCE_MISSING':$bad['edges'][0]['from']=$root.'missing';break;
        case 'INVALID_GRAPH_HASH':$bad['pages'][0]['content_sha256']='short';break;
        case 'UNKNOWN_GRAPH_FIELD':$bad['extra']=true;break;
        case 'INVALID_GRAPH_COMPLETENESS':$bad['inventory_complete']='true';break;
    }
    try{$run($bad,'en');throw new RuntimeException($error);}
    catch(InvalidArgumentException $e){verifyGraph33($e->getMessage()===$error,$error);}
}
$partial=array_replace($cases['base'],['inventory_complete'=>false]);
verifyGraph33($run($partial,'en')['detail']['metrics']['zero_inlink_pages']===null,'partial inventory');
echo "PASS malformed graphs, incomplete inventory and origin boundaries\n";
