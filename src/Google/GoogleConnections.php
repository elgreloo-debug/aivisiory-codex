<?php
declare(strict_types=1);
namespace AIVisiory\Google;
require_once __DIR__."/../Dashboard/ProjectRepository.php";
use AIVisiory\Dashboard\ProjectRepository;
use AIVisiory\Security\Security;
final class GoogleConnections {
 public static function assertCurrent(\PDO $db,int $tenant,int $user,int $project,int $connection,string $type):void {
  if(!ProjectRepository::activeProject($db,$tenant,$user,$project))throw new \RuntimeException('FORBIDDEN');
  $q=$db->prepare('SELECT user_id,consent_source,scopes FROM google_connections WHERE id=? AND tenant_id=? AND project_id=? AND disconnected_at IS NULL');
  $q->execute([$connection,$tenant,$project]);
  $row=$q->fetch(\PDO::FETCH_ASSOC);
  if(!$row)throw new \RuntimeException('GOOGLE_CONNECTION_REVOKED');
  if((int)$row['user_id']!==$user)throw new \RuntimeException('FORBIDDEN');
  self::requireSource($row,$type);
 }
 private static function requireSource(array $row,string $type):void {
  $required=GoogleOAuth::scopes($type)[0];
  if(!in_array($row['consent_source'],[$type,'LEGACY','BOTH'],true)
     || !in_array($required,explode(' ',$row['scopes']),true))throw new \RuntimeException('GOOGLE_SCOPE_MISSING');
 }
 public static function save(\PDO $db,int $tenant,int $user,int $project,array $tokens,array $identity,string $source):int {
  if(!ProjectRepository::activeProject($db,$tenant,$user,$project))throw new \RuntimeException('FORBIDDEN');
  GoogleOAuth::validateTokens($tokens,$source);
  $db->beginTransaction();try {
   Security::lockProjectAccess($db,$tenant,$user,$project,true);
   $connection=self::insertGrant($db,$tenant,$user,$project,$tokens,$identity,$source);
   $db->commit();
   return $connection;
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
 public static function saveNewProject(\PDO $db,int $tenant,int $user,int $project,array $tokens,array $identity,array $matches):void {
  if(!$db->inTransaction())throw new \RuntimeException('TRANSACTION_REQUIRED');
  GoogleOAuth::validateTokens($tokens,'BOTH');
  Security::lockProjectAccess($db,$tenant,$user,$project,true);
  $connection=self::insertGrant($db,$tenant,$user,$project,$tokens,$identity,'BOTH');
  self::insertSelections($db,$tenant,$user,$project,$connection,$matches);
 }
 private static function insertGrant(\PDO $db,int $tenant,int $user,int $project,array $tokens,array $identity,string $source):int {
   $q=$db->prepare('SELECT id,refresh_token_enc FROM google_connections WHERE tenant_id=? AND project_id=? AND user_id=? AND google_subject=? AND consent_source=? FOR UPDATE');$q->execute([$tenant,$project,$user,$identity['sub'],$source]);$existing=$q->fetch();
   $refresh=isset($tokens['refresh_token'])&&is_string($tokens['refresh_token'])&&$tokens['refresh_token']!==''?GoogleOAuth::encrypt($tokens['refresh_token']):($existing['refresh_token_enc']??null);
   if($refresh===null)throw new \RuntimeException('GOOGLE_REFRESH_MISSING');
   $args=[$user,(string)($identity['email']??''),GoogleOAuth::encrypt($tokens['access_token']),$refresh,gmdate('Y-m-d H:i:s',time()+max(1,$tokens['expires_in'])),implode(' ',GoogleOAuth::scopes($source))];
   if($existing){$q=$db->prepare('UPDATE google_connections SET user_id=?,google_email=?,access_token_enc=?,refresh_token_enc=?,expires_at=?,scopes=?,disconnected_at=NULL WHERE id=? AND tenant_id=? AND project_id=?');$q->execute([...$args,$existing['id'],$tenant,$project]);}
   else {$q=$db->prepare('INSERT INTO google_connections(tenant_id,project_id,user_id,google_subject,google_email,access_token_enc,refresh_token_enc,expires_at,scopes,consent_source) VALUES(?,?,?,?,?,?,?,?,?,?)');$q->execute([$tenant,$project,$user,$identity['sub'],$args[1],$args[2],$args[3],$args[4],$args[5],$source]);}
   return (int)($existing['id']??$db->lastInsertId());
 }
 public static function list(\PDO $db,int $tenant,int $user,int $project):array {
  if(!Security::projectAccess($db,$tenant,$user,$project))throw new \RuntimeException('FORBIDDEN');
  $q=$db->prepare('SELECT id,google_email,expires_at,consent_source FROM google_connections WHERE tenant_id=? AND project_id=? AND user_id=? AND disconnected_at IS NULL ORDER BY id');$q->execute([$tenant,$project,$user]);return $q->fetchAll();
 }
 public static function accessToken(\PDO $db,int $tenant,int $user,int $project,int $connection,string $type):string {
  if(!ProjectRepository::activeProject($db,$tenant,$user,$project))throw new \RuntimeException('FORBIDDEN');
  $q=$db->prepare('SELECT access_token_enc,refresh_token_enc,expires_at,consent_source,scopes FROM google_connections WHERE id=? AND tenant_id=? AND project_id=? AND user_id=? AND disconnected_at IS NULL');$q->execute([$connection,$tenant,$project,$user]);$row=$q->fetch();if(!$row)throw new \RuntimeException('FORBIDDEN');
  self::requireSource($row,$type);
  return self::resolveToken($db,$tenant,$user,$project,$connection,$type,$row,GoogleOAuth::refresh(...));
 }
 private static function resolveToken(\PDO $db,int $tenant,int $user,int $project,int $connection,string $type,array $row,callable $refresh):string {
  if(strtotime($row['expires_at'].' UTC')>time()+60)return GoogleOAuth::decrypt($row['access_token_enc']);
  if(!$row['refresh_token_enc'])throw new \RuntimeException('GOOGLE_RECONNECT_REQUIRED');
  $secret=GoogleOAuth::decrypt($row['refresh_token_enc']);
  try {
   $tokens=$refresh($secret);
  }catch(\RuntimeException $failure){
   // Only invalid_grant from the refresh endpoint invalidates local consent.
   // A late failure must never erase credentials from a concurrent reconnect.
   if($failure->getMessage()!=='GOOGLE_RECONNECT_REQUIRED')throw $failure;
   $own=!$db->inTransaction();
   if($own)$db->beginTransaction();
   try {
    Security::lockProjectAccess($db,$tenant,$user,$project,true);
    $q=$db->prepare("UPDATE google_connections SET disconnected_at=UTC_TIMESTAMP(),access_token_enc='',refresh_token_enc=NULL
     WHERE id=? AND tenant_id=? AND project_id=? AND disconnected_at IS NULL
     AND BINARY access_token_enc=? AND BINARY refresh_token_enc=? AND expires_at=? AND consent_source=? AND scopes=?");
    $q->execute([$connection,$tenant,$project,$row['access_token_enc'],$row['refresh_token_enc'],$row['expires_at'],$row['consent_source'],$row['scopes']]);
    if($q->rowCount()===1){
     $delete=$db->prepare('DELETE FROM google_resource_bindings WHERE tenant_id=? AND project_id=? AND connection_id=?');
     $delete->execute([$tenant,$project,$connection]);
    }
    if($own)$db->commit();
   }catch(\Throwable $e){
    if($own&&$db->inTransaction())$db->rollBack();
    throw $e;
   }
   throw $failure;
  }
  return self::finishRefresh($db,$tenant,$user,$project,$connection,$type,$row,$tokens);
 }
 private static function finishRefresh(\PDO $db,int $tenant,int $user,int $project,int $connection,string $type,array $row,array $tokens):string {
  if(!is_string($tokens['access_token']??null)||strlen($tokens['access_token'])<10||!is_int($tokens['expires_in']??null)||$tokens['expires_in']<1)throw new \RuntimeException('GOOGLE_REFRESH_FAILED');
  if(array_key_exists('scope',$tokens)){
   if(!is_string($tokens['scope']))throw new \RuntimeException('GOOGLE_SCOPE_MISSING');
   if($row['consent_source']!=='LEGACY')GoogleOAuth::checkScope($tokens['scope'],$row['consent_source']);
   elseif(array_diff(array_intersect(explode(' ',$row['scopes']),[GoogleOAuth::scopes('GSC')[0],GoogleOAuth::scopes('GA4')[0]]),explode(' ',$tokens['scope'])))
    throw new \RuntimeException('GOOGLE_SCOPE_MISSING');
  }
  // Compare-and-swap: concurrent refreshes must not overwrite a token
  // saved by a faster request. Also prevents writes after disconnection.
  // Providers may rotate refresh tokens. Preserve the original token when no
  // replacement is returned, and never let a stale refresh overwrite rotation.
  $rotated=$tokens['refresh_token']??null;
  if($rotated!==null&&(!is_string($rotated)||$rotated===''))throw new \RuntimeException('GOOGLE_REFRESH_FAILED');
  $refreshEnc=$rotated===null?$row['refresh_token_enc']:GoogleOAuth::encrypt($rotated);
  // Only take locks after the provider response. A revoked user must not
  // persist even an otherwise valid token rotation.
  $ownTransaction=!$db->inTransaction();
  if($ownTransaction)$db->beginTransaction();
  try {
   Security::lockProjectAccess($db,$tenant,$user,$project,true);
   $q=$db->prepare('UPDATE google_connections SET access_token_enc=?,refresh_token_enc=?,expires_at=?
    WHERE id=? AND tenant_id=? AND project_id=? AND disconnected_at IS NULL
    AND access_token_enc=? AND refresh_token_enc=? AND expires_at=? AND consent_source=? AND scopes=?');
   $q->execute([GoogleOAuth::encrypt($tokens['access_token']),$refreshEnc,gmdate('Y-m-d H:i:s',time()+max(1,$tokens['expires_in'])),
    $connection,$tenant,$project,$row['access_token_enc'],$row['refresh_token_enc'],$row['expires_at'],$row['consent_source'],$row['scopes']]);
   if($ownTransaction)$db->commit();
  }catch(\Throwable $e){
   if($ownTransaction&&$db->inTransaction())$db->rollBack();
   throw $e;
  }
  if($q->rowCount()===1){
   // Authorization may have been revoked during the remote refresh request.
   if(!ProjectRepository::activeProject($db,$tenant,$user,$project))throw new \RuntimeException('FORBIDDEN');
   $verify=$db->prepare('SELECT id FROM google_connections WHERE id=? AND tenant_id=? AND project_id=? AND disconnected_at IS NULL');
   $verify->execute([$connection,$tenant,$project]);
   if(!$verify->fetchColumn())throw new \RuntimeException('GOOGLE_CONNECTION_REVOKED');
   return $tokens['access_token'];
  }
  // A competing request may have refreshed first. Return only its current
  // non-revoked token; never return the stale refresh result.
  if(!ProjectRepository::activeProject($db,$tenant,$user,$project))throw new \RuntimeException('FORBIDDEN');
  $q=$db->prepare('SELECT access_token_enc,expires_at,consent_source,scopes FROM google_connections WHERE id=? AND tenant_id=? AND project_id=? AND user_id=? AND disconnected_at IS NULL');
  $q->execute([$connection,$tenant,$project,$user]);$current=$q->fetch(\PDO::FETCH_ASSOC);
  if(!$current)throw new \RuntimeException('GOOGLE_CONNECTION_REVOKED');
  self::requireSource($current,$type);
  if(strtotime($current['expires_at'].' UTC')>time()+60)return GoogleOAuth::decrypt($current['access_token_enc']);
  throw new \RuntimeException('GOOGLE_REFRESH_CONFLICT_RETRY');
 }
 public static function bind(\PDO $db,int $tenant,int $user,int $project,int $connection,string $type,string $resource):void {
  if(!in_array($type,['GSC','GA4'],true)||strlen($resource)>512||$resource==='')throw new \InvalidArgumentException('INVALID_RESOURCE');
  require_once __DIR__.'/GoogleAnalyticsService.php';
  require_once __DIR__.'/ResourceChoice.php';
  self::assertCurrent($db,$tenant,$user,$project,$connection,$type);
  if($type==='GSC' && !ResourceChoice::coversHost($resource,ProjectRepository::activeProject($db,$tenant,$user,$project)['hostname']??''))
   throw new \RuntimeException('RESOURCE_NOT_ACCESSIBLE');
  $resources=(new GoogleAnalyticsService($db,$tenant,$user,$project,$connection))->resources($type);
  $match=null;
  foreach($resources as $r){if(hash_equals($r['id'],$resource)){$match=$r;break;}}if($match===null)throw new \RuntimeException('RESOURCE_NOT_ACCESSIBLE');
  self::storeSelections($db,$tenant,$user,$project,$connection,[$type=>$match]);
 }
 /** Revalidate both choices with Google before taking database locks. */
 public static function bindPair(\PDO $db,int $tenant,int $user,int $project,int $connection,array $ids):void {
  $service=new GoogleAnalyticsService($db,$tenant,$user,$project,$connection);
  $host=ProjectRepository::activeProject($db,$tenant,$user,$project)['hostname']??'';
  $matches=[];
  foreach(['GSC','GA4'] as $type){
   foreach($service->resources($type) as $item){
    if($item['id']===($ids[$type]??null) && ($type!=='GSC'||ResourceChoice::coversHost($item['id'],$host)))$matches[$type]=$item;
   }
   if(!isset($matches[$type]))throw new \RuntimeException('RESOURCE_NOT_ACCESSIBLE');
  }
  self::storeSelections($db,$tenant,$user,$project,$connection,$matches);
 }
 private static function storeSelections(\PDO $db,int $tenant,int $user,int $project,int $connection,array $matches):void {
  $db->beginTransaction();
  try {
   self::insertSelections($db,$tenant,$user,$project,$connection,$matches);
   $db->commit();
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
 private static function insertSelections(\PDO $db,int $tenant,int $user,int $project,int $connection,array $matches):void {
   Security::lockProjectAccess($db,$tenant,$user,$project,true);
   $q=$db->prepare('SELECT id FROM google_connections WHERE id=? AND tenant_id=? AND project_id=? AND user_id=? AND disconnected_at IS NULL FOR UPDATE');
   $q->execute([$connection,$tenant,$project,$user]);
   if(!$q->fetchColumn())throw new \RuntimeException('GOOGLE_CONNECTION_REVOKED');
   $q=$db->prepare('INSERT INTO google_resource_bindings(tenant_id,project_id,user_id,connection_id,resource_type,resource_id,display_name) VALUES(?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE connection_id=VALUES(connection_id),resource_id=VALUES(resource_id),display_name=VALUES(display_name)');
   foreach($matches as $type=>$match){
    self::assertCurrent($db,$tenant,$user,$project,$connection,$type);
    $q->execute([$tenant,$project,$user,$connection,$type,$match['id'],mb_substr($match['name'],0,512,'UTF-8')]);
   }
 }
 public static function disconnect(\PDO $db,int $tenant,int $user,int $project,int $connection):void {
  if(!Security::projectAccess($db,$tenant,$user,$project))throw new \RuntimeException('FORBIDDEN');
  $db->beginTransaction();try{Security::lockProjectAccess($db,$tenant,$user,$project);$lock=$db->prepare('SELECT id FROM google_connections WHERE id=? AND tenant_id=? AND project_id=? AND user_id=? FOR UPDATE');$lock->execute([$connection,$tenant,$project,$user]);if(!$lock->fetchColumn())throw new \RuntimeException('FORBIDDEN');$q=$db->prepare('DELETE FROM google_resource_bindings WHERE tenant_id=? AND project_id=? AND connection_id=?');$q->execute([$tenant,$project,$connection]);$q=$db->prepare('UPDATE google_connections SET disconnected_at=UTC_TIMESTAMP(),access_token_enc=?,refresh_token_enc=NULL WHERE id=? AND tenant_id=? AND project_id=? AND disconnected_at IS NULL');$q->execute(['',$connection,$tenant,$project]);$db->commit();}catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
 public static function bindings(\PDO $db,int $tenant,int $user,int $project):array {
  if(!Security::projectAccess($db,$tenant,$user,$project))throw new \RuntimeException('FORBIDDEN');
  $q=$db->prepare('SELECT b.connection_id,b.resource_type,b.display_name,b.resource_id FROM google_resource_bindings b JOIN google_connections c ON c.id=b.connection_id AND c.tenant_id=b.tenant_id AND c.project_id=b.project_id AND c.disconnected_at IS NULL AND (c.consent_source=b.resource_type OR c.consent_source IN (\'LEGACY\',\'BOTH\')) WHERE b.tenant_id=? AND b.project_id=? AND c.user_id=? ORDER BY b.resource_type');$q->execute([$tenant,$project,$user]);return $q->fetchAll();
 }
}
