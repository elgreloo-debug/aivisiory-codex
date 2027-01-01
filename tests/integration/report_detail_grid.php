<?php
declare(strict_types=1);
use AIVisiory\ServiceWorkbench\Analyses;
use AIVisiory\ServiceWorkbench\ReportDetailGrid;
use AIVisiory\Services\LocalDataProcessors;
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/ServiceWorkbench/ReportDetailGrid.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Analyses.php';
require_once __DIR__.'/../../src/Services/LocalDataProcessors.php';
$check=static function(bool $pass,string $name):void{if(!$pass)throw new RuntimeException($name);};
$f=new LargeDatasetFixture();
$db=$f->db;
[$project,$other]=$f->projects;
try{
    $insert=$db->prepare("INSERT INTO service_runs(tenant_id,project_id,user_id,service_id,request_key,input_sha256,analyzer_version,source,state,issues,report_json)
        VALUES(?,?,?,?,?,?,'fixture',?,'PARTIAL',0,?)");
    foreach(['decline_detection'=>['alerts','previous',6],'revenue_attribution'=>['allocations','revenue_cents',3],
             'rank_tracking'=>['observations','position',5]] as $service=>[$key,$numeric,$columns]){
        $rows=[];
        for($i=1;$i<=43;$i++){
            $url='https://example.test/'.$i;
            $rows[]=match($key){
                'alerts'=>['previous_date'=>'2025-12-31','date'=>$i===37?'2026-02-05':'2026-01-01','previous'=>$i,
                           'current'=>$i/2,'change_percent'=>-50,'comparison_days'=>1],
                'allocations'=>['url'=>$url,'channel'=>$i===37?'Київ_%':'Search','revenue_cents'=>$i-20],
                'observations'=>['position'=>$i,'url'=>$url,'title'=>'<b>Title</b>','snippet'=>'Text',
                                 'features'=>[$i===37?'Київ_%':'Organic']]
            };
        }
        $report=['service'=>$service,'source'=>'USER_SUPPLIED_DATA','detail'=>[$key=>$rows,'model'=>'linear','currency'=>'UAH']];
        $insert->execute([$f->tenant,$project,$f->user,$service,bin2hex(random_bytes(16)),random_bytes(32),$report['source'],
            json_encode($report,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
        $id=(int)$db->lastInsertId();
        $render=static fn($params,$lang='en')=>ReportDetailGrid::render($db,$f->tenant,$f->user,$project,$id,$lang,$params);
        foreach(['ru','uk','en'] as $lang){
            $html=$render([],$lang);
            $check(substr_count($html,'data-row-id=')===20&&str_contains($html,'data-grid-more')&&
                str_contains($html,'service_report_id='.$id)&&!str_contains($html,'<b>Title</b>'),'first batch');
            preg_match_all('/data-grid-sort="([^"]+)"/',$html,$sorts);
            $check(count($sorts[1])===$columns,'all columns');
        }
        foreach($sorts[1] as $sort){
            foreach(['asc','desc'] as $direction){
                $html=$render(['detail_fragment'=>'1','detail_dir'=>$direction,'detail_sort'=>$sort]);
                $check(str_starts_with($html,'<div data-grid-result="detail_"')&&substr_count($html,'data-row-id=')===20,'fragment');
                if($sort===$numeric){
                    preg_match('/data-row-id="(\d+)"/',$html,$first);
                    $check($first[1]===($direction==='asc'?'1':'43'),'numeric order');
                }
            }
        }
        $end=$render(['detail_fragment'=>'1','detail_page'=>3]);
        $check(substr_count($end,'data-row-id=')===3&&str_contains($end,'data-offset="40"')&&!str_contains($end,'data-grid-more'),'last batch');
        $found=$render(['detail_fragment'=>'1','detail_q'=>$key==='alerts'?'2026-02-05':'київ_%']);
        $check(substr_count($found,'data-row-id=')===1&&str_contains($found,'data-row-id="37"'),'find beyond first batch');
        foreach([[$f->tenant,$f->other,$project],[$f->tenant,$f->user,$other],[$f->tenant+1,$f->user,$project]] as [$t,$u,$p]){
            try{ReportDetailGrid::render($db,$t,$u,$p,$id,'en',[]);throw new LogicException('scope leak');}
            catch(RuntimeException $e){$check($e->getMessage()==='LOCAL_REPORT_NOT_FOUND','denied');}
        }
    }
    $put=static function(string $service,array $detail,array $extra=[])use($insert,$f,$project,$db):int{
        $source=$service==='ai_mentions'?'USER_IMPORTED_AI_OBSERVATIONS':'USER_SUPPLIED_DATA';
        $report=$extra+['service'=>$service,'source'=>$source,'status'=>'PARTIAL','detail'=>$detail];
        $insert->execute([$f->tenant,$project,$f->user,$service,bin2hex(random_bytes(16)),random_bytes(32),$report['source'],
            json_encode($report,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)]);
        return (int)$db->lastInsertId();
    };
    $ids=static function(string $html):array{
        preg_match_all('/data-row-id="(\d+)"/',$html,$m);
        return array_map('intval',$m[1]);
    };
    $deny=static function(int $t,int $u,int $p,int $id)use($db,$check):void{
        try{ReportDetailGrid::render($db,$t,$u,$p,$id,'en',['detail_fragment'=>'1']);throw new LogicException('scope leak');}
        catch(RuntimeException $e){$check($e->getMessage()==='LOCAL_REPORT_NOT_FOUND','report access');}
    };
    $input=[];
    for($i=1;$i<=43;$i++){
        $row=['query'=>sprintf('item %02d',$i),'clicks'=>$i,'impressions'=>500+25*$i,'position'=>4+$i/10];
        if($i===37){
            $row['query'].=' Київ_%<tag>';
            $row['position']=7.731;
            $row+=['url'=>'https://large.example/z','country'=>'ua','device'=>'MOBILE','date'=>'2026-01-11'];
        }
        if($i===42)$row+=['url'=>'https://large.example/a','country'=>'de','device'=>'desktop','date'=>'2026-01-17'];
        $input[]=$row;
    }
    foreach(['ctr_opportunities','ranking_opportunities'] as $service){
        $detail=LocalDataProcessors::run($service,['gsc_metrics'=>$input])['result'];
        // Remove any dependence on the processor's pre-sorted order.
        usort($detail['opportunities'],static fn($a,$b)=>$a['source_index']<=>$b['source_index']);
        $id=$put($service,$detail);
        $render=static fn($params,$lang='en')=>ReportDetailGrid::render($db,$f->tenant,$f->user,$project,$id,$lang,$params);
        $check(ReportDetailGrid::rowKey($service)==='opportunities'
            &&ReportDetailGrid::eligible(['service_id'=>$service,'result'=>['detail'=>$detail]]),'opportunity listing');
        $order=$service==='ctr_opportunities'?range(1,43):range(43,1);
        $headings=['query','date','url','device','country','clicks','impressions','ctr_percent','position','priority_score'];
        foreach(['ru'=>'Оценка приоритета','uk'=>'Оцінка пріоритету','en'=>'Priority score'] as $lang=>$priority){
            $html=$render([],$lang);
            preg_match_all('/data-grid-sort="([^"]+)"/',explode('</thead>',$html)[0],$head);
            $check($head[1]===$headings&&str_contains($html,$priority)
                &&str_contains($html,'data-sort="priority_score" data-dir="desc"')
                &&str_contains($html,'class="opportunity-query"')&&str_contains($html,'data-grid-more')
                &&$ids($html)===array_slice($order,0,20),'mixed dimensions and priority '.$lang);
        }
        $pages=[];
        foreach([1,2,3] as $page){
            $html=$render(['detail_fragment'=>'1','detail_page'=>$page]);
            $check(str_starts_with($html,'<div data-grid-result="detail_"')
                &&str_contains($html,'data-total="43"')&&!str_contains($html,'<tag>'),'safe fragment');
            array_push($pages,...$ids($html));
        }
        $check($pages===$order,'full priority order across appends');
        foreach($headings as $column){
            foreach(['asc','desc'] as $dir){
                $got=$ids($render(['detail_fragment'=>'1','detail_sort'=>$column,'detail_dir'=>$dir]));
                $edges=match($column){
                    'priority_score'=>[$order[42],$order[0]],
                    'url','country','device'=>[42,37],
                    'date'=>[37,42],
                    default=>[1,43]
                };
                $check(count($got)===20&&$got[0]===$edges[(int)($dir==='desc')],'sort '.$service.' '.$column.' '.$dir);
            }
        }
        $search=static fn($term,$lang='en')=>$render(['detail_fragment'=>'1','detail_q'=>$term],$lang);
        foreach([['київ_%','uk'],['/z','en'],['2026-01-11','ru'],['Телефон','uk'],['UA','en'],
                 ['2,60%','ru'],['2.60%','en'],['7,731','uk']] as [$term,$lang]){
            $html=$search($term,$lang);
            $check($ids($html)===[37]&&str_contains($html,'&lt;tag&gt;'),'search '.$service.' '.$term);
        }
        $check(!$ids($search('WILSON_95'))&&!$ids($search('source_index')),'hidden fields excluded');
        try{$render(['detail_sort'=>'source_index']);throw new LogicException('hidden sort accepted');}
        catch(InvalidArgumentException $e){$check($e->getMessage()==='INVALID_SORT','sort allowlist');}
        foreach([[$f->tenant,$f->other,$project],[$f->tenant,$f->user,$other],[$f->tenant+1,$f->user,$project]] as [$t,$u,$p])
            $deny($t,$u,$p,$id);
        $suppressed=LocalDataProcessors::run($service,['gsc_metrics'=>$input,'_source_context'=>['sampled'=>true]])['result'];
        $check(!empty($suppressed['suppressed_candidates'])&&!ReportDetailGrid::eligible(['service_id'=>$service,
            'result'=>['detail'=>$suppressed]]),'sampled data hidden');
        // Even malformed legacy records with both arrays set must not expose withheld candidates.
        $suppressed['opportunities']=$detail['opportunities'];
        $check(!ReportDetailGrid::eligible(['service_id'=>$service,'result'=>['detail'=>$suppressed]]),'suppression wins');
        $deny($f->tenant,$f->user,$project,$put($service,$suppressed));
    }
    $responses=[];
    for($i=1;$i<=43;$i++){
        $citations=match($i){
            2=>['https://ref.example/needle?term=_%25&lang=uk','http://ref.example/b','http://ref.example/b'],
            3=>array_map(static fn($j)=>'https://many.example/citation-'.$j,range(0,49)),
            default=>[]
        };
        $responses[]=['provider'=>sprintf('Vendor %02d',$i).($i===2?'<img>':''),'model'=>sprintf('Test %02d',44-$i),
            'observed_at'=>sprintf('2026-04-05T12:%02d:00Z',$i),'prompt'=>'hidden-prompt-'.$i,
            'answer'=>$i%2?'Acme & Co <b>.':'A different name.','citations'=>$citations];
    }
    $mentions=Analyses::run('ai_mentions',['entity'=>'Acme & Co <b>','responses'=>$responses]);
    $aiId=$put('ai_mentions',$mentions);
    $render=static fn($params,$lang='en')=>ReportDetailGrid::render($db,$f->tenant,$f->user,$project,$aiId,$lang,$params);
    $eligible=static fn($detail,$source='USER_IMPORTED_AI_OBSERVATIONS')=>ReportDetailGrid::eligible([
        'service_id'=>'ai_mentions','result'=>['source'=>$source,'detail'=>$detail]]);
    $check(ReportDetailGrid::rowKey('ai_mentions')==='observations'&&$eligible($mentions)
        &&!$eligible(['observations'=>[]])&&!$eligible($mentions,'USER_SUPPLIED_DATA')
        &&!$eligible($mentions+['groq_import_receipt'=>[]]),'AI observations listing');
    $deny($f->tenant,$f->user,$project,$put('ai_mentions',$mentions+['groq_import_receipt'=>[]]));
    $headers=['provider','model','observed_at','entity_text_match','citations'];
    $search=static fn($term,$lang='en')=>$render(['detail_fragment'=>'1','detail_q'=>$term],$lang);
    foreach(['ru'=>['Упоминания в ответах ИИ','Да','Нет'],'uk'=>['Згадки у відповідях ШІ','Так','Ні'],
        'en'=>['Mentions in AI responses','Yes','No']] as $lang=>[$caption,$yes,$no]){
        $html=$render([],$lang);
        preg_match_all('/data-grid-sort="([^"]+)"/',explode('</thead>',$html)[0],$m);
        $check($m[1]===$headers&&str_contains($html,'<h4>'.$caption.'</h4>')&&str_contains($html,'Acme &amp; Co &lt;b&gt;')
            &&str_contains($html,'data-sort="observed_at" data-dir="desc"')
            &&str_contains($html,'<time datetime="2026-04-05T12:43:00Z">2026-04-05 12:43:00 UTC</time>')
            &&str_contains($html,'<td class="ai-citation-count">0</td>')&&!str_contains($html,'ref.example')
            &&str_contains($html,'<td>'.$yes.'</td>')&&str_contains($html,'<td>'.$no.'</td>')
            &&$ids($html)===range(43,24),'localized AI observations '.$lang);
        $check($ids($search($yes,$lang))===range(43,5,2)&&$ids($search($no,$lang))===range(42,4,2),
            'localized mention search '.$lang);
    }
    $pages=[];
    foreach([1,2,3] as $page){
        $html=$render(['detail_fragment'=>'1','detail_page'=>$page]);
        $check(str_starts_with($html,'<div data-grid-result="detail_"')&&str_contains($html,'data-total="43"')
            &&!str_contains($html,'hidden-prompt')&&!str_contains($html,'<img>'),'scoped AI fragment');
        array_push($pages,...$ids($html));
    }
    $check($pages===range(43,1)&&!str_contains($html,'data-grid-more'),'all AI observations exactly once');
    foreach(['provider'=>[1,43],'model'=>[43,1],'observed_at'=>[1,43],'entity_text_match'=>[2,1],
        'citations'=>[1,3]] as $key=>[$asc,$desc]){
        foreach(['asc'=>$asc,'desc'=>$desc] as $dir=>$edge){
            $result=$ids($render(['detail_fragment'=>'1','detail_sort'=>$key,'detail_dir'=>$dir]));
            $check(count($result)===20&&$result[0]===$edge,'AI sort '.$key.' '.$dir);
        }
    }
    $links=$search('NEEDLE?term=_%25&lang=uk');
    $check($ids($links)===[2]&&str_contains($links,'&lt;img&gt;')&&str_contains($links,'<summary>2 URL</summary>')
        &&substr_count($links,'<li><a ')===2&&str_contains($links,'href="http://ref.example/b"')
        &&str_contains($links,'href="https://ref.example/needle?term=_%25&amp;lang=uk"'),'escaped unique AI citations');
    $check($ids($search('50'))===[3]&&$ids($search('50 URL'))===[3]&&$ids($search('many.example'))===[3]
        &&str_contains($search('citation-49'),'href="https://many.example/citation-49"')
        &&$ids($search('2026-04-05 12:03:00 UTC'))===[3]&&$ids($search('Vendor 02'))===[2]
        &&$ids($search('Test 42'))===[2],'AI count and one row per response even with many matching links');
    foreach(['prompt_sha256','answer_sha256'] as $field){
        $hash=$mentions['observations'][42][$field];
        $check(!$ids($search($hash))&&!str_contains($render([]),$hash),'AI excludes '.$field);
    }
    foreach([[$f->tenant,$f->other,$project],[$f->tenant,$f->user,$other],[$f->tenant+1,$f->user,$project]] as [$t,$u,$p])
        $deny($t,$u,$p,$aiId);
    $legacy=$mentions['observations'][0];
    $legacy['citations']=['javascript:alert(1)','data:text/html,x','https://user:pw@ref.example/','https://safe.example/'];
    $legacy['observed_at']='2026-02-30T12:00:00Z';
    unset($legacy['entity_text_match']);
    $bad=$put('ai_mentions',['observations'=>[$legacy]]);
    $html=ReportDetailGrid::render($db,$f->tenant,$f->user,$project,$bad,'en',[]);
    $check(!str_contains($html,'javascript:')&&!str_contains($html,'data:text')&&!str_contains($html,'user:pw')
        &&!str_contains($html,'2026-02-30')&&!str_contains($html,'<td>No</td>')&&str_contains($html,'href="https://safe.example/"'),
        'reject unsafe legacy links, invalid dates and unknown mention status');
    $deny($f->tenant,$f->user,$project,$put('ai_mentions',['observations'=>['provider'=>'bogus']]));
    $phrases=$pairs=[];
    $target='https://large.example/landing?a=x&b=y';
    for($i=1;$i<=43;$i++){
        $phrases[]=['keyword'=>sprintf('phrase%02d',$i).($i===3?' Київ_%<b>':''),
            'volume'=>$i===43?null:$i-1,'difficulty'=>$i===1?null:44.25-$i,
            'intent'=>$i===3?'commercial':'unknown',
            'target_url'=>$i===1?null:sprintf('https://large.example/page%02d?a=x&b=y',$i)];
        $pairs[]=['source_url'=>sprintf('https://source.example/item%02d',44-$i),'target_url'=>$target,
            'anchor'=>match($i){1=>null,2=>' ',3=>'Anchor 03 Київ_%<b>',default=>sprintf('Anchor %02d',$i)},
            'nofollow'=>match($i){1=>null,2=>true,default=>false}];
    }
    $importIds=[];
    foreach(['keyword_research','keyword_recommendations','backlinks'] as $service){
        $links=$service==='backlinks';
        $key=$links?'links':'keywords';
        $detail=Analyses::run($service,$links?['target_url'=>$target,'observed_at'=>'2026-01-31T15:55:23Z','rows'=>$pairs]:
            ['start'=>'2026-01-01','end'=>'2026-01-31','rows'=>$phrases]);
        $eligible=static fn($data,$overrides=[])=>ReportDetailGrid::eligible(['service_id'=>$service,'result'=>$overrides+
            ['service'=>$service,'source'=>'USER_IMPORTED','status'=>'PARTIAL','detail'=>$data]]);
        $check(ReportDetailGrid::rowKey($service)===$key&&$eligible($detail)
            &&!$eligible([$key=>[]]+$detail)&&!$eligible($detail,['source'=>'DEMO'])&&!$eligible($detail,['status'=>'NEEDS_DATA']),
            'native imported rows '.$service);
        $invalid=$links?[['method'=>'GSC_LINKING_PAGES']+$detail,['top_hosts'=>[]],['links'=>['url'=>'wrong']]+$detail]:
            [['period'=>null]+$detail,['topic'=>'coffee'],['keywords'=>['suggestion']]+$detail];
        $invalid[]=['provider_execution'=>['transport'=>'test']]+$detail;
        foreach($invalid as $bad){
            $check(!$eligible($bad),'alternate branch '.$service);
            $deny($f->tenant,$f->user,$project,$put($service,$bad));
        }
        if($links)$deny($f->tenant,$f->user,$project,$put($service,$detail,['version'=>'gsc-link-sources-v1']));
        $id=$put($service,$detail,['source'=>$service==='keyword_research'?'USER_SUPPLIED_DATA':'USER_IMPORTED']);
        $importIds[]=$id;
        $render=static fn($params=[],$lang='en')=>ReportDetailGrid::render($db,$f->tenant,$f->user,$project,$id,$lang,$params);
        $search=static fn($term,$lang='en')=>$render(['detail_fragment'=>'1','detail_q'=>$term],$lang);
        $edges=$links?['source_url'=>[43,1],'target_url'=>[1,1],'anchor'=>[3,43],'anchor_status'=>[2,3],'nofollow'=>[3,2]]:
            ['keyword'=>[1,43],'volume'=>[1,42],'difficulty'=>[43,2],'intent'=>[3,1],'cluster'=>[1,43],'target_url'=>[2,43]];
        $order=$links?range(43,1):[...range(42,1),43];
        foreach(['en'=>['Keywords','Backlinks','Commercial','Empty','Yes','Unknown'],
                 'uk'=>['Ключові фрази','Зворотні посилання','Комерційний','Порожній','Так','Невідомо'],
                 'ru'=>['Ключевые фразы','Обратные ссылки','Коммерческий','Пустой','Да','Неизвестно']]
                 as $lang=>[$keywordTitle,$linkTitle,$intent,$empty,$yes,$unknown]){
            $html=$render([],$lang);
            preg_match_all('/data-grid-sort="([^"]+)"/',explode('</thead>',$html)[0],$head);
            $check($head[1]===array_keys($edges)&&str_contains($html,'<h4>'.($links?$linkTitle:$keywordTitle).'</h4>')
                &&str_contains($html,$links?'2026-01-31 15:55:23 UTC':'2026-01-01 – 2026-01-31')
                &&str_contains($html,$links?'data-sort="source_url" data-dir="asc"':'data-sort="volume" data-dir="desc"')
                &&$ids($html)===array_slice($order,0,20),'default imported grid '.$service.' '.$lang);
            if($links){
                $check($ids($search($empty,$lang))===[2]&&$ids($search($yes,$lang))===[2]
                    &&$ids($search($unknown,$lang))===[1]&&str_contains($search($empty,$lang),'<td>'.$empty.'</td>'),
                    'distinguish empty, unknown, nofollow '.$lang);
            }else{
                $check($ids($search($intent,$lang))===[3]&&$ids($search($lang==='en'?'41.25':'41,25',$lang))===[3]
                    &&str_contains($search($intent,$lang),'<td>'.$intent.'</td>'),'intent and decimal search '.$lang);
            }
        }
        $pages=[];
        foreach([1,2,3] as $page){
            $html=$render(['detail_fragment'=>'1','detail_page'=>$page]);
            $check(str_contains($html,'data-total="43"')&&str_contains($html,'data-grid-more')===($page<3),
                'import page '.$service.' '.$page);
            array_push($pages,...$ids($html));
        }
        $check($pages===$order,'ordered complete import '.$service);
        foreach($edges as $column=>[$first,$last])foreach(['asc'=>$first,'desc'=>$last] as $dir=>$edge){
            $result=$ids($render(['detail_fragment'=>'1','detail_sort'=>$column,'detail_dir'=>$dir]));
            $check(count($result)===20&&$result[0]===$edge,'sort '.$service.' '.$column.' '.$dir);
        }
        $found=$search('київ_%','uk');
        $check($ids($found)===[3]&&str_contains($found,'&lt;b&gt;')&&!str_contains($found,'<b>')
            &&str_contains($found,'?a=x&amp;b=y"')&&$ids($search($links?'item41':'page03'))===[3],
            'safe imported text and URLs '.$service);
        if(!$links)$check(str_contains($search('phrase01'),'>0</td>')&&str_contains($search('phrase43'),'>—</td>'),
            'distinguish missing from zero volume');
        foreach([[$f->tenant,$f->other,$project],[$f->tenant,$f->user,$other],[$f->tenant+1,$f->user,$project]] as [$t,$u,$p])
            $deny($t,$u,$p,$id);
    }
    // Twelve rivals put 2, 11 and 12 pages in a different numeric and lexical order.
    // The first evidence URL is intentionally not the alphabetically first rival.
    $terms=[];
    for($i=1;$i<=43;$i++)$terms[$i]=sprintf('gap%02d',$i).($i===42?' Київ_%<b>':'');
    $own='https://large.example/landing';
    $comparison=['start'=>'2026-02-01','end'=>'2026-02-28','pages'=>[
        ['url'=>$own,'keywords'=>['shared phrase']],
        ['url'=>'https://zeta.example/catalog','keywords'=>[...array_slice($terms,0,20),'shared phrase']],
        ['url'=>'https://alpha.example/catalog','keywords'=>array_slice($terms,0,40)],
        ['url'=>'https://mu.example/catalog','keywords'=>[$terms[41],$terms[42],$terms[43],$terms[5],$terms[9]]],
    ]];
    for($i=4;$i<=11;$i++)$comparison['pages'][]=['url'=>'https://supplement.example/p'.$i,
        'keywords'=>[$terms[5],$terms[9]]];
    $comparison['pages'][]=['url'=>'https://delta.example/needle?term=_%25&lang=uk','keywords'=>[$terms[9],$terms[42]]];
    foreach(['content_gaps'=>'USER_SUPPLIED_DATA','competitor_analysis'=>'USER_IMPORTED'] as $service=>$source){
        $compare=static fn($data)=>Analyses::run($service,$data,['url'=>$own]);
        $detail=$compare($comparison);
        $eligible=static fn($data)=>ReportDetailGrid::eligible(['service_id'=>$service,'result'=>[
            'service'=>$service,'source'=>$source,'status'=>'PARTIAL','detail'=>$data]]);
        $check(ReportDetailGrid::rowKey($service)==='gap_evidence'&&$eligible($detail)
            &&count($detail['gap_evidence'])===43&&$detail['gap_evidence'][20]['keyword']==='gap42 київ_%<b>',
            'native comparison rows '.$service);
        // Historical reports could retain candidate differences when one page was missing.
        // Neither the main report nor a direct fragment may publish those candidates.
        foreach([0,12] as $missing){
            $partial=$comparison;
            $partial['pages'][$missing]['keywords']=[];
            $incomplete=$compare($partial);
            $check($incomplete['gap_evidence']===[]&&!$eligible($incomplete),'incomplete comparison '.$service.' '.$missing);
            $incomplete['gap_evidence']=$detail['gap_evidence'];
            $check(!$eligible($incomplete),'historical partial comparison '.$service.' '.$missing);
            $deny($f->tenant,$f->user,$project,$put($service,$incomplete,['source'=>$source]));
        }
        $id=$put($service,$detail,['source'=>$source]);
        $importIds[]=$id;
        $render=static fn($params=[],$lang='en')=>ReportDetailGrid::render($db,$f->tenant,$f->user,$project,$id,$lang,$params);
        $search=static fn($term,$lang='en')=>$render(['detail_fragment'=>'1','detail_q'=>$term],$lang);
        $columns=['keyword','competitor_pages','competitor_coverage_percent','evidence_urls'];
        foreach(['ru'=>'Пропущенные фразы','uk'=>'Пропущені фрази','en'=>'Missing phrases'] as $lang=>$caption){
            $html=$render([],$lang);
            preg_match_all('/data-grid-sort="([^"]+)"/',explode('</thead>',$html)[0],$head);
            $check($head[1]===$columns&&str_contains($html,'<h4>'.$caption.'</h4>')
                &&str_contains($html,'data-sort="competitor_pages" data-dir="desc"')
                &&$ids($html)===range(1,20)&&!str_contains($html,'gap42'),'gap priority '.$service.' '.$lang);
            $percent=$lang==='en'?'16.67':'16,67';
            $found=$search($percent,$lang);
            $check($ids($found)===range(3,21)&&str_contains($found,$percent),'gap coverage '.$lang);
        }
        foreach([1,2,3] as $page){
            $html=$render(['detail_fragment'=>'1','detail_page'=>$page]);
            $check(str_starts_with($html,'<div data-grid-result="detail_"')&&str_contains($html,'data-total="43"')
                &&str_contains($html,'data-grid-more')===($page<3)
                &&$ids($html)===range(20*($page-1)+1,min(20*$page,43)),'gap page '.$service.' '.$page);
        }
        foreach($columns as $column)foreach(['asc','desc'] as $dir){
            $expected=range(1,43);
            $values=array_column($detail['gap_evidence'],$column);
            if($column==='evidence_urls')$values=array_column($values,0);
            usort($expected,static fn($a,$b)=>(($values[$a-1]<=>$values[$b-1])*($dir==='asc'?1:-1))?:($a<=>$b));
            $html=$render(['detail_fragment'=>'1','detail_sort'=>$column,'detail_dir'=>$dir]);
            $check($ids($html)===array_slice($expected,0,20),'comparison order '.$service.' '.$column.' '.$dir);
        }
        $found=$search('NEEDLE?term=_%25&lang=uk');
        $check($ids($found)===[1,21]&&substr_count($found,'<details')===2
            &&substr_count($found,'href="https://delta.example/needle?term=_%25&amp;lang=uk"')===2
            &&str_contains($found,'href="https://mu.example/catalog"')
            &&str_contains($found,'&lt;b&gt;')&&!str_contains($found,'<b>'),'non-first gap URL '.$service);
        $check($ids($search('Київ_%','uk'))===[21]&&$ids($search('supplement.example'))===[1,2]
            &&$ids($search('alpha.example'))===range(1,20)
            &&!$ids($search('shared phrase'))&&!$ids($search($own)),'only visible gap evidence '.$service);
        foreach([[$f->tenant,$f->other,$project],[$f->tenant,$f->user,$other],[$f->tenant+1,$f->user,$project]] as [$t,$u,$p])
            $deny($t,$u,$p,$id);
    }
    // A large report can repeat each query in several evidence sections. Keep sorting independent of that payload.
    $many=[];
    for($i=1;$i<=1000;$i++)$many[]=['query'=>str_repeat('a',480).sprintf(' row-%04d',$i),
        'clicks'=>1,'impressions'=>100000,'position'=>8];
    $detail=LocalDataProcessors::run('ctr_opportunities',['gsc_metrics'=>$many])['result'];
    $id=$put('ctr_opportunities',$detail,['checks'=>array_fill(0,6,['evidence'=>['candidates'=>$detail['opportunities']]])]);
    $last=ReportDetailGrid::render($db,$f->tenant,$f->user,$project,$id,'uk',['detail_fragment'=>'1','detail_page'=>50]);
    $check($ids($last)===range(981,1000)&&str_contains($last,'row-1000')&&str_contains($last,'&lt;0,01%')
        &&!str_contains($last,'data-grid-sort="url"')&&!str_contains($last,'data-grid-more')&&strlen($last)<50000,
        'large tied scores, tiny nonzero CTR and bounded final fragment');
    $db->prepare('UPDATE projects SET archived_at=UTC_TIMESTAMP() WHERE tenant_id=? AND id=?')->execute([$f->tenant,$project]);
    $deny($f->tenant,$f->user,$project,$id);
    $deny($f->tenant,$f->user,$project,$aiId);
    foreach($importIds as $id)$deny($f->tenant,$f->user,$project,$id);
}finally{
    $db->prepare('DELETE FROM service_runs WHERE tenant_id=?')->execute([$f->tenant]);
    $f->cleanup();
}
echo "PASS scoped saved report grids, 3 locales, 14 existing columns plus opportunity grids, AI observations, keywords, backlinks and comparison grids, scope, 1000 rows, suppression, localized search and sort\n";
