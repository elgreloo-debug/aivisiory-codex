<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/ReportListText.php';require_once __DIR__.'/../src/LocalAnalysis/WorkspaceText.php';
use AIVisiory\Seo\ReportListText as T;use AIVisiory\LocalAnalysis\WorkspaceText as W;
$n=0;foreach(['en','ru','uk','ua'] as $lang){foreach([T::words($lang),W::reportErrors($lang)] as $set){foreach($set as $v){if(!is_string($v)||trim($v)===''||preg_match('/^[A-Z_]{5,}$/D',$v))throw new RuntimeException('invalid localized message');$n++;}}}
if(T::words('uk')!==T::words('ua')||W::reportErrors('uk')!==W::reportErrors('ua'))throw new RuntimeException('alias mismatch');$n++;
foreach([null,[],false,1,'unsupported'] as $v){if(T::locale($v)!=='en')throw new RuntimeException('unsafe locale');$n++;}
echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Navigation/error translation completeness,UA alias,non-string locale safe fallback']).PHP_EOL;
