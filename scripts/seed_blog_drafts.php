<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../src/Db.php';
use AIVisiory\Infrastructure\Db;
$items=json_decode(file_get_contents(__DIR__.'/../content/blog/seed_18_drafts.json'),true,512,JSON_THROW_ON_ERROR);
$db=Db::connect();$sql='INSERT INTO blog_posts (translation_group,locale,slug,title,meta_description,body_html,published_at,source_version,editorial_status,hero_image_path,hero_alt) VALUES (:g,:l,:s,:t,:m,:b,NULL,:v,\'draft\',:img,:alt) ON DUPLICATE KEY UPDATE title=IF(editorial_status=\'draft\',VALUES(title),title),meta_description=IF(editorial_status=\'draft\',VALUES(meta_description),meta_description),body_html=IF(editorial_status=\'draft\',VALUES(body_html),body_html)';
$stmt=$db->prepare($sql);$count=0;foreach($items as $a){$stmt->execute([':g'=>$a['translation_group'],':l'=>$a['locale'],':s'=>$a['slug'],':t'=>$a['title'],':m'=>$a['meta_description'],':b'=>$a['body_html'],':v'=>$a['source_version'],':img'=>$a['image_path']??null,':alt'=>$a['image_alt']??null]);$count++;}
echo "Imported/updated $count draft translations; none published.\n";
