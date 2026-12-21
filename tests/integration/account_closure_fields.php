<?php
declare(strict_types=1);
use AIVisiory\Auth\Auth;
use AIVisiory\DataLifecycle\{AccountErasure,RetentionInventory,View};
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/DataLifecycle/AccountErasure.php';
require_once __DIR__.'/../../src/DataLifecycle/RetentionInventory.php';
require_once __DIR__.'/../../src/DataLifecycle/View.php';
if (PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES') exit(77);
function closureFieldCheck(bool $condition,string $label):void {
    if(!$condition) throw new RuntimeException($label);
}
$f=new LargeDatasetFixture();
$db=$f->db;
$user=$f->other;
$column='private_'.bin2hex(random_bytes(8));
$marker='synthetic-'.bin2hex(random_bytes(16));
$password=bin2hex(random_bytes(18));
try {
    closureFieldCheck($db->query('SELECT DATABASE()')->fetchColumn()==='aivisiory_integration_test','database');
    $db->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([Auth::passwordHash($password),$user]);
    $db->prepare('INSERT INTO user_preferences(user_id) VALUES(?)')->execute([$user]);
    $preview=fn()=>AccountErasure::preview($db,$user);
    $plan=$preview();
    closureFieldCheck($plan['blocked']===[],'baseline');
    $db->exec("ALTER TABLE user_preferences ADD COLUMN `$column` JSON");
    try {
        $db->prepare("UPDATE user_preferences SET `$column`=JSON_OBJECT('note',?) WHERE user_id=?")->execute([$marker,$user]);
        $fresh=$preview();
        $inventory=RetentionInventory::inspect($db);
        closureFieldCheck($fresh['blocked']===['SCHEMA_NOT_REVIEWED']&&$inventory['unreviewed_account_fields']===['user_preferences.'.$column],'unknown payload');
        foreach(['en','ru','uk'] as $lang){
            $view=View::render('account',$lang,$fresh,'csrf');
            closureFieldCheck(!str_contains($view,'<form')&&!str_contains($view,$marker)&&!str_contains($view,$column),'exposure');
        }
        foreach([[$plan,'DELETION_PLAN_CHANGED'],[$fresh,'DELETION_BLOCKED']] as [$attempt,$error]){
            try{
                AccountErasure::close($db,$user,$attempt['confirmation_email'],$password,$attempt['sha256'],bin2hex(random_bytes(16)));
                throw new RuntimeException('unknown field erased');
            }catch(DomainException $e){closureFieldCheck($e->getMessage()===$error,'incorrect refusal');}
        }
        $read=$db->prepare("SELECT `$column`->>'$.note' FROM user_preferences WHERE user_id=?");
        $read->execute([$user]);
        closureFieldCheck($read->fetchColumn()===$marker,'marker lost');
    }finally{
        $db->exec("ALTER TABLE user_preferences DROP COLUMN `$column`");
    }
    // Preserve the original column and values while exercising missing and changed types.
    $db->exec("ALTER TABLE user_preferences RENAME COLUMN locale TO `$column`");
    try {
        $missing=$preview();
        closureFieldCheck(in_array('user_preferences.locale',$missing['unreviewed_account_fields'],true),'missing field');
        $db->exec('ALTER TABLE user_preferences ADD COLUMN locale INT NULL');
        try {
            $changed=$preview();
            closureFieldCheck(in_array('user_preferences.locale',$changed['unreviewed_account_fields'],true),'type drift');
            closureFieldCheck($changed['blocked']===['SCHEMA_NOT_REVIEWED'],'type drift not blocked');
        } finally { $db->exec('ALTER TABLE user_preferences DROP COLUMN locale'); }
    } finally { $db->exec("ALTER TABLE user_preferences RENAME COLUMN `$column` TO locale"); }
    closureFieldCheck($preview()===$plan,'scope not restored');
    echo "PASS unknown JSON on erased row, missing and changed types, stale and blocked confirmation, three locales and recovery\n";
}finally{
    if($db->inTransaction())$db->rollBack();
    $db->prepare('DELETE FROM user_preferences WHERE user_id=?')->execute([$user]);
    $f->cleanup();
}
