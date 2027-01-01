"""Disposable PHP session and two isolated projects for loopback browser checks."""
fixture=r"""
require 'tests/support/LargeDatasetFixture.php';
require_once 'src/Security.php';
use AIVisiory\Security\Security;
$f=new LargeDatasetFixture();
try{
 // This CLI fixture sends the ID through a pipe, not a Set-Cookie header.
 // Keep strict cookie-only IDs. PHP 8.4 deprecates disabling use_only_cookies.
 $options=array_replace(Security::sessionOptions(false),['use_cookies'=>0,'cache_limiter'=>'']);
 if(!session_start($options))throw new RuntimeException('FIXTURE_SESSION_START_FAILED');
 // CLI_FIXTURE_SETUP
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
 try{
  if(isset($sid)){
   if(session_id()!==$sid||!session_start())throw new RuntimeException('FIXTURE_SESSION_REOPEN_FAILED');
   if(session_id()!==$sid){session_abort();throw new RuntimeException('FIXTURE_SESSION_CHANGED');}
   if(!session_destroy())throw new RuntimeException('FIXTURE_SESSION_DESTROY_FAILED');
  }
 }finally{
  foreach(['service_import_sessions','service_runs'] as $table)
   $f->db->prepare("DELETE FROM $table WHERE tenant_id=?")->execute([$f->tenant]);
  $f->cleanup();
 }
}
"""
