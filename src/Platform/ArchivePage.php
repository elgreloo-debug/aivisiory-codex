<?php
declare(strict_types=1);
namespace AIVisiory\Platform;

/** One bounded page across sections. SQL identifiers come only from the read models. */
final class ArchivePage {
 public string $q;
 public string $order;
 public int $page;
 public bool $more=false;
 private array $links=[];
 private array $anchor=[];
 private string $move='';
 public function __construct(array $input,private readonly bool $ticketMode=false){
  $q=$input['q']??'';
  $page=$input['page']??'1';
  $order=$input['order']??'default';
  if(!is_string($q)||!preg_match('//u',$q)||mb_strlen($q)>200||preg_match('/[\x00-\x1f]/',$q)
   ||(!is_string($page)&&!is_int($page))||!preg_match('/^[1-9][0-9]{0,5}$/D',(string)$page)
   ||(!in_array($order,['default','asc','desc'],true)&&!($ticketMode&&$order==='stable')))throw new \InvalidArgumentException('INVALID_ARCHIVE_FILTER');
  $this->q=trim($q);
  $this->page=(int)$page;
  $this->order=$order;
  foreach(['prev','next'] as $move){
   if(!isset($input[$move]))continue;
   $raw=$input[$move];
   if($this->move!==''||!is_string($raw)||strlen($raw)>512||!str_starts_with($raw,'['))
    throw new \InvalidArgumentException('INVALID_ARCHIVE_FILTER');
   $values=json_decode($raw,true,3);
   if(!is_array($values)||!$values||count($values)>3)
    throw new \InvalidArgumentException('INVALID_ARCHIVE_FILTER');
   foreach($values as $value)
    if(!is_string($value)||!preg_match('/^[a-zA-Z0-9_.: -]{1,100}$/D',$value))
     throw new \InvalidArgumentException('INVALID_ARCHIVE_FILTER');
   $this->anchor=$values;
   $this->move=$move;
  }
 }

 // Return only parsed fields. Keep a selected ticket on the same page after a reply or language switch.
 public function position():array {
  $params=['q'=>$this->q,'page'=>$this->page,'order'=>$this->order];
  if($this->anchor)$params[$this->move]=json_encode($this->anchor,JSON_THROW_ON_ERROR);
  return $params;
 }

 public function cursor(string $rel):array { return $this->links[$rel]??[]; }

 // Only server-defined expressions enter SQL. The cursor is a position, never a scope.
 private function seek(\PDO $db,string $query,array $params,array $fields):array {
  $reverse=$this->move==='prev';
  $offset=($this->page-1)*100;
  $terms=[];$prefix=[];$sort=[];
  if($this->anchor!==[] && count($this->anchor)!==count($fields))
   throw new \InvalidArgumentException('INVALID_ARCHIVE_FILTER');
  foreach(array_values($fields) as $index=>$field){
   [$expr,$ascending]=$field;
   $asc=$ascending!==$reverse;
   $sort[]=($field[2]??$expr).($asc?' ASC':' DESC');
   if(!$this->anchor)continue;
   $offset=0;
   $terms[]='('.implode(' AND ',[...$prefix,$expr.($asc?' > ?':' < ?')]).')';
   array_push($params,...array_slice($this->anchor,0,$index+1));
   $prefix[]=$expr.' = ?';
  }
  if($terms)$query.=' AND ('.implode(' OR ',$terms).')';
  $stmt=$db->prepare($query.' ORDER BY '.implode(',',$sort).' LIMIT 101 OFFSET '.$offset);
  $stmt->execute($params);
  $rows=$stmt->fetchAll(\PDO::FETCH_ASSOC);
  $extra=count($rows)>100;
  if($extra)array_pop($rows);
  if($reverse)$rows=array_reverse($rows);
  $this->more=$reverse||$extra;
  if($rows){
   foreach(['prev'=>$rows[0],'next'=>$rows[count($rows)-1]] as $move=>$row){
    $values=array_map(static fn($key)=>(string)$row[$key],array_keys($fields));
    $this->links[$move]=[$move=>json_encode($values,JSON_THROW_ON_ERROR)];
   }
  }
  foreach($rows as &$row)unset($row['_sort_id'],$row['_priority']);
  return $rows;
 }

 public function rows(\PDO $db,string $sql,array $columns,string $keys,string $default='desc'):array {
  $direction=($this->order==='default'?$default:$this->order)==='asc'?' ASC':' DESC';
  $sort=implode($direction.',',explode(',',$keys)).$direction;
  $params=[];
  $query='SELECT * FROM ('.$sql.') archive_rows WHERE 1=1';
  if($this->q!==''){
   $conditions=[];
   foreach($columns as $column){
    $conditions[]="LOCATE(?,CAST(`$column` AS CHAR CHARACTER SET utf8mb4))>0";
    $params[]=$this->q;
   }
   $query.=' AND ('.implode(' OR ',$conditions).')';
  }
  // These views contain one section with a unique, non-null ordering tuple.
  if(in_array($keys,['user_id','project_id','report_day','occurred_at,area,_sort_id'],true)){
   $fields=[];
   foreach(explode(',',$keys) as $key)$fields[$key]=[$key,$direction===' ASC'];
   return $this->seek($db,$query,$params,$fields);
  }
  $stmt=$db->prepare($query.' ORDER BY '.$sort.' LIMIT 101 OFFSET '.(($this->page-1)*100));
  $stmt->execute($params);
  $rows=$stmt->fetchAll(\PDO::FETCH_ASSOC);
  if(count($rows)>100){array_pop($rows);$this->more=true;}
  foreach($rows as &$row)unset($row['_sort_id']);
  return $rows;
 }

 // The default queue must scan the priority index first, even with very few users.
 private const TICKET_SELECT='SELECT t.id,t.tenant_id,t.user_id,t.subject,t.status,t.created_at,t.updated_at,u.email,t.status+0 AS _priority FROM support_tickets t ';
 public const TICKET_BY_ID=self::TICKET_SELECT.'FORCE INDEX (PRIMARY) STRAIGHT_JOIN users u ON u.id=t.user_id WHERE 1=1';
 public const TICKET_QUEUE=self::TICKET_SELECT.'FORCE INDEX (idx_ticket_priority_time) STRAIGHT_JOIN users u ON u.id=t.user_id WHERE 1=1';

 public static function tickets(\PDO $db,self $filter):array {
  $sql=$filter->q===''&&$filter->order==='default'?self::TICKET_QUEUE:
   self::TICKET_SELECT.'JOIN users u ON u.id=t.user_id WHERE 1=1';
  if($filter->order==='stable')$sql=self::TICKET_BY_ID;
  $params=[];
  if($filter->q!==''){
   $sql.=' AND (LOCATE(?,t.subject)>0 OR LOCATE(?,u.email)>0 OR t.status=? OR CAST(t.id AS CHAR)=?)';
   $params=array_fill(0,4,$filter->q);
  }
  if($filter->order==='stable'){
   if($filter->anchor&&(!preg_match('/^[1-9][0-9]{0,18}$/D',$filter->anchor[0])
      ||(string)(int)$filter->anchor[0]!==$filter->anchor[0]))throw new \InvalidArgumentException('INVALID_ARCHIVE_FILTER');
   return $filter->seek($db,$sql,$params,['id'=>['t.id',false]]);
  }
  // ENUM order matches the original queue priority.
  $ascending=$filter->order==='asc';
  $fields=['updated_at'=>['t.updated_at',$ascending],'id'=>['t.id',$ascending]];
  if($filter->order==='default')$fields=['_priority'=>['t.status+0',true,'t.status']]+$fields;
  return $filter->seek($db,$sql,$params,$fields);
 }

 public function controls(string $lang):string {
  [$search,$sort,$original,$asc,$desc,$previous,$next,$page]=match($lang){
   'ru'=>['Поиск','Сортировка','По умолчанию','По возрастанию','По убыванию','Назад','Далее','Страница'],
   'uk','ua'=>['Пошук','Сортування','Типово','За зростанням','За спаданням','Назад','Далі','Сторінка'],
   default=>['Search','Sort','Default','Ascending','Descending','Previous','Next','Page']
  };
  $e=static fn(string $s)=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
  $link=fn(int $p)=>$e('?'.http_build_query(['lang'=>$lang,'q'=>$this->q,'order'=>$this->order,'page'=>$p]+($this->links[$p<$this->page?'prev':'next']??[])));
  $html='<form method="get"><input type="hidden" name="lang" value="'.$e($lang).'"><label>'.$search.' <input type="search" name="q" maxlength="200" value="'.$e($this->q).'"></label> <label>'.$sort.' <select name="order">';
  $options=['default'=>$original,'asc'=>$asc,'desc'=>$desc];
  if($this->ticketMode)$options['stable']=match($lang){
   'ru'=>'По номеру, новые сначала (без перестановок при ответах)',
   'uk','ua'=>'За номером, нові спочатку (без перестановок після відповіді)',
   default=>'Newest ticket ID first (replies keep their place)'
  };
  foreach($options as $key=>$label)
   $html.='<option value="'.$key.'"'.($this->order===$key?' selected':'').'>'.$label.'</option>';
  $html.='</select></label> <button type="submit">'.$search.'</button></form><nav aria-label="'.$page.'">';
  if($this->page>1)$html.='<a rel="prev" href="'.$link($this->page-1).'">'.$previous.'</a> ';
  $html.='<span aria-current="page">'.$page.' '.$this->page.'</span>';
  if($this->more&&$this->page<999999)$html.=' <a rel="next" href="'.$link($this->page+1).'">'.$next.'</a>';
  return $html.'</nav>';
 }
}
