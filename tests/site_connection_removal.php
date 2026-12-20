<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Dashboard/DashboardView.php';
require_once __DIR__.'/../src/Db.php';
use AIVisiory\Dashboard\DashboardView;
use AIVisiory\Infrastructure\Db;
$routes=json_decode(file_get_contents(__DIR__.'/../config/app_clean_routes_v119.json'),true,512,JSON_THROW_ON_ERROR);
$paths=array_column($routes['routes'],'path');
foreach(['/google-connect','/google-resources','/oauth/google/callback','/api/google/metrics','/api/growth/impact','/api/growth/opportunities'] as $url){
    if(in_array($url,$paths,true))throw new RuntimeException('Removed route still registered');
}
foreach(['ru','uk','en'] as $lang){
    $html=DashboardView::render([['id'=>7,'hostname'=>'site.example','created_at'=>'2026-01-01']],'','owner','csrf',$lang,7);
    if(preg_match('~google-connect|google-resources|api/google/metrics|growth-opportunities~',$html)||!str_contains($html,'project-create'))throw new RuntimeException('Dashboard regression');
}
if(getenv('AIVISIORY_DISPOSABLE_DB')==='YES'){
    $db=Db::connect();
    $tables=$db->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('google_connections','google_resource_bindings','google_login_identities')")->fetchAll(PDO::FETCH_COLUMN);
    if($tables!==['google_login_identities'])throw new RuntimeException('Unexpected schema');
}
echo "PASS retired routes, project creation and account isolation\n";
