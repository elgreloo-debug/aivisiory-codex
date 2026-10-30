<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Dashboard/ProjectCreator.php';
use AIVisiory\Dashboard\ProjectCreator;
$good=['example.com'=>'example.com','HTTPS://WWW.Example.COM/'=>'www.example.com','sub.example.co.uk'=>'sub.example.co.uk'];
foreach($good as $raw=>$expected){if(ProjectCreator::normalizeHost($raw)!==$expected)throw new RuntimeException('GOOD_HOST_FAILED: '.$raw);}
$bad=['localhost','127.0.0.1','http://127.0.0.1','example.com/admin','https://user:pass@example.com','example.com:8080','https://example.com?x=1','https://example.com/#a','evil.com\nHeader:evil','example..com','http://[::1]/','ftp://example.com'];
foreach($bad as $raw){try{ProjectCreator::normalizeHost($raw);throw new RuntimeException('BAD_HOST_ACCEPTED: '.$raw);}catch(InvalidArgumentException $e){}}
$view=file_get_contents(__DIR__.'/../src/Dashboard/DashboardView.php');if(!str_contains($view,'/aivisiory/project-create')||!str_contains($view,'name='))throw new RuntimeException('FORM_MISSING');
$endpoint=file_get_contents(__DIR__.'/../public/project_create.php');foreach(['requireCsrf','requireIdentity','ProjectCreator::create','REQUEST_METHOD'] as $token)if(!str_contains($endpoint,$token))throw new RuntimeException('GUARD_MISSING: '.$token);
echo "Project creation v58: PASS\n";
