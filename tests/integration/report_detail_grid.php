<?php
declare(strict_types=1);
use AIVisiory\ServiceWorkbench\ReportDetailGrid;
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/ServiceWorkbench/ReportDetailGrid.php';
$check=static function(bool $pass,string $name):void{if(!$pass)throw new RuntimeException($name);};
$f=new LargeDatasetFixture();
$db=$f->db;
[$project,$other]=$f->projects;
try{
    $insert=$db->prepare("INSERT INTO service_runs(tenant_id,project_id,user_id,service_id,request_key,input_sha256,analyzer_version,source,state,issues,report_json)
        VALUES(?,?,?,?,?,?,'fixture','USER_SUPPLIED_DATA','PARTIAL',0,?)");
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
        $insert->execute([$f->tenant,$project,$f->user,$service,bin2hex(random_bytes(16)),random_bytes(32),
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
}finally{
    $db->prepare('DELETE FROM service_runs WHERE tenant_id=?')->execute([$f->tenant]);
    $f->cleanup();
}
echo "PASS scoped saved report grids, 3 locales, all 14 columns, 20+20+3, numeric ordering and literal search\n";
