<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(77);
require_once __DIR__.'/../src/Dashboard/ProjectOverview.php';
use AIVisiory\Dashboard\ProjectOverview;

// Inspect SQL and bindings without starting a database or making HTTP requests.
final class PageListStatement extends PDOStatement
{
    public array $args=[];
    public function __construct(public string $sql){}
    public function execute(?array $params=null):bool
    {
        $this->args=$params??[];
        return true;
    }
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed
    {
        return ['total'=>28,'checked'=>25,'issues'=>22,'clear'=>2,'latest'=>null,'findings'=>41];
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return [];}
}

$db=new class extends PDO {
    public array $queries=[];
    public function __construct(){}
    public function prepare(string $query,array $options=[]):PDOStatement|false
    {
        return $this->queries[]=new PageListStatement($query);
    }
};
$check=static function(bool $result,string $context):void{
    if(!$result)throw new RuntimeException($context);
};
$list=static fn(array $query)=>ProjectOverview::pageList($db,15,7,$query);
$input=['queue'=>'issues','queue_search'=>' Ремінь!_% ','queue_page'=>6];
foreach(['url'=>'pu.url','issues'=>'c.issues','date'=>'c.checked_at','score'=>'score'] as $sort=>$column){
    foreach(['asc','desc'] as $dir){
        $db->queries=[];
        $result=$list($input+['queue_sort'=>$sort,'queue_dir'=>$dir]);
        $check($result['pages']===6&&$result['page']===6&&$result['counts']['pending']===3,'counts');
        $check(count($db->queries)===2,'no unrelated panels or hidden coverage queries');
        foreach($db->queries as $q){
            $check($q->args===[15,7,'%Ремінь!!!_!%%']&&str_contains($q->sql,"pu.url LIKE ? ESCAPE '!'"),'bound literal URL');
        }
        $sql=$db->queries[1]->sql;
        $check(str_contains($sql,'AND c.issues>0 ORDER BY ')&&str_contains($sql,$column.' '.strtoupper($dir))
            &&str_ends_with($sql,'c.id DESC,pu.id DESC LIMIT 4 OFFSET 20'),"stable $sort $dir");
    }
}
$revision=$result['counts']['revision'];
$check($list($input+['queue_revision'=>$revision])['page']===6,'matching list revision retains offset');
$changed=$list($input+['queue_revision'=>str_repeat('0',64)]);
$check($changed['page']===1 && $changed['query']['queue_page']===1 && !isset($changed['query']['queue_revision']),'restart stale list without leaking revision into bookmarks');
foreach([['queue_revision'=>'bad'],['queue_revision'=>[]],['queue'=>[]],['queue'=>'other'],['queue_dir'=>'asc, 1'],['queue_sort'=>'url DESC'],
         ['queue_page'=>0],['queue_page'=>['2']],['queue_search'=>[]],['queue_search'=>"a\nb"],
         ['queue_search'=>str_repeat('ї',2049)],['queue_search'=>"\xff"]] as $bad){
    try{$list($bad);throw new RuntimeException('invalid filter accepted');}
    catch(InvalidArgumentException){}
}
echo "PASS project page filters, bound wildcard search and 8 sort orders, offset beyond 5 batches (mock PDO)\n";

$data=$list(['queue_search'=>'x&"<>','queue_sort'=>'date','queue_dir'=>'asc','queue_page'=>2]);
$data['keep']=['report_status'=>'passed','service_page'=>2];
$data['rows']=[
    ['id'=>31,'check_id'=>87,'url'=>'https://site.example/q?<img src=x>','checked_at'=>'2026-12-31 11:42:00',
        'issues'=>3,'passed'=>7,'score'=>70,'coverage'=>['measured'=>61,'needs_review'=>4,'not_measured'=>288]],
    ['id'=>12,'check_id'=>null,'url'=>'https://site.example/page','score'=>null],
];
foreach(['ru'=>'Показать ещё','uk'=>'Показати ще','en'=>'Show more'] as $lang=>$more){
    $html=ProjectOverview::listContent($data,7,$lang);
    $check(!str_contains($html,'<img')&&!str_contains($html,'<html')&&!str_contains($html,'project-sources'),'escaped fragment only');
    $dom=new DOMDocument();
    $dom->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
    $xp=new DOMXPath($dom);
    $check($xp->query('//*[@data-queue-nav="sort"]')->length===4,'sort controls');
    $check($xp->query('//*[@data-page-id="31"]//a')->length===7,'preserve report, recheck, keyword and factor actions');
    $check($xp->query('//*[@data-page-id="12"]//*[contains(@href,"url_id=12#check-page")]')->length===3,'analyze unchecked URL');
    $button=$xp->query('//*[@data-queue-nav="more"]')->item(0);
    $check($button&&$button->textContent===$more&&$button->getElementsByTagName('svg')->length===1,'localized next batch');
    parse_str(parse_url($button->getAttribute('href'),PHP_URL_QUERY),$query);
    $check($query['queue_page']==='3'&&$query['queue_search']==='x&"<>'&&$query['queue_dir']==='asc'&&
        $query['queue_sort']==='date'&&$query['lang']===$lang&&$query['project_id']==='7'&&
        $query['service_page']==='2'&&$query['report_status']==='passed','GET fallback retains filters');
}
$empty=$list(['queue'=>'unrated','queue_page'=>3]);
$check($empty['page']===1&&!str_contains(ProjectOverview::listContent($empty,7,'en'),'data-queue-nav="more"'),'last batch');
echo "PASS RU/UK/EN page-list fragments, escaped URLs, retained filters and quick actions\n";

foreach(['ru','uk','en'] as $lang){
    $first=$list([]);
    $first['counts']=array_fill_keys(array_keys($first['counts']),0);
    $first['rows']=[];
    $html=ProjectOverview::listContent($first,7,$lang);
    $check(str_contains($html,'av-first-page')&&str_contains($html,'project_id=7#page-intake'),'empty inventory action');
    $first['query']['queue_search']='not-found';
    $check(!str_contains(ProjectOverview::listContent($first,7,$lang),'av-first-page'),'filtered results are not an empty project');
    $first['query']['queue_search']='';
    $first['counts']['total']=$first['counts']['all']=$first['counts']['pending']=1;
    $first['rows']=[$data['rows'][1]];
    $html=ProjectOverview::listContent($first,7,$lang);
    $check(str_contains($html,'av-first-page')&&!str_contains($html,'#page-intake')&&str_contains($html,'url_id=12#check-page'),'pending inventory action');
}
echo "PASS empty, filtered and pending project guidance in 3 locales\n";
