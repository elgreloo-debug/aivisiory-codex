<?php
declare(strict_types=1);
require_once __DIR__.'/../src/BlogRepository.php';require_once __DIR__.'/../src/BlogRenderer.php';
use AIVisiory\Blog\BlogRepository;use AIVisiory\Blog\BlogRenderer;
$checks=0;function ok(bool $b,string $msg):void{global $checks;if(!$b)throw new RuntimeException($msg);$checks++;}
ok(BlogRepository::pageSize(100)===12,'size capped');ok(BlogRepository::pageSize(-2)===1,'size min');ok(BlogRepository::pageNumber(-3)===1,'page min');
try{BlogRepository::locale('ua');throw new RuntimeException('accepted url locale');}catch(InvalidArgumentException $e){$checks++;}
$html=BlogRenderer::cards([['slug'=>'safe-slug','title'=>'<script>alert(1)</script>','meta_description'=>'A & B']],'uk');ok(str_contains($html,'/ua/blog/safe-slug'),'ua url');ok(!str_contains($html,'<script>'),'escaped title');ok(str_contains($html,'A &amp; B'),'escaped description');
$items=json_decode(file_get_contents(__DIR__.'/../content/blog/seed_18_drafts.json'),true);ok(count($items)===18,'18 drafts');ok(count(array_unique(array_column($items,'translation_group')))===6,'6 groups');
echo "PASS $checks blog checks\n";
