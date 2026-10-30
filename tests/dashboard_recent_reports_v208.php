<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Dashboard/RecentReports.php';
use AIVisiory\Dashboard\RecentReports;
function ck(bool $v,string $m):void {if(!$v)throw new RuntimeException($m);}
$empty=RecentReports::render([],0,'ru');ck(str_contains($empty,'Пока нет')&&!str_contains($empty,'project_id=0'),'empty state');
$rows=[['url'=>'https://example.com/?x=<script>','url_id'=>5,'check_id'=>9,'issues'=>2,'passed'=>3]];
$html=RecentReports::render($rows,7,'en');ck(str_contains($html,'project_id=7')&&str_contains($html,'url_id=5')&&str_contains($html,'check_id=9'),'scoped links');ck(!str_contains($html,'<script>')&&str_contains($html,'&lt;script&gt;'),'XSS escape');
ck(str_contains(RecentReports::render([],7,'uk'),'Усі звіти'),'localization');
$bad=RecentReports::render([['url'=>'x','url_id'=>'5oops','check_id'=>9]],7,'en');ck(!str_contains($bad,'url_id=5'),'invalid IDs');
echo "PASS dashboard recent reports v208\n";
