<?php
declare(strict_types=1);
use AIVisiory\Research\History;
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../support/ScheduledReportFixture.php';
$verify=static function(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);};
$refuse=static function(callable $fn):void{
    try{$fn();}catch(InvalidArgumentException){return;}catch(RuntimeException $e){if($e->getMessage()==='FORBIDDEN')return;throw $e;}
    throw new RuntimeException('accepted invalid request');
};
$keys=static function($html){
    preg_match_all('/data-row-id="([0-9]+)-([0-9]+)"/',$html,$out);
    return array_map('intval',$out[1]);
};
$f=new LargeDatasetFixture();
try{
    [$store,$ids,$insert]=scheduledFixture($f);
    $home=$store->livePage(2,0,0,['view'=>'history'],'ru');
    $verify(!isset($home['checks'])&&!str_contains($home['scheduled'],'sample-43')&&strlen($home['scheduled'])<24000,'payload');
    $verify($keys($home['scheduled'])===array_slice(array_reverse($ids['runs']),0,20),'most recent');
    $orders=0;
    foreach(['runs'=>['time','id','metrics','overviews'],
        'metrics'=>['time','version','provider','day','scope','mentions','citations','recommendations','voice'],
        'overviews'=>['time','date','keyword','sources'],
        'alerts'=>['time','version','review','retry','status']] as $view=>$columns){
        $alerts=$view==='alerts';
        $p=$alerts?'alerts_':'geo_';
        foreach($alerts?[11,13,14]:[2] as $kind){
            $expected=$ids[$alerts?$kind:'runs'];
            $get=static fn($args,$lang='ru')=>$alerts
                ?$store->scheduleTable($kind,['alerts_fragment'=>'1']+$args,$lang,['study'=>$kind])
                :$store->livePage(2,0,0,['geo_fragment'=>'1','geo_view'=>$view]+$args,$lang)['fragment'];
            foreach($columns as $col)foreach(['asc','desc'] as $dir){
                $observed=[];
                for($page=1;$page<=3;$page++){
                    $out=$get([$p.'page'=>$page,$p.'sort'=>$col,$p.'dir'=>$dir]);
                    $batch=$keys($out);
                    $verify(count($batch)===($page===3?3:20)&&str_contains($out,'data-total="43"'),'window');
                    array_push($observed,...$batch);
                }
                $sorted=$observed;
                sort($sorted);
                $verify($expected===$sorted,"coverage $view $col $dir");
                $asc=$dir==='asc';
                if($col==='recommendations')$asc=!$asc;
                if($col==='citations'){
                    $first=array_shift($expected);
                    $ordered=$asc?$expected:array_reverse($expected);
                    $ordered[]=$first;
                    array_unshift($expected,$first);
                }elseif(in_array($col,['day','scope','metrics','overviews'],true))$ordered=array_reverse($expected);
                elseif($alerts&&in_array($col,['retry','review','status'],true)){
                    $ordered=$expected;
                    $labels=['Нет замечаний','Повторить проверку','Есть замечания','Ошибка формата. Нужен новый файл.'];
                    $values=[];
                    foreach($expected as $i=>$id){
                        $n=$i+1;
                        $values[$id]=$col==='status'?$labels[$n===1?3:($n%9?2:($n%3?1:0))]:($n===1?null:$n%($col==='review'?9:3));
                    }
                    usort($ordered,static function($a,$b)use($values,$asc){
                        if($values[$a]===null||$values[$b]===null)return ($values[$a]===null)<=>($values[$b]===null);
                        return (($values[$a]<=>$values[$b])*($asc?1:-1))?:($b<=>$a);
                    });
                }else $ordered=$asc?$expected:array_reverse($expected);
                $verify($ordered===$observed,"order $view $col $dir");
                $orders++;
            }
            foreach(['ru'=>'Ошибка формата','uk'=>'Помилка формату','en'=>'Invalid format'] as $lang=>$invalid){
                $needle=match($view){'runs'=>'2026-11-02','alerts'=>$invalid,default=>'sample-01'};
                $found=$get([$p.'q'=>$needle],$lang);
                $verify($keys($found)===[$expected[0]],"late search $view $lang");
                if($alerts)$verify(!str_contains($found,'&amp;version='),'invalid version');
                if($view==='overviews')$verify(str_contains($found,'&lt;b&gt;%_&lt;/b&gt;')&&$keys($get(['geo_q'=>'%_']))===[$expected[0]],'literal');
                if($view==='metrics')$verify(str_contains($found,'>—</td>')&&str_contains($found,'>1 / 100</td>'),'unavailable citation');
            }
            $refuse(fn()=>$get([$p.'sort'=>'bad']));
            $refuse(fn()=>$get([$p.'max'=>'1a']));
            $refuse(fn()=>$get([$p.'blocks'=>'2']));
        }
    }
    $args=['geo_view'=>'metrics','geo_fragment'=>'1'];
    $run=$ids['runs'][0];
    $verify($keys($store->livePage(2,0,0,['geo_run'=>(string)$run]+$args,'en')['fragment'])===[$run],'single run');
    $refuse(fn()=>$store->livePage(2,0,0,['geo_run'=>(string)$ids[11][0]]+$args,'en'));
    $refuse(fn()=>$store->livePage(2,0,0,['geo_view'=>'unknown']+$args,'en'));
    $refuse(fn()=>$store->livePage(2,0,0,['versions_fragment'=>'1']+$args,'en'));
    $refuse(fn()=>$store->livePage(1,0,0,$args,'en'));
    $refuse(fn()=>$store->scheduleTable(12,[],'en',[]));
    foreach([[$f->other,0,'large.example'],[$f->user,1,'second.example'],[$f->user,0,'second.example']] as [$u,$index,$host]){
        $other=new History($f->db,$f->tenant,$u,$f->projects[$index],$host);
        $refuse(fn()=>$other->livePage(2,0,0,['geo_run'=>(string)$run]+$args,'en'));
        $refuse(fn()=>$other->scheduleTable(11,['alerts_fragment'=>'1'],'en',['version'=>9999999]));
    }
    $new=$insert(4,['metrics'=>[],'overviews'=>[]]);
    $pinned=['geo_max'=>(string)end($ids['runs']),'geo_page'=>'2','geo_fragment'=>'1'];
    $verify($keys($store->livePage(2,0,0,$pinned,'en')['fragment'])===array_slice(array_reverse($ids['runs']),20,20),'pinned');
    $verify($keys($store->livePage(2,0,0,[],'en')['scheduled'])[0]===$new,'fresh reload');
    $store->schedule(14);
    $verify($store->livePage(2,0,0,[],'uk')['interval']===14,'interval');
    $store->schedule(0);
    echo "PASS scheduled checks, 43 runs, 3 studies, $orders orders, three locales, membership, run scope, snapshot and failures\n";
}finally{$f->cleanup();}
