<?php
declare(strict_types=1);
namespace AIVisiory\Platform;

/** Bounded search results only. Ticket contents and POST forms stay outside these fragments. */
final class OperatorList {
 private static function e(mixed $v):string {
  return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
 }
 public static function assets():string {
  return '<link rel="stylesheet" href="/aivisiory/assets/css/live-grid.css">'
   .'<link rel="stylesheet" href="/aivisiory/assets/css/operator-lists.css">'
   .'<script defer src="/aivisiory/assets/js/operator-lists.js?v='.substr(hash_file('sha256',__DIR__.'/../../public/assets/js/operator-lists.js'),0,12).'"></script>';
 }
 /** SQL reports cents as integer strings, including BIGINT and SUM(DECIMAL). */
 public static function money(string|int $cents):string {
  $value=(string)$cents;
  if(!preg_match('/^-?[0-9]+$/D',$value))throw new \InvalidArgumentException('INVALID_MONEY');
  $digits=str_pad(ltrim($value,'-0'),3,'0',STR_PAD_LEFT);
  return ($value[0]==='-'&&$digits!=='000'?'-':'').substr($digits,0,-2).'.'.substr($digits,-2).' USD';
 }
 public static function walletPage(array $data,array $params,bool $audit):array {
  $p=$audit?'audit_':'';
  $sort=$params[$p.'sort']??'id';
  $dir=$params[$p.'order']??$params['order']??'desc';
  $offset=$data['offset'];
  $items=$data['items'];
  $total=$data['total'];
  $prev=$offset&&$items?[$p.'page'=>max(1,$data['page']-1)]:null;
  $next=$items&&$offset+count($items)<$total?[$p.'page'=>$data['page']+1]:null;
  // Plain ID traversal retains the stable cursor. Other orders have an ID tie-breaker.
  if($sort==='id'){
   if($prev)$prev[$p.'before_id']=$items[0]['id'];
   if($next)$next[$p.'after_id']=$items[array_key_last($items)]['id'];
  }
  $params[$p.'page']=$data['page'];
  if($data['through'])$params[$p.'through']=$data['through'];
  return compact('items','offset','params','sort','dir','prev','next','total');
 }
 public static function render(string $kind,string $lang,array $data,array $copy,array $columns,callable $row,bool $fragment):string {
  [$find,$sort,$normal,$asc,$desc,$stable,$prev,$next,$more,$busy,$failure]=match($lang){
   'ru'=>['Поиск','Сортировка','По приоритету','По возрастанию','По убыванию','По номеру, новые сначала','Назад','Далее','Показать ещё','Загрузка…','Не удалось обновить список. Повторите попытку.'],
   'uk'=>['Пошук','Сортування','За пріоритетом','За зростанням','За спаданням','За номером, нові спочатку','Назад','Далі','Показати ще','Завантаження…','Не вдалося оновити список. Повторіть спробу.'],
   default=>['Search','Sort','By priority','Ascending','Descending','Newest ticket ID first','Previous','Next','Show more','Loading…','Could not update this list. Try again.']
  };
  $ticket=$kind==='support';
  $p=$kind==='audit'?'audit_':'';
  $params=$data['params'];
  $clean=$params;
  foreach(['next','prev','before_id','after_id','page'] as $field)unset($clean[$p.$field]);
  $url=static fn($fields)=>'?'.self::e(http_build_query($fields));
  $first=$data['offset'];
  $end=$first+count($data['items']);
  $caption=self::e($copy['caption']);
  $html='<div data-list-results="'.$kind.'" data-position="'.self::e(http_build_query($params)).'" data-offset="'.$first.'"'
   .' data-sort="'.$data['sort'].'" data-dir="'.$data['dir'].'" data-total="'.($data['total']??'').'">';
  if($data['items']){
   $html.='<div class="table-scroll" role="region" tabindex="0" aria-label="'.$caption.'"><table><caption>'.$caption.'</caption><thead><tr>';
   foreach($columns as $key=>$label){
    if($key==='link'){$html.='<th scope="col">'.self::e($label).'</th>';continue;}
    $active=$key===$data['sort'];
    $up=$active&&$data['dir']==='asc';
    $href=$url([$p.'sort'=>$key,$p.'order'=>$up?'desc':'asc']+$clean);
    $html.='<th scope="col"'.($active?' aria-sort="'.($up?'ascending':'descending').'"':'').'><a data-grid-sort="'.$key.'" href="'.$href.'" title="'.($up?$desc:$asc).'">'
     .self::e($label).' <span aria-hidden="true">'.($active?($up?'↑':'↓'):'↕').'</span></a></th>';
   }
   $html.='</tr></thead><tbody>';
   foreach($data['items'] as $item)$html.='<tr data-row-id="'.self::e($item['id']).'">'.$row($item,$params).'</tr>';
   $html.='</tbody></table></div>';
  }else $html.='<p>'.self::e($copy['empty']).'</p>';
  $html.='<nav class="aiv-grid-pager'.($ticket?'':' refund-pagination').'" aria-label="'.self::e($copy['nav']).'">'
   .'<span data-grid-count role="status"><span data-grid-start>'.($data['items']?$first+1:0).'</span>–'.($data['items']?$end:0)
   .(isset($data['total'])?' / '.$data['total']:'').'</span>';
  if($data['prev'])$html.='<a rel="prev" href="'.$url($data['prev']+$clean).'">'.$prev.'</a>';
  if($data['next']){
   $href=$url($data['next']+$clean);
   $html.='<a rel="next" href="'.$href.'">'.$next.'</a>'
    .'<a data-grid-more class="grid-more" href="'.$href.'"><span aria-hidden="true">↓</span> '.$more.'</a>';
  }
  $html.='</nav></div>';
  if($fragment)return $html;
  $form='<form method="get" role="search" aria-label="'.$caption.'" class="operator-search">';
  foreach([$p.'q',$p.'order',$p.'through'] as $key)unset($clean[$key]);
  if(isset($copy['states']))unset($clean['state']);
  foreach($clean as $key=>$value)if($value!==null)$form.='<input type="hidden" name="'.self::e($key).'" value="'.self::e($value).'">';
  $form.='<label>'.self::e($copy['hint']??$find).'<input type="search" name="'.$p.'q" autocomplete="off" maxlength="200" value="'.self::e($params[$p.'q']).'"></label>';
  if(isset($copy['states'])){
   $form.='<label>'.self::e($copy['state']).'<select name="state">';
   foreach($copy['states'] as $key=>$label)$form.='<option value="'.$key.'"'.($params['state']===$key?' selected':'').'>'.self::e($label).'</option>';
   $form.='</select></label>';
  }
  $form.='<label>'.$sort.'<select name="'.$p.'order">';
  $orders=$ticket?['default'=>$normal,'asc'=>$asc,'desc'=>$desc,'stable'=>$stable]:['desc'=>$desc,'asc'=>$asc];
  foreach($orders as $value=>$label)$form.='<option value="'.$value.'"'.(($params[$p.'order']??$data['dir'])===$value?' selected':'').'>'.$label.'</option>';
  return '<div class="aiv-live-grid" data-operator-list="'.$kind.'" data-busy="'.$busy.'" data-failed="'.$failure.'">'
   .$form.'</select></label><button type="submit">'.$find.'</button></form>'
   .'<div class="aiv-grid-feedback" role="status"></div>'.$html.'</div>';
 }
}
