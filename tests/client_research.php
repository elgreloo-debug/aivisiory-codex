<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Research/Page.php';
require_once __DIR__.'/../src/ServiceWorkbench/Catalog.php';
use AIVisiory\Research\{ContentSample,Help,Menu,Page,Reports,Requests,Sample};
use AIVisiory\ServiceWorkbench\Catalog;
$n=0;
function researchCheck(bool $ok,string $message):void {
    global $n;
    if(!$ok)throw new RuntimeException($message);
    $n++;
}
$catalog=json_decode(file_get_contents(__DIR__.'/../config/research_services.json'),true,16,JSON_THROW_ON_ERROR);
researchCheck(array_keys($catalog)===range(44,92),'49 contracts');
foreach(['ru','uk','en'] as $lang){
    $core=$demo=[];
    foreach(Menu::groups($lang) as [$title,$keys,$examples]){
        $core=array_merge($core,$keys);
        $demo=array_merge($demo,$examples);
    }
    $expected=array_keys(Catalog::all());
    sort($expected);sort($core);sort($demo);
    researchCheck($core===$expected&&$demo===range(44,92),'ordered menu coverage');
    foreach($core as $key)researchCheck(Help::about($lang,$key)!=='','service description');
    foreach([0,1] as $m)foreach([0,1] as $d)foreach([0,1] as $r){
        $s=new Reports('velo.example',$m,$d,0,$r,20,$lang);
        foreach($catalog as $id=>$entry){
            [$cols,$rows,$note]=$s->report($id);
            researchCheck($entry[$lang]!==''&&$rows!==[]&&Help::about($lang,$id)!=='',"empty $id");
            foreach($rows as $row)researchCheck(count($row)===count($cols),"columns $id");
            $requests=Requests::plan($s,$id,$catalog);
            researchCheck(count($requests)>0,"missing plan $id");
            foreach($requests as $request){
                researchCheck($request['send_allowed']===false&&$request['billing_eligible']===false&&$request['network_called']===false,'network');
                if($id>=81)researchCheck(!str_contains(json_encode($request),'velo.example'),'host leak');
            }
        }
        $traffic=array_column($s->report(48)[1],null,0);
        $visibility=array_column($s->report(58)[1],null,0);
        $shares=array_column($s->report(59)[1],null,0);
        $all=array_sum(array_column($traffic,1));
        $ceiling=array_sum(array_map(static fn($idea)=>(int)round($idea['search_volume']*0.3),$s->ideas));
        foreach($s->sites as $site){
            $expected=0;$top=0;
            foreach($s->ideas as $i=>$idea){
                $position=$s->ranks[$site][$i];
                $expected+=(int)round($idea['search_volume']*0.3/$position);
                if($position<=10)++$top;
            }
            researchCheck($traffic[$site]===[$site,$expected,$top,array_sum(array_column($s->ideas,'search_volume'))],'traffic scope');
            researchCheck($visibility[$site]===[$site,$expected,round(100*$expected/$ceiling,2),$ceiling,$ceiling-$expected],'rank one reference');
            researchCheck($shares[$site]===[$site,$expected,round(100*$expected/$all,2),$all],'domain share reference');
        }
        $pages=$s->report(49)[1];
        researchCheck(array_sum(array_column($pages,2))===$traffic[$s->competitor][1],'competitor page subtotal');
        foreach($pages as [$url,$terms,$clicks,$share]){
            researchCheck(parse_url($url,PHP_URL_HOST)===$s->competitor&&$terms===1&&$share===round(100*$clicks/$traffic[$s->competitor][1],2),'page scope and share');
        }
        $partial=clone $s;
        unset($partial->ranks[$s->competitor][1]);
        $partial->ideas[2]['search_volume']=null;
        $partial->ranks[$s->host][3]=0;
        foreach([48,49,58,59] as $service){
            [, $subset,$label]=$partial->report($service);
            researchCheck(str_contains($label,'6/9')&&str_contains($label,Sample::MARKETS[$m])&&str_contains($label,Sample::DEVICES[$d]),'explicit complete cases');
            if($service===49)researchCheck(count($subset)===6,'common URL subset');
            else foreach($subset as [$site,$value]){
                $expectedClicks=0;
                foreach(array_diff_key($s->ideas,array_flip([1,2,3])) as $index=>$idea)
                    $expectedClicks+=(int)round($idea['search_volume']*.3/$s->ranks[$site][$index]);
                researchCheck($value===$expectedClicks,'common denominator scope');
            }
        }
        $zero=clone $s;
        foreach(array_keys($zero->ideas) as $i)$zero->ideas[$i]['search_volume']=0;
        foreach([49,58,59] as $service)foreach($zero->report($service)[1] as $row)
            researchCheck($row[$service===49?2:1]===0&&$row[$service===49?3:2]==='—','no zero division');
        $tieHosts=array_column($zero->report(48)[1],0);
        $tiePaths=array_column($zero->report(49)[1],0);
        $orderedHosts=$tieHosts;
        $orderedPaths=$tiePaths;
        sort($orderedHosts,SORT_STRING);
        sort($orderedPaths,SORT_STRING);
        researchCheck($tieHosts===$orderedHosts&&$tiePaths===$orderedPaths,'stable tie ordering by domain and path');
        $partial->ranks[$s->host][4]=101;
        $partial->ideas[5]['search_volume']=-1;
        $partial->ideas[6]['search_volume']='20';
        $partial->ranks[$s->host][7]=100;
        $partial->ideas[8]['search_volume']=0;
        researchCheck(str_contains($partial->report(48)[2],'3/9'),'rank boundary, invalid demand and genuine zero');
        $zero->ranks[$s->host]=[];
        foreach([48,49,58,59] as $service)researchCheck($zero->report($service)[1]===[],'empty scope, no fabricated zero');
        $tiny=clone $s;
        foreach(array_keys($tiny->ideas) as $i){
            $tiny->ideas[$i]['search_volume']=2;
            $tiny->ranks[$tiny->host][$i]=1;
        }
        researchCheck(array_column($tiny->report(58)[1],2,0)[$s->host]===100.0,'per-query rounding at rank one');
        $sov=array_sum(array_column($s->report(59)[1],2));
        researchCheck(abs($sov-100)<.02,'share total');
        researchCheck(count($s->report(46)[1])===20,'top-20');
        researchCheck(count($s->report(61)[1])===3,'link delta');
        researchCheck($s->report(68)[1][0]===[5,6,1,20.0],'growth');
        researchCheck($s->report(67)[1][0][2]===404,'broken page');
        researchCheck(Help::fix($s,67,[])===null,'no false finding');
        researchCheck(count(Requests::plan($s,79,$catalog))===9,'geo points');
    }
    $adviser=clone $s;
    $priority=$adviser->report(89)[1][0];
    $first=$adviser->report(83)[1][0];
    researchCheck(array_slice($priority,0,5)===[$first[2],'https://'.$s->host.$first[3],$first[5],$first[6],$first[4]],'match priority and schedule');
    foreach([
        ['buyer costliest howitzer guides',false,'—'],
        ['   BIKE near  ME ',true,'near me'],
        ['bike HOW guide',true,'how, guide'],
        ['buy bike near me',false,'buy, near me'],
        ['best bike vs car cost',true,'best, vs, cost'],
        ['bike bike',false,'—'],
        ['buy BUY bike',true,'buy']
    ] as [$phrase,$known,$signal]){
        $adviser->ideas[0]['keyword']=$phrase;
        $row=$adviser->report(81)[1][0];
        researchCheck($row[0]===$phrase&&($row[1]!=='—')===$known&&$row[2]===$signal,'intent signals '.$phrase);
    }
    $adviser->ranks[$s->host]=[];
    researchCheck($adviser->report(89)[1]===[],'avoid unsupported advice');
    $adviser->ranks[$s->host][0]=11;
    $adviser->ranks[$s->competitor][0]=10;
    $adviser->ideas[0]['search_volume']=0;
    $zero=$adviser->report(89)[1][0];
    researchCheck($zero[4]===0&&$zero[5]!==$priority[5]&&str_contains($zero[6],'30'),'verify zero demand first');
    $review=['ads.example/post','/item','buy cheap links',20,30,200,'sponsored','ads'];
    $second=array_replace($review,[2=>'Other',6=>'nofollow']);
    $links=[$review,$review,$second];
    $report=static fn(int $id)=>$s->linkReport($id,$links)[1];
    researchCheck(array_column($report(60),2)===['sponsored','nofollow'],'preserve distinct placements');
    researchCheck($report(62)===[['ads.example',2,100.0]],'domain denominator');
    researchCheck(array_column($report(63),2)===[50.0,50.0],'anchor shares');
    researchCheck(count($report(64))===1&&array_slice($report(64)[0],0,3)===['ads.example/post','buy cheap links','sponsored'],'review actual rel');
    researchCheck($s->linkReport(64,[array_replace($review,[6=>'nofollow'])])[1][0][2]==='nofollow','nofollow review');
    $duplicate=array_replace($review,[0=>'ADS.EXAMPLE./post',2=>' buy   cheap links ']);
    foreach([60,64] as $id)researchCheck(count($s->linkReport($id,[$review,$duplicate])[1])===1,'canonical placement');
    $flag=$report(64)[0];
    researchCheck($flag[3]==='https://velo.example/item'&&$flag[4]!==''&&$flag[5]!=='','explain manual link review');
    researchCheck($flag[5]!==$s->linkReport(64,[array_replace($review,[6=>'follow'])])[1][0][5],'already sponsored');
    researchCheck(!$s->linkReport(64,[array_replace($review,[2=>'buy cheap linksmith'])])[1],'whole phrase only');
    researchCheck($s->linkReport(60,[array_replace($review,[5=>null])])[1][0][4]==='—','unknown status');
    foreach([[0=>'https://other.example/x'],[1=>'//other.example/x']] as $badLink){
        try{
            $s->linkReport(60,[array_replace($review,$badLink)]);
            researchCheck(false,'invalid link accepted');
        }catch(InvalidArgumentException $e){researchCheck(true,'invalid link rejected');}
    }
    $actions=[];
    foreach([404,410] as $code)$actions[]=$s->linkReport(67,[array_replace($review,[5=>$code])])[1][0][3];
    researchCheck($actions[0]!==$actions[1],'removed versus missing');
    researchCheck(count($report(61))===1&&$report(68)===[[0,1,1,'—']],'URL pair snapshots');
    researchCheck($report(69)===[['velo.example',0,0.0]],'do not count sponsored or nofollow');
    researchCheck($s->linkReport(69,[])[1]===[],'no invented authority');
    foreach([null,200,301,404,410,503] as $status){
        $broken=$s->linkReport(67,[array_replace($review,[5=>$status]),array_replace($second,[5=>$status])])[1];
        researchCheck(count($broken)===(int)in_array($status,[404,410],true),'confirmed broken destinations only');
    }
    try{
        $s->linkReport(67,[$review,array_replace($second,[5=>410])]);
        researchCheck(false,'conflicting status accepted');
    }catch(InvalidArgumentException $e){
        researchCheck($e->getMessage()==='inconsistent destination status','contradictory observations');
    }
    foreach($catalog as $id=>$entry){
        ob_start();
        Page::render(8,'velo.example',$lang,['research'=>(string)$id]);
        $html=ob_get_clean();
        researchCheck(str_contains($html,'<h1>'.$entry[$lang].'</h1>')&&str_contains($html,'DEMO')&&
            str_contains($html,Help::labels($lang)[0])&&!str_contains($html,'<script src="https:'),"HTML $lang $id");
    }
}
foreach([['research'=>'93'],['term'=>[]],['device'=>'3'],['market'=>'x'],['depth'=>'50'],['rival'=>'99']] as $bad){
    try{Page::render(1,'velo.example','ru',$bad);throw new RuntimeException('invalid input accepted');}
    catch(InvalidArgumentException $e){researchCheck(true,'invalid rejected');}
}

// The same nine requests must underpin the overview and advertiser reports.
foreach(['ru','uk','en'] as $lang){
    $scopes=[];
    foreach([0,1] as $market)foreach([0,1] as $device){
        $s=new Reports('velo.example',$market,$device,0,0,20,$lang);
        $plans=Requests::plan($s,73,$catalog);
        researchCheck(count($plans)===9,'feature requests');
        foreach([75,76,77] as $id)researchCheck(Requests::plan($s,$id,$catalog)===$plans,'feature scope');
        foreach($plans as $index=>$plan){
            $task=$plan['body'][0];
            researchCheck($task['location_name']===Sample::MARKETS[$market]&&$task['device']===Sample::DEVICES[$device]
                &&$task['keyword']===Sample::TERMS[$index][0]&&$task['depth']===100,'feature dimensions');
        }
        [, $overview, $note]=$s->report(73);
        researchCheck(count($overview)===9&&str_contains($note,'AI Overview 3/9')
            &&str_contains($note,'velo.example · 1/3'),'overview citation coverage');
        [, $groups]=$s->report(75);
        $scopes[]=json_encode([$groups,$s->report(76)[1],$s->report(77)[1]],JSON_THROW_ON_ERROR);
        researchCheck($groups[0][1]>=$groups[1][1],'advertiser sort');
        foreach(Sample::RIVALS as $rival=>$host){
            $view=new Reports('velo.example',$market,$device,1,$rival,10,$lang);
            $keywords=$view->report(76)[1];
            $ads=$view->report(77)[1];
            researchCheck($view->report(75)[1]===$groups,'advertiser list independent of rival');
            researchCheck(array_column($groups,1,0)[$host]===count(array_unique(array_column($keywords,0))),'paid term count');
            researchCheck(array_column($keywords,0)===array_column($ads,1),'ad keyword trace');
            foreach($ads as [$date,$term,$title,$url]){
                researchCheck(parse_url($url,PHP_URL_HOST)===$host&&$date==='28.11'&&$term!==''&&$title!=='','ad destination');
            }
        }
    }
    researchCheck(count(array_unique($scopes))===4,'city and device affect placements');
}

$input=$plans[0]['body'][0];
$source=['domain'=>'demo.example','url'=>'https://demo.example/a'];
$ad=['type'=>'paid','rank_group'=>1,'title'=>'Example']+$source;
$overview=['type'=>'ai_overview','references'=>[$source,$source]];
$fixture=static fn(array $items)=>Sample::envelope($input,[['items_count'=>count($items),'items'=>$items]]);
$read=static fn(array $data)=>AIVisiory\Research\SerpFeatures::read($input,$data);
$observed=$read($fixture([$ad,$overview]));
researchCheck($observed['sources']===['demo.example']&&count($observed['paid'])===1,'deduplicate citations');
researchCheck($read($fixture([['type'=>'ai_overview']]))['sources']===null,'unknown sources');
researchCheck($read($fixture([['type'=>'ai_overview','references'=>[]]]))['sources']===[],'known empty sources');
researchCheck(!$read($fixture([$ad]))['overview'],'ads are not citations');
$reject=static function(array $data)use($read):void{
    try{$read($data);researchCheck(false,'bad advanced search result accepted');}
    catch(DomainException|UnexpectedValueException){researchCheck(true,'invalid result rejected');}
};
foreach([[],[$ad,$ad],[$overview,$overview],[['type'=>'ai_overview','references'=>['bad']]],
    [['type'=>'ai_overview','references'=>[['domain'=>'other.example']+$source]]],
    [['url'=>'javascript:void(0)']+$ad],[['domain'=>'other.example']+$ad],[['rank_group'=>0]+$ad],
    [['rank_group'=>'1']+$ad],[['title'=>' ']+$ad],[['url'=>'https://user@demo.example/']+$ad]] as $bad)$reject($fixture($bad));
foreach(['location_name','device','keyword','language_name','depth'] as $field){
    $bad=$fixture([$ad]);$bad['tasks'][0]['data'][$field]='wrong';$reject($bad);
}
foreach([['cost',0.5],['tasks_error',1],['status_code',40000],['tasks_count',2]] as [$field,$value]){
    $bad=$fixture([$ad]);$bad[$field]=$value;$reject($bad);
}
$bad=$fixture([$ad]);$bad['tasks'][0]['result'][0]['items_count']=2;$reject($bad);
$bad=$fixture([$ad]);$bad['_fixture']['live']=true;$reject($bad);

foreach(['ru','uk','en'] as $lang){
    $results=[];
    foreach(Sample::TERMS as $i=>$term){
        $view=new Reports('velo.example',0,0,$i,0,20,$lang);
        $plan=Requests::plan($view,71,$catalog)[0];
        researchCheck($plan['body'][0]['keyword']===$term[0]&&!$plan['network_called'],'publication task');
        [, $articles,$note]=$view->report(71);
        researchCheck($articles&&str_starts_with($note,$term[0]),'publication selection');
        $results[]=implode(',',array_column($articles,1));
        if($i===2)researchCheck($articles[0][3]===0,'zero observed links');
        if($i===4)researchCheck($articles[0][3]==='—','unmeasured links');
    }
    researchCheck(count(array_unique($results))===9,'distinct article queries');
    [, $mentions,$note]=$view->report(74);
    [, $tones]=$view->report(88);
    researchCheck(str_contains($note,'3/4')&&str_contains($note,'4/5'),'link coverage');
    researchCheck(array_column($mentions,3)===['✓','✓','✓','×','—'],'verified and unknown targets');
    researchCheck(array_column($tones,2)===['+','+','?','−','?'],'ambiguous quotes');
    foreach($mentions as $i=>$row)researchCheck(array_slice($row,1,2)===array_slice($tones[$i],0,2),'tone evidence');
}
foreach(['Velo is not good','Good but slow','Badminton goods','No bad reviews',"Wasn’t good",'Excellent?'] as $quote){
    researchCheck(ContentSample::tone($quote)==='?','uncertain tone');
}
$task=ContentSample::task($view,74);
$url='https://mag.example/news';
$row=['url'=>$url,'domain'=>'mag.example','content_info'=>['snippet'=>'velo!']];
$fixture=static fn($rows)=>Sample::envelope($task,[['items_count'=>count($rows),'items'=>$rows]]);
$content=static fn($response,$targets)=>ContentSample::read($view,74,$response,[$url=>['targets'=>$targets]]);
foreach([['https://VELO.example/page','✓'],['https://velo.example.evil.example/','×'],
         ['https://fakevelo.example/','×'],['https://other.example/?q=velo.example','×']] as [$target,$mark]){
    $result=$content($fixture([$row]),[$target]);
    researchCheck($result[1][0][3]===$mark&&$result[1][0][0]==='—','exact host and unknown date');
}
researchCheck($content($fixture([['content_info'=>['snippet'=>'Velocity']]+$row]),[])[1]===[],'brand boundary');
researchCheck($content($fixture([]),[])[1]===[],'no mentions');
foreach([[$fixture([$row,$row]),[]],[$fixture([['domain'=>'wrong.example']+$row]),[]],
         [$fixture([['content_info'=>['snippet'=>'Velo','date_published'=>'2026-02-30 00:00:00 +00:00']]+$row]),[]],
         [$fixture([$row]),['https://user@velo.example/']],[$fixture([$row]),['javascript:void(0)']],
         [$fixture([$row]),'not a list'],[['cost'=>1]+$fixture([$row]),[]],
         [Sample::envelope(['keyword'=>'wrong']+$task,[['items'=>[]]]),[]]] as [$response,$targets]){
    try{$content($response,$targets);researchCheck(false,'unsafe content accepted');}
    catch(DomainException|UnexpectedValueException){researchCheck(true,'content rejected');}
}

foreach(['ru','uk','en'] as $locale)foreach([0,1] as $market)foreach([0,1] as $device){
    foreach(Sample::TERMS as $query=>$term){
        $forecast=new Reports('velo.example',$market,$device,$query,0,10,$locale);
        [, $result,$caption]=$forecast->report(87);
        $history=$forecast->report(44)[1];
        $position=end($history)[1];
        $demand=array_column($forecast->report(56)[1],1);
        $clicks=array_map(static fn($v)=>(int)round($v*.3/$position),$demand);
        $prediction=(int)round($clicks[5]+($clicks[5]-$clicks[0])/5);
        researchCheck($result===[[$term[0],'2026-12',$position,$prediction,(int)round(.9*$prediction),(int)round(1.1*$prediction)]],'forecast from 44 and 56');
        researchCheck(str_contains($caption,Sample::MARKETS[$market])&&str_contains($caption,Sample::DEVICES[$device])
            &&str_contains($caption,implode(' → ',$clicks)),'scenario history and scope');
        [$plan]=Requests::plan($forecast,87,$catalog);
        $facts=json_decode($plan['body']['messages'][1]['content'],true,16,JSON_THROW_ON_ERROR);
        researchCheck($facts['baseline']===$result&&$facts['assumptions']===$caption&&!$plan['send_allowed'],'offline forecast parity');
    }
}
$forecast=new Reports('velo.example',0,0,0,0,10,'en');
$baseline=$forecast->report(87);
$series=$forecast->ideas[0]['trend'];
$forecast->ideas[0]['trend']=array_reverse($series);
researchCheck($forecast->report(87)===$baseline,'month order');
foreach([null,0,101,'3'] as $rank){
    $invalid=clone $forecast;
    $invalid->ranks[$invalid->host][0]=$rank;
    researchCheck($invalid->report(87)[1]===[],'rank required');
}
$forecast->ideas[0]['trend']=array_slice($series,1);
researchCheck($forecast->report(87)[1]===[],'short history');
$forecast->ideas[0]['trend']=$series;
$forecast->ideas[0]['trend'][2]['search_volume']=null;
researchCheck($forecast->report(87)[1]===[],'missing volume');
$forecast->ideas[0]['trend']=$series;
$forecast->ideas[0]['trend'][5]['month']=12;
researchCheck($forecast->report(87)[1]===[],'month gap');
$forecast->ideas[0]['trend']=[];
foreach(range(7,12) as $month)$forecast->ideas[0]['trend'][]=['year'=>2026,'month'=>$month,'search_volume'=>$month===7?2000:0];
researchCheck(array_slice($forecast->report(87)[1][0],1)===['2027-01',$forecast->ranks[$forecast->host][0],0,0,0],'decline floor and year rollover');
$forecast->ranks[$forecast->host]=[10,11,null];
$incomplete=clone $forecast;
$incomplete->ranks[$incomplete->host]=[11,12,13,14,101,15,16,17];
$incomplete->ranks[$incomplete->competitor]=[10,null,0,11,1,1,1,'1'];
$incomplete->ideas[0]['search_volume']=0;
$incomplete->ideas[5]['search_volume']=null;
$incomplete->ideas[6]['search_volume']=-1;
researchCheck($incomplete->gaps()===[0=>0],'missing competitor rank cannot trigger a gap');
foreach([51,83,89,91,92] as $service){
    $results=$incomplete->report($service)[1];
    researchCheck(count($results)===($service===92?3:1),'propagate only validated gaps');
}
$coverage=$forecast->report(86)[1];
researchCheck($coverage[0]===['city',1,50.0,Sample::TERMS[1][0],'2/3',Sample::TERMS[2][0]],'missing ranks distinct from outside TOP 10');
researchCheck($coverage[1][2]==='—'&&$coverage[1][4]==='0/3','unmeasured coverage');
$kdTask=Sample::difficultyTask();
$kdRows=[
    ['keyword'=>Sample::TERMS[2][0],'keyword_difficulty'=>null,'competition'=>1],
    ['keyword'=>Sample::TERMS[0][0],'keyword_difficulty'=>0],
    ['keyword'=>Sample::TERMS[1][0],'keyword_difficulty'=>100]
];
$kdEnvelope=static fn($items)=>['tasks_error'=>0]+Sample::envelope($kdTask,[['items_count'=>count($items),'items'=>$items]]);
$levels=Sample::difficulty($kdEnvelope($kdRows));
researchCheck(array_values($levels)===[0,100,null,null,null,null,null,null,null],'null KD independent from ad competition');
researchCheck(Sample::difficulty($kdEnvelope(array_reverse($kdRows)))===$levels,'KD response order');
$badRows=[[$kdRows[0],$kdRows[0]],[['keyword'=>'foreign phrase','keyword_difficulty'=>5]],
    [['keyword'=>Sample::TERMS[0][0],'competition'=>0.8]]];
foreach([-1,101,true,'90',INF] as $invalid)$badRows[]=[['keyword'=>Sample::TERMS[0][0],'keyword_difficulty'=>$invalid]];
$badEnvelopes=array_map($kdEnvelope,$badRows);
foreach(['language_code'=>'de','location_code'=>2826,'keywords'=>['other']] as $key=>$value){
    $wrong=$kdEnvelope($kdRows);
    $wrong['tasks'][0]['data'][$key]=$value;
    $badEnvelopes[]=$wrong;
}
$badEnvelopes[]=['cost'=>1]+$kdEnvelope($kdRows);
$badEnvelopes[]=['tasks_error'=>1]+$kdEnvelope($kdRows);
foreach($badEnvelopes as $fixture){
    try{Sample::difficulty($fixture);researchCheck(false,'invalid KD accepted');}
    catch(DomainException|UnexpectedValueException){researchCheck(true,'invalid KD rejected');}
}
$costCase=new Reports('velo.example',0,0,0,0,10,'en');
$localMetrics=array_map(static fn($row)=>['keyword'=>$row['keyword'],'search_volume'=>$row['search_volume'],
    'monthly_searches'=>$row['trend'],'source'=>$row['volume_source']],$costCase->ideas);
$rounding=clone $costCase;
foreach($rounding->ideas as $i=>$idea){
    $rounding->ideas[$i]['cpc_usd']=0.005;
    $rounding->ideas[$i]['search_volume']=3;
    $rounding->ranks[$rounding->host][$i]=1;
}
researchCheck(str_ends_with($rounding->report(72)[2],'$0.09'),'sum individual cents rather than rounding grand total');
foreach([-0.2,'1.0',INF,NAN,true] as $price){
    $badPrice=clone $rounding;
    $badPrice->ideas[0]['cpc_usd']=$price;
    researchCheck($badPrice->report(55)[1][0][1]==='—'&&$badPrice->report(72)[1][0][3]==='—'
        &&str_ends_with($badPrice->report(72)[2],'$0.08'),'invalid price cannot create spend');
}
unset($rounding->ranks[$rounding->host][1]);
$rounding->ideas[2]['search_volume']=null;
researchCheck(str_contains($rounding->report(72)[2],'7/9')&&str_ends_with($rounding->report(72)[2],'$0.07'),'unknown click inputs excluded');
$costCase->ideas[0]['cpc_usd']=null;
$costCase->ideas[1]['cpc_usd']=0;
$costCase->ideas=Sample::joinIdeas($costCase->ideas,$localMetrics);
$priceRows=$costCase->report(55)[1];
[, $costRows,$costNote]=$costCase->report(72);
researchCheck($priceRows[0][1]==='—'&&$priceRows[1][1]===0&&$costRows[0][3]==='—'&&$costRows[1][3]==='0.00'
    &&str_contains($costNote,'8/9'),'missing and zero prices');
foreach($costCase->ideas as $i=>$idea)$costCase->ideas[$i]['cpc_usd']=null;
researchCheck(str_contains($costCase->report(72)[2],'0/9')&&str_ends_with($costCase->report(72)[2],'—'),'missing prices no total');
foreach(['ru','uk','en'] as $locale)foreach([0,1] as $market)foreach([0,1] as $device){
    $s=new Reports('velo.example',$market,$device,0,0,10,$locale);
    $kdRequest=Requests::plan($s,54,$catalog)[0];
    researchCheck($kdRequest['body']===[$kdTask]&&!$kdRequest['send_allowed'],'KD task parity');
    $prices=$s->report(55)[1];
    $levels=$s->report(54)[1];
    $ideas=$s->report(52)[1];
    [, $costs,$caption]=$s->report(72);
    $total=0;
    foreach($costs as $i=>[$phrase,$clicks,$price,$cost,$volume,$rank]){
        researchCheck($levels[$i]===[$phrase,Sample::TERMS[$i][4]]&&$prices[$i]===[$phrase,$price],'country prices and KD');
        researchCheck($ideas[$i][0]===$phrase&&$ideas[$i][2]===$volume&&in_array($ideas[$i][3],Sample::IDEA_INPUT['keywords'],true),'seed scope');
        $cents=(int)round($price*100)*$clicks;
        researchCheck($clicks===(int)round($volume*.3/$rank)&&$cost===number_format($cents/100,2,'.',''),'cost per phrase');
        $total+=$cents;
    }
    researchCheck(str_contains($caption,'9/9')&&str_ends_with($caption,'$'.number_format($total/100,2,'.','')),'total costs');
}
$repeated=[
    ['domain'=>'Rival.example','position'=>9],
    ['domain'=>'rival.example.','position'=>2],
    ['domain'=>'rival.example','position'=>11],
    ['domain'=>'blog.rival.example','position'=>10],
    ['domain'=>'outside.example','position'=>100],
    ['domain'=>'invalid host','position'=>1],
    ['domain'=>'unranked.example','position'=>null],
    ['domain'=>'zero.example','position'=>0],
    ['domain'=>'invalid.example','position'=>101]
];
foreach([$repeated,array_reverse($repeated)] as $list){
    $unique=Reports::bestRanks($list);
    ksort($unique);
    researchCheck($unique===['blog.rival.example'=>10,'outside.example'=>100,'rival.example'=>2],'best organic rank per host');
}
$case=new Reports('VELO.Example.',0,0,0,0,10,'en');
researchCheck($case->host==='velo.example'&&!in_array($case->host,array_column($case->report(47)[1],0),true),'exclude normalized project');
$case->ranks[$case->competitor][0]=null;
unset($case->ranks[$case->host][1]);
researchCheck($case->report(50)[1][0][4]==='—'&&$case->report(50)[1][1][4]==='—','no lead for missing ranks');
researchCheck($case->report(82)[1][0][2]==='—'&&$case->report(82)[1][0][3]==='—','unobserved competitor cannot win');
foreach(['ru','uk','en'] as $locale)foreach([0,1] as $market)foreach([0,1] as $device)foreach([0,1] as $rival){
    $site=new Reports('velo.example',$market,$device,0,$rival,10,$locale);
    $expected=[];$projectCount=0;
    foreach($site->ideas as $i=>$idea){
        $hosts=array_unique(array_column(Sample::serp($site->host,$i,$market,$device,6,10),'domain'));
        if(!in_array($site->host,$hosts,true))continue;
        ++$projectCount;
        foreach($hosts as $domain)if($domain!==$site->host)$expected[$domain][]=$idea['keyword'];
    }
    [, $matches,$note]=$site->report(47);
    researchCheck(count($matches)===count($expected)&&str_contains($note,$projectCount.'/9'),'competitor scope');
    $lastCount=PHP_INT_MAX;$lastSite='';
    foreach($matches as [$domain,$count,$percent,$queries]){
        researchCheck($count<$lastCount||($count===$lastCount&&strcmp($lastSite,$domain)<0),'deterministic order');
        researchCheck($count===count($expected[$domain])&&$percent===round(100*$count/$projectCount,1)
            &&explode(', ',$queries)===$expected[$domain],'query overlap evidence');
        $lastCount=$count;$lastSite=$domain;
    }
    $gaps=$site->gaps();
    $urls=array_column($site->report(49)[1],0);
    foreach($site->report(82)[1] as $i=>[$url,$format,$top,$gap,$phrase,$rank,$own]){
        researchCheck(in_array($url,$urls,true)&&$phrase===$site->ideas[$i]['keyword']&&$format!=='','page format evidence');
        researchCheck($rank===$site->ranks[$site->competitor][$i]&&$own===$site->ranks[$site->host][$i]
            &&($top==='✓')===($rank<=10)&&($gap==='✓')===isset($gaps[$i]),'content strategy rank scope');
    }
}
researchCheck(AIVisiory\Research\AdviceEvidence::guide(91)[0]===51,'economics needs demand and both ranks');
foreach(['ru','uk','en'] as $lang){
    $loss=false;
    foreach([0,1] as $market)foreach([0,1] as $device)foreach([0,1] as $rival){
        $scope=new Reports('velo.example',$market,$device,0,$rival,20,$lang);
        [, $economics,$note]=$scope->report(91);
        $basis=$scope->report(51)[1];
        $source=array_column($basis,null,0);
        researchCheck(count($economics)===count($source)&&str_contains($note,'≥ 108'),'profit threshold and gap count');
        foreach($scope->report(53)[1] as $i=>[$phrase,$volume,$city,$month]){
            $idea=$scope->ideas[$i];
            researchCheck([$phrase,$volume,$city,$month]===[$idea['keyword'],$idea['search_volume'],Sample::MARKETS[$market],'2026-11'],'volume context');
        }
        $days=$scope->report(57)[1];
        $single=$scope->report(44)[1];
        foreach($days as $day=>$row){
            researchCheck([$row[0],$row[1],$row[4]]===$single[$day],'project history parity');
            foreach([1,2,3] as $column)
                researchCheck($row[$column+3]===($day?sprintf('%+d',$days[$day-1][$column]-$row[$column]):'—'),'per-domain rank movement');
        }
        $plan=$scope->report(83)[1];
        $schedule=$scope->report(92)[1];
        researchCheck(count($plan)===count($source)&&count($schedule)===3*count($source),'all gaps scheduled');
        foreach([83=>$plan,92=>$schedule] as $service=>$expectedRows){
            [$request]=Requests::plan($scope,$service,$catalog);
            $payload=json_decode($request['body']['messages'][1]['content'],true,16,JSON_THROW_ON_ERROR);
            researchCheck($payload['baseline']===$expectedRows&&!$request['send_allowed']
                &&!$request['network_called']&&!$request['billing_eligible'],'local plan and provider payload');
        }
        $start=new DateTimeImmutable('2026-12-01');
        $demand=PHP_INT_MAX;
        $seen=[];
        foreach($plan as $i=>[$date,$topic,$term,$path,$volume,$rank,$other]){
            researchCheck(!isset($seen[$term])&&$source[$term]===[$term,$other,$rank,$volume]&&$volume<=$demand,'unique ordered gap evidence');
            $seen[$term]=true;
            $demand=$volume;
            researchCheck($date===$start->modify('+'.(3*$i).' days')->format('Y-m-d'),'content audit date');
            foreach(['1–30','31–60','61–90'] as $stage=>$days){
                [$window,$due,$query,$url,$baseline,$action,$check]=$schedule[$i+$stage*count($plan)];
                $offset=$start->diff(new DateTimeImmutable($due))->days;
                researchCheck([$window,$query,$url,$baseline]===[$days,$term,$path,$rank]&&$action&&$check
                    &&$offset===30*$stage+3*$i&&$offset<30*($stage+1),'phase deadline and page');
            }
        }
        $last=INF;
        foreach($economics as [$keyword,$path,$rank,$volume,$current,$target,$gain,$profit,$label]){
            [, $rivalRank,$projectRank,$monthly]=$source[$keyword];
            researchCheck($rivalRank<=10&&$projectRank>10&&$rank===$projectRank&&$volume===$monthly,'gap input');
            researchCheck($current===(int)round($monthly*.3/$rank)&&$target===(int)round($monthly*.1)
                &&$gain===$target-$current,'click delta');
            researchCheck($profit===round($gain*.02*35-75,2)&&$profit<=$last,'profit order');
            $expected=$gain>=108?'Прибыль|Прибуток|Profit':'Убыток|Збиток|Loss';
            researchCheck($label===$scope->t($expected),'loss label');
            $loss=$loss||$profit<0;
            unset($source[$keyword]);
            $last=$profit;
        }
        researchCheck(!$source,'all eligible gaps ranked once');
    }
    researchCheck($loss,'loss scenario shown');
}
// The exact Ads task may have a measured zero, a null and a missing series in the same response.
foreach(['ru','uk','en'] as $locale)foreach([0,1] as $city){
    $base=new Reports('velo.example',$city,0,1,0,10,$locale);
    $task=Requests::plan($base,53,$catalog)[0]['body'][0];
    $observations=array_map(static fn($idea)=>['keyword'=>$idea['keyword'],'search_volume'=>$idea['search_volume'],
        'monthly_searches'=>$idea['trend']],$base->ideas);
    $observations[1]['search_volume']=null;
    $observations[1]['monthly_searches']=null;
    $observations[4]['search_volume']=0;
    $wrapped=['tasks_error'=>0]+Sample::envelope($task,array_reverse($observations));
    $partial=new Reports('velo.example',$city,0,1,0,10,$locale,$wrapped);
    foreach(range(44,92) as $id){
        [$head,$rows]=$partial->report($id);
        foreach($rows as $row)researchCheck(count($head)===count($row),'partial response row width '.$id);
        foreach(Requests::plan($partial,$id,$catalog) as $preview)
            researchCheck(!$preview['network_called']&&!$preview['send_allowed']&&!$preview['billing_eligible'],'offline partial preview');
    }
    $blank=$partial->ideas[1]['keyword'];
    $free=$partial->ideas[4]['keyword'];
    researchCheck($partial->report(50)[1][1][3]==='—'&&$partial->report(52)[1][1][2]==='—','missing volume visible');
    researchCheck($partial->report(53)[1][1]===[$blank,'—',Sample::MARKETS[$city],'—'],'no fallback from other city or country');
    researchCheck(!$partial->report(56)[1]&&!$partial->report(87)[1],'no synthetic monthly series or forecast');
    $forecastRequest=Requests::plan($partial,87,$catalog)[0];
    $facts=json_decode($forecastRequest['body']['messages'][1]['content'],true,16,JSON_THROW_ON_ERROR);
    researchCheck($facts['actions']===['insufficient']&&!$facts['baseline'],'empty forecast tells model to abstain');
    foreach([48,49,58,59,72] as $id)researchCheck(str_contains($partial->report($id)[2],'8/9'),'measured coverage '.$id);
    $cost=$partial->report(72)[1];
    researchCheck($cost[1][1]==='—'&&$cost[1][3]==='—'&&$cost[4][1]===0&&$cost[4][3]==='0.00','missing and measured zero differ');
    foreach([51=>0,83=>2,89=>0,91=>0,92=>2] as $service=>$column)
        researchCheck(!in_array($blank,array_column($partial->report($service)[1],$column),true),'unknown excluded '.$service);
    $profits=array_column($partial->report(91)[1],null,0);
    researchCheck(array_slice($profits[$free],3,5)===[0,0,0,0,-75.0],'zero volume retains spend');
    // A missing aggregate and a missing monthly series are independent.
    $single=$observations;
    $single[1]['monthly_searches']=$base->ideas[1]['trend'];
    $single[4]['monthly_searches']=null;
    $different=['tasks_error'=>0]+Sample::envelope($task,$single);
    $seriesOnly=new Reports('velo.example',$city,0,1,0,10,$locale,$different);
    $volumeOnly=new Reports('velo.example',$city,0,4,0,10,$locale,$different);
    researchCheck(count($seriesOnly->report(56)[1])===6&&count($seriesOnly->report(87)[1])===1
        &&$seriesOnly->report(53)[1][1][1]==='—','observed months independent of unknown aggregate');
    researchCheck(!$volumeOnly->report(56)[1]&&!$volumeOnly->report(87)[1]
        &&$volumeOnly->report(53)[1][4][1]===0,'no inference of months from aggregate');
    $allMissing=array_map(static fn($row)=>['search_volume'=>null,'monthly_searches'=>null]+$row,$observations);
    $emptyScope=new Reports('velo.example',$city,0,1,0,10,$locale,['tasks_error'=>0]+Sample::envelope($task,$allMissing));
    foreach([48,49,51,56,58,59,83,87,89,91,92] as $id)
        researchCheck(!$emptyScope->report($id)[1],'no traffic estimate or recommendation without demand '.$id);
    researchCheck(count($emptyScope->report(50)[1])===9&&count($emptyScope->report(55)[1])===9,
        'positions and CPC available independently');
    $partial->ideas[4]['search_volume']=4200;
    $partial->ranks[$partial->host][4]=15;
    $profit=array_column($partial->report(91)[1],null,0)[$free];
    researchCheck(array_slice($profit,3,5)===[4200,84,420,336,160.2],'refresh baseline with updated rank and volume');
    foreach(['market','cost','missing','duplicate','negative','wrong series','count'] as $invalid){
        $bad=$wrapped;
        $slot=&$bad['tasks'][0];
        switch($invalid){
            case 'market':$slot['data']['location_name']=Sample::MARKETS[1-$city];break;
            case 'cost':$slot['cost']=.001;break;
            case 'missing':unset($slot['result'][0]['search_volume']);break;
            case 'duplicate':$slot['result'][1]=$slot['result'][0];break;
            case 'negative':$slot['result'][0]['search_volume']=-1;break;
            case 'wrong series':$slot['result'][0]['monthly_searches']='bad';break;
            case 'count':$slot['result_count']=0;break;
        }
        unset($slot);
        try{
            Sample::ideas($city,$bad);
            researchCheck(false,'unsafe envelope '.$invalid);
        }catch(DomainException|UnexpectedValueException $error){
            researchCheck(true,'rejected envelope '.$invalid);
        }
    }
}
echo "PASS $n checks, 49 demo services, 39 existing operations, 3 languages, zero live requests\n";
