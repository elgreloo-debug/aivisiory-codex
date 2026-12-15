<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Dashboard/RecentReports.php';
use AIVisiory\Dashboard\RecentReports;
function check(bool $v):void {if(!$v)throw new RuntimeException('ASSERTION_FAILED');}
$html=RecentReports::render([['check_id'=>4,'url_id'=>3,'url'=>'https://example.com','issues'=>1,'passed'=>2]],2,'en','example','issues',41,2,3,'2026-10-01','2026-10-22');
check(str_contains($html,'Total: 41'));
check(str_contains($html,'report_page=1')&&str_contains($html,'report_page=3'));
check(str_contains($html,'report_from=2026-10-01')&&str_contains($html,'report_to=2026-10-22'));
check(str_contains($html,'name="report_from"')&&str_contains($html,'name="report_to"'));
check(!str_contains(RecentReports::render([],2,'en','','all',0,1,1),'report_page='));
$method=new ReflectionMethod(RecentReports::class,'queryParts');
foreach(['2026-02-30','2026-13-01','2026-01-01x'] as $bad){try{$method->invoke(null,1,1,1,'','all',$bad,'');throw new RuntimeException('INVALID_ACCEPTED');}catch(InvalidArgumentException $e){check($e->getMessage()==='INVALID_DATE');}}
try{$method->invoke(null,1,1,1,'','all','2026-10-22','2026-10-01');throw new RuntimeException('INVALID_RANGE_ACCEPTED');}catch(InvalidArgumentException $e){check($e->getMessage()==='INVALID_DATE_RANGE');}

foreach (['en'=>['Status','Report pagination'],'ru'=>['Статус','Страницы отчётов'],'ua'=>['Стан','Сторінки звітів']] as $locale=>[$statusLabel,$paginationLabel]) {
 $localized=RecentReports::render([],2,$locale,'example','issues',41,2,3,'2026-10-01','2026-10-22','oldest');
 check(str_contains($localized,'<label>'.$statusLabel.' <select name="report_status">'));
 check(str_contains($localized,'aria-label="'.$paginationLabel.'"'));
 check(str_contains($localized,'report_sort=oldest')&&str_contains($localized,'report_url=example')&&str_contains($localized,'report_status=issues'));
}
echo 'PASS dashboard pagination/date filters';
