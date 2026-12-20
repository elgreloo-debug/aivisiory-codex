<?php
declare(strict_types=1);
use AIVisiory\AI\ModelRegistryReviewStore;
use AIVisiory\Auth\Auth;
use AIVisiory\DataLifecycle\{AccountErasure,View};
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/DataLifecycle/AccountErasure.php';
require_once __DIR__.'/../../src/DataLifecycle/View.php';
require_once __DIR__.'/../../src/AI/ModelRegistryReviewStore.php';
if (PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES') exit(77);
function expectRegistryError(string $message,callable $action):void {
    try { $action(); }
    catch (Throwable $error) {
        if ($error->getMessage()===$message) return;
        throw $error;
    }
    throw new RuntimeException('Expected '.$message);
}
$f=new LargeDatasetFixture();
$db=$f->db;
$user=$f->other;
try {
    $password=bin2hex(random_bytes(24));
    $db->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([Auth::passwordHash($password),$user]);
    $preview=fn()=>AccountErasure::preview($db,$user);
    $close=fn($p)=>AccountErasure::close($db,$user,$p['confirmation_email'],$password,$p['sha256'],bin2hex(random_bytes(16)));
    $plan=$preview();
    if ($plan['delete_counts']['registry_access_to_revoke']!==0) throw new RuntimeException('Unexpected grant');
    $db->prepare('INSERT INTO ai_registry_admin_permissions(user_id,is_active,can_propose,can_review) VALUES(?,1,1,1),(?,1,1,1)')
        ->execute([$user,$f->user]);
    expectRegistryError('DELETION_PLAN_CHANGED',fn()=>$close($plan));
    $plan=$preview();
    if ($plan['delete_counts']['registry_access_to_revoke']!==1) throw new RuntimeException('Missing grant');
    foreach (['ru'=>'Отзыв доступа','uk'=>'Відкликання доступу','en'=>'Model registry access'] as $lang=>$label)
        if (!str_contains(View::render('account',$lang,$plan,'test'),$label)) throw new RuntimeException('Missing '.$lang);
    $store=new ModelRegistryReviewStore($db);
    $review=fn($id)=>$store->review(99999999,$id,'approve');
    expectRegistryError('PROPOSAL_NOT_PENDING',fn()=>$review($user));
    $db->prepare('UPDATE ai_registry_admin_permissions SET can_propose=0 WHERE user_id=?')->execute([$user]);
    expectRegistryError('DELETION_PLAN_CHANGED',fn()=>$close($plan));
    $close($preview());
    $rights=$db->prepare('SELECT CONCAT(is_active,can_propose,can_review) FROM ai_registry_admin_permissions WHERE user_id=?');
    foreach ([$user=>'000',$f->user=>'111'] as $id=>$expected) {
        $rights->execute([$id]);
        if ($rights->fetchColumn()!==$expected) throw new RuntimeException('Grant mismatch');
    }
    foreach ([false,true] as $legacy) {
        if ($legacy) $db->prepare('UPDATE ai_registry_admin_permissions SET is_active=1,can_propose=1,can_review=1 WHERE user_id=?')->execute([$user]);
        expectRegistryError('ADMIN_PERMISSION_DENIED',fn()=>$review($user));
        expectRegistryError('ADMIN_PERMISSION_DENIED',fn()=>$store->propose([],[],$user,'test'));
        expectRegistryError('PROPOSAL_NOT_PENDING',fn()=>$review($f->user));
    }
    echo "PASS registry closure, changed permissions, three languages, historical grants and neighbor isolation\n";
} finally {
    if ($db->inTransaction()) $db->rollBack();
    $db->prepare('DELETE FROM ai_registry_admin_permissions WHERE user_id IN (?,?)')->execute([$user,$f->user]);
    $db->prepare("DELETE FROM data_deletion_events WHERE scope='ACCOUNT' AND subject_id=?")->execute([$user]);
    $f->cleanup();
}
