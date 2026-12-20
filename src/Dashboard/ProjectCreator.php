<?php
declare(strict_types=1);
namespace AIVisiory\Dashboard;
final class ProjectCreator {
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
  if($tenant<1||$user<1)throw new \RuntimeException('FORBIDDEN');
  $host=self::normalizeHost($raw);
  $ownTransaction=!$db->inTransaction();
  if(!$ownTransaction)throw new \RuntimeException('TRANSACTION_CONFLICT');
  $db->beginTransaction();
  try {
   $id=self::insertLocked($db,$tenant,$user,$host);
   $db->commit();return $id;
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
 public static function insertLocked(\PDO $db,int $tenant,int $user,string $host):int {
   if(!$db->inTransaction())throw new \RuntimeException('TRANSACTION_REQUIRED');
   $host=self::normalizeHost($host);
   $q=$db->prepare('SELECT role FROM tenant_memberships WHERE tenant_id=:t AND user_id=:u AND revoked_at IS NULL FOR UPDATE');
   $q->execute(['t'=>$tenant,'u'=>$user]);
   if(!in_array($q->fetchColumn(),['owner','admin','member'],true))throw new \RuntimeException('FORBIDDEN');
   $q=$db->prepare('INSERT INTO projects (tenant_id,hostname) VALUES (:t,:h)');$q->execute(['t'=>$tenant,'h'=>$host]);
   $id=(int)$db->lastInsertId();
   $q=$db->prepare('INSERT INTO project_memberships (tenant_id,project_id,user_id) VALUES (:t,:p,:u)');$q->execute(['t'=>$tenant,'p'=>$id,'u'=>$user]);
   return $id;
 }
}
