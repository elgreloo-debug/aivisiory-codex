#!/usr/bin/env python3
"""Real MySQL persistence, idempotency and project-scope checks for graph comparison reports."""
import json, os, pathlib, re, subprocess, sys
ROOT=pathlib.Path(__file__).resolve().parents[2]
dsn=os.getenv('AIVISIORY_DSN','')
compose_dsn=os.getenv('AIVISIORY_DOCKER_TEST_RUNNER')=='YES' and dsn=='mysql:host=mysql;port=3306;dbname=aivisiory_integration_test;charset=utf8mb4'
if os.getenv('AIVISIORY_DISPOSABLE_DB')!='YES' or not (compose_dsn or re.fullmatch(r'mysql:host=127\.0\.0\.1;port=\d+;dbname=aivisiory_integration_test;charset=utf8mb4',dsn)):
 print('SKIP: disposable MySQL 8 integration database required');raise SystemExit(77)
code=r'''<?php
require_once 'src/Db.php';require_once 'src/Seo/ProjectComparisonReportStore.php';require_once 'src/Seo/ProjectGraphFactorIntegration.php';require_once 'src/Seo/CrossPageFactorIntegration.php';require_once 'src/Seo/ProjectLinkSnapshotRepository.php';require_once 'src/Seo/CanonicalFactorCatalog.php';require_once 'src/Seo/FactorCoverageSummary.php';require_once 'src/Seo/PageReportPresenter.php';
use AIVisiory\Infrastructure\Db;use AIVisiory\Seo\ProjectComparisonReportStore as Store;use AIVisiory\Seo\ProjectGraphFactorIntegration as Integration;use AIVisiory\Seo\CrossPageFactorIntegration as CrossPage;use AIVisiory\Seo\ProjectLinkSnapshotRepository as LinkSnapshots;use AIVisiory\Seo\CanonicalFactorCatalog as Catalog;use AIVisiory\Seo\FactorCoverageSummary as Coverage;use AIVisiory\Seo\PageReportPresenter as Presenter;
$db=Db::connect();$suffix=bin2hex(random_bytes(8));$ownerEmail='comparison-owner-'.$suffix.'@example.invalid';$outsiderEmail='comparison-outsider-'.$suffix.'@example.invalid';$tenant=$project=0;$owner=$outsider=0;$target=$other=$foreignUrl=0;$cases=[];
$check=static function(string $name,bool $ok)use(&$cases):void{$cases[]=['test'=>$name,'status'=>$ok?'PASS':'FAIL'];if(!$ok)throw new RuntimeException('FAILED: '.$name);};
try{
 $db->beginTransaction();$s=$db->prepare('INSERT INTO users(email) VALUES(?)');$s->execute([$ownerEmail]);$owner=(int)$db->lastInsertId();$s->execute([$outsiderEmail]);$outsider=(int)$db->lastInsertId();
 $db->exec("INSERT INTO tenants(name) VALUES('comparison fixture')");$tenant=(int)$db->lastInsertId();
 $q=$db->prepare('INSERT INTO tenant_memberships(tenant_id,user_id,role) VALUES(?,?,?)');$q->execute([$tenant,$owner,'customer']);$q->execute([$tenant,$outsider,'customer']);
 $db->prepare('INSERT INTO projects(tenant_id,hostname) VALUES(?,?)')->execute([$tenant,'comparison-'.$suffix.'.example.invalid']);$project=(int)$db->lastInsertId();
 $q=$db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)');$q->execute([$tenant,$project,$owner]);
 $q=$db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)');
 $targetUrl='https://comparison-'.$suffix.'.example.invalid/target';$otherUrl='https://comparison-'.$suffix.'.example.invalid/other';$q->execute([$tenant,$project,$targetUrl,hash('sha256',$targetUrl,true)]);$target=(int)$db->lastInsertId();$q->execute([$tenant,$project,$otherUrl,hash('sha256',$otherUrl,true)]);$other=(int)$db->lastInsertId();
 $db->commit();
 $capture=function(int $urlId,string $url)use($db,$tenant,$project,$owner):int{
  $db->prepare("INSERT INTO seo_page_checks(tenant_id,project_id,url_id,user_id,http_status,issues,passed,report_json,checked_at) VALUES(?,?,?,?,200,0,1,?,'2026-10-28 08:59:00')")
     ->execute([$tenant,$project,$urlId,$owner,json_encode(['source'=>'LIVE_HTML','url'=>$url],JSON_THROW_ON_ERROR)]);
  return (int)$db->lastInsertId();
 };
 $snapshot=$db->prepare('INSERT INTO seo_page_link_snapshots(tenant_id,project_id,url_id,links_json,captured_at,check_id) VALUES(?,?,?,?,?,?)');$snapshot->execute([$tenant,$project,$target,json_encode([],JSON_THROW_ON_ERROR),'2026-10-28 09:00:00',$capture($target,$targetUrl)]);$snapshot->execute([$tenant,$project,$other,json_encode([$targetUrl],JSON_THROW_ON_ERROR),'2026-10-28 09:05:00',$capture($other,$otherUrl)]);
 $base=Catalog::report(Catalog::load('config/factors.json'),['factors'=>[]]);$report=['source'=>'LIVE_HTML','url'=>$targetUrl,'checks'=>[],'canonical_factor_report'=>$base];$report['factor_coverage_summary']=Coverage::build($base);$report['actionable_summary']=Presenter::build($report);
 $graph=LinkSnapshots::graph($db,$tenant,$project,$owner,[$target,$other]);$report=Integration::attach($report,$graph);
 $first=Store::save($db,$tenant,$project,$owner,$target,17,'links',[$target,$other],$report);
 $replay=Store::save($db,$tenant,$project,$owner,$target,17,'links',[$target,$other],$report);
 $stored=Store::get($db,$tenant,$project,$owner,$first['report_id']);
 $check('comparison report persisted and reopened with factor evidence',($stored['report']['canonical_factor_report']['factors']['A19']['status']??null)==='OBSERVED'&&$stored['source']==='USER_SUPPLIED_PROJECT_PAGE_LINKS'&&($stored['report']['canonical_factor_report']['factors']['A19']['evidence']['link_snapshot_provenance']['latest_captured_at']??null)==='2026-10-28 09:05:00');
 $check('identical comparison request is idempotent',$first['report_id']===$replay['report_id']&&$first['replayed']===false&&$replay['replayed']===true);
 $keywordBase=Catalog::report(Catalog::load('config/factors.json'),['factors'=>[]]);$keywordReport=['source'=>'LIVE_HTML','url'=>$targetUrl,'checks'=>[],'canonical_factor_report'=>$keywordBase];$keywordReport['factor_coverage_summary']=Coverage::build($keywordBase);$keywordReport['actionable_summary']=Presenter::build($keywordReport);$keywordReport=CrossPage::attach($keywordReport,['service'=>'cannibalization','source'=>'USER_SUPPLIED_KEYWORD_TARGETS','result'=>['overlap_count'=>0,'overlaps'=>[]]]);$keywordReport['keyword_comparison_scope']=['scope'=>'SQL_VERIFIED_PROJECT_SNAPSHOTS','page_count'=>2,'keywords_source'=>'USER_SUPPLIED','search_performance_verified'=>false];$keywordSaved=Store::save($db,$tenant,$project,$owner,$target,18,'keywords',[$target,$other],$keywordReport);$keywordReloaded=Store::get($db,$tenant,$project,$owner,$keywordSaved['report_id']);$check('keyword comparison uses same persistent report contract',$keywordSaved['replayed']===false&&$keywordReloaded['comparison_mode']==='keywords'&&$keywordReloaded['source']==='USER_SUPPLIED_KEYWORD_TARGETS');
 $otherCapture=['source'=>'LIVE_HTML','url'=>$otherUrl,'checks'=>[]];LinkSnapshots::store($db,$tenant,$project,$owner,$other,$otherCapture,[],$capture($other,$otherUrl));
 $changedGraph=LinkSnapshots::graph($db,$tenant,$project,$owner,[$target,$other]);$changedReport=['source'=>'LIVE_HTML','url'=>$targetUrl,'checks'=>[],'canonical_factor_report'=>$base];$changedReport['factor_coverage_summary']=Coverage::build($base);$changedReport['actionable_summary']=Presenter::build($changedReport);$changedReport=Integration::attach($changedReport,$changedGraph);
 $changed=Store::save($db,$tenant,$project,$owner,$target,17,'links',[$target,$other],$changedReport);$changedReplay=Store::save($db,$tenant,$project,$owner,$target,17,'links',[$target,$other],$changedReport);$changedStored=Store::get($db,$tenant,$project,$owner,$changed['report_id']);
 $changedAt=$changedStored['report']['canonical_factor_report']['factors']['A19']['evidence']['link_snapshot_provenance']['latest_captured_at']??'';$check('changed link snapshot creates a new A19 recheck report',!$changed['replayed']&&$changed['report_id']!==$first['report_id']&&($changedStored['report']['canonical_factor_report']['factors']['A19']['status']??null)==='NEEDS_REVIEW'&&is_string($changedAt)&&strtotime($changedAt)>strtotime('2026-10-28 09:05:00'));
 $check('identical changed-snapshot recheck remains idempotent',$changedReplay['replayed']&&$changedReplay['report_id']===$changed['report_id']);
 $history=Store::listForUser($db,$tenant,$project,$owner);$check('saved comparison history is scoped and ordered for the project user',count($history)===3&&(int)$history[0]['id']===$changed['report_id']&&(int)$history[1]['id']===$keywordSaved['report_id']&&(int)$history[2]['id']===$first['report_id']&&$history[0]['target_url']===$targetUrl);
 try{Store::listForUser($db,$tenant,$project,$outsider);$check('nonmember cannot enumerate saved comparison history',false);}catch(RuntimeException $e){$check('nonmember cannot enumerate saved comparison history',$e->getMessage()==='FORBIDDEN');}
 try{Store::get($db,$tenant,$project,$outsider,$first['report_id']);$check('same-tenant nonmember cannot read comparison report',false);}catch(RuntimeException $e){$check('same-tenant nonmember cannot read comparison report',$e->getMessage()==='FORBIDDEN');}
 try{Store::save($db,$tenant,$project,$owner,$target,17,'links',[$target,999999999],$report);$check('foreign or missing selected URL rejected',false);}catch(RuntimeException $e){$check('foreign or missing selected URL rejected',$e->getMessage()==='FORBIDDEN');}
}finally{
 if($db->inTransaction())$db->rollBack();
 if($project){$db->prepare('DELETE FROM project_comparison_reports WHERE tenant_id=? AND project_id=?')->execute([$tenant,$project]);$db->prepare('DELETE FROM seo_page_link_snapshots WHERE tenant_id=? AND project_id=?')->execute([$tenant,$project]);$db->prepare('DELETE FROM seo_page_checks WHERE tenant_id=? AND project_id=?')->execute([$tenant,$project]);$db->prepare('DELETE FROM project_urls WHERE tenant_id=? AND project_id=?')->execute([$tenant,$project]);$db->prepare('DELETE FROM project_memberships WHERE tenant_id=? AND project_id=?')->execute([$tenant,$project]);$db->prepare('DELETE FROM projects WHERE tenant_id=? AND id=?')->execute([$tenant,$project]);}
 if($tenant){$db->prepare('DELETE FROM tenant_memberships WHERE tenant_id=?')->execute([$tenant]);$db->prepare('DELETE FROM tenants WHERE id=?')->execute([$tenant]);}
 foreach([$owner,$outsider] as $uid)if($uid)$db->prepare('DELETE FROM users WHERE id=?')->execute([$uid]);
}
echo json_encode(['cases'=>$cases],JSON_THROW_ON_ERROR);if(array_filter($cases,static fn($x)=>$x['status']!=='PASS'))exit(1);
'''
p=subprocess.run(['php'],input=code,cwd=ROOT,text=True,capture_output=True,timeout=90)
try: out=json.loads(p.stdout)
except json.JSONDecodeError: print(p.stdout,p.stderr);raise SystemExit(1)
path=ROOT/os.getenv('AIVISIORY_AUDIT_DIR','verification/v481');path.mkdir(parents=True,exist_ok=True);(path/'project_comparison_store.json').write_text(json.dumps({'scope':'disposable MySQL 8; no external integrations','cases':out['cases']},indent=2)+'\n')
print(json.dumps(out));raise SystemExit(p.returncode or any(x['status']!='PASS' for x in out['cases']))
