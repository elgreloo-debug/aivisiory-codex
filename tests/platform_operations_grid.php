<?php
declare(strict_types=1);
use AIVisiory\Platform\{OperationsGrid,OperationsReadModel};
require_once __DIR__.'/../src/Platform/OperationsReadModel.php';

final class OperationsProbe extends PDO {
 public array $queries=[];
 public function __construct(){}
 public function prepare(string $query,array $options=[]):PDOStatement|false{return new OperationsStatement($this,$query);}
 public function quote(string $string,int $type=PDO::PARAM_STR):string{return "'".str_replace("'","''",$string)."'";}
}
final class OperationsStatement extends PDOStatement {
 public function __construct(private OperationsProbe $db,private string $sql){}
 public function execute(?array $params=null):bool{$this->db->queries[]=[$this->sql,$params];return true;}
 public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return [];}
}
function verifyOperations(bool $condition,string $message):void {
 if(!$condition)throw new RuntimeException($message);
}
$db=new OperationsProbe();
$term="%'_Успішно\\";
$lists=0;$tests=0;
foreach(['users','projects','services','costs','billing','jobs','security','audit','reports'] as $view){
 $scope=in_array($view,['projects','services','jobs','reports'],true)?42:null;
 foreach(OperationsReadModel::live($db,$view,[],$scope,'en') as $section){
  $lists++;
  $prefix='ops_'.$section['key'].'_';
  foreach($section['columns'] as $column){
   $db->queries=[];
   $filters=[$prefix.'fragment'=>'1',$prefix.'sort'=>$column,$prefix.'dir'=>'asc',$prefix.'page'=>'2',$prefix.'q'=>$term];
   $rows=OperationsReadModel::live($db,$view,$filters,$scope,'uk');
   verifyOperations(count($db->queries)===1&&count($rows)===1&&$rows[0]['key']===$section['key'],'One requested list');
   [$sql,$args]=$db->queries[0];
   verifyOperations(!str_contains($sql,$term)&&count($args)===substr_count($sql,'?')&&array_unique($args)===[$term],'Binding');
   verifyOperations(str_contains($sql,'ORDER BY ')&&str_ends_with($sql,'LIMIT 100 OFFSET 100'),'Bounded selection');
   verifyOperations($column==='outcome'?str_contains($sql,'успішно'):str_contains($sql,"ORDER BY g.`$column` ASC"),'Allowed order');
   if($scope)verifyOperations(strpos($sql,'access_map.operator_id=42')<strpos($sql,'WHERE 1=1')&&str_contains($sql,'assigned.archived_at IS NULL'),'Access before filters');
   $tests++;
  }
 }
}
verifyOperations($lists===14,'All operations sections');
foreach([['ops_projects_fragment'=>'1','ops_users_fragment'=>'1'],['ops_users_fragment'=>'1'],['ops_projects_sort'=>'_sort_id'],
 ['ops_projects_fragment'=>[]],['ops_projects_q'=>['bad']],['ops_projects_dir'=>'desc;'],['ops_projects_fragment'=>'1','ops_projects_blocks'=>'2']] as $invalid){
 try{OperationsReadModel::live($db,'projects',$invalid,42,'en');throw new LogicException('Invalid grid accepted');}
 catch(InvalidArgumentException){}
}
try{OperationsReadModel::live($db,'users',[],42,'en');throw new LogicException('Out of scope');}
catch(RuntimeException $ex){verifyOperations($ex->getMessage()==='FORBIDDEN','Operator scope');}
$legacy=OperationsReadModel::live($db,'projects',['q'=>'example','page'=>2,'order'=>'asc'],42,'ru')[0]['grid'];
verifyOperations($legacy->offset===100&&$legacy->search==='example'&&$legacy->direction==='ASC','Legacy URL');
echo "PASS $lists platform lists, $tests sortable columns, legacy URL, scoped SQL and single fragments\n";
