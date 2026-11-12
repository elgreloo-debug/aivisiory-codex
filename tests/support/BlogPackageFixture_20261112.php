<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Db.php';
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||!str_contains((string)getenv('AIVISIORY_DSN'),'dbname=aivisiory_integration_test;'))exit(77);
$db=AIVisiory\Infrastructure\Db::connect();$action=$argv[1]??'';$tag=$argv[2]??'';if(!preg_match('/^qa-blog-[a-f0-9]{16}$/D',$tag))throw new RuntimeException('INVALID_FIXTURE_TAG');
if($action==='cleanup'){$db->prepare('DELETE FROM blog_posts WHERE source_version=?')->execute([$tag]);echo '{"cleaned":true}';exit;}
if($action==='seo'){foreach(['ru'=>'-ru','uk'=>'-ua'] as $lang=>$suffix)$db->prepare('UPDATE blog_posts SET slug=CONCAT(slug,?) WHERE source_version=? AND locale=?')->execute([$suffix,$tag,$lang]);echo '{"prepared":true}';exit;}
if($action==='hide_uk'){$db->prepare("UPDATE blog_posts SET editorial_status='draft' WHERE source_version=? AND translation_group=? AND locale='uk'")->execute([$tag,$tag.'-14']);echo '{"hidden":true}';exit;}
if(!in_array($action,['create','insert'],true))throw new RuntimeException('INVALID_FIXTURE_ACTION');
$q=$db->prepare('INSERT INTO blog_posts(translation_group,locale,slug,title,meta_description,body_html,published_at,source_version,editorial_status) VALUES(?,?,?,?,?,?,?,?,?)');
foreach(['en','ru','uk'] as $lang)foreach($action==='create'?range(1,16):[17] as $i){$status=$i===15?'draft':'approved';$date=$i===16?'2099-01-01 00:00:00':($i===17?'2025-01-01 00:00:00':sprintf('2020-01-%02d 00:00:00',$i));$slug=$tag.'-'.sprintf('%02d',$i);$q->execute([$slug,$lang,$slug,$tag.' Article '.sprintf('%02d',$i),'Fixture only','<p>Public synthetic test fixture only.</p>',$date,$tag,$status]);}
echo json_encode(['tag'=>$tag,'initial_visible_per_locale'=>14]);
