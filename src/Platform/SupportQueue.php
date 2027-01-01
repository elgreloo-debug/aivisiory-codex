<?php
declare(strict_types=1);
namespace AIVisiory\Platform;
require_once __DIR__.'/ArchivePage.php';
require_once __DIR__.'/AdminLocale.php';

/** Archive cursors remain valid for the original queue, time and stable ID orders. */
final class SupportQueue {
 private ArchivePage $archive;
 private string $sort;
 public function __construct(array $input){
  $this->archive=new ArchivePage($input,true);
  $sort=$input['sort']??'';
  if(!in_array($sort,['','id','subject','customer','status','updated'],true)
    ||($sort!==''&&(isset($input['next'])||isset($input['prev']))))
   throw new \InvalidArgumentException('INVALID_ARCHIVE_FILTER');
  $this->sort=$sort;
 }
 public function position():array {
  return $this->archive->position()+($this->sort===''?[]:['sort'=>$this->sort]);
 }
 public function read(\PDO $db,string $lang):array {
  $archive=$this->archive;
  $page=$archive->page;
  $offset=($page-1)*100;
  $q=$archive->q;
  $params=$this->position();
  $order=$archive->order;
  $dir=$order==='asc'?'asc':'desc';
  $sort=$this->sort;
  $labels=AdminLocale::copy('support',$lang);
  $statuses=['open','in_progress','waiting_customer','resolved','closed'];
  // Legacy links use keyset pagination. A composite display sort instead uses
  // a bounded offset; no customer email or subject ever enters a cursor.
  $extra=$q!==''&&(preg_match('/^(?:#\d+|[0-9]+[-:])/D',$q)||
   array_filter($statuses,static fn($status)=>mb_stripos($labels[$status],$q)!==false));
  if($sort===''&&(!$extra||isset($params['prev'])||isset($params['next']))){
   $items=ArchivePage::tickets($db,$archive);
   $more=$archive->more;
  }else{
   $status='CASE t.status';
   foreach($statuses as $value)$status.=' WHEN '.$db->quote($value).' THEN '.$db->quote($labels[$value]);
   $status.=' END';
   $column=['id'=>'t.id','subject'=>'t.subject','customer'=>'u.email','status'=>$status,'updated'=>'t.updated_at'];
   $direction=$dir==='asc'?' ASC':' DESC';
   $sql='SELECT t.id,t.subject,u.email,t.status,t.updated_at FROM support_tickets t JOIN users u ON u.id=t.user_id';
   $args=[];
   if($q!==''){
    $sql.=' WHERE LOCATE(?,t.subject)>0 OR LOCATE(?,u.email)>0 OR t.status=? OR CAST(t.id AS CHAR)=?'
     .' OR LOCATE(?,CAST(t.updated_at AS CHAR))>0 OR LOCATE(?,'.$status.')>0';
    $args=[$q,$q,$q,ltrim($q,'#'),$q,$q];
   }
   $by=$sort===''?match($order){
    'default'=>'t.status ASC,t.updated_at DESC,t.id DESC','stable'=>'t.id DESC',
    default=>'t.updated_at'.$direction.',t.id'.$direction
   }:$column[$sort].$direction.($sort==='id'?'':',t.id'.$direction);
   $stmt=$db->prepare($sql.' ORDER BY '.$by.' LIMIT 101 OFFSET '.$offset);
   $stmt->execute($args);
   $items=$stmt->fetchAll(\PDO::FETCH_ASSOC);
   $more=count($items)>100;
   if($more)array_pop($items);
  }
  $prev=$page>1?['page'=>$page-1]+$archive->cursor('prev'):null;
  $next=$more&&$page<999999?['page'=>$page+1]+$archive->cursor('next'):null;
  if($sort==='')$sort=match($order){'stable'=>'id','asc','desc'=>'updated',default=>'queue'};
  return compact('items','offset','params','sort','dir','prev','next');
 }
}
