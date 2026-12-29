<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Security.php';
use AIVisiory\Security\Security;
final class FakeAccessStatement extends PDOStatement {
 public array $args=[];
 public function __construct(private FakeAccessDb $db,private string $sql){}
 public function execute(?array $params=null):bool {$this->args=$params??[];return true;}
 public function fetchColumn(int $column=0):mixed {
  $a=$this->args;$t=(int)($a['t']??0);$u=(int)($a['u']??0);$p=(int)($a['p']??0);
  if(str_contains($this->sql,'project_memberships')&&str_contains($this->sql,'tenant_memberships'))return $this->db->granted($t,$u,$p)?1:false;
  if(str_contains($this->sql,'project_urls'))return $this->db->urlGranted($t,$p,$u)?1:false;
  throw new LogicException('Unexpected SQL in access mock');
 }
 public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed {
  $a=$this->args;
  if(str_contains($this->sql,'FROM tenant_memberships'))return $this->db->tenantActive((int)$a[0],(int)$a[1])?['revoked_at'=>null]:false;
  if(str_contains($this->sql,'FROM project_memberships'))return $this->db->projectRow((int)$a[0],(int)$a[2],(int)$a[1]);
  throw new LogicException('Unexpected lock SQL');
 }
}
final class FakeAccessDb extends PDO {
 public bool $tx=false;
 public bool $revoked=false;
 public bool $archived=false;
 public array $prepared=[];
 public function __construct(){}
 public function prepare(string $query,array $options=[]):PDOStatement|false {$this->prepared[]=$query;return new FakeAccessStatement($this,$query);}
 public function inTransaction():bool{return $this->tx;}
 public function tenantActive(int $tenant,int $user):bool{return $tenant===7&&$user===11;}
 public function granted(int $tenant,int $user,int $project):bool{return $this->tenantActive($tenant,$user)&&$project===19&&!$this->revoked;}
 public function projectRow(int $tenant,int $user,int $project):array|false {return $this->tenantActive($tenant,$user)&&$project===19?['membership_revoked_at'=>$this->revoked?'2026-12-29':null,'archived_at'=>$this->archived?'2026-12-29':null]:false;}
 public function urlGranted(int $tenant,int $project,int $url):bool{return $tenant===7&&$project===19&&$url===29;}
}
function check(bool $ok,string $label):void{if(!$ok)throw new RuntimeException('FAIL '.$label);echo "PASS $label\n";}
function throws(callable $fn,string $message):bool{try{$fn();}catch(Throwable $e){return $e->getMessage()===$message;}return false;}
$db=new FakeAccessDb();
check(Security::projectAccess($db,7,11,19),'active project member');
check(!Security::projectAccess($db,8,11,19),'other tenant denied');
check(!Security::projectAccess($db,7,12,19),'other user denied');
check(!Security::projectAccess($db,7,11,20),'other project denied');
check(!Security::projectAccess($db,0,11,19),'invalid tenant denied');
check(Security::urlAccess($db,7,19,29),'matching URL');
check(!Security::urlAccess($db,8,19,29),'other tenant URL denied');
check(!Security::urlAccess($db,7,20,29),'other project URL denied');
check(!Security::urlAccess($db,7,19,30),'other URL denied');
check(throws(fn()=>Security::lockProjectAccess($db,7,11,19),'TRANSACTION_REQUIRED'),'lock requires transaction');
$db->tx=true;
Security::lockProjectAccess($db,7,11,19);check(true,'lock active member');
check(throws(fn()=>Security::lockProjectAccess($db,8,11,19),'FORBIDDEN'),'lock other tenant denied');
check(throws(fn()=>Security::lockProjectAccess($db,7,12,19),'FORBIDDEN'),'lock other user denied');
check(throws(fn()=>Security::lockProjectAccess($db,7,11,20),'FORBIDDEN'),'lock other project denied');
$db->revoked=true;
check(!Security::projectAccess($db,7,11,19),'revoked project member denied');
check(throws(fn()=>Security::lockProjectAccess($db,7,11,19),'FORBIDDEN'),'lock revoked member denied');
$db->revoked=false;$db->archived=true;
check(throws(fn()=>Security::lockProjectAccess($db,7,11,19,true),'FORBIDDEN'),'active-only lock rejects archive');
Security::lockProjectAccess($db,7,11,19,false);check(true,'historical lock permits archive');
$db->archived=false;
check(count(array_filter($db->prepared,fn($s)=>str_contains($s,'FOR UPDATE')))>=2,'locking queries use FOR UPDATE');
check(Security::requireIdentity(['user_id'=>11,'tenant_id'=>7])===['user_id'=>11,'tenant_id'=>7],'valid identity');
check(throws(fn()=>Security::requireIdentity(['user_id'=>'11','tenant_id'=>7]),'UNAUTHENTICATED'),'string identity denied');
check(throws(fn()=>Security::requireIdentity(['user_id'=>11,'tenant_id'=>0]),'UNAUTHENTICATED'),'zero tenant denied');
check(Security::errorCode(new RuntimeException('SESSION_EXPIRED'))===401,'expired session 401');
check(Security::errorCode(new RuntimeException('CSRF_INVALID'))===403,'CSRF 403');
check(Security::errorCode(new RuntimeException('FORBIDDEN'))===403,'forbidden 403');
check(Security::errorCode(new RuntimeException('UNEXPECTED'))===500,'unexpected exception internal');
