<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';require_once __DIR__.'/../../src/Seo/SeoJobQueue.php';
use AIVisiory\Seo\SeoJobQueue as Q;
$f=new LargeDatasetFixture();$db=$f->db;$url=$job=null;$n=0;
function sra(bool $v,string $name):void{global $n;if(!$v)throw new RuntimeException($name);$n++;}
try{
 $p=$f->projects[0];$db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([$f->tenant,$p,'https://example.com/read-access',hash('sha256','https://example.com/read-access',true)]);$url=(int)$db->lastInsertId();$db->prepare('INSERT INTO seo_jobs(tenant_id,project_id,url_id,user_id) VALUES(?,?,?,?)')->execute([$f->tenant,$p,$url,$f->user]);$job=(int)$db->lastInsertId();
 sra(Q::status($db,$f->tenant,$p,$f->other,$job)!==null,'active project peer reads shared job');sra(Q::summary($db,$f->tenant,$p,$f->other)['queued']===1,'active peer summary');
 $db->prepare('UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE project_id=? AND user_id=?')->execute([$p,$f->other]);sra(Q::status($db,$f->tenant,$p,$f->other,$job)===null,'revoked project peer must not read job');sra(array_sum(Q::summary($db,$f->tenant,$p,$f->other))===0,'revoked project peer must not read counts');
 $db->prepare('UPDATE project_memberships SET revoked_at=NULL WHERE project_id=? AND user_id=?')->execute([$p,$f->other]);$db->prepare('UPDATE tenant_memberships SET revoked_at=UTC_TIMESTAMP() WHERE tenant_id=? AND user_id=?')->execute([$f->tenant,$f->other]);sra(Q::status($db,$f->tenant,$p,$f->other,$job)===null,'revoked tenant cannot read');sra(array_sum(Q::summary($db,$f->tenant,$p,$f->other))===0,'revoked tenant summary');
 sra(Q::status($db,$f->tenant,$f->projects[1],$f->user,$job)===null,'wrong project denied');sra(Q::status($db,$f->tenant+1000000,$p,$f->user,$job)===null,'wrong tenant denied');sra(Q::status($db,$f->tenant,$p,$f->user,$job)!==null,'owner access preserved');
 echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Real MySQL project/tenant revocation,status and aggregate isolation,shared active membership']).PHP_EOL;
}finally{if($job)$db->prepare('DELETE FROM seo_jobs WHERE id=?')->execute([$job]);if($url)$db->prepare('DELETE FROM project_urls WHERE id=?')->execute([$url]);$f->cleanup();}
