<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Ui/ProjectBar.php';
use AIVisiory\Ui\ProjectBar;

final class PickerQuery extends PDOStatement {
    public array $args;
    public function __construct(public string $sql,private array $rows){}
    public function execute(?array $params=null):bool{$this->args=$params??[];return true;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
}
$db=new class extends PDO {
    public PickerQuery $query;
    public array $rows=[];
    public function __construct(){}
    public function prepare(string $query,array $options=[]):PDOStatement|false{
        return $this->query=new PickerQuery($query,$this->rows);
    }
};
$check=static function(bool $pass,string $message):void{
    if(!$pass)throw new RuntimeException($message);
};
ProjectBar::options($db,5,17,99);
$check($db->query->args===[17,5,99]&&str_ends_with($db->query->sql,'ORDER BY (p.id=?) DESC,p.hostname,p.id LIMIT 20 OFFSET 0'),'pin within 20');
foreach(['m.user_id=?','m.revoked_at IS NULL','t.revoked_at IS NULL','p.tenant_id=?','p.archived_at IS NULL'] as $scope)
    $check(str_contains($db->query->sql,$scope),'missing membership clause');
$db->rows=[['id'=>82,'hostname'=>'site.test','project_total'=>41]];
$batch=ProjectBar::search($db,5,17,99,'https://site.test/path?q=1','2');
$check($db->query->args===[17,5,'%site.test%',99]&&str_ends_with($db->query->sql,'LIMIT 20 OFFSET 20'),'URL search and next batch');
$check($batch===['projects'=>[['id'=>'82','hostname'=>'site.test']],'page'=>2,'more'=>true],'minimal result');
$batch=ProjectBar::search($db,5,17,0,'!_%',3);
$check($db->query->args===[17,5,'%!!!_!%%']&&str_contains($db->query->sql,"LIKE ? ESCAPE '!'"),'literal search');
$check(!$batch['more']&&str_ends_with($db->query->sql,'ORDER BY p.hostname,p.id LIMIT 20 OFFSET 40'),'end of list');
$db->rows=[];
$check(!ProjectBar::search($db,5,17,0,'',1)['more'],'empty set');
foreach([['a',0],['a','2 OR 1'],['a',[1]],[['x'],1],["\xFF",1],["bad\nterm",1],[str_repeat('a',254),1]] as [$term,$page]){
    try{ProjectBar::search($db,5,17,0,$term,$page);throw new RuntimeException('invalid query accepted');}
    catch(InvalidArgumentException){}
}
echo "PASS project selector limits, membership, pinning and literal search\n";
