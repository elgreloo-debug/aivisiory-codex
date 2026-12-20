<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/PageCheckHistory.php';
use AIVisiory\Seo\PageCheckHistory;
try{PageCheckHistory::save((new ReflectionClass(PDO::class))->newInstanceWithoutConstructor(),0,1,1,1,[]);exit(1);}catch(InvalidArgumentException $e){}
$root=dirname(__DIR__);$endpoint=file_get_contents($root.'/public/page_check.php');$history=file_get_contents($root.'/public/page_check_history.php');$js=file_get_contents($root.'/public/assets/js/seo-preview.js');
foreach(['PageCheckHistory::save',"saved'=>true",'check_id'] as $part)if(!str_contains($endpoint,$part))exit(2);
foreach(['ProjectRepository::activeProject','Security::urlAccess','PageCheckHistory::recent'] as $part)if(!str_contains($history,$part))exit(3);
if(!str_contains($js,'history_endpoint'))exit(4);
echo "seo_history_v72 OK (static contract; MySQL integration not tested)\n";
