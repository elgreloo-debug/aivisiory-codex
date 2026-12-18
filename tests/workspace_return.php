<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Account/WorkspaceReturn.php';
use AIVisiory\Account\WorkspaceReturn as R;
$identity=['user_id'=>7,'tenant_id'=>1];$session=$identity;
$key=R::issue($session,42);
require_once __DIR__.'/../src/Account/AccountPage.php';
foreach(['login'=>3,'register'=>0] as $mode=>$expected){
    $form=AIVisiory\Account\AccountPage::render($mode,'ru','csrf',resume:$key);
    if(substr_count($form,'&amp;resume='.$key)!==$expected)throw new RuntimeException('Language navigation');
}
$yes=static fn($t,$u,$p)=>[$t,$u,$p]===[1,7,42];
$deny=static fn()=>false;
$dashboard='/aivisiory/dashboard?lang=ru';
foreach([[$identity,$key,$deny],[$identity,'https://example.invalid',$yes],[$identity,[$key],$yes],
    [['user_id'=>8,'tenant_id'=>1],$key,fn()=>true],[['user_id'=>7,'tenant_id'=>2],$key,fn()=>true]] as [$who,$token,$check]){
    if(R::destination($session,$token,$who,'ru',$check)!==$dashboard)throw new RuntimeException('Unexpected return target');
}
foreach(['en','ru','uk'] as $lang)
    if(R::destination($session,$key,$identity,$lang,$yes)!=='/aivisiory/analysis-workspace?project_id=42&lang='.$lang)throw new RuntimeException('Wrong project');
for($i=1;$i<=8;$i++)R::issue($session,$i);
if(R::token($session,$key)!==''||R::token($identity,$key)!==''||count($session['workspace_returns'])!==8)throw new RuntimeException('Stale target');
echo "PASS workspace return, identity, organization, membership, languages, bounded targets and stale tokens\n";
