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
  foreach(['through','audit_through'] as $key){
   if(!isset($input[$key]))continue;
   $value=$input[$key];
   if((!is_string($value)&&!is_int($value))||!preg_match('/^[1-9][0-9]{0,18}$/D',(string)$value)
      ||(string)(int)$value!==(string)$value)throw new \InvalidArgumentException('INVALID_OPERATOR_FILTER');
   $out[$key]=(int)$value;
  }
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
 private static function page(\PDO $db,string $from,string $where,array $params,string $columns,int $requested,string $order,?int $through,bool $searchOperations=false):array {
  $direction=$order==='asc'?'ASC':'DESC';
  $id=str_starts_with($from,'operator_wallet_actions')?'a.id':'o.id';
  // Keep newly appended items out of an existing traversal, without freezing permissions or state.
  if($through!==null){
   $where.=' AND '.$id.'<=?';
   $params[]=$through;
  }
  $q=$db->prepare('SELECT COUNT(*),MAX('.$id.') FROM '.$from.' WHERE '.$where);
  $q->execute($params);
  [$count,$max]=$q->fetch(\PDO::FETCH_NUM);
  $total=(int)$count;
  $pages=max(1,(int)ceil($total/20));
  $page=min($requested,$pages);
  if($through===null){
   $through=(int)$max;
   $where.=' AND '.$id.'<=?';
   $params[]=$through;
  }
  $items=[];
  if($total){
   // Read the bounded page in operation ID order. The count remains free to start
   // at wallets. A literal email substring cannot use an email prefix index.
   if($searchOperations)$from=self::ORDERED_OPERATIONS;
   $q=$db->prepare('SELECT '.$columns.' FROM '.$from.' WHERE '.$where.' ORDER BY '.$id.' '.$direction.' LIMIT 20 OFFSET '.(($page-1)*20));
   $q->execute($params);
   $items=$q->fetchAll(\PDO::FETCH_ASSOC);
  }
  return compact('items','total','page','pages','through');
 }
 public static function operations(\PDO $db,int $admin,array $filters):array {
  self::authorize($db,$admin);$f=self::filters($filters);$where='1=1';$params=[];
  if($f['state']==='actionable')$where="o.state IN ('CHARGED','REVIEW_REQUIRED')";elseif($f['state']!=='all'){$where='o.state=?';$params[]=$f['state'];}
  if($f['q']!==''){$where.=' AND (LOCATE(?,COALESCE(u.email,\'\'))>0 OR CAST(o.id AS CHAR)=? OR CAST(w.user_id AS CHAR)=?)';$params=array_merge($params,[$f['q'],$f['q'],$f['q']]);}
  return self::page($db,self::OPERATIONS,$where,$params,"o.id,o.state,o.charged_cents,w.user_id,u.email,".self::REFUNDED,$f['page'],$f['order']??'desc',$f['through']??null,$f['q']!=='');
 }
 public static function audit(\PDO $db,int $admin,int $operation,array $filters):array {
  self::authorize($db,$admin);if($operation<1)throw new \InvalidArgumentException('INVALID_OPERATION');$f=self::filters($filters);$where='a.operation_id=?';$params=[$operation];
  if($f['audit_q']!==''){$where.=' AND (LOCATE(?,a.reason)>0 OR LOCATE(?,p.email)>0 OR LOCATE(?,a.action)>0)';$params=array_merge($params,[$f['audit_q'],$f['audit_q'],$f['audit_q']]);}
  // Read the selected operation in id order before joining actor details (migration 047).
  return self::page($db,'operator_wallet_actions a FORCE INDEX (idx_operator_operation) STRAIGHT_JOIN platform_administrators p ON p.id=a.admin_id',$where,$params,'a.id,a.action,a.amount_cents,a.reason,a.created_at,p.email AS actor',$f['audit_page'],$f['order']??'desc',$f['audit_through']??null);
 }
}
