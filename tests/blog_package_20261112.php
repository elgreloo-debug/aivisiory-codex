<?php
declare(strict_types=1);
require_once __DIR__.'/../src/BlogRepository.php';require_once __DIR__.'/../src/BlogRenderer.php';require_once __DIR__.'/../src/BlogText.php';
use AIVisiory\Blog\{BlogRepository as R,BlogRenderer as V,BlogText as T};
$n=0;function blogCheck(bool $ok,string $label):void{global $n;if(!$ok)throw new RuntimeException($label);$n++;}
$keys=array_keys(T::dictionary('en'));
foreach(['en','ru','uk','ua'] as $lang){$t=T::dictionary($lang);blogCheck(array_keys($t)===$keys,'same locale keys');foreach($t as $v)blogCheck(is_string($v)&&trim($v)!=='','nonempty translation');}
blogCheck(T::dictionary('uk')===T::dictionary('ua'),'UA alias');
foreach([['q'=>str_repeat('я',201)],['q'=>[]],['q'=>"\xff"],['q'=>"a\0b"],['q'=>str_repeat('x',201)],['sort'=>'title;DROP'],['cursor'=>[]],['unknown'=>'x']] as $bad){try{R::listingOptions($bad);throw new LogicException('BAD_FILTER_ACCEPTED');}catch(InvalidArgumentException){$n++;}}
blogCheck(R::listingOptions(['q'=>str_repeat('я',200)])['q']===str_repeat('я',200),'200 Unicode characters');
blogCheck(R::listingOptions(['q'=>' hello ','sort'=>'title_asc'])['q']==='hello','trim query');
foreach(['en'=>'/aivisiory/blog/a','ru'=>'/aivisiory/ru/blog/a','uk'=>'/aivisiory/ua/blog/a'] as $lang=>$url)blogCheck(V::path($lang,'a')===$url,'public locale path');
echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Blog locale completeness, public URLs, input allowlists']).PHP_EOL;
