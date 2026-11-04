<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Dashboard/DashboardView.php';
require_once __DIR__.'/../src/Dashboard/ProjectArchiveView.php';
use AIVisiory\Dashboard\DashboardView;use AIVisiory\Dashboard\ProjectArchiveView;
$count=0;
function archiveUiOk(bool $ok,string $name):void{global $count;if(!$ok)throw new RuntimeException($name);$count++;}
foreach(['en'=>'Archived projects','ru'=>'Архив проектов','uk'=>'Архів проєктів'] as $lang=>$title){
 $html=ProjectArchiveView::render([['id'=>7,'hostname'=>'<script>alert(1)</script>','archived_at'=>'2026-11-03']],str_repeat('a',64),$lang);
 $doc=new DOMDocument();@$doc->loadHTML('<?xml encoding="UTF-8">'.$html);$xp=new DOMXPath($doc);
 archiveUiOk($doc->documentElement->getAttribute('lang')===$lang,'lang '.$lang);
 archiveUiOk(str_contains($html,$title)&&!str_contains($html,'<script>alert'),'title and escaping '.$lang);
 archiveUiOk($xp->query('//form[@data-project-confirm]')->length===1,'restore confirmation '.$lang);
 archiveUiOk($xp->query('//input[@name="lang" and @value="'.$lang.'"]')->length===1,'restore locale '.$lang);
 archiveUiOk($xp->query('//*[@onsubmit or @onclick]')->length===0,'CSP '.$lang);
 archiveUiOk($xp->query('//th[@scope="col"]')->length===3,'table headers '.$lang);
 $dash=DashboardView::render([['id'=>7,'hostname'=>'example.org','created_at'=>'2026-11-03']],'','owner',str_repeat('a',64),$lang);
 $doc=new DOMDocument();@$doc->loadHTML('<?xml encoding="UTF-8">'.$dash);$xp=new DOMXPath($doc);
 archiveUiOk($xp->query('//form[@action="/aivisiory/project-archive" and @data-project-confirm]')->length===1,'archive form '.$lang);
 archiveUiOk($xp->query('//*[@onsubmit]')->length===0,'no inline '.$lang);
 archiveUiOk($xp->query('//a[contains(@href,"project-archives?lang='.$lang.'")]')->length===1,'archive navigation '.$lang);
 archiveUiOk($xp->query('//script[@src="/aivisiory/assets/js/project-lifecycle.js"]')->length===1,'handler '.$lang);
 archiveUiOk(!str_contains(DashboardView::render([['id'=>7,'hostname'=>'example.org']],'','member','token',$lang),'action="/aivisiory/project-archive"'),'member '.$lang);
}
archiveUiOk(ProjectArchiveView::locale('ua')==='uk','UA alias');archiveUiOk(ProjectArchiveView::locale(['ru'])==='ru','invalid type');
echo "PASS $count archive UI checks\n";
