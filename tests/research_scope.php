<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Research/Page.php';
use AIVisiory\Research\{AdviceEvidence,Page,Reports,Requests,Sample};

$catalog=json_decode(file_get_contents(__DIR__.'/../config/research_services.json'),true,16,JSON_THROW_ON_ERROR);
$count=0;
function verifyScopeResearch(bool $ok,string $label):void {
    if (!$ok) throw new RuntimeException($label);
}
verifyScopeResearch(AdviceEvidence::guide(90)[0]===50,'chat links must include non-gap queries');
verifyScopeResearch(AdviceEvidence::guide(86)[0]===50,'coverage requires all ranks');
foreach(['ru','uk','en'] as $lang){
    foreach([0,1] as $market)foreach([0,1] as $device){
        $sources=null;
        foreach([0,1] as $rival)foreach(array_keys(Sample::TERMS) as $index){
            $s=new Reports('project-test.example',$market,$device,$index,$rival,10,$lang);
            $comparison=$s->report(50)[1][$index];
            $chat=$s->report(90)[1];
            verifyScopeResearch($chat===[$comparison],'selected row');
            verifyScopeResearch($comparison===[$s->ideas[$index]['keyword'],$s->ranks[$s->competitor][$index],
                $s->ranks[$s->host][$index],$s->ideas[$index]['search_volume'],
                $s->ranks[$s->competitor][$index]-$s->ranks[$s->host][$index]],'rank and demand');
            $request=Requests::plan($s,90,$catalog)[0];
            $facts=json_decode($request['body']['messages'][1]['content'],true,16,JSON_THROW_ON_ERROR);
            verifyScopeResearch($facts['baseline']===$chat && $facts['fields'][1]===$s->competitor
                && $facts['fields'][2]==='project.example' && $request['send_allowed']===false,'Groq scope');
            $overview=$s->report(73)[1];
            $sources??=$overview;
            verifyScopeResearch($sources===$overview,'citations depend on rival or term');
            verifyScopeResearch($overview[7][1]==='✓' && $overview[7][2]==='—' && $overview[0][1]==='×','distinguish no citations');
            $count++;
        }
    }
    foreach(range(44,92) as $service){
        $params=['research'=>(string)$service,'term'=>'7','rival'=>'1','depth'=>'20','market'=>'1','device'=>'1'];
        ob_start();
        Page::render(8,'project-test.example',$lang,$params);
        $html=ob_get_clean();
        $dom=new DOMDocument();
        $dom->loadHTML($html,LIBXML_NOERROR|LIBXML_NOWARNING|LIBXML_NONET);
        $xpath=new DOMXPath($dom);
        foreach($params as $key=>$expected){
            $nodes=$xpath->query("//form[@id='report-filters']//*[@name='$key']");
            verifyScopeResearch($nodes->length===1,"filter count $service $key");
            $node=$nodes->item(0);
            if ($node->tagName==='select') $node=$xpath->query('option[@selected]',$node)->item(0);
            verifyScopeResearch($node->getAttribute('value')===$expected,"lost $key on $service");
        }
        verifyScopeResearch(str_contains($html,match($lang){
            'ru'=>'План API · без отправки','uk'=>'План API · без надсилання','en'=>'API plan · not sent'
        }),'localized plan');
    }
}
echo "PASS $count query contexts and 147 filter forms, no transport\n";

foreach(Sample::MARKETS as $market=>$location){
    $s=new Reports('regional.example',$market,0,0,0,10,'en');
    $local=[];
    foreach($s->ideas as $row){
        $local[]=['keyword'=>$row['keyword'],'search_volume'=>$row['search_volume'],
            'monthly_searches'=>$row['trend'],'source'=>$row['volume_source']];
    }
    verifyScopeResearch(Sample::joinIdeas(array_reverse($s->ideas),array_reverse($local))===$s->ideas,'row order');
    $local[0]['search_volume']=0;
    verifyScopeResearch(Sample::joinIdeas($s->ideas,$local)[0]['search_volume']===0,'zero city volume');
    $missing=$unknown=$duplicate=$local;
    unset($missing[0]['search_volume']);
    $unknown[0]['keyword']='other';
    $duplicate[0]=$duplicate[1];
    foreach([$missing,$unknown,$duplicate,array_slice($local,1)] as $bad){
        try {
            Sample::joinIdeas($s->ideas,$bad);
            throw new RuntimeException('ambiguous or incomplete city result accepted');
        } catch(UnexpectedValueException $e){}
    }
    foreach([52,55,72,80] as $id){
        $tasks=[];
        foreach(Requests::plan($s,$id,$catalog) as $plan){
            verifyScopeResearch(!$plan['network_called']&&!$plan['billing_eligible']&&!$plan['send_allowed'],'transport');
            $tasks[$plan['url']]=$plan['body'][0]['location_name'];
        }
        $prefix='https://api.dataforseo.com/v3/';
        if($id===80){
            verifyScopeResearch($tasks[$prefix.'business_data/google/reviews/task_post']===$location,'business city');
        }else{
            verifyScopeResearch($tasks[$prefix.'dataforseo_labs/google/keyword_ideas/live']==='United States','country');
            if($id===55)verifyScopeResearch(count($tasks)===1,'unused city query');
            else verifyScopeResearch($tasks[$prefix.'keywords_data/google_ads/search_volume/live']===$location,'volume city');
        }
    }
    $reports[$market]=$s;
}
foreach([52,53,56,72,80] as $service)
    verifyScopeResearch($reports[0]->report($service)!==$reports[1]->report($service),'city data');
verifyScopeResearch($reports[0]->report(55)===$reports[1]->report(55),'national CPC');
echo "PASS city volume, country CPC, reviews, reorder and missing data guards\n";

foreach(['ru','uk','en'] as $lang)foreach(Sample::MARKETS as $market=>$city){
    $s=new Reports('velo.example',$market,0,0,0,10,$lang);
    [, $cityRows, $cityNote]=$s->report(78);
    [, $grid, $gridNote]=$s->report(79);
    [, $reviews, $reviewNote]=$s->report(80);
    verifyScopeResearch(str_contains($cityNote,$city)&&str_contains($reviewNote,$city),'market scope');
    verifyScopeResearch($cityRows[1]===($market?[3,'Velo',4.0]:[2,'Velo',3.8]),'independent listings');
    verifyScopeResearch(str_contains($reviewNote,$market?'5/5 · ★ 3 / 5 · ≤ 2 ★ × 2':'5/5 · ★ 3.8 / 5 · ≤ 2 ★ × 1'),'sample rating');
    $fix=$s->reviewAdvice($reviews);
    verifyScopeResearch(str_contains($fix,$city)&&str_contains($fix,$market?'2/5':'1/5')&&!preg_match('/delivery|достав/iu',$fix),'no assumed complaint');
    $listing=Requests::plan($s,78,$catalog)[0]['body'][0];
    verifyScopeResearch($listing['location_name']===$city&&!isset($listing['location_coordinate']),'listing city');
    $plans=Requests::plan($s,79,$catalog);
    verifyScopeResearch(count($plans)===9&&str_contains($gridNote,$market?'TOP 3 · 2/9':'TOP 3 · 3/9'),'grid coverage');
    [$lat,$lon]=Sample::CENTRES[$market];
    foreach($plans as $i=>$plan){
        $task=$plan['body'][0];
        [$y,$x,$zoom]=explode(',',$task['location_coordinate']);
        verifyScopeResearch($zoom==='15z'&&!isset($task['location_name'])&&$listing['keyword']===$task['keyword'],'map search');
        verifyScopeResearch(abs(($y-$lat)*111320-(1-intdiv($i,3))*500)<0.1,'N/S distance');
        verifyScopeResearch(abs(($x-$lon)*111320*cos(deg2rad($lat))-($i%3-1)*500)<0.1,'W/E distance');
        verifyScopeResearch($grid[intdiv($i,3)][$i%3+1]===Sample::GRID[$market][$i],'rank orientation');
    }
    [, $partial, $note]=$s->gridReport([1,null,4,null,3,null,null,null,null]);
    verifyScopeResearch($partial[0][2]==='—'&&str_contains($note,'3/9 · TOP 3 · 2/3'),'missing grid points');
    verifyScopeResearch(str_contains($s->gridReport(array_fill(0,9,null))[2],'0/9 · TOP 3 · —'),'empty grid');
    [, $partial, $note]=$s->reviewReport([[null,'no rating'],[5,'good'],[1,'late']]);
    verifyScopeResearch($partial[0][0]==='—'&&str_contains($note,'2/3 · ★ 3 / 5 · ≤ 2 ★ × 1'),'missing score');
    foreach([[],[[null,'unknown']],[[null,'unknown'],[3,'ok']]] as $input){
        [, $rows, $note]=$s->reviewReport($input);
        verifyScopeResearch($s->reviewAdvice($rows)===null,'no unsupported low review');
        if(count($input)<2)verifyScopeResearch(str_contains($note,'★ — / 5 · ≤ 2 ★ × —'),'unknown average');
    }
}
foreach(['gridReport'=>[[],array_fill(0,9,0),array_fill(0,9,'1'),array_fill(1,9,3)],
         'reviewReport'=>[[[0,'bad']],[[6,'bad']],[['1','bad']],[[2,[]]],[[2]]]] as $method=>$cases){
    foreach($cases as $bad){
        try{
            $s->$method($bad);
            throw new RuntimeException('invalid local observation accepted');
        }catch(InvalidArgumentException){}
    }
}
echo "PASS city and point isolation, 500 m grid orientation, rating coverage and 9 invalid inputs in local reports\n";
