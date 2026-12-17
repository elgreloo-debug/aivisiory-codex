<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/../support/PdfUnicodeText.php';
use AIVisiory\ServiceWorkbench\{Executor,Store,View,Pdf};

$local=($argv[1]??'')==='--render-only';
if(!$local && getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
$f=$local?null:new LargeDatasetFixture();
$n=0;
function adviceCheck(bool $ok,string $why):void{
    global $n;
    if(!$ok)throw new RuntimeException($why);
    $n++;
}
function compactText(string $s):string{return preg_replace('/\s+/u','',$s);}
try{
    foreach(['en','ru','uk','ua'] as $lang)foreach([false,true] as $daily)foreach([false,true] as $imported){
        $data=['_source_context'=>['complete'=>true,'sampled'=>false,'timezone'=>'UTC']];
        if($daily)$data['content_context']=['page_url'=>'https://example.com/article','metric'=>'clicks',
            'unit'=>'count','timezone'=>'UTC','period'=>'day','complete'=>true,'source'=>'USER_DECLARED'];
        if($imported)$data['_input_origin']='USER_IMPORTED';
        $base=null;
        // The first 15 profiles exercise the 60-report cap. Keep the last chain on its own project.
        if($f)$project=$f->projects[(int)($lang==='ua' && $daily && $imported)];
        foreach(['initial'=>[100,80,40],'sampled'=>[100,80,40],'corrected'=>[100,99,98],'repeat'=>[100,80,40]] as $stage=>$values){
            $data['_source_context']['sampled']=$stage==='sampled';
            $data['history']=[];
            foreach($values as $i=>$v)$data['history'][]=['date'=>'2026-01-0'.($i+1),'value'=>$v];
            if($local){
                $saved=['id'=>2,'created_at'=>'2026-01-04 00:00:00','result'=>Executor::run('decline_detection',$data,7,$lang)];
            }else{
                $save=static fn(string $key)=>Store::save($f->db,$f->tenant,$f->user,$project,'decline_detection',$data,$key,$lang);
                $key=bin2hex(random_bytes(16));
                $id=$save($key)['report_id'];
                if($lang==='ua' && $daily && !$imported && $stage==='repeat'){
                    try{
                        $save(bin2hex(random_bytes(16)));
                        throw new LogicException('unexpected 61st save');
                    }catch(RuntimeException $e){
                        adviceCheck($e->getMessage()==='LOCAL_ANALYSIS_RATE_LIMIT','rate limit');
                    }
                    adviceCheck(!$f->db->inTransaction() && Store::page($f->db,$f->tenant,$f->user,$project)['total']===60,'atomic refusal');
                    $retry=$save($key);
                    adviceCheck($retry['replayed'] && $retry['report_id']===$id,'retry at capacity');
                }
                $saved=Store::get($f->db,$f->tenant,$f->user,$project,$id);
                if($base)adviceCheck($id!==(int)$base['id'] && Store::get($f->db,$f->tenant,$f->user,$project,$base['id'])===$base,'immutable source');
            }
            if($stage==='initial')$base=$saved;
            $r=$saved['result'];
            $advice=$r['recommendations'];
            adviceCheck($r['metrics']['alerts']===($stage==='corrected'?0:2),'literal alerts');
            adviceCheck($r['detail']['data_quality']['recommendations_suppressed']===($stage==='sampled'),'quality');
            adviceCheck(count($advice)===(in_array($stage,['initial','repeat'],true)?2:0),'advice count');
            $texts=['html'=>compactText(html_entity_decode(strip_tags(View::render($saved,$lang)),ENT_QUOTES|ENT_HTML5,'UTF-8')),
                'pdf'=>compactText(PdfUnicodeText::extract(Pdf::render($saved,$lang)))];
            $seen=[];
            $texts["pdf"]=preg_replace("~(?:Page|Страница|Сторінка)[0-9]+/[0-9]+AIVisiory\\.com~u","",$texts["pdf"]);
            foreach($base["result"]["recommendations"] as $rec){
                $e=$rec['evidence']['observations'];
                $i=array_search($e["date"],["2026-01-02","2026-01-03"],true);
                adviceCheck($i!==false && !isset($seen[$i]),"unique date");
                $seen[$i]=true;
                $a='2026-01-0'.($i+1);
                $b='2026-01-0'.($i+2);
                adviceCheck($e['previous_date']===$a && $e['date']===$b && $e['previous']==[100,80][$i] &&
                    $e['current']==[80,40][$i] && $e['change_percent']==[-20,-50][$i],'literal evidence');
                adviceCheck($rec['data_source']===($imported?'USER_IMPORTED':'USER_SUPPLIED_DATA') &&
                    $rec['business_impact']['status']==='NOT_ESTIMATED','origin and impact');
                if($stage==='repeat')adviceCheck(in_array($e,array_column(array_column($advice,'evidence'),'observations'),true),'same observations');
                foreach($rec['implementation_steps'] as $step){
                    foreach($texts as $text)adviceCheck(str_contains($text,compactText($step))===($advice!==[]),'implementation step');
                }
                foreach(['problem','recommended_fix','verification_method'] as $field){
                    adviceCheck(str_contains($rec[$field],$a) && str_contains($rec[$field],$b),'dated guidance');
                    foreach($texts as $surface=>$text){
                        $expected=$rec[$field];
                        if($daily && $field==='problem' && $surface==='pdf'){
                            // The report prints shared page context once above all observations.
                            [$header,$expected]=explode(' — ',$expected,2);
                            foreach(explode(' · ',$header) as $fragment)
                                adviceCheck(str_contains($text,compactText($fragment)),'shared PDF context');
                        }
                        adviceCheck(str_contains($text,compactText($expected))===($advice!==[]),"$lang $stage $surface $field");
                    }
                }
            }
        }
    }
    echo json_encode(['status'=>'PASS','checks'=>$n,'profiles'=>16,'render_only'=>$local]).PHP_EOL;
}finally{
    if($f){
        $f->db->prepare('DELETE FROM service_runs WHERE tenant_id=?')->execute([$f->tenant]);
        $f->cleanup();
    }
}
