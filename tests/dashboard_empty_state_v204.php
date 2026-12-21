<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Dashboard/DashboardView.php';
use AIVisiory\Dashboard\DashboardView;
function checkProjectActions(string $html, bool $empty): void {
 $dom=new DOMDocument();
 $dom->loadHTML($html,LIBXML_NOERROR|LIBXML_NOWARNING|LIBXML_NONET);
 $xpath=new DOMXPath($dom);
 foreach([
  'dashboard'=>'//form[@id="projects"]//button',
  'preview'=>'//form[@action="/aivisiory/url-intake"]//button[@name="mode" and @value="preview"]',
  'save'=>'//form[@action="/aivisiory/url-intake"]//button[@name="mode" and @value="save"]',
  'quote'=>'//form[@action="/aivisiory/quote-preview"]//button',
  'create'=>'//form[@action="/aivisiory/project-create"]//button',
 ] as $action=>$selector){
  $buttons=$xpath->query($selector);
  if($buttons->length!==1||$buttons->item(0)->hasAttribute('disabled')!==($empty&&$action!=='create'))
   throw new RuntimeException('Unexpected project action state: '.$action);
 }
 if($empty&&$xpath->query('//form[.//select[@name="project_id"]]//button[not(@disabled)]')->length)
  throw new RuntimeException('An action without a valid project is enabled');
}
foreach(['ru'=>['Добавить сайт','Проекты'],'uk'=>['Додати сайт','Проєкти'],'en'=>['Add website','Projects']] as $locale=>$terms){
 $empty=DashboardView::render([['hostname'=>'invalid'],['id'=>0,'hostname'=>'invalid-zero']],'','member','token',$locale);
 foreach($terms as $term){if(!str_contains($empty,$term))throw new RuntimeException('Localization missing '.$locale.' '.$term);}
 if(!str_contains($empty,'<strong>0</strong>'))throw new RuntimeException('Invalid project counted');
 if(str_contains($empty,'invalid-zero')||str_contains($empty,'project_id=0'))throw new RuntimeException('Invalid project exposed');
 checkProjectActions($empty,true);
 $valid=DashboardView::render([['id'=>4,'hostname'=>'example.com']],'','member','token',$locale);
 if(!str_contains($valid,'project_id=4')||!str_contains($valid,'<strong>1</strong>'))throw new RuntimeException('Valid project missing');
 checkProjectActions($valid,false);
}
echo "Dashboard empty state and project action guard passed\n";
