"""Disposable PHP session and two isolated projects for loopback browser checks."""
fixture=r"""
require 'tests/support/LargeDatasetFixture.php';
require_once 'src/Security.php';
use AIVisiory\Security\Security;
$f=new LargeDatasetFixture();
try{
 session_start(Security::sessionOptions(false));
 $sid=session_id();$csrf=bin2hex(random_bytes(32));
 $_SESSION=['tenant_id'=>$f->tenant,'user_id'=>$f->user,'credentials_version'=>1,
 'authenticated_at'=>time(),'last_seen_at'=>time(),'csrf'=>$csrf];session_write_close();
 echo json_encode([$sid,$csrf,$f->projects[0]])."\n";
 while(fgets(STDIN)!==false){
  $counts=[];
  foreach(['service_import_sessions','large_datasets','service_runs'] as $table){
   $q=$f->db->prepare("SELECT COUNT(*) FROM $table WHERE tenant_id=?");
   $q->execute([$f->tenant]);$counts[]=(int)$q->fetchColumn();
  }
  echo json_encode($counts)."\n";
 }
}finally{
 session_id($sid);session_start(Security::sessionOptions(false));session_destroy();
 foreach(['service_import_sessions','service_runs'] as $table)
  $f->db->prepare("DELETE FROM $table WHERE tenant_id=?")->execute([$f->tenant]);
 $f->cleanup();
}
"""
