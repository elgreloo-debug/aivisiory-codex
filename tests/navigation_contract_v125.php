<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$source=file_get_contents($root.'/public/seo_preview.php');
foreach(['endpoint'=>'page-check-enqueue','job_endpoint'=>'page-check-job','history_endpoint'=>'page-check-history','diff_endpoint'=>'page-check-diff','batch_endpoint'=>'seo-batch-enqueue','summary_endpoint'=>'seo-queue-summary'] as $key=>$slug){
 assert(str_contains($source,"'".$key."'=>'/aivisiory/".$slug."'"),$key);
}
foreach(['seo_preview.php','demo_prices_admin.php','admin_logins.php','account_security.php'] as $f){
 $content=file_get_contents($root.'/public/'.$f);
 assert(str_contains($content,'Breadcrumbs::render'),$f);
 assert(!preg_match('~(?:(?:href|src)=["\'])assets/~',$content),$f);
}
echo "navigation_contract_v125 OK\n";
