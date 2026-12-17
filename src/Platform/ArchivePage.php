<?php
declare(strict_types=1);
namespace AIVisiory\Platform;

/** One bounded page across sections. SQL identifiers come only from the read models. */
final class ArchivePage {
 public string $q;
 public string $order;
 public int $page;
 public bool $more=false;
 public function __construct(array $input){
  $q=$input['q']??'';
  $page=$input['page']??'1';
  $order=$input['order']??'default';
  if(!is_string($q)||!preg_match('//u',$q)||mb_strlen($q)>200||preg_match('/[\x00-\x1f]/',$q)
   ||(!is_string($page)&&!is_int($page))||!preg_match('/^[1-9][0-9]{0,5}$/D',(string)$page)
   ||!in_array($order,['default','asc','desc'],true))throw new \InvalidArgumentException('INVALID_ARCHIVE_FILTER');
  $this->q=trim($q);
  $this->page=(int)$page;
  $this->order=$order;
 }

 public function rows(\PDO $db,string $sql,array $columns,string $keys,string $default='desc'):array {
  $direction=($this->order==='default'?$default:$this->order)==='asc'?' ASC':' DESC';
  $sort=implode($direction.',',explode(',',$keys)).$direction;
  $params=[];
  $query='SELECT * FROM ('.$sql.') archive_rows';
  if($this->q!==''){
   $conditions=[];
   foreach($columns as $column){
    $conditions[]="LOCATE(?,CAST(`$column` AS CHAR CHARACTER SET utf8mb4))>0";
    $params[]=$this->q;
   }
   $query.=' WHERE '.implode(' OR ',$conditions);
  }
  $stmt=$db->prepare($query.' ORDER BY '.$sort.' LIMIT 101 OFFSET '.(($this->page-1)*100));
  $stmt->execute($params);
  $rows=$stmt->fetchAll(\PDO::FETCH_ASSOC);
  if(count($rows)>100){array_pop($rows);$this->more=true;}
  foreach($rows as &$row)unset($row['_sort_id']);
  return $rows;
 }

 public static function tickets(\PDO $db,self $filter):array {
  $sql='SELECT t.id,t.tenant_id,t.user_id,t.subject,t.status,t.created_at,t.updated_at,u.email FROM support_tickets t JOIN users u ON u.id=t.user_id';
  $params=[];
  if($filter->q!==''){
   $sql.=' WHERE LOCATE(?,t.subject)>0 OR LOCATE(?,u.email)>0 OR t.status=? OR CAST(t.id AS CHAR)=?';
   $params=array_fill(0,4,$filter->q);
  }
  // ENUM order matches the original queue priority.
  $order=match($filter->order){'asc'=>'t.updated_at,t.id','desc'=>'t.updated_at DESC,t.id DESC',default=>'t.status,t.updated_at DESC,t.id DESC'};
  $q=$db->prepare($sql.' ORDER BY '.$order.' LIMIT 101 OFFSET '.(($filter->page-1)*100));
  $q->execute($params);
  $rows=$q->fetchAll(\PDO::FETCH_ASSOC);
  if(count($rows)>100){array_pop($rows);$filter->more=true;}
  return $rows;
 }

 public function controls(string $lang):string {
  [$search,$sort,$original,$asc,$desc,$previous,$next,$page]=match($lang){
   'ru'=>['Поиск','Сортировка','По умолчанию','По возрастанию','По убыванию','Назад','Далее','Страница'],
   'uk','ua'=>['Пошук','Сортування','Типово','За зростанням','За спаданням','Назад','Далі','Сторінка'],
   default=>['Search','Sort','Default','Ascending','Descending','Previous','Next','Page']
  };
  $e=static fn(string $s)=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
  $link=fn(int $p)=>$e('?'.http_build_query(['lang'=>$lang,'q'=>$this->q,'order'=>$this->order,'page'=>$p]));
  $html='<form method="get"><input type="hidden" name="lang" value="'.$e($lang).'"><label>'.$search.' <input type="search" name="q" maxlength="200" value="'.$e($this->q).'"></label> <label>'.$sort.' <select name="order">';
  foreach(['default'=>$original,'asc'=>$asc,'desc'=>$desc] as $key=>$label)
   $html.='<option value="'.$key.'"'.($this->order===$key?' selected':'').'>'.$label.'</option>';
  $html.='</select></label> <button type="submit">'.$search.'</button></form><nav aria-label="'.$page.'">';
  if($this->page>1)$html.='<a rel="prev" href="'.$link($this->page-1).'">'.$previous.'</a> ';
  $html.='<span aria-current="page">'.$page.' '.$this->page.'</span>';
  if($this->more&&$this->page<999999)$html.=' <a rel="next" href="'.$link($this->page+1).'">'.$next.'</a>';
  return $html.'</nav>';
 }
}
