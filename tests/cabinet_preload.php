<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Dashboard/DashboardView.php';

use AIVisiory\Dashboard\DashboardView;
use AIVisiory\Ui\CabinetAssets;

$assets=__DIR__.'/../public/assets/';
$sheet=file_get_contents($assets.'css/vision.css');
foreach(['en','ru','uk'] as $lang){
    $hints=CabinetAssets::preload($lang);
    $html=DashboardView::render([['id'=>7,'hostname'=>'example.org','created_at'=>'2026-10-22']],'','member','csrf',$lang,7);
    if (substr_count($html,$hints)!==1 || strpos($html,$hints)>strpos($html,'rel="stylesheet"'))
        throw new RuntimeException("Missing early links for $lang");
    $doc=new DOMDocument();
    $doc->loadHTML($hints,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
    $found=[];
    foreach ($doc->getElementsByTagName('link') as $link){
        $href=$link->getAttribute('href');
        $file=substr($href,strlen('/aivisiory/assets/'));
        if (!str_starts_with($href,'/aivisiory/assets/') || !is_file($assets.$file)
            || !str_contains($sheet,'../'.$file) || $link->getAttribute('rel')!=='preload' || isset($found[$file]))
            throw new RuntimeException('Preload must match a single CSS resource');
        if (str_ends_with($file,'.woff2') && ($link->getAttribute('type')!=='font/woff2'
            || $link->getAttribute('as')!=='font' || !$link->hasAttribute('crossorigin')))
            throw new RuntimeException('Font request will not be reused');
        $found[$file]=$link->getAttribute('as');
    }
    if (count($found)!==($lang==='en'?2:3)
        || ($found['vendor/bootstrap/bootstrap.min.css']??'')!=='style'
        || !isset($found['fonts/inter/inter-latin-wght-normal.woff2'])
        || isset($found['fonts/inter/inter-cyrillic-wght-normal.woff2'])!==($lang!=='en'))
        throw new RuntimeException("Wrong resources for $lang");
}
echo "PASS dashboard hints match local CSS and font requests in EN, RU, UK\n";
