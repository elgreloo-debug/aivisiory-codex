<?php
declare(strict_types=1);
use AIVisiory\ServiceWorkbench\{Store,ReportDetailGrid,CompactServiceResponse,View};
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../../src/ServiceWorkbench/CompactServiceResponse.php';
require_once __DIR__.'/../../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../../src/ServiceWorkbench/ServiceJourney.php';
$f=new LargeDatasetFixture();
$db=$f->db;
[$project,$other]=$f->projects;
$verify=static function(bool $pass,string $name):void{if(!$pass)throw new RuntimeException($name);};
$save=static fn($rows,$token)=>Store::save($db,$f->tenant,$f->user,$project,'technical_seo',
    ['url_inventory'=>['root'=>'https://large.example/','observed_at'=>'2026-12-01T10:00:00Z',
        'inventory_complete'=>false,'records'=>$rows]],$token,'ru');
$show=static fn($id,$query,$lang='ru')=>ReportDetailGrid::render($db,$f->tenant,$f->user,$project,$id,$lang,$query);
$load=static fn($id)=>Store::get($db,$f->tenant,$f->user,$project,$id);
$ids=static function($html){
    preg_match_all('/data-row-id="(\d+)"/',$html,$m);
    return array_map('intval',$m[1]);
};
try{
    $source=$expected=[];
    for($i=0;$i<43;$i++){
        $url='https://large.example/'.($i===30?'one_%25?q=A&n=5':sprintf('page-%02d',43-$i));
        $n=2+($i%4);
        $first=count($source)+1;
        for($j=0;$j<$n;$j++){
            $source[]=['url'=>($j===0?$url:str_replace('large.example/','LARGE.example:443/section/../',$url).'#'.$j)];
            if($j)$expected[]=['normalized_url'=>$url,'first_record'=>$first,'repeat_record'=>count($source),'occurrences'=>$n];
        }
    }
    $key=bin2hex(random_bytes(16));
    $id=$save($source,$key)['report_id'];
    $verify($save($source,$key)['replayed']&&$save($source,bin2hex(random_bytes(16)))['report_id']!==$id,'retry vs rerun');
    $saved=$load($id);
    $verify(ReportDetailGrid::eligible($saved),'eligible');
    $compact=CompactServiceResponse::prepare($saved,'compact');
    $verify($compact['detail_grid']['count']===count($expected)&&!str_contains(json_encode($compact),'page-'),'compact');
    $fragment=['detail_fragment'=>'1'];
    foreach(['normalized_url','first_record','repeat_record','occurrences'] as $column)foreach(['asc','desc'] as $dir){
        $sorted=$expected;
        usort($sorted,static fn($a,$b)=>(($dir==='asc'?1:-1)*($a[$column]<=>$b[$column]))
            ?:strcmp($a['normalized_url'],$b['normalized_url'])?:($a['repeat_record']<=>$b['repeat_record']));
        $all=[];
        for($page=1;$page<=ceil(count($expected)/20);$page++){
            $html=$show($id,$fragment+['detail_page'=>$page,'detail_sort'=>$column,'detail_dir'=>$dir]);
            $chunk=$ids($html);
            $verify(count($chunk)<=20,'bounded fragment');
            array_push($all,...$chunk);
        }
        $verify($all===array_column($sorted,'repeat_record'),'sort '.$column.' '.$dir);
    }
    foreach(['en','ru','uk'] as $lang){
        $html=$show($id,['detail_q'=>'_%25'],$lang);
        $verify(count($ids($html))===3&&str_contains($html,'q=A&amp;n=5'),'literal search and escaping');
        $view=View::render($saved,$lang,$html);
        $verify(!str_contains($view,'page-43')&&str_contains($view,'data-full-report'),'no preview leaks');
        $verify($ids($show($id,$fragment+['detail_q'=>'#2'],$lang))===[2],'exact repeat');
        $verify($ids($show($id,$fragment+['detail_q'=>'#3'],$lang))===[4,5],'exact first');
        $verify(!$ids($show($id,$fragment+['detail_q'=>'#9000'],$lang)),'empty');
    }
    foreach([[$f->other,$project],[$f->user,$other]] as [$u,$p]){
        try{ReportDetailGrid::render($db,$f->tenant,$u,$p,$id,'ru',[]);throw new LogicException('foreign inventory');}
        catch(RuntimeException $e){$verify($e->getMessage()==='LOCAL_REPORT_NOT_FOUND','isolation');}
    }
    $verify($load($id)===$saved,'immutable');
    $many=[];
    for($i=0;$i<2500;$i++){
        $many[]=$many[]=['url'=>'https://large.example/'.str_repeat('p',145).sprintf('%04d',$i)];
    }
    $bulk=$save($many,bin2hex(random_bytes(16)))['report_id'];
    $big=$load($bulk);
    $verify(strlen(json_encode($big))>524288&&count($big['result']['detail']['duplicate_addresses'])===2500,'full 2500');
    $verify($ids($show($bulk,$fragment+['detail_q'=>'pp2499']))===[5000],'last address');
    $verify($ids($show($bulk,$fragment+['detail_page'=>125]))===range(4962,5000,2),'last page');
    $single=array_fill(0,5000,['url'=>'https://large.example/group']);
    $long=$save($single,bin2hex(random_bytes(16)))['report_id'];
    $verify($ids($show($long,$fragment+['detail_page'=>250]))===range(4982,5000),'one group 5000 records');
    $verify($ids($show($long,$fragment+['detail_q'=>'#5000']))===[5000],'exact final');
    $bad=[...$single,$single[0]];
    try{$save($bad,bin2hex(random_bytes(16)));throw new LogicException('5001 accepted');}
    catch(InvalidArgumentException $e){$verify($e->getMessage()==='INVALID_ROWS','5001 rejected');}
    echo 'PASS inventory MySQL 8 orders, 3 locales, owner, project, retry, rerun, 2500 groups, 4999 repeats, 5001 rejected, full ',
        strlen(json_encode($big)),' compact ',strlen(json_encode(CompactServiceResponse::prepare($big,'compact'))),PHP_EOL;
}finally{
    $db->prepare('DELETE FROM service_runs WHERE tenant_id=?')->execute([$f->tenant]);
    $f->cleanup();
}
