<?php
declare(strict_types=1);
namespace AIVisiory\Finance;
/** Bounded read model. All search values are bound, '%' and '_' are literal text. */
final class OperatorWalletQuery {
 public static function filters(array $input):array {
  $out=[];foreach(['q','audit_q'] as $name){$v=$input[$name]??'';if(!is_string($v)||strlen($v)>800||!preg_match('//u',$v)||mb_strlen($v)>200||preg_match('/[\x00-\x1f]/',$v))throw new \InvalidArgumentException('INVALID_OPERATOR_FILTER');$out[$name]=trim($v);}
  $state=$input['state']??'actionable';if(!is_string($state)||!in_array($state,['actionable','all','CHARGED','REVIEW_REQUIRED','CANCELLED'],true))throw new \InvalidArgumentException('INVALID_OPERATOR_FILTER');$out['state']=$state;
  foreach(['page','audit_page'] as $name){$v=$input[$name]??'1';if(!is_int($v)&&!is_string($v)||!preg_match('/^[1-9][0-9]{0,5}$/D',(string)$v))throw new \InvalidArgumentException('INVALID_OPERATOR_PAGE');$out[$name]=(int)$v;}
  if(isset($input['order'])){
   if(!in_array($input['order'],['asc','desc'],true))throw new \InvalidArgumentException('INVALID_OPERATOR_FILTER');
   $out['order']=$input['order'];
  }
  foreach(['through','audit_through','after_id','before_id','audit_after_id','audit_before_id'] as $key){
   if(!isset($input[$key]))continue;
   $value=$input[$key];
   if((!is_string($value)&&!is_int($value))||!preg_match('/^[1-9][0-9]{0,18}$/D',(string)$value)
      ||(string)(int)$value!==(string)$value)throw new \InvalidArgumentException('INVALID_OPERATOR_FILTER');
   $out[$key]=(int)$value;
  }
  if(isset($out['after_id'],$out['before_id'])||isset($out['audit_after_id'],$out['audit_before_id']))
   throw new \InvalidArgumentException('INVALID_OPERATOR_FILTER');
  return $out;
 }
 private static function authorize(\PDO $db,int $admin):void {
  $q=$db->prepare('SELECT role,enabled FROM platform_administrators WHERE id=?');$q->execute([$admin]);$a=$q->fetch(\PDO::FETCH_ASSOC);if(!$a||!(bool)$a['enabled']||!in_array($a['role'],['owner','operator','auditor'],true))throw new \RuntimeException('FORBIDDEN');
 }
 // The operation foreign key avoids rescanning every ledger entry of a large wallet.
 private const REFUNDED="COALESCE((SELECT SUM(l.available_delta_cents) FROM wallet_ledger l FORCE INDEX (fk_ledger_operation) WHERE l.operation_id=o.id AND l.wallet_id=w.id AND l.event_type='REFUND'),0) AS refunded_cents";
 public static function detail(\PDO $db,int $admin,int $operation):?array {
  self::authorize($db,$admin);
  if($operation<1)throw new \InvalidArgumentException('INVALID_OPERATION');
  $q=$db->prepare('SELECT o.id,o.state,o.charged_cents,w.user_id,'.self::REFUNDED.
   ' FROM billable_operations o JOIN wallet_accounts w ON w.id=o.wallet_id WHERE o.id=?');
  $q->execute([$operation]);
  return $q->fetch(\PDO::FETCH_ASSOC)?:null;
 }
 private const OPERATIONS='billable_operations o JOIN wallet_accounts w ON w.id=o.wallet_id LEFT JOIN users u ON u.id=w.user_id';
 private const ORDERED_OPERATIONS='billable_operations o FORCE INDEX (PRIMARY) STRAIGHT_JOIN wallet_accounts w ON w.id=o.wallet_id LEFT JOIN users u ON u.id=w.user_id';
 private static function page(\PDO $db,string $from,string $where,array $params,string $columns,array $f,bool $audit):array {
  // The count and the actual rows must describe one database snapshot.
  $own=!$db->inTransaction();
  if($own){
   $db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
   $db->beginTransaction();
  }
  try{
   $result=self::readPage($db,$from,$where,$params,$columns,$f,$audit);
   if($own)$db->commit();
   return $result;
  }catch(\Throwable $e){
   if($own&&$db->inTransaction())$db->rollBack();
   throw $e;
  }
 }
 private static function readPage(\PDO $db,string $from,string $where,array $params,string $columns,array $f,bool $audit):array {
  $prefix=$audit?'audit_':'';
  $id=$audit?'a.id':'o.id';
  $ascending=($f['order']??'desc')==='asc';
  $through=$f[$prefix.'through']??null;
  if($through!==null){
   $where.=' AND '.$id.'<=?';
   $params[]=$through;
  }
  // Include the boundary in the number already passed only on forward traversal.
  // The boundary itself may have disappeared or no longer match the filter.
  $back=isset($f[$prefix.'before_id']);
  $anchor=$f[$prefix.'before_id']??$f[$prefix.'after_id']??null;
  $rank='0';
  $countParams=$params;
  if($anchor!==null){
   $rank='SUM('.$id.($ascending?'<':'>').($back?'':'=').'?)';
   array_unshift($countParams,$anchor);
  }
  $q=$db->prepare('SELECT COUNT(*),MAX('.$id.'),'.$rank.' FROM '.$from.' WHERE '.$where);
  $q->execute($countParams);
  [$count,$max,$rank]=$q->fetch(\PDO::FETCH_NUM);
  $total=(int)$count;
  $rank=(int)$rank;
  $through??=(int)$max;
  $pages=max(1,(int)ceil($total/20));
  $page=min($f[$prefix.'page'],$pages);
  $offset=($page-1)*20;
  if($anchor!==null){
   if(($back&&$rank===0)||(!$back&&$rank===$total)){
    // The entire destination vanished. Reopen the closest surviving page.
    $anchor=null;
    $page=$back?1:$pages;
    $offset=($page-1)*20;
    $back=false;
   }else{
    $offset=$back?max(0,$rank-20):$rank;
    $where.=' AND '.$id.($ascending!==$back?'>':'<').'?';
    $params[]=$anchor;
   }
  }
  $items=[];
  if($total){
   if(!$audit&&$f['q']!=='')$from=self::ORDERED_OPERATIONS;
   $direction=$ascending!==$back?'ASC':'DESC';
   $skip=$anchor===null?$offset:0;
   $q=$db->prepare('SELECT '.$columns.' FROM '.$from.' WHERE '.$where.' ORDER BY '.$id.' '.$direction.' LIMIT 20 OFFSET '.$skip);
   $q->execute($params);
   $items=$q->fetchAll(\PDO::FETCH_ASSOC);
   if($back)$items=array_reverse($items);
  }
  return compact('items','total','page','pages','through','offset');
 }
 public static function operations(\PDO $db,int $admin,array $filters):array {
  self::authorize($db,$admin);$f=self::filters($filters);$where='1=1';$params=[];
  if($f['state']==='actionable')$where="o.state IN ('CHARGED','REVIEW_REQUIRED')";elseif($f['state']!=='all'){$where='o.state=?';$params[]=$f['state'];}
  if($f['q']!==''){$where.=' AND (LOCATE(?,COALESCE(u.email,\'\'))>0 OR CAST(o.id AS CHAR)=? OR CAST(w.user_id AS CHAR)=?)';$params=array_merge($params,[$f['q'],$f['q'],$f['q']]);}
  return self::page($db,self::OPERATIONS,$where,$params,"o.id,o.state,o.charged_cents,w.user_id,u.email,".self::REFUNDED,$f,false);
 }
 public static function audit(\PDO $db,int $admin,int $operation,array $filters):array {
  self::authorize($db,$admin);if($operation<1)throw new \InvalidArgumentException('INVALID_OPERATION');$f=self::filters($filters);$where='a.operation_id=?';$params=[$operation];
  if($f['audit_q']!==''){$where.=' AND (LOCATE(?,a.reason)>0 OR LOCATE(?,p.email)>0 OR LOCATE(?,a.action)>0)';$params=array_merge($params,[$f['audit_q'],$f['audit_q'],$f['audit_q']]);}
  // Read the selected operation in id order before joining actor details (migration 047).
  return self::page($db,'operator_wallet_actions a FORCE INDEX (idx_operator_operation) STRAIGHT_JOIN platform_administrators p ON p.id=a.admin_id',$where,$params,'a.id,a.action,a.amount_cents,a.reason,a.created_at,p.email AS actor',$f,true);
 }
}
