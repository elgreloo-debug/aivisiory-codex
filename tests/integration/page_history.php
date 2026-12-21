<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/ServiceWorkbench/SavedMetricComparison.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/../../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../support/PdfUnicodeText.php';
require_once __DIR__."/../support/SavedScopeCases.php";
use AIVisiory\ServiceWorkbench\{SavedDatasetScope,Store,SavedMetricComparison as History,View,Pdf};
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
function verifyPage(bool $pass,string $message):void{
    if(!$pass)throw new RuntimeException($message);
}
$f=new LargeDatasetFixture();
$db=$f->db;
$project=$f->projects[0];
$u='https://large.example/page';
$cases=json_decode(str_replace('example.org','large.example',file_get_contents(__DIR__.'/../fixtures/service_inputs_v276.json')),true,512,JSON_THROW_ON_ERROR);
$browser=in_array('--browser',$argv,true);
$checked=0;
$scopeRefusals=0;
try {
    if($browser){
        require_once __DIR__.'/../../src/Security.php';
        session_start(\AIVisiory\Security\Security::sessionOptions(false));
        $_SESSION=['tenant_id'=>$f->tenant,'user_id'=>$f->user,'credentials_version'=>1,'csrf'=>bin2hex(random_bytes(32)),
            'authenticated_at'=>time(),'last_seen_at'=>time()];
        echo json_encode([session_id(),$project],JSON_THROW_ON_ERROR),"\n";
        session_write_close();
    }
    $db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')
        ->execute([$f->tenant,$project,$u,hash('sha256',$u,true)]);
    $urlId=(int)$db->lastInsertId();
    foreach([...History::PAGE_SERVICES,...SavedDatasetScope::SERVICES] as $service){
        $page=in_array($service,History::PAGE_SERVICES,true);
        $bind=$page||in_array($service,SavedDatasetScope::PAGE_BOUND,true);
        $data=$cases['inputs'][$service];
        if($service==='cannibalization'){
            $data['_source_context']=['property'=>'sc-domain:large.example','timezone'=>'UTC','filters'=>[],'complete'=>true,'sampled'=>false];
            foreach($data['rows'] as $i=>$row)$data['rows'][$i]+=['country'=>'USA','device'=>'desktop'];
        }
        $save=fn($input)=>Store::save($db,$f->tenant,$f->user,$project,$service,$input,bin2hex(random_bytes(16)),'en',$bind?$urlId:null)['report_id'];
        $a=$save($data);
        if(!$page)$data=SavedScopeCases::next($service,$data);
        else $data['html']=str_replace('</body>','<p>More content</p><img src="y"></body>',$data['html']);
        $b=$save($data);
        verifyPage($a!==$b,$service.' separate runs');
        $read=fn($id)=>Store::get($db,$f->tenant,$f->user,$project,$id)['result'];
        $before=$read($a);
        $after=$read($b);
        $cmp=History::get($db,$f->tenant,$f->user,$project,$a,$b);
        verifyPage($cmp['status']==='COMPARABLE'&&$cmp['total_groups']>0,$service.' '.json_encode($cmp['reason']));
        if(!$page){
            $x=$before;
            $y=$after;
            if($bind)$x['url']=$y['url']=$u;
            $scopeRefusals+=SavedScopeCases::check($x,$y);
        }
        foreach(['url'=>$u.'-other','version'=>'future','project_id'=>$f->projects[1]] as $field=>$value){
            $bad=History::compare($page?$before:$x,[$field=>$value]+($page?$after:$y));
            verifyPage($bad['status']==='INCOMPARABLE'&&!$bad['groups']&&in_array($field,$bad['mismatched_fields'],true),$field);
        }
        if($page)foreach([null,'','invalid'] as $url){
            try{
                History::compare($before,['url'=>$url]+$after);
                throw new RuntimeException('missing page identity accepted');
            }catch(InvalidArgumentException $e){
                verifyPage($e->getMessage()==='INVALID_REPORT_IDENTITY','page identity');
            }
        }
        if(in_array($service,['pagespeed','mobile','search_intent','ai_page_analysis'],true)){
            $missing=History::compare(['url'=>null]+$x,['url'=>null]+$y);
            verifyPage($missing['status']==='INCOMPARABLE'&&!$missing['groups']&&$missing['reason']==='MISSING_SOURCE_CONTEXT','URL required');
            ++$scopeRefusals;
        }
        if(in_array($service,['search_intent','ai_page_analysis'],true)){
            $x['detail']['facts']['f2']=$y['detail']['facts']['f2']='Additional evidence';
            $y['detail']['facts']=array_reverse($y['detail']['facts'],true);
            verifyPage(History::compare($x,$y)['status']==='COMPARABLE','fact ordering');
            $change=$cmp['groups'][0]['change'];
            verifyPage($change['before']===1&&$change['after']===2,'AI suggestion count');
        }
        if($service==='rank_tracking'){
            verifyPage($cmp['rank_summary']===['up'=>1,'down'=>0,'same'=>0,'single'=>[8,4]],'single position');
            $ranks=function(array $positions)use($cases,$save){
                $input=$cases['inputs']['rank_tracking'];
                $input['rows']=[];
                foreach($positions as $path=>$entries)foreach($entries as $rank)
                    $input['rows'][]=['url'=>'https://large.example/'.$path,'position'=>$rank];
                return $save($input);
            };
            $old=$ranks(['a'=>[9,5],'b'=>[2],'c'=>[3]]);
            $new=$ranks(['b'=>[4],'c'=>[3],'a'=>[1,10]]);
            $multi=History::get($db,$f->tenant,$f->user,$project,$old,$new);
            verifyPage(($multi['rank_summary']??null)===['up'=>1,'down'=>1,'same'=>1],'best per URL');
        }
        if($service==='cannibalization'){
            $changes=array_column($cmp['groups'],'change','metric');
            verifyPage($changes['overlap_contexts']['before']===1&&$changes['overlap_contexts']['after']===0,'separate dates');
            $reversed=$y;
            $pages=&$reversed['detail']['query_page_summaries'][0]['pages'];
            $pages=array_reverse($pages);
            unset($pages);
            verifyPage(History::compare($x,$reversed)['status']==='COMPARABLE','page order');
            foreach(['property','device','country','sampled','missing','url','counts','flag','date','repeat','outside','mixed','wrong_period'] as $mutation){
                $bad=$x;
                switch($mutation){
                    case 'property':case 'sampled':case 'missing':case 'device':case 'country':
                        foreach($bad['metric_provenance'] as &$prov){
                            if($mutation==='missing')unset($prov['sample_scope']['source_context']);
                            elseif($mutation==='property')$prov['sample_scope']['source_context']['property']='sc-domain:other.example';
                            elseif($mutation==='sampled')$prov['sample_scope']['source_context']['sampled']=true;
                            else $prov['sample_scope'][$mutation]=['other'];
                        }
                        unset($prov);
                        break;
                    case 'url':$bad['detail']['query_page_summaries'][0]['pages'][0]['url']='https://large.example/x';break;
                    case 'counts':$bad['metrics']['overlap_contexts']=42;break;
                    case 'flag':$bad['detail']['query_page_summaries'][0]['same_context_overlap']=false;break;
                    case 'date':$bad['detail']['overlaps'][0]['date']='2026-10-22';break;
                    case 'outside':
                        $bad['detail']['overlaps'][0]['date']='2026-10-31';
                        foreach($bad['detail']['overlaps'][0]['pages'] as &$entry)$entry['date']='2026-10-31';
                        unset($entry);
                        break;
                    case 'mixed':$bad['metric_provenance']['overlap_contexts']['sample_scope']['country']=['other'];break;
                    case 'wrong_period':$bad['detail']['period']['start']='2026-10-03';break;
                    case 'repeat':$bad['detail']['overlaps'][]=$bad['detail']['overlaps'][0];break;
                }
                $blocked=History::compare($bad,$y);
                verifyPage($blocked['status']==='INCOMPARABLE'&&!array_filter(array_column($blocked['groups'],'change')),'unexpected comparison '.$mutation);
                ++$scopeRefusals;
            }
        }
        $metric=match($service){
            'pagespeed'=>'lcp_ms','mobile'=>'horizontal_overflow',default=>$cmp['groups'][0]['metric']
        };
        $one=History::get($db,$f->tenant,$f->user,$project,$a,$b,['metric'=>$metric]);
        verifyPage($one['total_groups']===1&&$one['groups'][0]['metric']===$metric,'exact filter');
        $empty=History::get($db,$f->tenant,$f->user,$project,$a,$b,['metric'=>'missing']);
        verifyPage(!isset($empty['rank_summary'])&&$empty['reason']==='NO_MATCHING_METRICS'&&!$empty['groups'],'empty filter');
        if($browser){
            echo json_encode([$service,$a,$b,$metric,$bind],JSON_THROW_ON_ERROR),"\n";
            if(fgets(STDIN)!=="next\n")throw new RuntimeException('Browser interrupted');
        }
        foreach(['en','ru','ua','uk'] as $lang){
            $record=History::record($cmp,$project,$lang);
            $flat=$record['result']['detail']['metric_comparison'];
            if($service==='cannibalization'){
                foreach($flat['changes'] as $change){
                    [$name,$key]=explode(' [',$change['metric'],2);
                    verifyPage($name!==rtrim($key,']'),'missing translation '.$lang);
                }
            }
            $html=html_entity_decode(strip_tags(View::render($record,$lang)),ENT_QUOTES,'UTF-8');
            $pdf=PdfUnicodeText::extract(Pdf::render($record,$lang));
            foreach([$html,$pdf] as $text){
                $normalize=fn($s)=>preg_replace('/\s+/u','',$s);
                foreach([$bind?$u:$service,$flat['status'],...$flat['limitations']] as $label)
                    verifyPage(str_contains($normalize($text),$normalize($label)),$service.' '.$lang.' '.$label);
                foreach($flat['changes'] as $row){
                    $label=$row['metric'].' · '.json_encode($row['before'],JSON_THROW_ON_ERROR).' → '.json_encode($row['after'],JSON_THROW_ON_ERROR).' '.$row['unit'];
                    verifyPage(str_contains($normalize($text),$normalize($label)),$service.' '.$lang.' '.$label);
                }
                if(in_array($service,['search_intent','ai_page_analysis'],true))
                    foreach([$after['detail']['facts']['f1'],$after['detail']['suggestions'][1]['suggested_content']] as $private)
                        verifyPage(!str_contains($normalize($text),$normalize($private)),'unexpected AI source text');
                ++$checked;
            }
        }
        verifyPage($before===$read($a)&&$after===$read($b),'stored report mutated');
    }
    if(!$browser){
        $lab=['kind'=>'lab','observed_at'=>'2026-10-26T10:00:00Z','lighthouse_performance'=>0.61];
        $saveLab=fn($data)=>Store::save($db,$f->tenant,$f->user,$project,'pagespeed',$data,bin2hex(random_bytes(16)),'en',$urlId)['report_id'];
        $first=$saveLab($lab);
        $second=$saveLab(['lighthouse_performance'=>0.94,'observed_at'=>'2026-10-27T10:00:00Z']+$lab);
        $labPair=History::get($db,$f->tenant,$f->user,$project,$first,$second);
        verifyPage($labPair['status']==='COMPARABLE'&&$labPair['groups'][0]['metric']==='lighthouse_performance','lab comparison');
        $field=$saveLab($cases['inputs']['pagespeed']);
        $mixed=History::get($db,$f->tenant,$f->user,$project,$first,$field);
        verifyPage($mixed['status']==='INCOMPARABLE'&&$mixed['reason']==='SAMPLE_SCOPE_MISMATCH'&&!$mixed['groups'],'lab cannot be mixed with field samples');
    }
    verifyPage($scopeRefusals===77,'scope refusals');
    verifyPage($checked===192,'coverage');
    echo "PASS 11 page services, 13 datasets, $checked HTML/PDF views, 72 identity refusals, 77 scope refusals, exact and empty filters, immutable MySQL reports\n";
}finally{
    foreach(['user_notifications','service_runs','project_urls'] as $table)
        $db->prepare("DELETE FROM $table WHERE tenant_id=?")->execute([$f->tenant]);
    $f->cleanup();
}
