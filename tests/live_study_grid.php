<?php
declare(strict_types=1);

use AIVisiory\Research\{Study,StudyResultTable};
require_once __DIR__.'/../src/Research/StudyResultTable.php';
require_once __DIR__.'/../src/Research/Study.php';

// Offline contract check. Actual ordering and filtering are covered by research_history_ui.py on MySQL.
final class StudyGridProbe extends PDO {
    public array $response=[['seq'=>1,'total'=>1]];
    public array $values=[];
    public string $sql='';
    public function __construct(){}
    public function prepare(string $query,array $options=[]):PDOStatement|false {
        $this->sql=$query;
        return new class($this) extends PDOStatement {
            public function __construct(private StudyGridProbe $db){}
            public function execute(?array $params=null):bool {$this->db->values=$params; return true;}
            public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array {return $this->db->response;}
        };
    }
}
function studyGridCheck(bool $ok,string $message):void {
    if(!$ok)throw new RuntimeException($message);
}
$db=new StudyGridProbe();
$study=new Study('example.org');
$scope=['project_id'=>21,'study'=>10,'version'=>53,'lang'=>'ru','focus'=>'review','from_tool'=>85];
foreach(range(10,21) as $type) {
    $rows=$study->run($type,$study->examples($type))['result'];
    $labels=array_keys($rows[0]);
    [$grid,$html]=StudyResultTable::render($db,[],'en',['study'=>$type]+$scope,'Study',$labels,$rows);
    studyGridCheck($grid->sort==='original'&&str_contains($db->sql,'ORDER BY seq ASC'),'original order');
    studyGridCheck(count($db->values)===1&&array_unique(json_decode($db->values[0],true),SORT_REGULAR)===[[null,null,null]],
        'only sort/search projections may enter the query');
    studyGridCheck(substr_count($html,'data-grid-sort=')===count($labels)&&substr_count($html,'data-key=')===count($labels),'study columns');
}
$input=['grid_q'=>'x%_<item>','grid_fragment'=>'1','grid_sort'=>'c1','grid_dir'=>'desc','grid_page'=>'2','rows'=>'private-unsaved'];
$db->response=[['seq'=>2,'total'=>55],['seq'=>1,'total'=>55]];
$rows=[['tag'=>'<item>','clicks'=>1,'flag'=>false],['tag'=>'x%_<item>','clicks'=>8,'flag'=>true]];
[$grid,$html]=StudyResultTable::render($db,$input,'ru',$scope,'Study',['Tag','Clicks','Flag'],$rows);
studyGridCheck($grid->fragment&&str_starts_with($html,'<div data-grid-result=')&&
    !str_contains($html,'private-unsaved')&&!str_contains($html,'<item>')&&!str_contains($html,'<script'),'private fragment');
studyGridCheck(str_contains($db->sql,'JSON_TABLE')&&str_contains($db->sql,'LIMIT 25 OFFSET 25')&&
    str_contains($db->sql,'num DESC')&&!str_contains($db->sql,'<item>')&&$db->values[1]===$input['grid_q'],'bound query');
studyGridCheck(json_decode($db->values[0],true)===[['1',null,"<item>\n1\nНет"],['8',null,"x%_<item>\n8\nДа"]],'localized cell content');
studyGridCheck(strpos($html,'<td>8</td>')<strpos($html,'<td>1</td>')&&str_contains($html,'grid_page=3')&&
    str_contains($html,'version=53')&&str_contains($html,'from_tool=85')&&str_contains($html,'focus=review'),'preserve order and scope');
try {
    StudyResultTable::render($db,$input,'en',[],'Demo',['Tag','Clicks','Flag'],$rows);
    throw new RuntimeException('demo accepted');
} catch(InvalidArgumentException) {}
echo "PASS projections for 12 saved study schemas, privacy, binding, focus and localized cell formatting\n";
