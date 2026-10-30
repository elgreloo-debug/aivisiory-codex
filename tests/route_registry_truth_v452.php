<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Routing/RouteResolver.php';
require_once __DIR__.'/../src/PublicPage.php';
use AIVisiory\Routing\RouteResolver;
use AIVisiory\PublicSite\PublicPage;

$routes=json_decode((string)file_get_contents(__DIR__.'/../config/routes.json'),true,512,JSON_THROW_ON_ERROR);
$pages=json_decode((string)file_get_contents(__DIR__.'/../content/public/pages.json'),true,512,JSON_THROW_ON_ERROR);
$byId=[];foreach($routes as $route)$byId[$route['id']]=$route;
$checked=0;
foreach(['about','contact','privacy','terms'] as $id){
 $route=$byId[$id]??null;
 if(!$route||($route['controller']??null)!=='PublicPage'||($route['implementation']??null)!=='implemented')throw new RuntimeException('STATIC_PUBLIC_ROUTE_METADATA_MISMATCH_'.$id);
 foreach(['en'=>'en','ru'=>'ru','ua'=>'ua'] as $language=>$contentLanguage){
  if(!isset($pages[$id][$contentLanguage]))throw new RuntimeException('LOCALIZED_CONTENT_MISSING_'.$id.'_'.$language);
  $url='/aivisiory'.str_replace('{lang}',$language,$route['path']);
  $resolved=RouteResolver::resolve($url,$routes,'/aivisiory');
  if(!$resolved||$resolved['id']!==$id||$resolved['language']!==$language)throw new RuntimeException('ROUTE_NOT_RESOLVED_'.$url);
  $html=PublicPage::render($id,$language);
  $htmlLanguage=$language==='ua'?'uk':$language;
  if(!str_contains($html,'<html lang="'.$htmlLanguage.'">')||!str_contains($html,'<link rel="canonical"'))throw new RuntimeException('PUBLIC_PAGE_RENDER_FAILED_'.$id.'_'.$language);
  $checked++;
 }
}
$registration=$byId['registration']??[];
if(($registration['implementation']??null)!=='implemented_shared_entrypoint'||!is_file(__DIR__.'/../public/register.php')||!str_contains((string)file_get_contents(__DIR__.'/../public/router.php'),'$id===\'registration\''))throw new RuntimeException('REGISTRATION_ROUTE_METADATA_MISMATCH');
foreach(['en','ru','ua'] as $language){$url='/aivisiory'.str_replace('{lang}',$language,$registration['path']);$resolved=RouteResolver::resolve($url,$routes,'/aivisiory');if(!$resolved||$resolved['id']!=='registration')throw new RuntimeException('REGISTRATION_ROUTE_NOT_RESOLVED_'.$language);$checked++;}
$blog=$byId['blog_article']??[];
if(($blog['implementation']??null)!=='implemented_db_backed'||!is_file(__DIR__.'/../src/BlogRepository.php')||!str_contains((string)file_get_contents(__DIR__.'/../public/router.php'),'$id===\'blog_article\''))throw new RuntimeException('BLOG_ARTICLE_ROUTE_METADATA_MISMATCH');
foreach(['en','ru','ua'] as $language){$url='/aivisiory'.str_replace(['{lang}','{slug}'],[$language,'audit-sample'],$blog['path']);$resolved=RouteResolver::resolve($url,$routes,'/aivisiory');if(!$resolved||$resolved['id']!=='blog_article'||($resolved['language']??null)!==$language||($resolved['params']['slug']??null)!=='audit-sample')throw new RuntimeException('BLOG_ARTICLE_ROUTE_NOT_RESOLVED_'.$language);$checked++;}
$project=RouteResolver::resolve('/aivisiory/dashboard/projects/42',$routes,'/aivisiory');
if(!$project||$project['id']!=='project'||($project['params']['id']??null)!=='42')throw new RuntimeException('PROJECT_ID_PARAM_LOST');
$table=RouteResolver::resolve('/aivisiory/api/tables/gsc_queries_2026',$routes,'/aivisiory');
if(!$table||$table['id']!=='api_tables'||($table['params']['dataset']??null)!=='gsc_queries_2026')throw new RuntimeException('DATASET_PARAM_LOST');
$admin=$byId['admin_providers']??[];
if(($admin['implementation']??null)!=='implemented'||!is_file(__DIR__.'/../public/platform-admin/providers.php')||!str_contains((string)file_get_contents(__DIR__.'/../public/.htaccess'),'platform-admin/providers.php'))throw new RuntimeException('ADMIN_PROVIDER_ROUTE_METADATA_MISMATCH');
$faq=$byId['faq']??[];
if(($faq['implementation']??null)!=='implemented_localized_content'||($faq['controller']??null)!=='PublicPage')throw new RuntimeException('FAQ_ROUTE_METADATA_MISMATCH');
foreach(['page_report'=>'public/page_report.php','settings'=>'public/settings.php','support'=>'public/support.php','notifications'=>'public/notifications.php','admin_support'=>'public/platform-admin/support.php'] as $id=>$target){$row=array_values(array_filter($routes,static fn(array $r):bool=>($r['id']??null)===$id))[0]??[];if(($row['implementation']??'')==='not_implemented'||($row['controller']??null)!==$target||!is_file(__DIR__.'/../'.$target))throw new RuntimeException('ROUTE_METADATA_MISMATCH_'.$id);}
foreach(['en','ru','ua'] as $language){$url='/aivisiory'.str_replace('{lang}',$language,$faq['path']);$resolved=RouteResolver::resolve($url,$routes,'/aivisiory');if(!$resolved||$resolved['id']!=='faq'||!str_contains(PublicPage::render('faq',$language),'<h1'))throw new RuntimeException('FAQ_ROUTE_NOT_RENDERED_'.$language);$checked++;}
echo 'PASS route registry truth v452: '.$checked.' localized page renders plus registration/blog/admin/FAQ route wiring'.PHP_EOL;
