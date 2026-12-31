<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Db.php';require_once __DIR__.'/../../src/Dashboard/ProjectCreator.php';require_once __DIR__.'/../../src/Dashboard/ProjectLifecycle.php';require_once __DIR__.'/../../src/Dashboard/ProjectRepository.php';
use AIVisiory\Infrastructure\Db;use AIVisiory\Dashboard\ProjectCreator;use AIVisiory\Dashboard\ProjectLifecycle;use AIVisiory\Dashboard\ProjectRepository;
$db=Db::connect();$tag=bin2hex(random_bytes(8));$checks=0;
function ok523(bool $ok,string $name):void{global $checks;if(!$ok)throw new RuntimeException($name);$checks++;}
try{
 $db->prepare('INSERT INTO tenants(name) VALUES(?)')->execute(['Lifecycle '.$tag]);$tenant=(int)$db->lastInsertId();
 foreach(['owner','member'] as $role){$db->prepare('INSERT INTO users(email) VALUES(?)')->execute([$role.'-'.$tag.'@example.invalid']);$id=(int)$db->lastInsertId();$db->prepare('INSERT INTO tenant_memberships(tenant_id,user_id,role) VALUES(?,?,?)')->execute([$tenant,$id,$role]);$$role=$id;}
 $project=ProjectCreator::create($db,$tenant,$owner,'http://archive-'.$tag.'.example/');$db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)')->execute([$tenant,$project,$member]);
 require_once __DIR__.'/../../src/Dashboard/ProjectOverview.php';
 $overview=\AIVisiory\Dashboard\ProjectOverview::load($db,$tenant,$owner,$project,'pending',1);
 ok523($overview['stats']['pending']===1&&$overview['rows'][0]['url']==='https://archive-'.$tag.'.example/'&&$overview['reports']===0,'homepage ready without a run');
 ok523($overview['home']===(int)$overview['rows'][0]['id'],'normalized homepage');
 require_once __DIR__.'/../../src/Seo/PageAnalyzer.php';
 require_once __DIR__.'/../../src/Seo/PageCheckHistory.php';
 $address=$overview['rows'][0]['url'];
 $report=\AIVisiory\Seo\PageAnalyzer::analyze('<html><body>Test</body></html>',$address);
 $check=\AIVisiory\Seo\PageCheckHistory::save($db,$tenant,$project,$overview['home'],$owner,$report);
 $issues=\AIVisiory\Dashboard\ProjectOverview::load($db,$tenant,$owner,$project,'issues',1);
 ok523($issues['stats']['pending']===0&&(int)$issues['rows'][0]['check_id']===$check,'pending to issues');
 ok523(!isset($issues['rows'][0]['coverage']),'no inferred factors on old report');
 require_once __DIR__.'/../../src/Seo/PageReportPipeline.php';
 $full=\AIVisiory\Seo\PageReportPipeline::analyze('<html><head><title>Tea</title></head><body>Test</body></html>',$address);
 $next=\AIVisiory\Seo\PageCheckHistory::save($db,$tenant,$project,$overview['home'],$owner,$full);
 $updated=\AIVisiory\Dashboard\ProjectOverview::load($db,$tenant,$owner,$project,'all',1);
 $row=$updated['rows'][0];
 ok523($row['check_id']===$next&&$row['coverage']['measured']===$full['factor_coverage_summary']['measured_total']&&
     $row['coverage']['needs_review']===$full['factor_coverage_summary']['review_count']&&
     $row['coverage']['not_measured']+$row['coverage']['measured']===349,'current coverage');
 \AIVisiory\Seo\PageCheckHistory::save($db,$tenant,$project,$overview['home'],$owner,$report);
 $again=\AIVisiory\Dashboard\ProjectOverview::load($db,$tenant,$owner,$project,'all',1);
 ok523(!isset($again['rows'][0]['coverage']),'no stale factors on repeat');
 try{ProjectLifecycle::archive($db,$tenant,$member,$project);throw new RuntimeException('member archive accepted');}catch(RuntimeException $e){ok523($e->getMessage()==='FORBIDDEN','member rejected');}
 ProjectLifecycle::archive($db,$tenant,$owner,$project);$q=$db->prepare('SELECT COUNT(*) FROM projects WHERE id=? AND archived_at IS NOT NULL');$q->execute([$project]);ok523((int)$q->fetchColumn()===1,'owner archived');
 $q=$db->prepare('SELECT archived_at,archived_by_user_id FROM projects WHERE id=?');$q->execute([$project]);$row=$q->fetch(PDO::FETCH_ASSOC);ok523($row['archived_at']!==null&&(int)$row['archived_by_user_id']===$owner,'archive audit fields');
 ok523(ProjectRepository::listForUser($db,$tenant,$owner)===[],'archived hidden from owner list');ok523(ProjectRepository::listForUser($db,$tenant,$member)===[],'archived hidden from member list');ProjectLifecycle::restore($db,$tenant,$owner,$project);ok523(count(ProjectRepository::listForUser($db,$tenant,$owner))===1,'owner restored project');
 echo "PASS $checks project lifecycle checks\n";
}finally{if(isset($tenant)){
 $db->prepare('DELETE FROM seo_page_checks WHERE tenant_id=?')->execute([$tenant]);
 $db->prepare('DELETE FROM project_urls WHERE tenant_id=?')->execute([$tenant]);
 $db->prepare('DELETE FROM project_memberships WHERE tenant_id=?')->execute([$tenant]);$db->prepare('DELETE FROM projects WHERE tenant_id=?')->execute([$tenant]);$db->prepare('DELETE FROM tenant_memberships WHERE tenant_id=?')->execute([$tenant]);
 if(isset($owner,$member))$db->prepare('DELETE FROM users WHERE id IN (?,?)')->execute([$owner,$member]);$db->prepare('DELETE FROM tenants WHERE id=?')->execute([$tenant]);
}}
