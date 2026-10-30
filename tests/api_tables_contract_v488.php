<?php
declare(strict_types=1);
$root=dirname(__DIR__);$routes=json_decode((string)file_get_contents($root.'/config/routes.json'),true,512,JSON_THROW_ON_ERROR);$clean=json_decode((string)file_get_contents($root.'/config/app_clean_routes_v119.json'),true,512,JSON_THROW_ON_ERROR);
$route=null;foreach($routes as $r)if(($r['id']??null)==='api_tables')$route=$r;
if(!$route||($route['path']??null)!=='/api/tables/{dataset}'||($route['controller']??null)!=='public/api/tables.php'||($route['implementation']??null)!=='implemented_allowlisted_member_scoped_projects_pagination')throw new RuntimeException('PRODUCT_ROUTE_NOT_IMPLEMENTED');
$cleanRoute=null;foreach($clean['routes'] as $r)if(($r['path']??null)==='/api/tables/{dataset}')$cleanRoute=$r;
if(!$cleanRoute||($cleanRoute['script']??null)!=='public/api/tables.php')throw new RuntimeException('CLEAN_ROUTE_NOT_WIRED');
$handler=(string)file_get_contents($root.'/public/api/tables.php');
foreach(['SessionGuard::touch()','Security::requireIdentity($_SESSION)','REQUEST_METHOD','/aivisiory/api/tables/','SqlPager::fetch','Cache-Control: private, no-store','DATASET_NOT_FOUND'] as $needle)if(!str_contains($handler,$needle))throw new RuntimeException('API_SECURITY_CONTRACT_MISSING_'.$needle);
if(str_contains($handler,"\$_GET['table']"))throw new RuntimeException('USER_CONTROLLED_SQL_IDENTIFIER');
$pager=(string)file_get_contents($root.'/src/Pagination/SqlPager.php');
foreach(['$dataset!==\'projects\'','tenant_memberships','project_memberships','tm.revoked_at IS NULL','pm.revoked_at IS NULL','LIMIT :limit OFFSET :offset'] as $needle)if(!str_contains($pager,$needle))throw new RuntimeException('PAGER_SCOPE_CONTRACT_MISSING_'.$needle);
$htaccess=(string)file_get_contents($root.'/public/.htaccess');
if(!str_contains($htaccess,'api/tables/([a-z0-9_-]+)')||!str_contains($htaccess,'api/tables.php'))throw new RuntimeException('APACHE_DYNAMIC_ROUTE_NOT_GENERATED');
echo "PASS API tables v488 security/route contracts\n";
