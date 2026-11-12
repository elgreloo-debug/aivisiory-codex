<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../src/Db.php';
require_once __DIR__.'/../src/BlogDraftImporter.php';
use AIVisiory\Infrastructure\Db;
$args=array_slice($argv,1);$file=__DIR__.'/../content/blog/seed_18_drafts.json';
if($args===['--help']){echo "Usage: php scripts/seed_blog_drafts.php [--file path.json]\nDrafts only; approved/reviewed rows are preserved.\n";exit;}
if($args){
 if(count($args)===2&&$args[0]==='--file'&&$args[1]!==''&&!str_starts_with($args[1],'--'))$file=$args[1];
 elseif(count($args)===1&&str_starts_with($args[0],'--file=')&&strlen($args[0])>7)$file=substr($args[0],7);
 else throw new InvalidArgumentException('INVALID_BLOG_IMPORT_ARGUMENTS');
}
if(!is_string($file)||!is_file($file)||filesize($file)>\AIVisiory\Blog\BlogDraftImporter::MAX_FILE_BYTES)throw new InvalidArgumentException('BLOG_IMPORT_FILE_LIMIT');
$raw=file_get_contents($file,false,null,0,\AIVisiory\Blog\BlogDraftImporter::MAX_FILE_BYTES+1);if($raw===false||strlen($raw)>\AIVisiory\Blog\BlogDraftImporter::MAX_FILE_BYTES)throw new InvalidArgumentException('BLOG_IMPORT_FILE_LIMIT');
$items=json_decode($raw,true,512,JSON_THROW_ON_ERROR);if(!is_array($items))throw new InvalidArgumentException('INVALID_BLOG_DRAFT');
$result=\AIVisiory\Blog\BlogDraftImporter::import(Db::connect(),$items);
echo json_encode($result,JSON_THROW_ON_ERROR)."; none published.\n";
