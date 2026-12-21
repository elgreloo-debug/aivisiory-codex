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
echo "PASS $n checks, 49 demo services, 39 existing operations, 3 languages, zero live requests\n";
