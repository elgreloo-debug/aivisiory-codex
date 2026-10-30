<?php
declare(strict_types=1);
namespace AIVisiory\Blog;
use PDO;
final class BlogRepository {
 public function __construct(private PDO $db) {}
 public static function pageSize(int $requested): int {return max(1,min(12,$requested));}
 public static function pageNumber(int $requested): int {return max(1,min(100000,$requested));}
 public static function locale(string $locale): string {if(!in_array($locale,['en','uk','ru'],true))throw new \InvalidArgumentException('UNSUPPORTED_LOCALE');return $locale;}
 public function page(string $locale,int $page=1,int $size=6): array {
  self::locale($locale);$size=self::pageSize($size);$page=self::pageNumber($page);
  $offset=($page-1)*$size;
  $stmt=$this->db->prepare('SELECT id,slug,title,meta_description,hero_image_path,hero_alt,published_at FROM blog_posts WHERE locale=:locale AND editorial_status=\'approved\' AND published_at IS NOT NULL AND published_at<=UTC_TIMESTAMP() ORDER BY published_at DESC,id DESC LIMIT :lim OFFSET :off');
  $stmt->bindValue(':locale',$locale,PDO::PARAM_STR);$stmt->bindValue(':lim',$size+1,PDO::PARAM_INT);$stmt->bindValue(':off',$offset,PDO::PARAM_INT);$stmt->execute();$rows=$stmt->fetchAll(PDO::FETCH_ASSOC);
  return ['items'=>array_slice($rows,0,$size),'has_more'=>count($rows)>$size,'page'=>$page,'page_size'=>$size];
 }
 public function article(string $locale,string $slug): ?array {
  self::locale($locale);if(!preg_match('/^[a-z0-9][a-z0-9-]{0,179}$/D',$slug))return null;
  $stmt=$this->db->prepare('SELECT id,translation_group,locale,slug,title,meta_description,body_html,hero_image_path,hero_alt,published_at FROM blog_posts WHERE locale=? AND slug=? AND editorial_status=\'approved\' AND published_at<=UTC_TIMESTAMP() LIMIT 1');$stmt->execute([$locale,$slug]);$row=$stmt->fetch(PDO::FETCH_ASSOC);return $row?:null;
 }
 /** Six same-language published articles, ranked by shared topic terms and recency. */
 public function related(string $locale,int $currentId,string $group,string $title,int $limit=6):array {
  self::locale($locale);
  $limit=max(1,min(6,$limit));
  // Fetch a bounded candidate pool; do not expose drafts or translations of this article.
  $sql="SELECT id,translation_group,slug,title,meta_description,hero_image_path,hero_alt,published_at
    FROM blog_posts WHERE locale=:locale AND editorial_status='approved'
    AND published_at IS NOT NULL AND published_at<=UTC_TIMESTAMP()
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
