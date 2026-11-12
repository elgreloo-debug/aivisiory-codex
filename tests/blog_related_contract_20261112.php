<?php
declare(strict_types=1);
require_once __DIR__.'/../src/BlogRepository.php';
require_once __DIR__.'/../src/BlogRenderer.php';
use AIVisiory\Blog\BlogRenderer as R;
$n=0;
function relatedCheck(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);$n++;}
$valid=static fn(int $i):array=>['slug'=>'guide-'.$i,'title'=>'Useful guide '.$i,'meta_description'=>'Description','hero_image_path'=>null,'hero_alt'=>null,'published_at'=>'2020-01-02 03:04:05'];
$bad=[];foreach(['../private','Uppercase','bad_slug','bad/route',str_repeat('a',181),''] as $slug)$bad[]=array_replace($valid(0),['slug'=>$slug]);
foreach(['en','ru','uk'] as $locale){
 relatedCheck(R::relatedCards($bad,$locale)==='','no empty section for invalid candidates '.$locale);
 $html=R::relatedCards(array_merge($bad,array_map($valid,range(1,8))),$locale);
 $dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$html);$x=new DOMXPath($dom);
 relatedCheck($x->query('//article')->length===6,'invalid candidates do not consume six slots '.$locale);
 relatedCheck($x->query('//article[1]//h3/a')->item(0)?->getAttribute('href')===R::path($locale,'guide-1'),'first valid candidate retains rank '.$locale);
 relatedCheck($x->query('//article[6]//h3/a')->item(0)?->getAttribute('href')===R::path($locale,'guide-6'),'sixth valid candidate retains rank '.$locale);
 relatedCheck($x->query('//time[@datetime="2020-01-02"]')->length===6,'UTC dates '.$locale);
 relatedCheck($x->query('//section[@aria-labelledby="related-articles-heading"]')->length===1&&$x->query('//h2[@id="related-articles-heading"]')->length===1,'named section '.$locale);
}
echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Related article empty/mixed candidates, six-card bound, links and semantics EN/RU/UA']).PHP_EOL;
