<?php
declare(strict_types=1);
namespace AIVisiory\Notifications;
use AIVisiory\Ui\Grid;
final class NotificationStore {
 public static function create(\PDO $db,int $tenant,int $user,string $eventKey,string $type,int $resourceId):void {
  if(min($tenant,$user,$resourceId)<1||strlen($eventKey)>160||!preg_match('/^[a-z][a-z0-9:_-]{1,159}$/D',$eventKey)||!in_array($type,['report_ready','support_reply'],true))throw new \InvalidArgumentException('INVALID_NOTIFICATION');
  $q=$db->prepare('INSERT IGNORE INTO user_notifications(tenant_id,user_id,event_key,event_type,resource_id) VALUES(?,?,?,?,?)');$q->execute([$tenant,$user,$eventKey,$type,$resourceId]);
 }
 public static function page(\PDO $db,int $tenant,int $user,int $limit=50):array {
  if(min($tenant,$user)<1||$limit<1||$limit>100)throw new \InvalidArgumentException('INVALID_NOTIFICATION_SCOPE');
  $q=$db->prepare('SELECT id,event_type,resource_id,created_at,read_at FROM user_notifications WHERE tenant_id=? AND user_id=? ORDER BY id DESC LIMIT '.(int)$limit);$q->execute([$tenant,$user]);return $q->fetchAll(\PDO::FETCH_ASSOC);
 }
 /** The upper ID belongs to this inbox. New notifications cannot shift a later page. */
 public static function inbox(\PDO $db,int $tenant,int $user,Grid $grid,array $copy,bool $unreadOnly,?int $snapshot):array {
  if(min($tenant,$user)<1||$snapshot<0)throw new \InvalidArgumentException('INVALID_NOTIFICATION_SCOPE');
  if($snapshot===null){
   $latest=$db->prepare('SELECT MAX(id) FROM user_notifications WHERE tenant_id=? AND user_id=?');
   $latest->execute([$tenant,$user]);
   $snapshot=(int)$latest->fetchColumn();
  }
  $fields=[
   'date'=>'n.created_at',
   'event'=>Grid::eventLabels($db,'n.event_type',['report_ready'=>$copy['report'],'support_reply'=>$copy['support']]),
   'number'=>'n.resource_id',
   'state'=>'CASE WHEN n.read_at IS NULL THEN '.$db->quote($copy['unread']).' ELSE '.$db->quote($copy['read']).' END',
  ];
  $from=' FROM user_notifications n WHERE n.tenant_id=? AND n.user_id=? AND n.id<=?';
  $params=[$tenant,$user,$snapshot];
  if($unreadOnly)$from.=' AND n.read_at IS NULL';
  // "Read" is also a substring of "Unread". Match complete localized statuses exactly.
  $term=mb_strtolower($grid->search,'UTF-8');
  if($term===mb_strtolower($copy['read'],'UTF-8'))$from.=' AND n.read_at IS NOT NULL';
  elseif($term===mb_strtolower($copy['unread'],'UTF-8'))$from.=' AND n.read_at IS NULL';
  else $from.=$grid->filter([$fields['date'],$fields['event'],"CONCAT('#',n.resource_id)",$fields['state']],$params);
  $count=$db->prepare('SELECT COUNT(*)'.$from);
  $count->execute($params);
  $total=(int)$count->fetchColumn();
  $order=$grid->order($fields,'n.id '.$grid->direction);
  $stmt=$db->prepare('SELECT n.id,n.event_type,n.resource_id,n.created_at,n.read_at'.$from
   .' ORDER BY '.$order.' LIMIT '.$grid->limit.' OFFSET '.$grid->offset);
  $stmt->execute($params);
  return ['items'=>$stmt->fetchAll(\PDO::FETCH_ASSOC),'total'=>$total,'snapshot'=>$snapshot];
 }
 public static function unreadCount(\PDO $db,int $tenant,int $user):int {
  if(min($tenant,$user)<1)throw new \InvalidArgumentException('INVALID_NOTIFICATION_SCOPE');$q=$db->prepare('SELECT COUNT(*) FROM user_notifications WHERE tenant_id=? AND user_id=? AND read_at IS NULL');$q->execute([$tenant,$user]);return (int)$q->fetchColumn();
 }
 public static function markRead(\PDO $db,int $tenant,int $user,int $id):bool {
  if(min($tenant,$user,$id)<1)throw new \InvalidArgumentException('INVALID_NOTIFICATION_SCOPE');$q=$db->prepare('UPDATE user_notifications SET read_at=UTC_TIMESTAMP() WHERE id=? AND tenant_id=? AND user_id=? AND read_at IS NULL');$q->execute([$id,$tenant,$user]);return $q->rowCount()===1;
 }
}
