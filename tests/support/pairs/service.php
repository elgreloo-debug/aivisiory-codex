<?php
declare(strict_types=1);
use AIVisiory\ServiceWorkbench\{Executor,ServiceInputProtocol};

// Build the workbench inputs independently of the implementation under test.
function probeInputs(string $id,int $side,array $args):array {
    $url='https://example.org/page';
    $service='schema';
    $expected=['review_errors'=>$side];
    $product=['@type'=>'Product','name'=>'Tea','image'=>'/tea.jpg','description'=>'Tea'];
    $local=['@type'=>'LocalBusiness','name'=>'Shop'];
    switch($id){
        case 'H13':
            $graph=array_map(fn($p)=>['@type'=>'Product','name'=>$p['description']]+$p,$args[0]);
            foreach($graph as &$item)if(isset($item['image']))$item['image']='/'.$item['image'].'.jpg';
            unset($item);
            break;
        case 'N04': $graph=[$local+['address'=>(object)$args[0]]];break;
        case 'N05': $graph=[$local+['openingHours'=>$args[0]]];break;
        case 'N06': $graph=[$local+['additionalType'=>$args[0]]];break;
        case 'N12': $graph=[$product+['offers'=>['@type'=>'Offer','price'=>12,'priceCurrency'=>$args[0]]]];break;
        case 'G30':
            $graph=[$args[0]];
            $expected=['review_errors'=>2*$side,'profile_faults'=>$side,'value_faults'=>$side,'syntax_faults'=>0];
            break;
        case 'C22':
            $observations=[];
            foreach(['lab'=>$args[0],'field'=>$args[1]] as $kind=>$samples)foreach($samples as $i=>$ms){
                $observations[]=['url'=>$url,'at'=>"2026-01-01T00:00:0{$i}Z",'status'=>200,'response_ms'=>$ms,'sample_kind'=>$kind];
            }
            return ['page_seo',['url'=>$url,'html'=>'<html><body>Tea</body></html>',
                'page_capture'=>compact('url','observations')],
                ['lab_p75_ms'=>$side?null:90,'field_single_ms'=>$side?5:null,'field_p75_ms'=>null]];
        case 'B27':
        case 'J07':
        case 'J08':
            $sets=match($id){'B27'=>$args,'J07'=>[['own'],...$args],'J08'=>[['own'],$args[0]]};
            $pages=[];
            foreach($sets as $i=>$keywords)$pages[]=['url'=>$i?"https://r$i.example/page":$url,'keywords'=>$keywords];
            $expected=match($id){
                'B27'=>['gap_phrases'=>$side?0:1],
                'J07'=>['gap_phrases'=>$side?2:1,'shared_gaps'=>$side?0:1],
                'J08'=>['gap_phrases'=>$side?1:2],
            };
            return [$id==='J08'?'competitor_analysis':'content_gaps',
                ['pages'=>$pages,'start'=>'2026-01-01','end'=>'2026-01-10'],$expected];
        default: throw new LogicException("No service adapter for $id");
    }
    $json=json_encode(['@context'=>'https://schema.org','@graph'=>$graph],JSON_THROW_ON_ERROR);
    $html='<html><head><script type="application/ld+json">'.$json.'</script></head><body>Tea</body></html>';
    return [$service,compact('url','html'),$expected];
}

function probeService(string $id,int $side,array $args):array {
    [$name,$input,$expected]=probeInputs($id,$side,$args);
    $result=Executor::run($name,ServiceInputProtocol::normalize($name,$input),7,'en',['url'=>'https://example.org/page']);
    $check=array_column($result['checks'],null,'code')[$id]??null;
    if(!$check)return ['status'=>'BLOCKED','reason'=>'factor_missing'];
    $evidence=$check['evidence'];
    $actual=[];
    foreach($expected as $field=>$value){
        if(!array_key_exists($field,$evidence)&&$value!==null){
            return ['status'=>'BLOCKED','reason'=>'field_missing','key'=>$field,'state'=>$check['status']];
        }
        $actual[$field]=$evidence[$field]??null;
    }
    $expected['state']=$name==='schema'?($side?'NEEDS_REVIEW':'OBSERVED'):
        ($name==='page_seo'?'OBSERVED':(reset($expected)>0?'NEEDS_REVIEW':'OBSERVED'));
    $actual['state']=$check['status'];
    return ['status'=>$actual===$expected?'PASS':'FAIL','expected'=>$expected,'actual'=>$actual];
}
