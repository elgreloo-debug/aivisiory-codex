<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Db.php';require_once __DIR__.'/../../src/Services/ChildConnectionGuard.php';
use AIVisiory\Services\{ChildConnectionGuard as G,ProcessDeadline as D};
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
$db=AIVisiory\Infrastructure\Db::connect();if($db->query('SELECT DATABASE()')->fetchColumn()!=='aivisiory_integration_test')exit(77);
$n=0;function wcg(bool $ok,string $why):void{global $n;if(!$ok)throw new RuntimeException($why);$n++;}
$bootstrap='require '.var_export(realpath(__DIR__.'/../../src/Db.php'),true).';require '.var_export(realpath(__DIR__.'/../../src/Services/ChildConnectionGuard.php'),true).';$db=AIVisiory\\Infrastructure\\Db::connect();AIVisiory\\Services\\ChildConnectionGuard::announce($db);';
$lost=$bootstrap.'$id=(int)$db->query("SELECT CONNECTION_ID()")->fetchColumn();$killer=AIVisiory\\Infrastructure\\Db::connect();$killer->exec("KILL CONNECTION ".$id);while(true)usleep(10000);';
$r=D::run([PHP_BINARY,'-r',$lost],12,'',G::watch());
wcg($r['guard_failed']&&$r['stop_confirmed']&&!$r['timed_out'],'own child connection loss stops worker');
wcg(preg_match('/^AIVISIORY_CHILD_DB [1-9][0-9]*\n/D',$r['stdout'])===1,'actual worker handshake received');
wcg(G::output($r['stdout'])==='','internal protocol removed');
wcg((int)$db->query('SELECT 1')->fetchColumn()===1,'other connection unaffected');
$r=D::run([PHP_BINARY,'-r',$bootstrap.'echo "{\"ok\":true}";usleep(1500000);'],8,'',G::watch());
wcg(!$r['guard_failed']&&$r['stop_confirmed']&&$r['exit_code']===0,'healthy worker completes');
wcg(json_decode(G::output($r['stdout']),true)===['ok'=>true],'business JSON remains compatible');
foreach(['','echo "AIVISIORY_CHILD_DB 0\n";'] as $prefix){$r=D::run([PHP_BINARY,'-r',$prefix.'while(true)usleep(10000);'],10,'',G::watch());wcg($r['guard_failed']&&$r['stop_confirmed'],'missing or invalid handshake stopped');}
foreach(['value AIVISIORY_CHILD_DB 1\n','AIVISIORY_CHILD_DB 0\n','ordinary result'] as $text)wcg(G::output($text)===$text,'do not strip business text');
echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Actual own disposable child connection loss,healthy JSON worker,missing/malformed handshake;no rows modified,no provider dispatch']).PHP_EOL;
