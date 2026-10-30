<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Navigation/Breadcrumbs.php';
use AIVisiory\Navigation\Breadcrumbs;
foreach(['en','ru','uk','ua'] as $lang){
 $html=Breadcrumbs::render([['label'=>'Admin','url'=>'/aivisiory/admin?lang='.$lang],['label'=>'Readiness']]);
 assert(str_contains($html,'href="/aivisiory/admin?lang='.$lang.'"'));
}
foreach(['/aivisiory/admin?lang=en&next=https://evil.example','/aivisiory/admin?lang=%22onmouseover=x','//evil.example/','/aivisiory/admin?lang[]=en','/aivisiory/admin?next=x'] as $url){
 try{Breadcrumbs::render([['label'=>'x','url'=>$url],['label'=>'y']]);throw new RuntimeException('UNSAFE_BREADCRUMB_ACCEPTED');}catch(InvalidArgumentException $e){assert($e->getMessage()==='BREADCRUMB_URL');}
}
echo "PASS localized breadcrumb query allowlist and unsafe URL rejection\n";
