<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Research/Page.php';
require_once __DIR__.'/../src/ServiceWorkbench/Catalog.php';
use AIVisiory\Research\{Help,Menu,Page,Reports,Requests,Sample};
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
        $sov=array_sum(array_column($s->report(59)[1],2));
        researchCheck(abs($sov-100)<.02,'share total');
        researchCheck(count($s->report(46)[1])===20,'top-20');
        researchCheck(count($s->report(61)[1])===3,'link delta');
        researchCheck($s->report(68)[1][0]===[5,6,1,20.0],'growth');
        researchCheck($s->report(67)[1][0][2]===404,'broken page');
        researchCheck(Help::fix($s,67,[])===null,'no false finding');
        researchCheck(count(Requests::plan($s,79,$catalog))===9,'geo points');
    }
    $review=['ads.example/post','/item','buy cheap links',20,30,200,'sponsored','ads'];
    $second=array_replace($review,[2=>'Other',6=>'nofollow']);
    $links=[$review,$review,$second];
    $report=static fn(int $id)=>$s->linkReport($id,$links)[1];
    researchCheck(array_column($report(60),2)===['sponsored','nofollow'],'preserve distinct placements');
    researchCheck($report(62)===[['ads.example',2,100.0]],'domain denominator');
    researchCheck(array_column($report(63),2)===[50.0,50.0],'anchor shares');
    researchCheck($report(64)===[['ads.example/post','buy cheap links','sponsored']],'review actual rel');
    researchCheck($s->linkReport(64,[array_replace($review,[6=>'nofollow'])])[1][0][2]==='nofollow','nofollow review');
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
echo "PASS $n checks, 49 demo services, 39 existing operations, 3 languages, zero live requests\n";
