<?php
declare(strict_types=1);
use AIVisiory\Dashboard\{ProjectRepository,ProjectOverview};
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Dashboard/ProjectRepository.php';
require_once __DIR__.'/../../src/Dashboard/ProjectOverview.php';
$f=new LargeDatasetFixture();
$db=$f->db;
$t=$f->tenant;
$u=$f->user;
$db->beginTransaction();
try {
    $host=$db->prepare('INSERT INTO projects(tenant_id,hostname) VALUES(?,?)');
    $member=$db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)');
    for($i=0;$i<23;$i++){
        $host->execute([$t,"date-$i.example"]);
        $id=(int)$db->lastInsertId();
        $member->execute([$t,$id,$u]);
        if($i===0)$active=$id;
    }
    $urls=$db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)');
    $check=$db->prepare('INSERT INTO seo_page_checks(tenant_id,project_id,url_id,user_id,checked_at,http_status,issues,passed,report_json) VALUES(?,?,?,?,?,200,?,?,?)');
    foreach(['alpha','beta'] as $name){
        $url='https://date-0.example/'.$name;
        $urls->execute([$t,$active,$url,hash('sha256',$url,true)]);
        $uid=(int)$db->lastInsertId();
        foreach(['08:00:00',($name==='alpha'?'11:05:00':'09:10:00')] as $n=>$clock){
            $report=['source'=>'LIVE_HTML','url'=>$url,'passed'=>$n,'issues'=>1-$n,'checks'=>[['id'=>'A01']]];
            $check->execute([$t,$active,$uid,$u,'2025-12-31 '.$clock,1-$n,$n,json_encode($report,JSON_THROW_ON_ERROR)]);
        }
    }
    foreach(['added','site','score','urls','checks'] as $sort)foreach(['asc','desc'] as $direction){
        $grid=ProjectRepository::dashboardPage($db,$t,$u,$active,1,['project_sort'=>$sort,'project_dir'=>$direction]);
        $row=array_column($grid['rows'],null,'id')[$active]??[];
        if($grid['total']!==25||$grid['pages']!==2||$row['analysis_count']!=4||$row['url_count']!=2||
            $row['rated']!=2||$row['check_score']!=100)throw new LogicException("Project statistics $sort/$direction");
    }
    if(ProjectRepository::dashboardPage($db,$t,$f->other,$active,1)!==[])throw new LogicException('Membership scope');
    $overview=ProjectOverview::load($db,$t,$u,$active,'all',1);
    if(array_column($overview['rows'],'checked_at')!==['2025-12-31 11:05:00','2025-12-31 09:10:00'])
        throw new LogicException('Latest snapshots not ordered');
    echo "PASS project ranking, latest checks, membership and pagination\n";
    require_once __DIR__.'/../../src/Dashboard/RecentReports.php';
    $ids=[];
    foreach([4,7,3,12,1,0] as $rank=>$count){
        $url='https://date-0.example/report-'.$rank;
        $urls->execute([$t,$active,$url,hash('sha256',$url,true)]);
        $uid=(int)$db->lastInsertId();
        // A previous, more severe report must not be shown after a recheck in the same second.
        foreach([50,$count] as $n){
            $check->execute([$t,$active,$uid,$u,'2025-12-31 12:00:00',$n,0,'{}']);
            $ids[$rank]=(int)$db->lastInsertId();
        }
    }
    foreach([['all',1],['all',2],['pending',1],['clear',1],['issues',1],['issues',2],['unrated',1]] as [$queue,$page]){
        $data=ProjectOverview::load($db,$t,$u,$active,$queue,$page);
        if(array_column($data['recent'],'check_id')!==[$ids[5],$ids[4],$ids[3]]||
            array_column($data['priority'],'check_id')!==[$ids[3],$ids[1],$ids[0]]||
            $data['stats']['unrated']!==1)throw new LogicException("Current project highlights $queue/$page");
        foreach(['ru'=>'Нет оценки','uk'=>'Немає оцінки','en'=>'Not scored'] as $lang=>$label){
            $project=['id'=>$active,'hostname'=>'date.example','created_at'=>'2025-12-31','analysis_count'=>12];
            foreach([[],['sources'=>[]],['sources'=>['ga4']]] as $scope){
                $view=ProjectOverview::render($scope+['overview'=>$data],$project,$lang);
                if(substr_count($view,'data-selected="true"')!==count($scope['sources']??[])||
                    (!empty($scope['sources'])&&!preg_match('/data-selected="true"[^>]*>Google Analytics 4</',$view)))
                    throw new LogicException("Source status $lang");
            }
            $html=ProjectOverview::highlights($data,$active,$lang);
            if(!str_contains($html,$label)||substr_count($html,'#result')!==6||
                !str_contains($html,'queue=issues#project-overview')||
                !str_contains($html,'check_id='.$ids[5].'&amp;lang='.$lang.'#result'))
                throw new LogicException("Highlight links $lang");
        }
    }
    require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
    $import=static function(int $project,string $day,int $n)use($db,$t,$u){
        $data=['_input_origin'=>'USER_IMPORTED','start'=>$day,'end'=>$day,'rows'=>[
            ['date'=>$day,'query'=>'filter','url'=>'https://date-0.example/alpha','clicks'=>$n,'impressions'=>200,'position'=>2.5]
        ]];
        return AIVisiory\ServiceWorkbench\Store::saveWithinTransaction($db,$t,$u,$project,'gsc',$data,bin2hex(random_bytes(16)))['report_id'];
    };
    $import($active,'2025-12-30',17);
    $wanted=$import($active,'2025-12-30',0);
    $import($active,'2025-12-01',10);
    $import($active,'2099-12-01',19);
    $selected=ProjectOverview::load($db,$t,$u,$active,'all',1)['imports']['gsc']??[];
    if((int)($selected['id']??0)!==$wanted||(string)$selected['clicks']!=='0')
        throw new LogicException('Imported report period, same-period replacement or zero clicks');
    if(ProjectOverview::load($db,$t,$u,$id,'all',1)['imports']||ProjectOverview::load($db,$t,$f->other,$active,'all',1)['imports'])
        throw new LogicException('Private import escaped scope');
    echo "PASS imported report period, ties, zero clicks, future dates and project/user scope\n";
    $passed=\AIVisiory\Dashboard\RecentReports::pageForProject($db,$t,$u,$active,1,20,'','passed');
    if($passed['total']!==2)throw new LogicException('Empty check must not count as passed');
    echo "PASS project-wide current highlights, tie order, rechecks, filters and unrated rows\n";
    // Mixed URL lengths and same-second rechecks must not reuse the first check.
    $scope=$f->projects[0];
    $expected=[];
    foreach(['/contacts/','/ru/contacts/','/news/','/ru/empty/','/catalog/','/ru/catalog','/catalog/?type=oil','/','/ru'] as $rank=>$path){
        $url='https://large.example'.$path;
        $urls->execute([$t,$scope,$url,hash('sha256',$url,true)]);
        $uid=(int)$db->lastInsertId();
        foreach([10,$rank] as $issues){
            $report=['source'=>'LIVE_HTML','url'=>$url,'passed'=>10-$issues,'issues'=>$issues,'checks'=>array_fill(0,10,[])];
            $check->execute([$t,$scope,$uid,$u,'2026-01-01 12:00:00',$issues,10-$issues,json_encode($report,JSON_THROW_ON_ERROR)]);
            $expected[$uid]=[(int)$db->lastInsertId(),$issues];
        }
    }
    foreach(['added','site','score','urls','checks'] as $sort){
        $grid=ProjectRepository::dashboardPage($db,$t,$u,$scope,1,['project_sort'=>$sort]);
        $metric=array_column($grid['rows'],null,'id')[$scope];
        if($metric['rated']!=9 || $metric['analysis_count']!=18 || $metric['check_score']!=60)
            throw new LogicException("Inconsistent latest project score $sort");
    }
    foreach(['issues','score','date','url'] as $sort){
        $seen=[];
        foreach([1,2,3] as $page){
            $list=ProjectOverview::pageList($db,$t,$scope,['queue_sort'=>$sort,'queue_page'=>$page]);
            if($list['counts']['findings']!=36 || $list['counts']['issues']!=8 || $list['counts']['clear']!=1)
                throw new LogicException("Wrong URL totals $sort");
            foreach($list['rows'] as $row){
                [$wanted,$issues]=$expected[$row['id']];
                if($row['check_id']!=$wanted || $row['issues']!=$issues || $row['score']!=100-10*$issues)
                    throw new LogicException("Wrong latest check for URL ".$row['id']." ($sort)");
                $seen[$row['id']]=true;
            }
        }
        if(count($seen)!==9)throw new LogicException("Skipped a URL $sort");
    }
    echo "PASS 9 URLs, 18 checks, 5 project sorts and 4 URL sorts\n";
    $pending='https://large.example/en/catalog/';
    $urls->execute([$t,$scope,$pending,hash('sha256',$pending,true)]);
    $pendingId=(int)$db->lastInsertId();
    $filtered=ProjectOverview::load($db,$t,$u,$scope,'all',1,['queue_search'=>'catalog']);
    if($filtered['counts']['pending']!=1 || $filtered['counts']['findings']!=15 ||
        $filtered['stats']['findings']!=36 || $filtered['stats']['checked']!=9 ||
        array_column($filtered['priority'],'issues')!==[8,7,6])
        throw new LogicException('Filtered pages changed project-wide priority or counts');
    $byId=array_column($filtered['rows'],null,'id');
    if(count($byId)!==4 || !isset($byId[$pendingId]) || $byId[$pendingId]['check_id']!==null ||
        $byId[$pendingId]['score']!==null || $byId[$pendingId]['issues']!==null)
        throw new LogicException('A pending language version inherited another URL’s result');
    foreach($byId as $id=>$row){
        if($id!==$pendingId && $row['check_id']!=$expected[$id][0])
            throw new LogicException('Wrong latest check in filtered pages');
    }
    echo "PASS pending language version, filtered checks and project priorities\n";
} finally {
    $f->cleanup();
}
