<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Db.php';
require_once __DIR__.'/../../src/Finance/WalletTopUpRepository.php';
require_once __DIR__.'/../../src/Finance/WalletReadRepository.php';
require_once __DIR__.'/../../src/Finance/WalletIntegrityAudit.php';
use AIVisiory\Finance\WalletTopUpRepository as TopUp;
use AIVisiory\Finance\WalletReadRepository as ReadWallet;
use AIVisiory\Finance\WalletIntegrityAudit as Audit;
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||!preg_match('/(?:^|;)dbname=aivisiory_integration_test(?:;|$)/',substr((string)getenv('AIVISIORY_DSN'),6)))exit(77);
final class FixtureGateway453 implements \AIVisiory\Finance\TopUpGateway {
 public function __construct(private array $receipt){}
 public function capturedPayment(string $orderId):array{return $this->receipt;}
}
$db=\AIVisiory\Infrastructure\Db::connect();$checks=[];
function ck453(string $name,bool $ok):void{global $checks;$checks[]=['test'=>$name,'status'=>$ok?'PASS':'FAIL'];if(!$ok)throw new RuntimeException($name);}
function deny453(string $name,callable $fn):void{try{$fn();}catch(Throwable){ck453($name,true);return;}ck453($name,false);}
function setup453(PDO $db):array{
 $tag=bin2hex(random_bytes(12));$db->prepare('INSERT INTO users(email) VALUES(?)')->execute([$tag.'@example.invalid']);$u=(int)$db->lastInsertId();
 $t=TopUp::create($db,$u,1001,'topup-'.$tag);$order='ORDER_'.$tag;TopUp::attachOrder($db,$u,$t['id'],$order);
 return ['user'=>$u,'id'=>$t['id'],'key'=>'topup-'.$tag,'receipt'=>['order_id'=>$order,'capture_id'=>'CAPTURE_'.$tag,'status'=>'COMPLETED','currency'=>'USD','amount_cents'=>1001]];
}
$mode=$argv[1]??'test';
if($mode==='race-setup'){echo json_encode(setup453($db));exit;}
if($mode==='race-complete'){$s=json_decode((string)getenv('AIV_WALLET_FIXTURE'),true,512,JSON_THROW_ON_ERROR);echo json_encode(TopUp::complete($db,$s['user'],$s['id'],new FixtureGateway453($s['receipt'])));exit;}
if($mode==='race-verify'){$s=json_decode((string)getenv('AIV_WALLET_FIXTURE'),true,512,JSON_THROW_ON_ERROR);$r=ReadWallet::read($db,$s['user']);ck453('one credit after concurrent captures',$r['available_cents']===1001&&count($r['rows'])===1);echo json_encode($checks);exit;}
$a=setup453($db);$b=setup453($db);$gateway=new FixtureGateway453($a['receipt']);
ck453('pending does not create money',ReadWallet::read($db,$a['user'])['available_cents']===0);
ck453('same intent replay',TopUp::create($db,$a['user'],1001,$a['key'])['replayed']);
deny453('amount conflict',fn()=>TopUp::create($db,$a['user'],1002,$a['key']));
deny453('foreign intent inaccessible',fn()=>TopUp::complete($db,$b['user'],$a['id'],$gateway));
deny453('foreign order attachment denied',fn()=>TopUp::attachOrder($db,$b['user'],$a['id'],'ORDER_foreign'));
deny453('order replacement denied',fn()=>TopUp::attachOrder($db,$a['user'],$a['id'],'ORDER_replaced'));
foreach(['currency'=>'EUR','status'=>'PENDING','amount_cents'=>1002,'order_id'=>'ORDER_wrong','capture_id'=>''] as $k=>$v){$r=$a['receipt'];$r[$k]=$v;deny453('receipt mismatch '.$k,fn()=>TopUp::complete($db,$a['user'],$a['id'],new FixtureGateway453($r)));}
ck453('invalid captures preserve balance',ReadWallet::read($db,$a['user'])['available_cents']===0);
ck453('verified fixture credited',!TopUp::complete($db,$a['user'],$a['id'],$gateway)['replayed']);
ck453('same capture replay',TopUp::complete($db,$a['user'],$a['id'],$gateway)['replayed']);
$r=$a['receipt'];$r['capture_id']='CAPTURE_different';deny453('conflicting capture replay',fn()=>TopUp::complete($db,$a['user'],$a['id'],new FixtureGateway453($r)));
$r=$b['receipt'];$r['capture_id']=$a['receipt']['capture_id'];deny453('capture cannot fund another wallet',fn()=>TopUp::complete($db,$b['user'],$b['id'],new FixtureGateway453($r)));
ck453('duplicate capture rolls back second wallet',ReadWallet::read($db,$b['user'])['available_cents']===0);
ck453('balance cents exact',ReadWallet::read($db,$a['user'])['available_cents']===1001);
$q=$db->prepare('SELECT id FROM wallet_accounts WHERE user_id=?');$q->execute([$a['user']]);$wid=(int)$q->fetchColumn();ck453('topup audit passes',Audit::inspect($db,$wid)['ok']);
$db->prepare('UPDATE wallet_ledger SET available_delta_cents=1002 WHERE wallet_id=?')->execute([$wid]);ck453('tampered credit detected',!Audit::inspect($db,$wid)['ok']);$db->prepare('UPDATE wallet_ledger SET available_delta_cents=1001 WHERE wallet_id=?')->execute([$wid]);
for($i=0;$i<22;$i++){$key='page-'.$a['user'].'-'.str_pad((string)$i,16,'0',STR_PAD_LEFT);$t=TopUp::create($db,$a['user'],1000,$key);$r=['order_id'=>'ORDER_'.$key,'capture_id'=>'CAPTURE_'.$key,'status'=>'COMPLETED','currency'=>'USD','amount_cents'=>1000];TopUp::attachOrder($db,$a['user'],$t['id'],$r['order_id']);TopUp::complete($db,$a['user'],$t['id'],new FixtureGateway453($r));}
$page1=ReadWallet::read($db,$a['user']);$page2=ReadWallet::read($db,$a['user'],$page1['next']);
ck453('keyset pages 20 plus 3',count($page1['rows'])===20&&count($page2['rows'])===3&&$page2['next']===0);
ck453('pages do not overlap',!array_intersect(array_column($page1['rows'],'id'),array_column($page2['rows'],'id')));
ck453('foreign pagination has no rows',ReadWallet::read($db,$b['user'],$page1['next'])['rows']===[]);
ck453('audit after multiple credits',Audit::inspect($db,$wid)['ok']);
echo json_encode(['scope'=>'real SQL with deterministic gateway fixtures, no provider calls','cases'=>$checks],JSON_PRETTY_PRINT)."\n";
