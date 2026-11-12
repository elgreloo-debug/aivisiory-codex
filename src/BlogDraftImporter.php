<?php
declare(strict_types=1);
namespace AIVisiory\Blog;
final class BlogDraftImporter {
 public const MAX_FILE_BYTES=16777216;
 private static function text(mixed $value,int $max,bool $empty=false):string {
  if(!is_string($value)||preg_match('//u',$value)!==1||mb_strlen($value,'UTF-8')>$max||preg_match('/[\x00-\x1f\x7f]/',$value)||(!$empty&&trim($value)===''))throw new \InvalidArgumentException('INVALID_BLOG_DRAFT');return $value;
 }
 public static function normalize(array $items):array {
  if(!array_is_list($items)||count($items)>1000)throw new \InvalidArgumentException('BLOG_IMPORT_LIMIT');$out=[];$seen=[];$bytes=0;
  foreach($items as $a){
   if(!is_array($a)||array_diff(array_keys($a),['translation_group','locale','slug','title','meta_description','body_html','hero_image_path','hero_alt','image_path','image_alt','source_version','status','editorial_status'])||($a['status']??'draft')!=='draft'||($a['editorial_status']??'draft')!=='draft')throw new \InvalidArgumentException('INVALID_BLOG_DRAFT');
   $lang=$a['locale']??null;if($lang==='ua')$lang='uk';if(!in_array($lang,['en','ru','uk'],true))throw new \InvalidArgumentException('INVALID_BLOG_DRAFT');
   $slug=self::text($a['slug']??null,180);if(!preg_match('/^[a-z0-9][a-z0-9-]{0,179}$/D',$slug))throw new \InvalidArgumentException('INVALID_BLOG_DRAFT');
   $group=self::text($a['translation_group']??null,80);$body=$a['body_html']??null;
   if(!is_string($body)||trim($body)===''||strlen($body)>2097152||str_contains($body,"\0")||preg_match('//u',$body)!==1)throw new \InvalidArgumentException('INVALID_BLOG_DRAFT');
   $title=self::text($a['title']??null,255);$meta=self::text($a['meta_description']??null,320);$version=self::text($a['source_version']??null,80);
   $image=$a['hero_image_path']??$a['image_path']??null;if($image!==null&&(!is_string($image)||!preg_match('~^/assets/blog/[a-z0-9-]+\.(?:svg|webp|png|jpe?g)$~iD',$image)))throw new \InvalidArgumentException('INVALID_BLOG_DRAFT');
   $alt=self::text($a['hero_alt']??$a['image_alt']??$title,255,true);
   foreach(['slug:'.$lang.':'.$slug,'group:'.$lang.':'.$group] as $key){if(isset($seen[$key]))throw new \InvalidArgumentException('DUPLICATE_BLOG_DRAFT');$seen[$key]=true;}
   $row=['locale'=>$lang,'slug'=>$slug,'translation_group'=>$group,'title'=>$title,'meta_description'=>$meta,'body_html'=>$body,'source_version'=>$version,'hero_image_path'=>$image,'hero_alt'=>$alt];
   $bytes+=array_sum(array_map(static fn($v)=>is_string($v)?strlen($v):0,$row));if($bytes>self::MAX_FILE_BYTES)throw new \InvalidArgumentException('BLOG_IMPORT_LIMIT');$out[]=$row;
  }return $out;
 }
 public static function import(\PDO $db,array $items):array {
  $items=self::normalize($items);if($db->inTransaction())throw new \LogicException('BLOG_IMPORT_NESTED_TRANSACTION');$counts=['inserted'=>0,'updated'=>0,'preserved'=>0];$db->beginTransaction();
  try{
   $find=$db->prepare('SELECT id,translation_group,slug,editorial_status FROM blog_posts WHERE locale=? AND (slug=? OR translation_group=?) FOR UPDATE');
   foreach($items as $a){
    $find->execute([$a['locale'],$a['slug'],$a['translation_group']]);$rows=$find->fetchAll(\PDO::FETCH_ASSOC);
    if(count($rows)>1||($rows&&($rows[0]['translation_group']!==$a['translation_group']||$rows[0]['slug']!==$a['slug'])))throw new \DomainException('BLOG_IMPORT_IDENTITY_CONFLICT');
    if($rows&&$rows[0]['editorial_status']!=='draft'){$counts['preserved']++;continue;}
    $values=[$a['title'],$a['meta_description'],$a['body_html'],$a['source_version'],$a['hero_image_path'],$a['hero_alt']];
    if($rows){$q=$db->prepare("UPDATE blog_posts SET title=?,meta_description=?,body_html=?,source_version=?,hero_image_path=?,hero_alt=? WHERE id=? AND editorial_status='draft'");$q->execute([...$values,(int)$rows[0]['id']]);$counts['updated']++;}
    else{$q=$db->prepare("INSERT INTO blog_posts(title,meta_description,body_html,source_version,hero_image_path,hero_alt,translation_group,locale,slug,published_at,editorial_status) VALUES(?,?,?,?,?,?,?,?,?,NULL,'draft')");$q->execute([...$values,$a['translation_group'],$a['locale'],$a['slug']]);$counts['inserted']++;}
   }$db->commit();return $counts;
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
}
