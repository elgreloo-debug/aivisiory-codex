<?php
declare(strict_types=1);
require __DIR__.'/../src/Routing/RouteResolver.php';
require __DIR__.'/../src/Routing/HttpKernel.php';
require __DIR__.'/../src/Registry/Registry.php';
use AIVisiory\Routing\HttpKernel;
use AIVisiory\Routing\RouteResolver;
use AIVisiory\Registry\Registry;
function check(bool $v,string $m):void {if(!$v)throw new RuntimeException($m);echo "PASS $m\n";}
$routes=Registry::read('routes');
check(count($routes)>=9,'route registry loaded');
check(HttpKernel::dispatch('/aivisiory/ru/','/aivisiory')['status']===200,'RU home');
check(HttpKernel::dispatch('/aivisiory/ua/features','/aivisiory')['status']===200,'UA features');
check(HttpKernel::dispatch('/aivisiory/en/blog?x=1','/aivisiory')['status']===200,'EN blog query');
check(HttpKernel::dispatch('/aivisiory/login','/aivisiory')['status']===200,'login available to guests');
check(HttpKernel::dispatch('/aivisiory/fr/','/aivisiory')['status']===404,'unsupported locale rejected');
check(HttpKernel::dispatch('/aivisiory/ru/not-a-page','/aivisiory')['status']===404,'unknown route rejected');
check(HttpKernel::dispatch('/other/ru/','/aivisiory')['status']===404,'base path isolation');
check(HttpKernel::dispatch('/aivisiory/ru/%2fadmin','/aivisiory')['status']===404,'encoded slash rejected');
check(HttpKernel::dispatch('/aivisiory/ru//blog','/aivisiory')['status']===404,'double slash rejected');
$admin=array_values(array_filter($routes,fn($r)=>$r['zone']==='operations'));
check(count($admin)>0,'admin routes present');
foreach($admin as $r){check(!RouteResolver::authorize($r,true,false),'admin blocked for ordinary user '.$r['id']);check(RouteResolver::authorize($r,true,true),'admin allowed for operator '.$r['id']);}
$client=array_values(array_filter($routes,fn($r)=>$r['zone']==='customer'));
check(count($client)>0,'client routes present');
foreach($client as $r)check(!RouteResolver::authorize($r,false,false),'client blocked for guest '.$r['id']);
