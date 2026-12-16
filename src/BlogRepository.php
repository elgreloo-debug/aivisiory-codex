<?php
declare(strict_types=1);
namespace AIVisiory\Blog;
use PDO;
final class BlogRepository {
 public function __construct(private PDO $db) {}
 public static function pageSize(int $requested): int {return max(1,min(12,$requested));}
 public static function pageNumber(int $requested): int {return max(1,min(100000,$requested));}
 public static function locale(string $locale): string {if(!in_array($locale,['en','uk','ru'],true))throw new \InvalidArgumentException('UNSUPPORTED_LOCALE');return $locale;}
 public static function listingOptions(array $options):array {
  if(array_diff(array_keys($options),['q','sort','cursor']))throw new \InvalidArgumentException('INVALID_BLOG_FILTER');
  $q=$options['q']??'';$sort=$options['sort']??'newest';$cursor=$options['cursor']??'';
  if(!is_string($q)||strlen($q)>800||preg_match('//u',$q)!==1||mb_strlen($q,'UTF-8')>200||preg_match('/[\x00-\x1f\x7f]/',$q)||!is_string($sort)||!in_array($sort,['newest','oldest','title_asc','title_desc'],true)||!is_string($cursor)||strlen($cursor)>2048)throw new \InvalidArgumentException('INVALID_BLOG_FILTER');
  return ['q'=>trim($q),'sort'=>$sort,'cursor'=>$cursor];
 }
 public function page(string $locale,int $page=1,int $size=6,array $options=[]): array {
  self::locale($locale);$size=self::pageSize($size);$page=self::pageNumber($page);
  $o=self::listingOptions($options);$sort=$o['sort'];$column=str_starts_with($sort,'title_')?'title':'published_at';$direction=in_array($sort,['oldest','title_asc'],true)?'ASC':'DESC';$op=$direction==='ASC'?'>':'<';
  $scope=hash('sha256',json_encode([$locale,$o['q'],$sort],JSON_THROW_ON_ERROR));$where="locale=:locale AND editorial_status='approved' AND published_at IS NOT NULL AND published_at<=UTC_TIMESTAMP() AND REGEXP_LIKE(slug,'^[a-z0-9][a-z0-9-]{0,179}$','c')";$values=[':locale'=>$locale];
  if($o['q']!==''){$where.=" AND (title LIKE :q1 ESCAPE '=' OR meta_description LIKE :q2 ESCAPE '=')";$term='%'.strtr($o['q'],['='=>'==','%'=>'=%','_'=>'=_']).'%';$values[':q1']=$term;$values[':q2']=$term;}
  if($o['cursor']!==''){
   if(!preg_match('/^[A-Za-z0-9_-]+$/D',$o['cursor']))throw new \InvalidArgumentException('INVALID_BLOG_CURSOR');
   $raw=base64_decode(strtr($o['cursor'],'-_','+/'),true);$c=$raw===false?null:json_decode($raw,true);
   if(!is_array($c)||count($c)!==3||($c['scope']??null)!==$scope||!is_int($c['id']??null)||$c['id']<1||!is_string($c['value']??null)||strlen($c['value'])>1020||preg_match('//u',$c['value'])!==1)throw new \InvalidArgumentException('INVALID_BLOG_CURSOR');
   if($column==='published_at'){$date=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$c['value']);if(!$date||$date->format('Y-m-d H:i:s')!==$c['value'])throw new \InvalidArgumentException('INVALID_BLOG_CURSOR');}
   $where.=" AND ($column $op :last1 OR ($column=:last2 AND id $op :last_id))";$values[':last1']=$c['value'];$values[':last2']=$c['value'];$values[':last_id']=$c['id'];
  }
  $offset=$o['cursor']!==''?0:($page-1)*$size;
  $stmt=$this->db->prepare("SELECT id,slug,title,meta_description,hero_image_path,hero_alt,published_at FROM blog_posts WHERE $where ORDER BY $column $direction,id $direction LIMIT :lim OFFSET :off");
  foreach($values as $key=>$value)$stmt->bindValue($key,$value,is_int($value)?PDO::PARAM_INT:PDO::PARAM_STR);
  $stmt->bindValue(':lim',$size+1,PDO::PARAM_INT);$stmt->bindValue(':off',$offset,PDO::PARAM_INT);$stmt->execute();$rows=$stmt->fetchAll(PDO::FETCH_ASSOC);$items=array_slice($rows,0,$size);$more=count($rows)>$size;$next=null;
  if($more&&$items){$last=end($items);$next=rtrim(strtr(base64_encode(json_encode(['scope'=>$scope,'id'=>(int)$last['id'],'value'=>$last[$column]],JSON_THROW_ON_ERROR)),'+/','-_'),'=');}
  return ['items'=>$items,'has_more'=>$more,'page'=>$page,'page_size'=>$size,'next_cursor'=>$next,'q'=>$o['q'],'sort'=>$sort];
 }
 public function article(string $locale,string $slug): ?array {
  self::locale($locale);if(!preg_match('/^[a-z0-9][a-z0-9-]{0,179}$/D',$slug))return null;
  $stmt=$this->db->prepare('SELECT id,translation_group,locale,slug,title,meta_description,body_html,hero_image_path,hero_alt,published_at,updated_at FROM blog_posts WHERE locale=? AND slug=? AND editorial_status=\'approved\' AND published_at<=UTC_TIMESTAMP() AND REGEXP_LIKE(slug,\'^[a-z0-9][a-z0-9-]{0,179}$\',\'c\') LIMIT 1');$stmt->execute([$locale,$slug]);$row=$stmt->fetch(PDO::FETCH_ASSOC);return $row?:null;
 }
 public function translations(string $group):array {
  $q=$this->db->prepare("SELECT locale,slug FROM blog_posts WHERE translation_group=? AND editorial_status='approved' AND published_at IS NOT NULL AND published_at<=UTC_TIMESTAMP() AND REGEXP_LIKE(slug,'^[a-z0-9][a-z0-9-]{0,179}$','c') ORDER BY locale");$q->execute([$group]);return $q->fetchAll(PDO::FETCH_ASSOC);
 }
 public function publishedCount(?string $locale=null):int {
  if($locale!==null)self::locale($locale);
  $sql="SELECT COUNT(*) FROM blog_posts WHERE editorial_status='approved' AND published_at IS NOT NULL AND published_at<=UTC_TIMESTAMP() AND REGEXP_LIKE(slug,'^[a-z0-9][a-z0-9-]{0,179}$','c')";
  $q=$this->db->prepare($sql.($locale!==null?' AND locale=?':''));$q->execute($locale!==null?[$locale]:[]);return (int)$q->fetchColumn();
 }
 public function sitemapPage(int $page,int $size=5000):array {
  if($page<1||$page>50000||$size<1||$size>5000)throw new \InvalidArgumentException('INVALID_SITEMAP_PAGE');
  $q=$this->db->prepare("SELECT locale,slug,updated_at FROM blog_posts WHERE editorial_status='approved' AND published_at IS NOT NULL AND published_at<=UTC_TIMESTAMP() AND REGEXP_LIKE(slug,'^[a-z0-9][a-z0-9-]{0,179}$','c') ORDER BY id LIMIT :lim OFFSET :off");$q->bindValue(':lim',$size,PDO::PARAM_INT);$q->bindValue(':off',($page-1)*$size,PDO::PARAM_INT);$q->execute();return $q->fetchAll(PDO::FETCH_ASSOC);
 }
 /** Six same-language published articles, ranked by shared topic terms and recency. */
 public function related(string $locale,int $currentId,string $group,string $title,int $limit=6):array {
  self::locale($locale);
  $limit=max(1,min(6,$limit));
  // Fetch a bounded candidate pool; do not expose drafts or translations of this article.
  $sql="SELECT id,translation_group,slug,title,meta_description,hero_image_path,hero_alt,published_at
    FROM blog_posts WHERE locale=:locale AND editorial_status='approved'
    AND published_at IS NOT NULL AND published_at<=UTC_TIMESTAMP()
    AND REGEXP_LIKE(slug,'^[a-z0-9][a-z0-9-]{0,179}$','c')
    AND id<>:id AND translation_group<>:grp
    ORDER BY published_at DESC,id DESC LIMIT 120";
  $stmt=$this->db->prepare($sql);
  $stmt->bindValue(':locale',$locale,PDO::PARAM_STR);
  $stmt->bindValue(':id',$currentId,PDO::PARAM_INT);
  $stmt->bindValue(':grp',$group,PDO::PARAM_STR);
  $stmt->execute();
  $items=$stmt->fetchAll(PDO::FETCH_ASSOC);
  $tokens=static function(string $value):array {
   $value=mb_strtolower($value,'UTF-8');
   preg_match_all('/[\p{L}\p{N}]{4,}/u',$value,$m);
   $stop=['what','with','from','your','about','this','that','guide','page','pages','article','before','после','перед','этого','когда','страницы','сторінки','щодо','який','які','what'];
   return array_values(array_diff(array_unique($m[0]),$stop));
  };
  $current=array_flip($tokens($group.' '.$title));
  foreach($items as &$item){
   $other=$tokens((string)$item['translation_group'].' '.(string)$item['title']);
   $item['_score']=count(array_intersect_key($current,array_flip($other)));
  }
  unset($item);
  usort($items,static fn(array $a,array $b):int=>($b['_score']<=>$a['_score']) ?: strcmp((string)$b['published_at'],(string)$a['published_at']) ?: ((int)$b['id']<=>(int)$a['id']));
  return array_slice($items,0,$limit);
 }

}
