<?php
declare(strict_types=1);
/** Isolated MySQL relational scope and revocation checks; synthetic disposable database only. */
if (getenv('AIV_TEST_MYSQL_DSN') === false || getenv('AIV_TEST_ISOLATED_SCHEMA') !== 'YES') {
    fwrite(STDERR, "SKIP: isolated MySQL test schema required\n"); exit(77);
}
$dsn=(string)getenv('AIV_TEST_MYSQL_DSN');
if (!str_starts_with($dsn,'mysql:') || !str_contains($dsn,'dbname=aivisiory_scope_ci')) {
    throw new RuntimeException('ISOLATED_SCOPE_SCHEMA_REQUIRED');
}
require_once __DIR__.'/../../src/Security.php';
$db=new PDO($dsn,(string)getenv('AIV_TEST_MYSQL_USER'),(string)getenv('AIV_TEST_MYSQL_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
function scopeAssert(bool $value,string $message):void { if(!$value)throw new RuntimeException($message); }
$tag=bin2hex(random_bytes(8));
$db->beginTransaction();
try {
    $tenants=[]; foreach([1,2] as $i) {
        $db->prepare('INSERT INTO tenants(name) VALUES(?)')->execute(['ci-scope-'.$tag.'-'.$i]);
        $tenants[]=(int)$db->lastInsertId();
    }
    $users=[]; foreach([1,2] as $i) {
        $db->prepare('INSERT INTO users(email) VALUES(?)')->execute(['scope-'.$tag.'-'.$i.'@example.invalid']);
        $users[]=(int)$db->lastInsertId();
    }
    foreach([0,1] as $i) {
        $db->prepare("INSERT INTO tenant_memberships(tenant_id,user_id,role) VALUES(?,?,'owner')")->execute([$tenants[$i],$users[$i]]);
    }
    $projects=[]; foreach([0,1] as $i) {
        $db->prepare('INSERT INTO projects(tenant_id,hostname) VALUES(?,?)')->execute([$tenants[$i],'scope-'.$i.'.example.invalid']);
        $projects[]=(int)$db->lastInsertId();
        $db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)')->execute([$tenants[$i],$projects[$i],$users[$i]]);
    }
    // Database-level tenant isolation must reject a cross-tenant project membership,
    // even when an application accidentally attempts the wrong insert.
    $crossTenantRejected=false;
    try {
        $db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)')->execute([$tenants[0],$projects[1],$users[0]]);
    } catch (PDOException $e) {
        $crossTenantRejected=$e->getCode()==='23000';
    }
    scopeAssert($crossTenantRejected,'cross-tenant membership foreign key accepted');
    $crossTenantUrlRejected=false;
    try {
        $db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([$tenants[0],$projects[1],'https://invalid.example/',hash('sha256','https://invalid.example/',true)]);
    } catch (PDOException $e) {
        $crossTenantUrlRejected=$e->getCode()==='23000';
    }
    scopeAssert($crossTenantUrlRejected,'cross-tenant URL foreign key accepted');
    $query=$db->prepare('SELECT p.id FROM projects p JOIN tenant_memberships tm ON tm.tenant_id=p.tenant_id AND tm.user_id=? AND tm.revoked_at IS NULL JOIN project_memberships pm ON pm.tenant_id=p.tenant_id AND pm.project_id=p.id AND pm.user_id=? AND pm.revoked_at IS NULL WHERE p.id=? AND p.tenant_id=?');
    $visible=static function(int $user,int $project,int $tenant)use($query):bool {
        $query->execute([$user,$user,$project,$tenant]); return $query->fetchColumn()!==false;
    };
    scopeAssert($visible($users[0],$projects[0],$tenants[0]),'owner denied');
    scopeAssert(!$visible($users[1],$projects[0],$tenants[0]),'cross-tenant exposure');
    scopeAssert(!$visible($users[0],$projects[1],$tenants[1]),'foreign project exposure');
    scopeAssert(!$visible($users[0],$projects[0],$tenants[1]),'tenant mismatch exposed');
    // Exercise the application's actual locking authorization boundary, not
    // only a hand-written SQL predicate used by this test.
    $authorized=static function(int $tenant,int $user,int $project)use($db):bool {
        try {
            \AIVisiory\Security\Security::lockProjectAccess($db,$tenant,$user,$project);
            return true;
        } catch (RuntimeException $e) {
            if($e->getMessage()!=='FORBIDDEN')throw $e;
            return false;
        }
    };
    scopeAssert($authorized($tenants[0],$users[0],$projects[0]),'application ACL denied owner');
    scopeAssert(!$authorized($tenants[0],$users[1],$projects[0]),'application ACL allowed foreign user');
    scopeAssert(!$authorized($tenants[1],$users[0],$projects[1]),'application ACL allowed foreign tenant');
    scopeAssert(!$authorized($tenants[1],$users[0],$projects[0]),'application ACL allowed mismatched tenant');
    // An authorized second project in the same tenant must not grant access
    // to a different project once that project's membership is revoked.
    $db->prepare('INSERT INTO projects(tenant_id,hostname) VALUES(?,?)')->execute([$tenants[0],'second-'.$tag.'.example.invalid']);
    $secondProject=(int)$db->lastInsertId();
    $db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)')->execute([$tenants[0],$secondProject,$users[0]]);
    scopeAssert($authorized($tenants[0],$users[0],$secondProject),'second authorized project denied');
    scopeAssert(!$authorized(0,$users[0],$projects[0]),'zero tenant accepted');
    scopeAssert(!$authorized($tenants[0],0,$projects[0]),'zero user accepted');
    scopeAssert(!$authorized($tenants[0],$users[0],0),'zero project accepted');
    $db->prepare('UPDATE project_memberships SET revoked_at=NOW() WHERE tenant_id=? AND project_id=? AND user_id=?')->execute([$tenants[0],$projects[0],$users[0]]);
    scopeAssert(!$visible($users[0],$projects[0],$tenants[0]),'revoked project access');
    scopeAssert(!$authorized($tenants[0],$users[0],$projects[0]),'application ACL allowed revoked project');
    scopeAssert($authorized($tenants[0],$users[0],$secondProject),'revoking one project denied another');
    $db->prepare('UPDATE project_memberships SET revoked_at=NULL WHERE tenant_id=? AND project_id=? AND user_id=?')->execute([$tenants[0],$projects[0],$users[0]]);
    $db->prepare('UPDATE tenant_memberships SET revoked_at=NOW() WHERE tenant_id=? AND user_id=?')->execute([$tenants[0],$users[0]]);
    scopeAssert(!$visible($users[0],$projects[0],$tenants[0]),'revoked tenant access');
    scopeAssert(!$authorized($tenants[0],$users[0],$projects[0]),'application ACL allowed revoked tenant');
    scopeAssert(!$authorized($tenants[0],$users[0],$secondProject),'tenant revocation left second project accessible');
    echo "PASS: isolated MySQL relational scope, tenant mismatch, project and tenant revocation (20 assertions)\n";
} finally { if($db->inTransaction())$db->rollBack(); }
