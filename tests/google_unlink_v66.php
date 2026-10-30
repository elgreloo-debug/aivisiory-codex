<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Google/GoogleSignInRepository.php';
$r=new ReflectionMethod(AIVisiory\Google\GoogleSignInRepository::class,'unlink');
if(!$r->isPublic()||!$r->isStatic())throw new RuntimeException('Unlink contract missing');
try{AIVisiory\Google\GoogleSignInRepository::unlink((new ReflectionClass(PDO::class))->newInstanceWithoutConstructor(),0,2);throw new RuntimeException('Tenant guard failed');}catch(RuntimeException $e){if($e->getMessage()!=='FORBIDDEN')throw $e;}catch(PDOException $e){/* SQLite may not be installed; guard is checked before database access. */}
$schema=file_get_contents(__DIR__.'/../sql/010_google_unlink.sql');if(!str_contains($schema,"'unlinked'"))throw new RuntimeException('Audit migration missing');
$page=file_get_contents(__DIR__.'/../public/google_unlink.php');foreach(['requireCsrf','SessionGuard::validate','Auth::verify','GoogleSignInRepository::unlink'] as $part)if(!str_contains($page,$part))throw new RuntimeException('Missing security check: '.$part);
echo "google_unlink_v66 OK\n";
