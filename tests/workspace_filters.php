<?php
declare(strict_types=1);
require_once __DIR__.'/../src/LocalAnalysis/WorkspaceFilters.php';
require_once __DIR__.'/../src/NetworkAnalysis/NetworkReportStore.php';
use AIVisiory\LocalAnalysis\{WorkspaceFilters,WorkspaceText,LocalReportStore};
use AIVisiory\NetworkAnalysis\NetworkReportStore;

final class WorkspaceListQuery extends PDOStatement {
    public array $args;
    public function __construct(public string $sql){}
    public function execute(?array $params=null):bool{$this->args=$params??[];return true;}
    public function fetchColumn(int $column=0):mixed{return 127;}
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{
        return ['id'=>12,'hostname'=>'example.test'];
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return [];}
}
$db=new class extends PDO {
    public array $queries=[];
    public function __construct(){}
    public function prepare(string $query,array $options=[]):PDOStatement|false{
        return $this->queries[]=new WorkspaceListQuery($query);
    }
};
$check=static function(bool $pass,string $fail):void{if(!$pass)throw new RuntimeException($fail);};
$read=static function(string $kind,array $params)use($db):array{
    $db->queries=[];
    $args=WorkspaceFilters::read($kind,$params);
    return $kind==='network'?NetworkReportStore::page($db,10,11,12,6,...$args):
        LocalReportStore::page($db,10,11,12,$kind.'s',6,...$args);
};
foreach(['url'=>'pu','report'=>'r','network'=>'n'] as $kind=>$alias){
    $orders=['url'=>'pu.url ASC','url_desc'=>'pu.url DESC','newest'=>$alias.'.created_at DESC','oldest'=>$alias.'.created_at ASC'];
    $orders+=$kind==='url'?['checked'=>'has_check DESC','unchecked'=>'has_check ASC']:
        ['most_issues'=>$alias.'.issues DESC','fewest_issues'=>$alias.'.issues ASC'];
    if($kind==='network')$orders+=['source'=>'n.source ASC','source_desc'=>'n.source DESC'];
    foreach($orders as $sort=>$order){
        $filters=[$kind.'_sort'=>$sort,$kind.'_search'=>'Київ!_%',$kind.'_state'=>'issues'];
        $result=$read($kind,$filters);
        $check($result['page']===6&&$result['pages']===7&&count($db->queries)===3,'one window only');
        [$guard,$count,$page]=$db->queries;
        $check($guard->args===[11,11,10,12]&&str_contains($guard->sql,'p.archived_at IS NULL')&&
            str_contains($guard->sql,'pm.revoked_at IS NULL')&&str_contains($guard->sql,'tm.revoked_at IS NULL'),'project scope');
        $check($page->args===$count->args&&end($page->args)==='%Київ!!!_!%%','literal bound search');
        $check(str_contains($page->sql,'ORDER BY '.$order)&&str_ends_with($page->sql,' LIMIT 20 OFFSET 100'),'stable SQL page '.$sort);
        if($kind!=='url')$check(str_contains($page->sql,$alias.'.user_id=?')&&str_contains($page->sql,$alias.'.issues>0'),'owner and state');
    }
    foreach(['ru','uk','en'] as $lang){
        $manual=['q'=>'"><script>','sort'=>'url_desc','workspace_filter'=>$kind,'state'=>'clear'];
        $query=WorkspaceFilters::read($kind,$manual);
        $check($query['search']===$manual['q']&&$query['sort']==='url_desc','native GET');
        $other=WorkspaceFilters::read($kind==='url'?'network':'url',$manual);
        $check($other['search']===''&&$other['sort']==='newest','list isolation');
        $html=WorkspaceFilters::render($kind,$query,$lang,WorkspaceText::get($lang),
            ['lang'=>$lang,'project_id'=>12,'report_id'=>3,'csrf'=>'never-echo']);
        $check(str_contains($html,'value="url_desc" selected')&&str_contains($html,'name="report_id" value="3"')&&
           str_contains($html,'name="project_id" value="12"')&&!str_contains($html,'never-echo')&&!str_contains($html,'<script>'),'GET context and escaping');
        foreach($orders as $sort=>$order)$check(str_contains($html,'value="'.$sort.'"'),'sort option');
    }
    $read($kind,[$kind.'_search'=>str_repeat('ї',200)]);
    foreach(['sort'=>'url DESC','search'=>str_repeat('ї',201)] as $field=>$bad){
        try{$read($kind,[$kind.'_'.$field=>$bad]);throw new RuntimeException('invalid filter accepted');}
        catch(InvalidArgumentException){}
    }
}
echo "PASS 3 lists, 20 sort options, pagination, search, manual GET, scoping and RU/UK/EN (mock PDO)\n";
