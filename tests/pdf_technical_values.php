<?php
declare(strict_types=1);
// Scan only freshly generated local fixtures. Never print free-form report content.
require_once __DIR__.'/support/PdfOrder.php';
if(PHP_SAPI!=='cli'||!isset($argv[1])||!is_dir($argv[1]))exit(77);
$extra=($argv[2]??'')==='--extra';
$files=glob(realpath($argv[1]).'/*.pdf');
pdfCheck(count($files)===($extra?36:125),'Unexpected PDF catalog size');
$known=[
    'action_plan'=>['NOINDEX_META','REVIEW_NOINDEX_META'],
    'broken_links'=>['USER_IMPORTED_DATA'],
    'conversion_opportunities'=>['NO_RECORDED_CONVERSIONS'],
    'ctr_opportunities'=>['WILSON_95_DESCRIPTIVE'],
    'ranking_opportunities'=>['WILSON_95_DESCRIPTIVE'],
    'fix_verification'=>['USER_SUPPLIED_HTML'],
    'revenue_attribution'=>['organic_search'], // supplied channel, preserve literal
    'pagespeed-lab'=>['0_to_1'],
];
$unexpected=$counts=[];
foreach($files as $file){
    $name=basename($file,'.pdf');
    $service=preg_replace('/^(en|uk|ru|ua)-/','',$name);
    $text=pdfRead('pdftotext -enc UTF-8',$file);
    pdfCheck(trim($text)!=='',"Empty PDF $name");
    preg_match_all('/(?<![A-Za-z0-9_])[A-Za-z0-9]+(?:_[A-Za-z0-9]+)+(?![A-Za-z0-9_])/',$text,$matches);
    foreach($matches[0] as $value){
        if(!in_array($value,$known[$service]??[],true)){
            $unexpected[$name]=($unexpected[$name]??0)+1;
        }else{
            $counts[$value]=($counts[$value]??0)+1;
        }
    }
}
echo json_encode(['files'=>count($files),'known_tokens'=>$counts,'new_occurrences_by_file'=>$unexpected],JSON_THROW_ON_ERROR),"\n";
pdfCheck(!$unexpected,'New technical values require review');
