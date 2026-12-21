<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Db.php';
require_once __DIR__.'/../../src/Google/GoogleSignInRepository.php';
require_once __DIR__.'/../../src/Google/GoogleSignIn.php';
use AIVisiory\Google\{GoogleSignIn as SignIn,GoogleSignInRepository as Accounts};

if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
$db=AIVisiory\Infrastructure\Db::connect();
if($db->query('SELECT DATABASE()')->fetchColumn()!=='aivisiory_integration_test')exit(77);
function verifySignup(bool $ok,string $why):void {if(!$ok)throw new RuntimeException($why);}
function refused(callable $fn,string $why):void {
    try{$fn();}catch(RuntimeException $e){if($e->getMessage()===$why)return;throw $e;}
    throw new RuntimeException('Expected refusal '.$why);
}
$profile=['sub'=>(string)random_int(100000000,999999999),'email'=>bin2hex(random_bytes(10)).'@example.test','email_verified'=>true];
[$sub,$email]=SignIn::verifiedProfile($profile);
$identity=Accounts::resolve($db,$sub,$email);
$u=$identity['user_id'];$t=$identity['tenant_id'];
try{
    $wallet=fn()=>$db->query("SELECT currency,available_cents,reserved_cents FROM wallet_accounts WHERE user_id=$u")->fetchAll(PDO::FETCH_ASSOC);
    $rows=$wallet();
    verifySignup(count($rows)===1&&$rows[0]['currency']==='USD'&&(int)$rows[0]['available_cents']===0&&(int)$rows[0]['reserved_cents']===0,'signup requires one zero wallet');
    verifySignup((bool)$db->query("SELECT email_verified_at IS NOT NULL FROM users WHERE id=$u")->fetchColumn(),'verified identity');
    $db->exec("UPDATE wallet_accounts SET available_cents=37 WHERE user_id=$u");
    verifySignup(Accounts::resolve($db,$sub,$email)===$identity,'returning identity');
    verifySignup(count($wallet())===1&&(int)$wallet()[0]['available_cents']===37,'returning balance');
    refused(fn()=>Accounts::resolve($db,$sub.'1',$email),'EXISTING_EMAIL_LINK_REQUIRED');
    refused(fn()=>Accounts::resolve($db,$sub,'changed@example.test'),'GOOGLE_EMAIL_CHANGED_REVIEW_REQUIRED');
    refused(fn()=>Accounts::unlink($db,$t,$u),'PASSWORD_REQUIRED_BEFORE_UNLINK');
    $db->exec("UPDATE tenant_memberships SET revoked_at=UTC_TIMESTAMP() WHERE user_id=$u");
    refused(fn()=>Accounts::resolve($db,$sub,$email),'ACCOUNT_DISABLED');
    echo "PASS Google profile registration, wallet, return, conflict, unlink and revocation\n";
}finally{
    foreach(['login_events','google_login_identities','tenant_memberships','wallet_accounts'] as $table)$db->exec("DELETE FROM $table WHERE user_id=$u");
    $db->exec("DELETE FROM users WHERE id=$u");
    $db->exec("DELETE FROM tenants WHERE id=$t");
}
