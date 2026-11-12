<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require_once __DIR__.'/../src/Db.php';
$db=AIVisiory\Infrastructure\Db::connect();$db->exec('SET TRANSACTION READ ONLY');$db->beginTransaction();
try{
 $rows=$db->query('SELECT id,translation_group,locale,slug,title,meta_description,body_html,editorial_status,published_at,source_version FROM blog_posts ORDER BY translation_group,locale,id')->fetchAll(PDO::FETCH_ASSOC);
 foreach($rows as &$row){$html=$row['body_html'];$doc=new DOMDocument();$old=libxml_use_internal_errors(true);$doc->loadHTML('<?xml encoding="UTF-8">'.$html);libxml_clear_errors();libxml_use_internal_errors($old);$xp=new DOMXPath($doc);$links=[];$ids=[];
  foreach($xp->query('//*[@id]') as $node)$ids[]=$node->getAttribute('id');
  foreach($xp->query('//a[@href]') as $node)$links[]=['href'=>$node->getAttribute('href'),'text'=>trim($node->textContent)];
  $row['visible_nonspace_chars']=mb_strlen(preg_replace('/\s+/u','',strip_tags(html_entity_decode($html,ENT_QUOTES|ENT_HTML5,'UTF-8'))));$row['links']=$links;$row['ids']=$ids;$row['body_sha256']=hash('sha256',$html);unset($row['body_html']);
 }unset($row);$db->rollBack();echo json_encode(['status'=>'READ_ONLY_SNAPSHOT','rows'=>$rows],JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;
}catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
