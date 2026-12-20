<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../google_serp.php';
use AIVisiory\Research\GoogleSerp;
$f=new LargeDatasetFixture();
$db=$f->db;
try {
    $scope=[$db,$f->tenant,$f->user,$f->projects[0],'large.example'];
    $attempts=0;
    $send=static function($input)use(&$attempts,$receipt){
        $attempts++;
        $receipt['tasks'][0]['id']=bin2hex(random_bytes(18));
        $receipt['tasks'][0]['data']=$input;
        $receipt['tasks'][0]['result'][0]['keyword']=$input['keyword'];
        return $receipt;
    };
    GoogleSerp::collect(...[...$scope,'example',$send]);
    checkSerp(count(GoogleSerp::history(...$scope))===1);
    foreach ([1=>$f->tenant+1,2=>$f->other,3=>$f->projects[1],4=>'other.example'] as $index=>$wrong) {
        $copy=$scope;
        $copy[$index]=$wrong;
        checkSerp(GoogleSerp::history(...$copy)===[]);
    }
    try {
        GoogleSerp::collect(...[...$scope,'example',$send]);
        throw new LogicException('Duplicate request accepted');
    } catch (PDOException $e) {checkSerp($e->getCode()==='23000' && $attempts===1);}
    $revoke=static function($input)use($db,$f,$send) {
        checkSerp(!$db->inTransaction());
        $db->prepare('UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE project_id=? AND user_id=?')
            ->execute([$f->projects[0],$f->user]);
        return $send($input);
    };
    try {
        GoogleSerp::collect(...[...$scope,'other',$revoke]);
        throw new LogicException('Revoked write accepted');
    } catch (RuntimeException $e) {checkSerp($e->getMessage()==='FORBIDDEN');}
    checkSerp(GoogleSerp::history(...$scope)===[] && !$db->inTransaction());
    $q=$db->prepare('SELECT COUNT(report),COUNT(*) FROM google_serp_snapshots WHERE tenant_id=?');
    $q->execute([$f->tenant]);
    checkSerp(array_map('intval',$q->fetch(PDO::FETCH_NUM))===[1,2]);
    echo "PASS scoped SERP history, replay and revocation during collection\n";
} finally { $f->cleanup(); }
