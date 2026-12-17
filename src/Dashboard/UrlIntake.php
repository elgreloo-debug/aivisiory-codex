<?php
declare(strict_types=1);
namespace AIVisiory\Dashboard;
final class UrlIntake {
 public static function normalize(string $raw,string $host):string {
  if(!preg_match('//u',$raw)||str_contains($raw,"\0"))throw new \InvalidArgumentException('INVALID_URL');
  $raw=trim($raw); if($raw===''||strlen($raw)>2048||(str_contains($raw, chr(92)) || preg_match('/[\x00-\x20\x7f]/',$raw)))throw new \InvalidArgumentException('INVALID_URL');
  if(str_starts_with($raw,'/'))$raw='https://'.$host.$raw;
  elseif(!preg_match('~^https?://~i',$raw))$raw='https://'.$raw;
  $p=parse_url($raw);
  if(!is_array($p)||!isset($p['scheme'],$p['host'])||!in_array(strtolower($p['scheme']),['http','https'],true)||isset($p['user'])||isset($p['pass'])||isset($p['port'])||isset($p['fragment']))throw new \InvalidArgumentException('INVALID_URL');
  $domain=strtolower(rtrim($p['host'],'.'));$host=strtolower(rtrim($host,'.'));
  if($domain!==$host && !str_ends_with($domain,'.'.$host))throw new \InvalidArgumentException('WRONG_DOMAIN');
  if(!filter_var($domain,FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME))throw new \InvalidArgumentException('INVALID_URL');
  $path=$p['path']??'/';if($path==='')$path='/';
  if(preg_match('~[\x00-\x1f\x7f]~',$path))throw new \InvalidArgumentException('INVALID_URL');
  $url='https://'.$domain.$path.(isset($p['query'])?'?'.$p['query']:'');
  if(strlen($url)>2048)throw new \InvalidArgumentException('INVALID_URL');return $url;
 }
 public static function preview(array $lines,string $host):array {
  if(count($lines)>1000)throw new \InvalidArgumentException('TOO_MANY_URLS');
  $valid=[];$duplicates=[];$invalid=[];$seen=[];
  foreach($lines as $i=>$line){if(!is_string($line))continue;$line=trim($line);if($line==='')continue;
   try{$url=self::normalize($line,$host);if(isset($seen[$url]))$duplicates[]=['line'=>$i+1,'url'=>$url];else{$seen[$url]=true;$valid[]=$url;}}
   catch(\InvalidArgumentException $e){$invalid[]=['line'=>$i+1,'reason'=>$e->getMessage()];}
  }return ['valid'=>$valid,'duplicates'=>$duplicates,'invalid'=>$invalid,'count'=>count($valid)];
 }
 public static function store(\PDO $db,int $tenant,int $user,int $project,array $urls):int {
  if(min($tenant,$user,$project)<1||count($urls)>1000)throw new \InvalidArgumentException('INVALID_SCOPE');
  if($db->inTransaction())throw new \RuntimeException('TRANSACTION_CONFLICT');
  $db->beginTransaction();try{
   $q=$db->prepare('SELECT p.hostname FROM projects p INNER JOIN project_memberships pm ON pm.project_id=p.id AND pm.tenant_id=p.tenant_id AND pm.user_id=:u AND pm.revoked_at IS NULL INNER JOIN tenant_memberships tm ON tm.tenant_id=p.tenant_id AND tm.user_id=:u2 AND tm.revoked_at IS NULL WHERE p.id=:p AND p.tenant_id=:t AND p.archived_at IS NULL FOR UPDATE');
   $q->execute(['u'=>$user,'u2'=>$user,'p'=>$project,'t'=>$tenant]);$host=$q->fetchColumn();if(!is_string($host))throw new \RuntimeException('FORBIDDEN');
   $stmt=$db->prepare('INSERT IGNORE INTO project_urls (tenant_id,project_id,url,url_hash) VALUES (:t,:p,:url,UNHEX(SHA2(:hash_url,256)))');$count=0;
   foreach($urls as $url){if(!is_string($url)||self::normalize($url,$host)!==$url)throw new \InvalidArgumentException('INVALID_URL');$stmt->execute(['t'=>$tenant,'p'=>$project,'url'=>$url,'hash_url'=>$url]);$count+=$stmt->rowCount();}
   $db->commit();return $count;
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
}
