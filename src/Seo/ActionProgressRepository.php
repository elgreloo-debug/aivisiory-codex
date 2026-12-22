<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
use PDO;
/** MySQL-backed, user-specific action progress. Ownership is checked inside each SQL operation. */
final class ActionProgressRepository {
 public function __construct(private PDO $db) {}
 private static function scope(int $tenant,int $project,int $url,int $user):void {
  if(min($tenant,$project,$url,$user)<1)throw new \InvalidArgumentException('Invalid scope');
 }
 public function load(int $tenant,int $project,int $url,int $user):array {
  self::scope($tenant,$project,$url,$user);
  $sql='SELECT ap.finding_id,ap.status,ap.fingerprint,ap.updated_at,ap.due_on FROM seo_action_progress ap '
   .'JOIN project_memberships pm ON pm.tenant_id=ap.tenant_id AND pm.project_id=ap.project_id AND pm.user_id=ap.user_id AND pm.revoked_at IS NULL '
   .'JOIN tenant_memberships tm ON tm.tenant_id=ap.tenant_id AND tm.user_id=ap.user_id AND tm.revoked_at IS NULL '
   .'WHERE ap.tenant_id=:tenant AND ap.project_id=:project AND ap.url_id=:url AND ap.user_id=:user';
  $stmt=$this->db->prepare($sql);$stmt->execute(['tenant'=>$tenant,'project'=>$project,'url'=>$url,'user'=>$user]);
  $saved=[];
  foreach($stmt->fetchAll(PDO::FETCH_ASSOC) as $row){$saved[$row['finding_id']]=['status'=>$row['status'],'fingerprint'=>$row['fingerprint'],'updated_at'=>$row['updated_at'],'due_on'=>$row['due_on']];}
  return $saved;
 }
 public function save(int $tenant,int $project,int $url,int $user,array $report,string $findingId,string $status,array $schedule=[]):array {
  self::scope($tenant,$project,$url,$user);
  if($findingId===''||strlen($findingId)>191)throw new \InvalidArgumentException('Invalid finding id');
  // Validate status, finding membership and evidence before attempting persistence.
  $validated=ActionProgress::update($report,[],$findingId,$status);
  $state=$validated[$findingId];
  if ($schedule) {
   $date=$schedule['due_on']??null;
   if (!is_string($date)||($date!==''&&(!preg_match('/^[1-9]\d{3}-\d{2}-\d{2}$/D',$date)
       ||!checkdate((int)substr($date,5,2),(int)substr($date,8,2),(int)substr($date,0,4))))) {
    throw new \InvalidArgumentException('INVALID_DATE');
   }
   // The endpoint holds the project, URL and latest check locks until commit.
   if (!$this->db->inTransaction()) throw new \LogicException('LOCK_REQUIRED');
   $prior=$this->load($tenant,$project,$url,$user)[$findingId]??null;
   if (($schedule['revision']??null)!==self::revision($prior)) throw new \DomainException('STALE_REPORT');
  }
  // INSERT...SELECT denies writes when URL or either membership is absent/revoked.
  $sql='INSERT INTO seo_action_progress (tenant_id,project_id,url_id,user_id,finding_id,status,fingerprint) '
   .'SELECT u.tenant_id,u.project_id,u.id,pm.user_id,:finding,:status,:fingerprint FROM project_urls u '
   .'JOIN project_memberships pm ON pm.tenant_id=u.tenant_id AND pm.project_id=u.project_id AND pm.user_id=:user AND pm.revoked_at IS NULL '
   .'JOIN tenant_memberships tm ON tm.tenant_id=pm.tenant_id AND tm.user_id=pm.user_id AND tm.revoked_at IS NULL '
   .'WHERE u.tenant_id=:tenant AND u.project_id=:project AND u.id=:url '
   .'ON DUPLICATE KEY UPDATE updated_at=IF(status=VALUES(status) AND fingerprint=VALUES(fingerprint),updated_at,CURRENT_TIMESTAMP),due_on=IF(fingerprint=VALUES(fingerprint),due_on,NULL),status=VALUES(status),fingerprint=VALUES(fingerprint)';
  $stmt=$this->db->prepare($sql);
  $stmt->execute(['finding'=>$findingId,'status'=>$state['status'],'fingerprint'=>$state['fingerprint'],'user'=>$user,'tenant'=>$tenant,'project'=>$project,'url'=>$url]);
  if ($schedule) {
   $dateUpdate=$this->db->prepare('UPDATE seo_action_progress SET due_on=?,updated_at=updated_at
    WHERE tenant_id=? AND project_id=? AND url_id=? AND user_id=? AND finding_id=? AND fingerprint=?');
   $dateUpdate->execute([$date===''?null:$date,$tenant,$project,$url,$user,$findingId,$state['fingerprint']]);
  }
  // MySQL rowCount can be zero for unchanged upsert, so verify scope via a fresh scoped read.
  $current=$this->load($tenant,$project,$url,$user);
  if(!isset($current[$findingId])||$current[$findingId]['status']!==$state['status']||$current[$findingId]['fingerprint']!==$state['fingerprint'])throw new \RuntimeException('ACTION_PROGRESS_NOT_SAVED');
  return ActionProgress::apply($report,$current);
 }
 public static function revision(?array $row):string {
  return hash('sha256',json_encode([$row['fingerprint']??null,$row['status']??null,$row['due_on']??null,$row['updated_at']??null],JSON_THROW_ON_ERROR));
 }
}
