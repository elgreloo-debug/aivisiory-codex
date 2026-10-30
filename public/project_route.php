<?php
declare(strict_types=1);
// Route the canonical project URL into the existing tenant-scoped workspace.
require_once __DIR__.'/../src/Security.php';
\AIVisiory\Security\Security::headers();
$path=(string)parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH);
$prefix='/aivisiory/dashboard/projects/';
if(!str_starts_with($path,$prefix)) {http_response_code(404);exit('Not found');}
$segment=substr($path,strlen($prefix));
if(!preg_match('~^([1-9][0-9]*)/?$~D',$segment,$match)) {http_response_code(404);exit('Not found');}
$projectId=filter_var($match[1],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
if($projectId===false){http_response_code(404);exit('Not found');}
// The path is authoritative; a query parameter cannot switch the project.
$_GET['project_id']=$projectId;
require __DIR__.'/analysis_workspace.php';
