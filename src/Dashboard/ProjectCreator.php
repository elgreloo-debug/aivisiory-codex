<?php
declare(strict_types=1);
namespace AIVisiory\Dashboard;
final class ProjectCreator {
 public static function accessibleDomain(\PDO $db,int $tenant,int $user,string $raw):?int {
  $q=$db->prepare('SELECT p.id FROM projects p
    JOIN project_memberships pm ON pm.tenant_id=p.tenant_id AND pm.project_id=p.id
    JOIN tenant_memberships tm ON tm.tenant_id=pm.tenant_id AND tm.user_id=pm.user_id
    WHERE p.tenant_id=? AND pm.user_id=? AND p.hostname=? AND p.archived_at IS NULL
    AND pm.revoked_at IS NULL AND tm.revoked_at IS NULL');
  $q->execute([$tenant,$user,self::normalizeHost($raw)]);
  return (int)$q->fetchColumn() ?: null;
 }

 public static function normalizeHost(string $raw):string {
  $raw=trim($raw);
  if($raw==='' || strlen($raw)>2048 || preg_match('/[\x00-\x20\x7f]/',$raw))throw new \InvalidArgumentException('INVALID_HOST');
  if(!preg_match('~^https?://~i',$raw))$raw='https://'.$raw;
  $parts=parse_url($raw);
  if(!is_array($parts)||!isset($parts['host'])||isset($parts['user'])||isset($parts['pass'])||isset($parts['port'])||isset($parts['fragment'])||isset($parts['query'])||!in_array(strtolower($parts['scheme']??''),['http','https'],true)||!in_array($parts['path']??'',['','/'],true))throw new \InvalidArgumentException('INVALID_HOST');
  $host=strtolower(rtrim($parts['host'],'.'));
  if(strlen($host)>253 || !preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z](?:[a-z0-9-]{0,61}[a-z0-9])?$/D',$host))throw new \InvalidArgumentException('INVALID_HOST');
  if(filter_var($host,FILTER_VALIDATE_IP))throw new \InvalidArgumentException('INVALID_HOST');
  return $host;
 }
 public static function create(\PDO $db,int $tenant,int $user,string $raw):int {
  return self::save($db,$tenant,$user,self::normalizeHost($raw),null)['project_id'];
 }

 /** A public URL never grants access to an existing workspace or imports credentials. */
 public static function publicPage(\PDO $db,int $tenant,int $user,string $raw):array {
  require_once __DIR__.'/../SafeUrlPolicy.php';
  require_once __DIR__.'/UrlIntake.php';
  $raw=trim($raw);
  $parsed=\AIVisiory\Security\SafeUrlPolicy::parse($raw);
  if($parsed['scheme']!=='https'||str_contains($raw,'?'))throw new \InvalidArgumentException('INVALID_URL');
  return self::save($db,$tenant,$user,$parsed['host'],UrlIntake::normalize($raw,$parsed['host']));
 }

 private static function save(\PDO $db,int $tenant,int $user,string $host,?string $page):array {
  if($tenant<1||$user<1)throw new \RuntimeException('FORBIDDEN');
  $ownTransaction=!$db->inTransaction();
  if(!$ownTransaction)throw new \RuntimeException('TRANSACTION_CONFLICT');
  $db->beginTransaction();
  try {
   $q=$db->prepare('SELECT role FROM tenant_memberships WHERE tenant_id=:t AND user_id=:u AND revoked_at IS NULL FOR UPDATE');
   $q->execute(['t'=>$tenant,'u'=>$user]);
   if(!in_array($q->fetchColumn(),['owner','admin','member'],true))throw new \RuntimeException('FORBIDDEN');
   $id=0;
   if($page!==null){
    $q=$db->prepare('SELECT id FROM projects WHERE tenant_id=? AND hostname=? FOR UPDATE');
    $q->execute([$tenant,$host]);
    $id=(int)$q->fetchColumn();
    if($id){
     require_once __DIR__.'/../Security.php';
     \AIVisiory\Security\Security::lockProjectAccess($db,$tenant,$user,$id,activeOnly:true);
    }
   }
   if(!$id){
    $q=$db->prepare('INSERT INTO projects (tenant_id,hostname) VALUES (:t,:h)');$q->execute(['t'=>$tenant,'h'=>$host]);
    $id=(int)$db->lastInsertId();
    $q=$db->prepare('INSERT INTO project_memberships (tenant_id,project_id,user_id) VALUES (:t,:p,:u)');$q->execute(['t'=>$tenant,'p'=>$id,'u'=>$user]);
    require_once __DIR__.'/UrlIntake.php';
    $url=UrlIntake::normalize('/',$host);
    $db->prepare('INSERT INTO project_urls (tenant_id,project_id,url,url_hash) VALUES (?,?,?,?)')
       ->execute([$tenant,$id,$url,hash('sha256',$url,true)]);
   }
   $result=['project_id'=>$id];
   if($page!==null){
    $hash=hash('sha256',$page,true);
    $q=$db->prepare('SELECT id FROM project_urls WHERE tenant_id=? AND project_id=? AND url_hash=? FOR UPDATE');
    $q->execute([$tenant,$id,$hash]);
    $urlId=(int)$q->fetchColumn();
    if(!$urlId){
     $db->prepare('INSERT INTO project_urls (tenant_id,project_id,url,url_hash) VALUES (?,?,?,?)')
        ->execute([$tenant,$id,$page,$hash]);
     $urlId=(int)$db->lastInsertId();
    }
    $result['url_id']=$urlId;
   }
   $db->commit();return $result;
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
}
