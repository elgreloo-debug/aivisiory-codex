<?php
declare(strict_types=1);
require_once __DIR__.'/../src/PublicPage.php';
require_once __DIR__.'/../src/Routing/RouteResolver.php';
use AIVisiory\PublicSite\PublicPage;
use AIVisiory\Routing\RouteResolver;
$routes=json_decode(file_get_contents(__DIR__.'/../config/routes.json'),true,512,JSON_THROW_ON_ERROR);
foreach (['/admin','/admin/login','/admin/logout','/login'] as $path) {
 $route=RouteResolver::resolve('/aivisiory'.$path,$routes);
 if (!$route || $route['path']!==$path) throw new RuntimeException('Missing clean route '.$path);
}
foreach (['ru','ua','en'] as $lang) {
 foreach (['home','features','competitor','pricing'] as $page) {
  $html=PublicPage::render($page,$lang);
  if (!str_contains($html,'class="breadcrumbs"')) throw new RuntimeException('No breadcrumbs '.$page.' '.$lang);
  if (!str_contains($html,'href="/aivisiory/'.$lang.'/"')) throw new RuntimeException('No clickable home crumb');
  if (str_contains($html,'href="/aivisiory/login.php"')) throw new RuntimeException('Legacy login link');
  if ($page==='competitor' && !str_contains($html,'href="/aivisiory/'.$lang.'/features"')) throw new RuntimeException('Missing parent');
 }
}
$root=file_get_contents(__DIR__.'/../.htaccess');
foreach (['^admin/login/?$','^admin/?$','^admin/logout/?$','^login/?$'] as $rule) if (!str_contains($root,$rule)) throw new RuntimeException('Missing Apache rewrite '.$rule);
echo "Clean URL and breadcrumb checks OK\n";
