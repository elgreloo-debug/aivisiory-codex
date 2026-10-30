<?php
require __DIR__.'/../src/PublicPage.php';
$data=json_decode(file_get_contents(__DIR__.'/../content/public/pages.json'),true,512,JSON_THROW_ON_ERROR);
$n=0;foreach($data as $id=>$translations){foreach(['ru','en','ua'] as $lang){if(!isset($translations[$lang]['sections']))throw new RuntimeException("Missing sections: $id $lang");$html=\AIVisiory\PublicSite\PublicPage::render($id,$lang);if(!str_contains($html,'class="detail"'))throw new RuntimeException("No sections rendered: $id $lang");if($lang==='ua'&&!str_contains($html,'hreflang="uk-UA"'))throw new RuntimeException('Bad hreflang');$n++;}}echo "PASS $n localized page variants\n";
