<?php
declare(strict_types=1);
use AIVisiory\Google\GaTable;
use AIVisiory\ServiceWorkbench\{Store,ReportDetailGrid,CompactServiceResponse,View};
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Google/GaTable.php';
require_once __DIR__.'/../../src/ServiceWorkbench/CompactServiceResponse.php';
require_once __DIR__.'/../../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../../src/ServiceWorkbench/ServiceJourney.php';
$f=new LargeDatasetFixture();
$db=$f->db;
[$project,$other]=$f->projects;
$verify=static function(bool $pass,string $name):void{if(!$pass)throw new RuntimeException($name);};
$show=static fn($id,$query,$lang='ru')=>ReportDetailGrid::render($db,$f->tenant,$f->user,$project,$id,$lang,$query);
$load=static fn($id)=>Store::get($db,$f->tenant,$f->user,$project,$id);
$ids=static function($html){
    preg_match_all('/data-row-id="(\d+)"/',$html,$m);
    return array_map('intval',$m[1]);
};
$header="# Property: large.example\n# Start date: 20261201\n# End date: 20261231\n";
$titles=$header."Page title and screen class,Views,Event count,Key events\n";
$landing=$header."Landing page,Sessions,Key events,Session key event rate\n";
$nonce=bin2hex(random_bytes(16));
$save=static fn(string $body,string $key)=>GaTable::parse($body,'large.example')->save($db,$f->tenant,$f->user,$project,'ru',$key);
try{
    $t=$l='';
    for($i=0;$i<46;$i++){
        $label=sprintf('Item-%02d',$i);
        $t.=$label.','.($i+1).','.($i%4).','.($i%11).'.'.($i%7)."\n";
        $l.='/'.$label.','.(2*($i+1)).','.($i+3).",0.5\n";
    }
    foreach([[$titles.$t,['title','views','events','keys']],[$landing.$l,['path','sessions','keys','converted','status']]] as [$body,$cols]){
        $id=$save($body,$nonce)['report_id'];
        $verify($save($body,$nonce)['replayed'],'replay');
        $verify($save(str_replace('Item-00','Other-00',$body),$nonce)['report_id']!==$id,'changed label');
        $verify($save($body,bin2hex(random_bytes(16)))['report_id']!==$id,'new execution');
        $saved=$load($id);
        $rows=$saved['result']['detail']['ga_table']['rows'];
        $verify(count($rows)===46&&ReportDetailGrid::eligible($saved),'eligible');
        $compact=CompactServiceResponse::prepare($saved,'compact');
        $verify($compact['detail_grid']['count']===46&&!str_contains(json_encode($compact),'Item-00'),'compact');
        foreach($cols as $index=>$key)foreach(['asc','desc'] as $dir){
            $expected=range(1,46);
            usort($expected,static function($a,$b)use($rows,$index,$dir){
                $cmp=$rows[$a-1][$index]<=>$rows[$b-1][$index];
                return $cmp?($dir==='asc'?$cmp:-$cmp):$a<=>$b;
            });
            $all=[];
            foreach([1,2,3] as $page){
                $chunk=$ids($show($id,['detail_fragment'=>'1','detail_sort'=>$key,'detail_dir'=>$dir,'detail_page'=>$page]));
                $verify(count($chunk)<=20,'bound');
                array_push($all,...$chunk);
            }
            $verify($expected===$all,'incorrect order '.$key.' '.$dir);
        }
        foreach(['ru','uk','en'] as $lang){
            $verify($ids($show($id,['detail_q'=>'iTeM-00','detail_fragment'=>'1'],$lang))===[1],'late search '.$lang);
            $view=View::render($saved,$lang,$show($id,[],$lang));
            $verify(str_contains($view,'data-full-report')&&!str_contains($view,'Item-00'),'bounded HTML');
        }
        foreach([[$f->other,$project],[$f->user,$other]] as [$u,$p]){
            try{ReportDetailGrid::render($db,$f->tenant,$u,$p,$id,'ru',['detail_fragment'=>'1']);throw new LogicException('foreign access');}
            catch(RuntimeException $e){$verify($e->getMessage()==='LOCAL_REPORT_NOT_FOUND','isolation');}
        }
        $verify($load($id)===$saved,'unchanged');
    }
    $edge=$save($landing."(not set),2,0,0.5\n(not set),2,1,0.5\n/z,3,1,0.25\n/q,0,2,0\n/w,2,0,0\n",$nonce)['report_id'];
    $z=$save($landing."/a,100,0,0\n/b,99,0,0\n/c,120,0,0.5\n(not set),130,0,0\n",$nonce)['report_id'];
    $verify(count($ids($show($z,['detail_q'=>'100+ сеансов без событий'])))===1,'high traffic, no key events');
    $verify(count($ids($show($z,['detail_q'=>'Розбіжності'],'uk')))===1,'issues filter');
    $unknown=$show($edge,['detail_q'=>'Без пути']);
    $verify(count($ids($unknown))===2&&substr_count($unknown,'>Без пути</td>')===3&&!str_contains($unknown,'Без названия'),'unknown paths');
    $verify(count($ids($show($edge,['detail_q'=>'Більше'],'uk')))===1,'localized problem');
    $verify(count($ids($show($edge,['detail_q'=>'Fractional'],'en')))===1,'fractional');
    $verify(count($ids($show($edge,['detail_q'=>'—'])))===3,'unavailable');
    $verify(count($ids($show($edge,['detail_q'=>'События без сеансов'])))===1,'no sessions');
    $edge=$save($titles."<b>_100%</b>,0,3,0.0000000001\n,0,0,0\n",$nonce)['report_id'];
    $verify(str_contains($show($edge,['detail_q'=>'_100%']),'&lt;b&gt;_100%&lt;/b&gt;'),'literal escaped');
    $verify(str_contains($show($edge,['detail_q'=>'0,0000000001']),'0,0000000001'),'fractional key events');
    $verify(count($ids($show($edge,['detail_q'=>'Без названия'])))===1,'untitled');
    foreach([$titles,$landing."//a,1,1,2\n",$titles.$t.$t,str_replace('large.example','other.example',$titles.$t)] as $invalid){
        try{$save($invalid,$nonce);throw new LogicException('bad import');}
        catch(InvalidArgumentException $e){}
    }
    $bad=GaTable::parse(str_replace('large.example','other.example',$landing.$l),'other.example');
    try{$bad->save($db,$f->tenant,$f->user,$project,'ru',$nonce);throw new LogicException('wrong domain');}
    catch(RuntimeException $e){$verify($e->getMessage()==='FORBIDDEN','domain');}
    try{Store::save($db,$f->tenant,$f->user,$project,'ga4',$bad->summary,$nonce);throw new LogicException('summary only');}
    catch(InvalidArgumentException $e){}
    $mass='';
    for($i=0;$i<10000;$i++)$mass.=sprintf("Row-%04d-%s,%d,0,0\n",$i,str_repeat('x',80),$i);
    $big=$save($titles.$mass,$nonce)['report_id'];
    $large=$load($big);
    $ui=CompactServiceResponse::prepare($large,'compact');
    $verify($ui['detail_grid']['count']===10000,'capacity');
    $summary=Store::get($db,$f->tenant,$f->user,$project,$big,gridSummary:true);
    $verify($summary===$ui&&ReportDetailGrid::eligible($summary),'MySQL projection');
    $verify($load($big)===$large,'full export after projection');
    $verify(count($ids($show($big,['detail_fragment'=>'1','detail_page'=>500])))===20,'last window');
    $verify($ids($show($big,['detail_fragment'=>'1','detail_q'=>'Row-0000'] ))===[1],'last search');
    try{$save($titles.$mass."another,1,0,0\n",$nonce);throw new LogicException('oversize');}catch(InvalidArgumentException $e){}
    echo 'PASS GA4 18 orders, 3 locales, replay, isolation, 10000 titles, full ',strlen(json_encode($large)),
      ' compact ',strlen(json_encode($ui)),PHP_EOL;
}finally{
    $db->prepare('DELETE FROM service_runs WHERE tenant_id=?')->execute([$f->tenant]);
    $f->cleanup();
}
