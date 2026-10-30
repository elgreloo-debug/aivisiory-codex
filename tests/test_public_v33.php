<?php
require_once __DIR__.'/../src/PublicPage.php';
use AIVisiory\PublicSite\PublicPage;
$pages=json_decode(file_get_contents(__DIR__.'/../content/public/pages.json'),true,512,JSON_THROW_ON_ERROR);$n=0;
foreach($pages as $id=>$langs){foreach(['en','ua','ru'] as $lang){$html=PublicPage::render($id,$lang);$htmlLanguage=$lang==='ua'?'uk':$lang;foreach(['<html lang="'.$htmlLanguage.'"','rel="canonical"','hreflang="uk-UA"','/aivisiory/'.$lang.'/','<meta name="description"'] as $fragment){if(!str_contains($html,$fragment))throw new RuntimeException($id.' '.$lang.' '.$fragment);}if($lang==='ua'&&!str_contains($html,'lang="uk"'))throw new RuntimeException($id.' ua missing Ukrainian language tag');$n++;}}
try{PublicPage::render('home','uk');throw new RuntimeException('Invalid locale accepted');}catch(InvalidArgumentException $ok){}
try{PublicPage::render('missing','ru');throw new RuntimeException('Missing page accepted');}catch(OutOfBoundsException $ok){}
echo "OK: $n localized page renders; locale and page rejection passed\n";
