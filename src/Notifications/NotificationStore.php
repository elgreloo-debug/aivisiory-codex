<?php
declare(strict_types=1);
namespace AIVisiory\Notifications;
final class NotificationStore {
 public static function create(\PDO $db,int $tenant,int $user,string $eventKey,string $type,int $resourceId):void {
  if(min($tenant,$user,$resourceId)<1||strlen($eventKey)>160||!preg_match('/^[a-z][a-z0-9:_-]{1,159}$/D',$eventKey)||!in_array($type,['report_ready','support_reply'],true))throw new \InvalidArgumentException('INVALID_NOTIFICATION');
  $q=$db->prepare('INSERT IGNORE INTO user_notifications(tenant_id,user_id,event_key,event_type,resource_id) VALUES(?,?,?,?,?)');$q->execute([$tenant,$user,$eventKey,$type,$resourceId]);
 }
 public static function page(\PDO $db,int $tenant,int $user,int $limit=50):array {
  if(min($tenant,$user)<1||$limit<1||$limit>100)throw new \InvalidArgumentException('INVALID_NOTIFICATION_SCOPE');
  $q=$db->prepare('SELECT id,event_type,resource_id,created_at,read_at FROM user_notifications WHERE tenant_id=? AND user_id=? ORDER BY id DESC LIMIT '.(int)$limit);$q->execute([$tenant,$user]);return $q->fetchAll(\PDO::FETCH_ASSOC);
 }
 public static function unreadCount(\PDO $db,int $tenant,int $user):int {
  if(min($tenant,$user)<1)throw new \InvalidArgumentException('INVALID_NOTIFICATION_SCOPE');$q=$db->prepare('SELECT COUNT(*) FROM user_notifications WHERE tenant_id=? AND user_id=? AND read_at IS NULL');$q->execute([$tenant,$user]);return (int)$q->fetchColumn();
 }
 public static function markRead(\PDO $db,int $tenant,int $user,int $id):bool {
  if(min($tenant,$user,$id)<1)throw new \InvalidArgumentException('INVALID_NOTIFICATION_SCOPE');$q=$db->prepare('UPDATE user_notifications SET read_at=UTC_TIMESTAMP() WHERE id=? AND tenant_id=? AND user_id=? AND read_at IS NULL');$q->execute([$id,$tenant,$user]);return $q->rowCount()===1;
 }
}
