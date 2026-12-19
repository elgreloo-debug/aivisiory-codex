<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(77);
require_once __DIR__.'/../../src/Account/SessionTabs.php';
require_once __DIR__.'/../../src/Account/WorkspaceReturn.php';
use AIVisiory\Account\{SessionTabs,WorkspaceReturn};

$_SESSION=['tenant_id'=>1,'user_id'=>2];
$issue=static function(int $project):string{
    $token=WorkspaceReturn::issue($_SESSION,$project);
    SessionTabs::script($token);
    return $token;
};
$first=$issue(1);
$previous=$_SESSION['workspace_keys'][$first];
$second=$issue(2);
if($previous===$_SESSION['workspace_keys'][$second])throw new RuntimeException('Shared key');
$packet=['scope'=>$_SESSION['workspace_returns'][$first],'key'=>$previous];
foreach([[$second,true,false],[$first,false,false],[$first,true,true]] as [$token,$signin,$expected]){
    $_SESSION['notify_signin']=$signin;
    $_SESSION['restore_workspace']=$packet;
    $html=SessionTabs::script($token);
    if(str_contains($html,'data-restore-key=')!==$expected||str_contains(SessionTabs::script($token),'data-restore-key=')){
        throw new RuntimeException('Restore scope or replay');
    }
}
for($i=3;$i<=10;$i++)$issue($i);
if(isset($_SESSION['workspace_keys'][$first])||count($_SESSION['workspace_keys'])!==8
  ||str_contains(SessionTabs::script($first),'data-draft-key='))throw new RuntimeException('Eviction');
echo "PASS separate projects, single-use handoff, login requirement, eight target bound and eviction\n";
