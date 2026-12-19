<?php
declare(strict_types=1);
use AIVisiory\Seo\FactorPresentation;
use AIVisiory\ServiceWorkbench\{Text,PdfEvidenceLabels};
require_once __DIR__.'/../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/Seo/FactorPresentation.php';
require_once __DIR__.'/../src/ServiceWorkbench/PdfEvidenceLabels.php';
function localLabels(array $a,string $parent=''):array{
    $out=[];
    foreach($a as $key=>$value){
        $path="$parent/$key";
        if(is_array($value))$out+=localLabels($value,$path);
        elseif(is_string($value))$out[$path]=$value;
    }
    ksort($out);
    return $out;
}
foreach(['en','ru','ua'] as $lang){
    $maps[$lang]=localLabels(['factors'=>FactorPresentation::dictionary($lang),'PDF'=>PdfEvidenceLabels::labels($lang),
        'errors'=>Text::errors($lang),'forms'=>Text::formLabels($lang)]);
    if(array_keys($maps[$lang])!==array_keys($maps['en']))throw new RuntimeException("Different keys $lang");
    foreach($maps[$lang] as $key=>$value){
        if(trim($value)===''||!preg_match('//u',$value)||str_contains($value,'�'))throw new RuntimeException("Invalid $lang $key");
        foreach([$maps['en'][$key],$value] as $i=>$label){
            preg_match_all('/\{[\w.-]+\}|%(?:[0-9]+\$)?[sd]/u',$label,$vars);
            sort($vars[0]);
            $markers[$i]=$vars[0];
        }
        if($markers[0]!==$markers[1])throw new RuntimeException("Placeholder $lang $key");
        if(str_starts_with($key,'/errors/')&&$lang!=='en'&&!preg_match('/\p{Cyrillic}/u',$value))
            throw new RuntimeException("Untranslated $lang $key");
    }
    echo "PASS $lang ".count($maps[$lang])." form, error, factor and PDF labels\n";
}
require __DIR__.'/quick_messages.php';
