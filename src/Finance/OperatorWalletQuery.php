<?php
declare(strict_types=1);
namespace AIVisiory\Finance;
/** Bounded read model. All search values are bound, '%' and '_' are literal text. */
final class OperatorWalletQuery {
 private const OPERATIONS_SORT=['id'=>'o.id','state'=>'o.state','customer'=>'COALESCE(u.email,CAST(w.user_id AS CHAR))',
  'charged'=>'o.charged_cents','refunded'=>'refunded_cents','remaining'=>'remaining_cents'];
 private const AUDIT_SORT=['id'=>'a.id','date'=>'a.created_at','actor'=>'p.email','action'=>'a.action',
  'amount'=>'a.amount_cents','reason'=>'a.reason'];

 public static function labels(string $lang,bool $audit):array {
  $codes=$audit?['REFUND','RECONCILE_REQUEST','RECONCILE_RESULT']:
   ['CHARGED','REVIEW_REQUIRED','CANCELLED','QUOTED','RESERVED','RUNNING'];
  $names=match($lang){
   'ru'=>$audit?['Возврат','Запрос сверки','Результат сверки']:['Списано','Ручной разбор','Отменено','Рассчитано','Зарезервировано','В работе'],
   'uk','ua'=>$audit?['Повернення','Запит звірки','Результат звірки']:['Списано','Ручний розгляд','Скасовано','Розраховано','Зарезервовано','В роботі'],
   default=>$audit?['Refund','Reconciliation request','Reconciliation result']:['Charged','Needs review','Cancelled','Quoted','Reserved','Running']
  };
  return array_combine($codes,$names);
 }
 private static function matchingLabels(string $q,string $column,array $labels,array &$params):string {
  $codes=array_keys(array_filter($labels,static fn($label)=>mb_stripos($label,$q,0,'UTF-8')!==false));
  if(!$codes)return '';
  array_push($params,...$codes);
  return ' OR '.$column.' IN ('.implode(',',array_fill(0,count($codes),'?')).')';
 }
 public static function filters(array $input):array {
  $out=[];foreach(['q','audit_q'] as $name){$v=$input[$name]??'';if(!is_string($v)||strlen($v)>800||!preg_match('//u',$v)||mb_strlen($v)>200||preg_match('/[\x00-\x1f]/',$v))throw new \InvalidArgumentException('INVALID_OPERATOR_FILTER');$out[$name]=trim($v);}
  $state=$input['state']??'actionable';if(!is_string($state)||!in_array($state,['actionable','all','CHARGED','REVIEW_REQUIRED','CANCELLED'],true))throw new \InvalidArgumentException('INVALID_OPERATOR_FILTER');$out['state']=$state;
  foreach(['page','audit_page'] as $name){$v=$input[$name]??'1';if(!is_int($v)&&!is_string($v)||!preg_match('/^[1-9][0-9]{0,5}$/D',(string)$v))throw new \InvalidArgumentException('INVALID_OPERATOR_PAGE');$out[$name]=(int)$v;}
  foreach([''=>self::OPERATIONS_SORT,'audit_'=>self::AUDIT_SORT] as $prefix=>$fields){
   $order=$prefix.'order';$sort=$prefix.'sort';
   if(isset($input[$order])){
    if(!in_array($input[$order],['asc','desc'],true))throw new \InvalidArgumentException('INVALID_OPERATOR_FILTER');
    $out[$order]=$input[$order];
   }
   if(isset($input[$sort])){
    $field=$input[$sort];
    if(!is_string($field)||!isset($fields[$field])||
       ($field!=='id'&&(isset($input[$prefix.'before_id'])||isset($input[$prefix.'after_id']))))
     throw new \InvalidArgumentException('INVALID_OPERATOR_FILTER');
    $out[$sort]=$field;
   }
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
 private const REFUND_SUM="COALESCE((SELECT SUM(l.available_delta_cents) FROM wallet_ledger l FORCE INDEX (fk_ledger_operation) WHERE l.operation_id=o.id AND l.wallet_id=w.id AND l.event_type='REFUND'),0)";
 private const REFUNDED=self::REFUND_SUM.' AS refunded_cents';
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
  $ascending=($f[$prefix.'order']??$f['order']??'desc')==='asc';
  $sort=$f[$prefix.'sort']??'id';
  $field=($audit?self::AUDIT_SORT:self::OPERATIONS_SORT)[$sort];
  if($sort===($audit?'action':'state')){
   $case='CASE '.$field;
   foreach($f['_labels'] as $code=>$label)$case.=' WHEN '.$db->quote($code).' THEN '.$db->quote($label);
   $field=$case.' ELSE CONVERT('.$field.' USING utf8mb4) END';
  }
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
   if(!$audit&&$sort==='id'&&$f['q']!=='')$from=self::ORDERED_OPERATIONS;
   if(!$audit&&$sort==='remaining')$columns.=',o.charged_cents-'.self::REFUND_SUM.' AS remaining_cents';
   $direction=$ascending!==$back?'ASC':'DESC';
   $skip=$anchor===null?$offset:0;
   $order=($sort==='id'?'':$field.' '.$direction.',').$id.' '.$direction;
   $q=$db->prepare('SELECT '.$columns.' FROM '.$from.' WHERE '.$where.' ORDER BY '.$order.' LIMIT 20 OFFSET '.$skip);
   $q->execute($params);
   $items=$q->fetchAll(\PDO::FETCH_ASSOC);
   if($back)$items=array_reverse($items);
  }
  return compact('items','total','page','pages','through','offset');
 }
 private static function searchCents(string $q):?string {
  if(!preg_match('/^([0-9]{1,18})[.,]([0-9]{1,2})(?: USD)?$/iD',$q,$m))return null;
  return ltrim($m[1].str_pad($m[2],2,'0'),'0')?:'0';
 }

 public static function operations(\PDO $db,int $admin,array $filters,string $lang='en'):array {
  self::authorize($db,$admin);$f=self::filters($filters);$f['_labels']=self::labels($lang,false);$where='1=1';$params=[];
  if($f['state']==='actionable')$where="o.state IN ('CHARGED','REVIEW_REQUIRED')";elseif($f['state']!=='all'){$where='o.state=?';$params[]=$f['state'];}
  if($f['q']!==''){
   $q=$f['q'];
   $where.=" AND (LOCATE(?,COALESCE(u.email,''))>0 OR CAST(o.id AS CHAR)=? OR CAST(w.user_id AS CHAR)=? OR LOCATE(?,o.state)>0";
   array_push($params,$q,ltrim($q,'#'),$q,$q);
   $where.=self::matchingLabels($q,'o.state',$f['_labels'],$params);
   // A decimal amount is exact. Plain integers retain the historical ID lookup.
   if(($cents=self::searchCents($q))!==null){
    $where.=' OR o.charged_cents=CAST(? AS DECIMAL(21,0)) OR '.self::REFUND_SUM.'=CAST(? AS DECIMAL(21,0)) OR o.charged_cents-'.self::REFUND_SUM.'=CAST(? AS DECIMAL(21,0))';
    array_push($params,$cents,$cents,$cents);
   }
   $where.=')';
  }
  return self::page($db,self::OPERATIONS,$where,$params,"o.id,o.state,o.charged_cents,w.user_id,u.email,".self::REFUNDED,$f,false);
 }
 public static function audit(\PDO $db,int $admin,int $operation,array $filters,string $lang='en'):array {
  self::authorize($db,$admin);if($operation<1)throw new \InvalidArgumentException('INVALID_OPERATION');$f=self::filters($filters);$f['_labels']=self::labels($lang,true);$where='a.operation_id=?';$params=[$operation];
  if($f['audit_q']!==''){
   $q=$f['audit_q'];
   $where.=' AND (LOCATE(?,a.reason)>0 OR LOCATE(?,p.email)>0 OR LOCATE(?,CONVERT(a.action USING utf8mb4))>0 OR LOCATE(?,CAST(a.created_at AS CHAR))>0 OR CAST(a.id AS CHAR)=?';
   array_push($params,$q,$q,$q,$q,ltrim($q,'#'));
   $where.=self::matchingLabels($q,'a.action',$f['_labels'],$params);
   if(($cents=self::searchCents($q))!==null){$where.=' OR a.amount_cents=CAST(? AS DECIMAL(21,0))';$params[]=$cents;}
   $where.=')';
  }
  // Read the selected operation in id order before joining actor details (migration 047).
  return self::page($db,'operator_wallet_actions a FORCE INDEX (idx_operator_operation) STRAIGHT_JOIN platform_administrators p ON p.id=a.admin_id',$where,$params,'a.id,a.action,a.amount_cents,a.reason,a.created_at,p.email AS actor',$f,true);
 }
}
