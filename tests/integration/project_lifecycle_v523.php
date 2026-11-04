<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Db.php';require_once __DIR__.'/../../src/Dashboard/ProjectCreator.php';require_once __DIR__.'/../../src/Dashboard/ProjectLifecycle.php';require_once __DIR__.'/../../src/Dashboard/ProjectRepository.php';
use AIVisiory\Infrastructure\Db;use AIVisiory\Dashboard\ProjectCreator;use AIVisiory\Dashboard\ProjectLifecycle;use AIVisiory\Dashboard\ProjectRepository;
$db=Db::connect();$tag=bin2hex(random_bytes(8));$checks=0;
function ok523(bool $ok,string $name):void{global $checks;if(!$ok)throw new RuntimeException($name);$checks++;}
try{
 $db->prepare('INSERT INTO tenants(name) VALUES(?)')->execute(['Lifecycle '.$tag]);$tenant=(int)$db->lastInsertId();
 foreach(['owner','member'] as $role){$db->prepare('INSERT INTO users(email) VALUES(?)')->execute([$role.'-'.$tag.'@example.invalid']);$id=(int)$db->lastInsertId();$db->prepare('INSERT INTO tenant_memberships(tenant_id,user_id,role) VALUES(?,?,?)')->execute([$tenant,$id,$role]);$$role=$id;}
 $project=ProjectCreator::create($db,$tenant,$owner,'archive-'.$tag.'.example');$db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)')->execute([$tenant,$project,$member]);
 try{ProjectLifecycle::archive($db,$tenant,$member,$project);throw new RuntimeException('member archive accepted');}catch(RuntimeException $e){ok523($e->getMessage()==='FORBIDDEN','member rejected');}
 ProjectLifecycle::archive($db,$tenant,$owner,$project);$q=$db->prepare('SELECT COUNT(*) FROM projects WHERE id=? AND archived_at IS NOT NULL');$q->execute([$project]);ok523((int)$q->fetchColumn()===1,'owner archived');
 $q=$db->prepare('SELECT archived_at,archived_by_user_id FROM projects WHERE id=?');$q->execute([$project]);$row=$q->fetch(PDO::FETCH_ASSOC);ok523($row['archived_at']!==null&&(int)$row['archived_by_user_id']===$owner,'archive audit fields');
 ok523(ProjectRepository::listForUser($db,$tenant,$owner)===[],'archived hidden from owner list');ok523(ProjectRepository::listForUser($db,$tenant,$member)===[],'archived hidden from member list');ProjectLifecycle::restore($db,$tenant,$owner,$project);ok523(count(ProjectRepository::listForUser($db,$tenant,$owner))===1,'owner restored project');
 echo "PASS $checks project lifecycle checks\n";
}finally{if(isset($tenant)){
 $db->prepare('DELETE FROM project_lifecycle_events WHERE tenant_id=?')->execute([$tenant]);$db->prepare('DELETE FROM project_memberships WHERE tenant_id=?')->execute([$tenant]);$db->prepare('DELETE FROM projects WHERE tenant_id=?')->execute([$tenant]);$db->prepare('DELETE FROM tenant_memberships WHERE tenant_id=?')->execute([$tenant]);
 if(isset($owner,$member))$db->prepare('DELETE FROM users WHERE id IN (?,?)')->execute([$owner,$member]);$db->prepare('DELETE FROM tenants WHERE id=?')->execute([$tenant]);
}}
