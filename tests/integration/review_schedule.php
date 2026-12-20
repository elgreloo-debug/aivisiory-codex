<?php
declare(strict_types=1);
use AIVisiory\DataLifecycle\ReviewSchedule;
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/DataLifecycle/ReviewSchedule.php';
if (getenv('AIVISIORY_DISPOSABLE_DB')!=='YES') exit(77);
$f=new LargeDatasetFixture();
$db=$f->db;
$tag=bin2hex(random_bytes(8));
$dir=sys_get_temp_dir().'/review-'.$tag;
$admin=null;
function dailyCheck(bool $ok):void {
    if (!$ok) throw new RuntimeException('daily review mismatch');
}
try {
    mkdir($dir,0700);
    $db->exec("SET SESSION time_zone='+00:00'");
    $db->exec('SET timestamp=1800000000');
    $record=static fn()=>ReviewSchedule::record($db,$dir);
    $first=$record();
    $path=$dir.'/review-'.substr($first['as_of_utc'],0,10).'.json';
    dailyCheck($first['created']&&($first['deletion_authorized']===false)&&(fileperms($path)&0777)===0600);
    $prior=json_decode(file_get_contents($path),true)['inventory'];
    $db->prepare("INSERT INTO platform_administrators(email,password_hash,totp_secret_ciphertext,role) VALUES(?,'unused','unused','operator')")->execute(["schedule-$tag@example.invalid"]);
    $admin=(int)$db->lastInsertId();
    $db->prepare("INSERT INTO data_legal_holds(scope,subject_id,tenant_id,reason_code,created_by_admin_id) VALUES('PROJECT',?,?,'LEGAL_REQUEST',?)")->execute([$f->projects[0],$f->tenant,$admin]);
    $second=$record();
    dailyCheck(!$second['created']&&$first['sha256']===$second['sha256']);
    $db->exec('SET timestamp=1800086400');
    $next=$record();
    $new=$dir.'/review-'.substr($next['as_of_utc'],0,10).'.json';
    $receipt=json_decode(file_get_contents($new),true);
    dailyCheck($next['created']&&$receipt['inventory']['active_holds']===$prior['active_holds']+1);
    dailyCheck(!str_contains(file_get_contents($new),$tag));
    $reject=static function(array $changed,string $reason)use($new,$record):void {
        $body=json_encode($changed,JSON_THROW_ON_ERROR);
        $raw=json_encode(['inventory'=>$changed,'sha256'=>hash('sha256',$body)],JSON_THROW_ON_ERROR);
        file_put_contents($new,$raw);
        try { $record(); throw new LogicException('accepted invalid daily inventory'); }
        catch (RuntimeException $e) { dailyCheck($e->getMessage()===$reason); }
        dailyCheck(file_get_contents($new)===$raw);
    };
    $original=$receipt['inventory'];
    foreach ([-1,'0',1.5,false,null,[]] as $bad) {
        $changed=$original;
        $changed['active_holds']=$bad;
        $reject($changed,'INVALID_RECEIPT');
        $changed=$original;
        $changed['categories']['reports']['at_or_over_threshold']['network_analysis_runs']=$bad;
        $reject($changed,'INVALID_RECEIPT');
    }
    $changed=$original;
    $changed['as_of_utc']=substr($original['as_of_utc'],0,10).' 27:00:00';
    $reject($changed,'INVALID_RECEIPT');
    $changed=$original;
    $changed['unsolicited_payload']='fixture';
    $reject($changed,'INVALID_RECEIPT');
    $changed=$original;
    unset($changed['categories']['reports']['at_or_over_threshold']['network_analysis_runs']);
    $reject($changed,'REVIEW_POLICY_CHANGED');
    $changed=$original;
    $changed['categories']['source_files']['days']=179;
    $reject($changed,'REVIEW_POLICY_CHANGED');
    $receipt['inventory']['deletion_authorized']=true;
    $receipt['sha256']=hash('sha256',json_encode($receipt['inventory']));
    file_put_contents($new,json_encode($receipt));
    try { $record(); throw new LogicException('accepted modified receipt'); }
    catch (RuntimeException $e) { dailyCheck($e->getMessage()==='INVALID_RECEIPT'); }
    unlink($new);
    symlink($path,$new);
    try { $record(); throw new LogicException('accepted symlink'); }
    catch (InvalidArgumentException $e) { dailyCheck($e->getMessage()==='PRIVATE_OPERATIONS_PATH_REQUIRED'); }
    echo "PASS daily review, replay, rollover, active hold, unsafe receipt and symlink rejection\n";
} finally {
    $db->exec('SET timestamp=0');
    foreach (glob($dir.'/review-*.json') as $file) unlink($file);
    rmdir($dir);
    $f->cleanup();
    if ($admin) $db->prepare('DELETE FROM platform_administrators WHERE id=?')->execute([$admin]);
}
