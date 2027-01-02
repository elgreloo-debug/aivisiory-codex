<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(77);
chdir(dirname(__DIR__));
// HTML entry points and views. Exclude marketing, operators and offline export fragments.
$views=glob('public/*.php');
foreach(['Account','Dashboard','DataLifecycle','Finance','Google','Research','Seo','ServiceWorkbench','Ui'] as $dir){
    array_push($views,...glob("src/$dir/*.php"));
}
$files=0;
$css=file_get_contents('public/assets/css/vision.css');
foreach(['.cr-brand','.client-rail','.cabinet-access','.v-wallet-link','#practice-wallet','.v-toggle'] as $selector){
    if(!str_contains($css,$selector))throw new RuntimeException("Missing $selector");
}
foreach($views as $file){
    if(in_array(basename($file),['admin.php','admin_logins.php','demo_prices_admin.php','router.php'],true))continue;
    $src=file_get_contents($file);
    $templates=preg_split('/<!doctype html>/i',$src);
    array_shift($templates);
    foreach($templates as $template){
        $head=preg_split('/<body\\b/i',$template,2)[0];
        foreach(['/aivisiory/assets/css/vision.css','name="viewport"'] as $required){
            if(!str_contains($head,$required))throw new RuntimeException("Missing $required in $file");
        }
        if(!str_contains($template,'cabinet-access')&&!str_contains($head,'/aivisiory/assets/js/vision.js')&&!str_contains($head,'/aivisiory/assets/js/dashboard.js')&&!str_contains($template,'class="top"'))
            throw new RuntimeException("Missing client navigation in $file");
        $files++;
    }
}
if($files<33)throw new RuntimeException('Unexpectedly small template inventory');
echo "PASS $files client templates with the common theme and viewport; static checks only\n";
require_once 'src/Navigation/ClientRail.php';
foreach([['production','YES',false],['test','NO',false],['test','YES',true]] as [$env,$flag,$expected]){
    putenv("AIVISIORY_ENV=$env");
    putenv("AIVISIORY_LARGE_DATASET_ENABLED=$flag");
    $nav=AIVisiory\Navigation\ClientRail::html('home','en',1,'example.org');
    if(str_contains($nav,'data-large-enabled="yes"')!==$expected)throw new RuntimeException('Dataset link visibility');
}
echo "PASS large dataset entry point follows the test-only feature flag\n";
