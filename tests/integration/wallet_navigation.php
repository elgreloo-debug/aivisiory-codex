<?php
declare(strict_types=1);
use AIVisiory\Finance\OperatorWalletQuery as Q;
use AIVisiory\Infrastructure\Db;

require_once __DIR__.'/../../src/Db.php';
require_once __DIR__.'/../../src/Finance/OperatorWalletQuery.php';
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||!str_contains((string)getenv('AIVISIORY_DSN'),'dbname=aivisiory_integration_test;'))exit(77);
function ensureNavigation(bool $ok,string $label):void {
    if(!$ok)throw new RuntimeException($label);
}
function navigationLink(array $paging,array $filters,bool $audit,string $rel):array {
    $pageKey=$audit?'audit_page':'page';
    $filters[$audit?'audit_through':'through']=$paging['through'];
    $navLabel='navigation';
    $ui=array_fill(0,16,'test');
    $link=static fn(array $change)=>'?'.http_build_query(array_merge($filters,$change));
    $e=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');
    ob_start();
    require __DIR__.'/../../public/platform-admin/refunds_pagination.php';
    $html=ob_get_clean();
    ensureNavigation((bool)preg_match('/rel="'.$rel.'" href="\?([^"]+)"/',$html,$match),'missing '.$rel);
    parse_str(html_entity_decode($match[1]),$query);
    return Q::filters($query);
}
function navigationIds(array $page):array {
    return array_map('intval',array_column($page['items'],'id'));
}
$db=Db::connect();
$writer=Db::connect();
$tag=bin2hex(random_bytes(12));
$email='nav-'.$tag.'@example.invalid';
$user=$wallet=$admin=0;
try {
    $db->prepare('INSERT INTO users(email) VALUES(?)')->execute([$email]);
    $user=(int)$db->lastInsertId();
    $db->prepare("INSERT INTO wallet_accounts(user_id,currency) VALUES(?,'USD')")->execute([$user]);
    $wallet=(int)$db->lastInsertId();
    $db->prepare("INSERT INTO platform_administrators(email,password_hash,totp_secret_ciphertext,role) VALUES(?,?,?,'auditor')")
        ->execute(['nav-audit-'.$email,'unused','unused']);
    $admin=(int)$db->lastInsertId();
    $create=$db->prepare("INSERT INTO billable_operations(wallet_id,service_id,idempotency_key,quote_snapshot_json,quote_cents,charged_cents,state) VALUES(?,'DEMO_READ_FIXTURE',?,'{}',125,125,'CHARGED')");
    $action=$db->prepare("INSERT INTO operator_wallet_actions(admin_id,operation_id,request_key,action,amount_cents,reason,result_json) VALUES(?,?,?,'DEMO_READ_FIXTURE',0,?,'{}')");
    foreach(['asc','desc'] as $order){
        $ids=[];
        for($i=0;$i<53;$i++){
            $create->execute([$wallet,$tag.$order.$i]);
            $ids[]=(int)$db->lastInsertId();
        }
        if($order==='desc')$ids=array_reverse($ids);
        $op=$ids[30];
        $auditIds=[];
        for($i=0;$i<53;$i++){
            $action->execute([$admin,$op,hash('sha256',$order.$tag.$i),$tag]);
            $auditIds[]=(int)$db->lastInsertId();
        }
        if($order==='desc')$auditIds=array_reverse($auditIds);
        foreach([false,true] as $audit){
            $expected=$audit?$auditIds:$ids;
            $read=static fn($f)=>$audit?Q::audit($db,$admin,$op,$f):Q::operations($db,$admin,$f);
            $filters=['q'=>$email,'state'=>'CHARGED','order'=>$order,'audit_q'=>$tag];
            $first=$read($filters);
            ensureNavigation(navigationIds($first)===array_slice($expected,0,20),'first page');
            $next=navigationLink($first,$filters,$audit,'next');
            $writer->beginTransaction();
            if($audit){
                $writer->prepare('DELETE FROM operator_wallet_actions WHERE operation_id=? AND id IN (?,?)')->execute([$op,$expected[0],$expected[19]]);
            }else{
                $writer->prepare("UPDATE billable_operations SET state='REVIEW_REQUIRED' WHERE wallet_id=? AND id=?")->execute([$wallet,$expected[0]]);
                $writer->prepare('DELETE FROM billable_operations WHERE wallet_id=? AND id=?')->execute([$wallet,$expected[19]]);
            }
            ensureNavigation(navigationIds($read($next))===array_slice($expected,20,20),'dirty read');
            $writer->commit();
            $second=$read($next);
            ensureNavigation(navigationIds($second)===array_slice($expected,20,20),'skipped after commit '.$order.' '.($audit?'audit':'operations'));
            $prev=navigationLink($second,$next,$audit,'prev');
            $back=$read($prev);
            ensureNavigation(navigationIds($back)===array_slice($expected,1,18),'reverse overlap');
            ensureNavigation(navigationIds($read(navigationLink($back,$prev,$audit,'next')))===navigationIds($second),'round trip');
            $last=navigationLink($second,$next,$audit,'next');
            ensureNavigation(navigationIds($read($last))===array_slice($expected,40),'tail');
            $db->beginTransaction();
            $read($last);
            ensureNavigation($db->inTransaction(),'caller transaction committed');
            $db->rollBack();
            $cursor=$audit?'audit_':'';
            $emptyTail=array_merge($last,[$cursor.'after_id'=>$expected[52]]);
            $emptyHead=array_merge($prev,[$cursor.'before_id'=>$expected[1]]);
            ensureNavigation(navigationIds($read($emptyTail))===array_slice($expected,42),'missing tail fallback');
            ensureNavigation(navigationIds($read($emptyHead))===array_merge(array_slice($expected,1,18),array_slice($expected,20,2)),'missing head fallback');
            $writer->prepare('UPDATE platform_administrators SET enabled=0 WHERE id=?')->execute([$admin]);
            try{$read($last);throw new LogicException('disabled auditor accepted');}
            catch(RuntimeException $e){ensureNavigation($e->getMessage()==='FORBIDDEN','wrong refusal');}
            $writer->prepare('UPDATE platform_administrators SET enabled=1 WHERE id=?')->execute([$admin]);
        }
        $db->prepare("UPDATE billable_operations SET state='CANCELLED' WHERE wallet_id=?")->execute([$wallet]);
    }
    foreach([['after_id'=>0],['before_id'=>[]],['audit_after_id'=>'1 or 1'],['audit_before_id'=>'9999999999999999999'],
             ['after_id'=>1,'before_id'=>2],['audit_after_id'=>1,'audit_before_id'=>2]] as $invalid){
        try{Q::filters($invalid);throw new LogicException('invalid cursor accepted');}catch(InvalidArgumentException){}
    }
    echo "PASS wallet navigation with two connections, both orders, operations and audit\n";
}finally{
    foreach([$db,$writer] as $c)if($c->inTransaction())$c->rollBack();
    if($admin)$db->prepare('DELETE FROM operator_wallet_actions WHERE admin_id=?')->execute([$admin]);
    if($wallet)$db->prepare('DELETE FROM billable_operations WHERE wallet_id=?')->execute([$wallet]);
    if($admin)$db->prepare('DELETE FROM platform_administrators WHERE id=?')->execute([$admin]);
    if($wallet)$db->prepare('DELETE FROM wallet_accounts WHERE id=?')->execute([$wallet]);
    if($user)$db->prepare('DELETE FROM users WHERE id=?')->execute([$user]);
}
