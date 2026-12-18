<?php
declare(strict_types=1);
use AIVisiory\ServiceWorkbench\{Executor,View,Pdf};
use AIVisiory\Seo\{FactorPresentation,TextOverlap};
require_once __DIR__.'/../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/support/Four33.php';
function fourCheck(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
function fourRun(array $data,string $lang):array{
    return Executor::run(isset($data['html'])?'broken_links':'technical_seo',$data,7,$lang,['url'=>'https://example.org/page']);
}
$cases=four33();
foreach(['en','ru','ua'] as $lang){
    foreach($cases as $key=>$data){
        $r=fourRun($data,$lang);
        $saved=['id'=>45,'created_at'=>'2026-11-07 12:00:00','result'=>$r];
        $html=html_entity_decode(strip_tags(View::render($saved,$lang)),ENT_QUOTES|ENT_HTML5,'UTF-8');
        $path=tempnam(sys_get_temp_dir(),'four');
        try{
            file_put_contents($path,Pdf::render($saved,$lang));
            $pdf=shell_exec('pdftotext '.escapeshellarg($path).' -');
        }finally{unlink($path);}
        $compact=fn($v)=>preg_replace('/[\s\p{Z}\x{ad}]+/u','',$v);
        $checks=array_column($r['checks'],null,'code');
        $expected=match($key){
            'duplicates'=>['A14'=>'NEEDS_REVIEW'],'unique'=>['A14'=>'OBSERVED'],'partial'=>['A14'=>'NOT_MEASURED'],
            'threshold','identical'=>['A30'=>'NEEDS_REVIEW'],'below'=>['A30'=>'OBSERVED'],'short'=>['A30'=>'NOT_MEASURED'],
            'missing'=>['A21'=>'NEEDS_REVIEW','E08'=>'NEEDS_REVIEW'],
            'external'=>['A21'=>'NEEDS_REVIEW','E08'=>'OBSERVED'],
            'unresolved'=>['A21'=>'NOT_MEASURED','E08'=>'NOT_MEASURED'],
            'absent'=>['A21'=>'OBSERVED','E08'=>'NOT_MEASURED'],
            'restored'=>['A21'=>'OBSERVED','E08'=>'OBSERVED']
        };
        foreach($expected as $id=>$status){
            $c=$checks[$id];$e=$c['evidence'];
            fourCheck($c['status']===$status&&$c['source']==='USER_IMPORTED_DATA',"$id $key status");
            $tip=FactorPresentation::check($c,$lang)['recommendation'];
            foreach([$html,$pdf] as $s)fourCheck(str_contains($s,$id)&&str_contains($compact($s),$compact($tip)),"$lang $key $id advice");
            if($id==='A14'){
                fourCheck($e['duplicate_occurrences']===($key==='duplicates'?2:0)&&$e['unique_normalized_urls']===($key==='partial'?1:3),$key);
                if($key==='duplicates')fourCheck($e['examples'][0]['record_numbers']===[1,2,3],$key);
            }elseif($id==='A30'){
                fourCheck(!str_contains(json_encode($r),'word10')&&!str_contains($pdf,'shared_trigrams'),'raw text or label');
                fourCheck($e['similar_pairs']===match($key){'short'=>null,'below'=>0,default=>1},$key);
                if($key==='threshold')fourCheck($e['pair_examples'][0]['similarity_percent']==80&&$e['pair_examples'][0]['shared_trigrams']===20&&$e['pair_examples'][0]['union_trigrams']===25,$key);
                if($key==='identical')fourCheck($e['pair_examples'][0]['similarity_percent']==100,$key);
            }else{
                fourCheck($e['linked_targets']===($id==='E08'?1:2),$key);
                fourCheck($e['observations_sha256']===hash('sha256',json_encode($e['observations'],JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)),$key);
                if($id==='E08')fourCheck($key==='absent'?$e['capture_period']===null&&$e['targets_without_response']===1:$e['capture_period']['end']==='2026-11-06T12:00:00Z',$key);
                fourCheck(!preg_match('/NOT_FOUND|SUPPLIED_OBSERVATION_RANGE|ACCESS_RESTRICTED|SERVER_ERROR/',$pdf),$key);
            }
        }
        echo "PASS $lang $key ".implode(',',array_keys($expected))." HTML PDF\n";
    }
}
$dup=$cases['duplicates'];
$dup['url_inventory']['records']=[['url'=>'https://EXAMPLE.org:443/foo/../a#x'],['url'=>'https://example.org/a']];
fourCheck(fourRun($dup,'en')['detail']['metrics']['observed_duplicate_occurrences']===1,'normalization');
$bad=$cases['missing'];
$bad['link_responses'][1]=$bad['link_responses'][0];
$foreign=$dup;$foreign['url_inventory']['records'][0]['url']='https://other.example/';
foreach([[$bad,'UNLINKED_OR_DUPLICATE_RESPONSE'],[$foreign,'INVENTORY_ORIGIN_MISMATCH']] as [$input,$error]){
    try{fourRun($input,'en');throw new RuntimeException($error);}
    catch(InvalidArgumentException $e){fourCheck($e->getMessage()===$error,$error);}
}
foreach([array_fill(0,33,'x'),[str_repeat('x',8193)],[null]] as $badTexts){
    try{TextOverlap::compare($badTexts);throw new RuntimeException('limit');}
    catch(InvalidArgumentException $e){fourCheck($e->getMessage()==='INVALID_SITE_GRAPH','limit');}
}
$text=implode(' ',array_map(fn($i)=>"Слово$i",range(1,20)));
$many=TextOverlap::compare(array_fill_keys(array_map(fn($i)=>"https://example.org/$i",range(1,32)),$text));
fourCheck($many['similar_pairs']===496&&count($many['pair_examples'])===5&&$many['pairs_truncated'],'32 texts');
fourCheck(TextOverlap::compare(['a'=>$text,'b'=>mb_strtoupper($text).'!'])['similar_pairs']===1,'Unicode');
fourCheck(TextOverlap::compare(['a'=>$text,'b'=>str_repeat('word ',30)])['similar_pairs']===null,'low diversity');
echo "PASS normalization, source restrictions, Unicode, truncation and limits\n";
