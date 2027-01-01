<?php
declare(strict_types=1);
use AIVisiory\ServiceWorkbench\ReportDetailGrid;
require_once __DIR__.'/../src/ServiceWorkbench/ReportDetailGrid.php';

final class DetailGridQuery extends PDOStatement {
    public array $args=[];
    public function __construct(public string $sql,private array $rows){}
    public function execute(?array $params=null):bool{$this->args=$params??[];return true;}
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{
        return array_shift($this->rows)?:false;
    }
}
$db=new class extends PDO{
    public string $service;
    public array $queries=[];
    public function __construct(){}
    public function quote(string $value,int $type=PDO::PARAM_STR):string{return "'".str_replace("'","''",$value)."'";}
    public function prepare(string $query,array $options=[]):PDOStatement|false{
        $row=['position'=>1,'url'=>'https://example.test/?a=<b>','features'=>['<b>'],'channel'=>'<b>',
             'previous_date'=>'<b>','previous'=>10,'current'=>7,'revenue_cents'=>-40];
        return $this->queries[]=new DetailGridQuery($query,[str_contains($query,' AS datum,')?
            ['datum'=>json_encode($row),'seq'=>121,'total'=>121]:
            ['service_id'=>$this->service,'method'=>null,'source_label'=>null,'model'=>'linear','currency'=>'UAH']]);
    }
};
foreach(['decline_detection'=>'previous','revenue_attribution'=>'revenue_cents','rank_tracking'=>'features'] as $service=>$sort){
    $db->service=$service;
    foreach(['ru','uk','en'] as $lang){
        $db->queries=[];
        $html=ReportDetailGrid::render($db,11,12,13,14,$lang,['detail_q'=>'%_Київ','detail_sort'=>$sort,
            'detail_page'=>7,'detail_dir'=>'desc','detail_fragment'=>'1']);
        [$meta,$rows]=$db->queries;
        if(!str_contains($html,'data-row-id="121"')||str_contains($html,'<b>')||
           !str_contains($rows->sql,'LIMIT 20 OFFSET 120')||!str_contains($rows->sql,'JSON_TABLE')||
           !str_contains($rows->sql,'pm.revoked_at IS NULL')||!str_contains($rows->sql,'tm.revoked_at IS NULL')||
           str_contains($rows->sql,'Київ')||$meta->args!==[11,12,13,14]||
           array_slice($rows->args,0,6)!==[11,12,13,14,$service,'%_Київ'])throw new RuntimeException('grid contract');
    }
    foreach([['detail_sort'=>'bogus'],['detail_dir'=>'desc,1'],['detail_q'=>[]],['detail_fragment'=>'1','detail_blocks'=>2]] as $bad){
        try{ReportDetailGrid::render($db,11,12,13,14,'ru',$bad);throw new LogicException('accepted invalid controls');}
        catch(InvalidArgumentException){}
    }
}
echo "PASS localized report grids, scoped parameters, validation and seventh page (mock PDO)\n";
