<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/DataLifecycle/ProjectErasure.php';
use AIVisiory\DataLifecycle\ProjectErasure;
$f=new LargeDatasetFixture();$admin=0;$n=0;
function rp(bool $b,string $why):void{global $n;if(!$b)throw new RuntimeException($why);$n++;}
try{
 $db=$f->db;$p=$f->projects[0];$before=$db->query('SELECT COUNT(*) FROM projects')->fetchColumn();
 $a=ProjectErasure::preview($db,$f->tenant,$f->user,$p);rp(in_array('ARCHIVE_REQUIRED',$a['blocked'],true),'unarchived blocked');rp(is_array($a['retained_categories'])&&count($a['retained_categories'])>0,'protected categories explicit');
 $tag=bin2hex(random_bytes(8));$db->prepare("INSERT INTO platform_administrators(email,password_hash,totp_secret_ciphertext,role) VALUES(?,'unused','unused','operator')")->execute(['preview-'.$tag.'@example.invalid']);$admin=(int)$db->lastInsertId();
 $db->prepare("INSERT INTO data_legal_holds(scope,subject_id,tenant_id,reason_code,created_by_admin_id,created_at) VALUES('PROJECT',?,?,'LEGAL_REQUEST',?,UTC_TIMESTAMP())")->execute([$p,$f->tenant,$admin]);$hold=(int)$db->lastInsertId();
 $b=ProjectErasure::preview($db,$f->tenant,$f->user,$p);rp(in_array('LEGAL_HOLD',$b['blocked'],true)&&in_array($hold,$b['hold_ids'],true),'legal hold blocks');rp($a['sha256']!==$b['sha256'],'hold changes confirmation hash');
 $again=ProjectErasure::preview($db,$f->tenant,$f->user,$p);rp($again===$b,'repeat preview immutable');rp($db->query('SELECT COUNT(*) FROM projects')->fetchColumn()===$before,'preview deletes no projects');rp(!$db->inTransaction(),'transaction released');
 echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Own project preview,legalhold,protected categories,immutable repeated plan;no purge or scheduled deletion']).PHP_EOL;
}finally{$f->cleanup();if($admin)$f->db->prepare('DELETE FROM platform_administrators WHERE id=?')->execute([$admin]);}
