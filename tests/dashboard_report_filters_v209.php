<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Dashboard/RecentReports.php';
use AIVisiory\Dashboard\RecentReports;
function check209(bool $ok,string $msg):void{if(!$ok)throw new RuntimeException($msg);}
$rows=[['url'=>'https://example.com/a','url_id'=>3,'check_id'=>4,'issues'=>2,'passed'=>5]];
$html=RecentReports::render($rows,9,'ru','abc"<script>','issues');
check209(str_contains($html,'name="report_url"')&&str_contains($html,'name="report_status"'),'filters rendered');
check209(str_contains($html,'value="issues" selected'),'status selected');
check209(!str_contains($html,'<script>')&&str_contains($html,'&lt;script&gt;'),'filter escaped');
check209(str_contains($html,'project_id')&&str_contains($html,'check_id=4'),'report links preserved');
check209(!str_contains(RecentReports::render([],0,'en'),'name="report_url"'),'no filters without project');
echo "PASS dashboard report filters v209\n";
