<?php
declare(strict_types=1);
require_once __DIR__.'/../src/DataLifecycle/View.php';require_once __DIR__.'/../src/DataLifecycle/Policy.php';
use AIVisiory\DataLifecycle\{View,Policy};
$n=0;$project=['project_id'=>5,'sha256'=>str_repeat('a',64),'confirmation_hostname'=>'<script>alert(1)</script>','blocked'=>[],'delete_counts'=>['service_runs'=>3,'project_memberships'=>2],'retained_categories'=>['DATA_DELETION_AUDIT']];
foreach(['en','ru','uk','ua'] as $lang){$html=View::render('project',$lang,$project,str_repeat('b',64));$dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$html);$xp=new DOMXPath($dom);if($xp->query('//form//input[@name="confirm" and @required]')->length!==1||$xp->query('//input[@name="plan_sha256"]')->length!==1||str_contains($html,'<script>alert'))throw new RuntimeException('confirmed escaped project preview '.$lang);$n++;
 $blocked=$project;$blocked['blocked']=['LEGAL_HOLD'];$html=View::render('project',$lang,$blocked,'token');if(str_contains($html,'<form')||!str_contains($html,View::text($lang)['LEGAL_HOLD']))throw new RuntimeException('held project has no destructive form');$n++;
 $account=['sha256'=>str_repeat('a',64),'confirmation_email'=>'user@example.invalid','blocked'=>[],'delete_counts'=>[],'retained_categories'=>['FINANCIAL_RECORDS','SHARED_WORKSPACE_CONTENT']];$html=View::render('account',$lang,$account,'csrf');if(!str_contains($html,'autocomplete="current-password"')||!str_contains($html,View::text($lang)['account_note']))throw new RuntimeException('reauth and retention disclosure');$n++;
}
$policy=Policy::load();if(count($policy['project_delete_order'])!==25||in_array('wallet_ledger',$policy['project_delete_order'],true)||in_array('project_lifecycle_events',$policy['project_delete_order'],true))throw new RuntimeException('financial/audit policy not protected');$n++;
echo "PASS $n lifecycle UI/policy checks\n";
