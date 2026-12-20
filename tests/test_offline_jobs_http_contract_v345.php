<?php
declare(strict_types=1);
$base=dirname(__DIR__);
$api=file_get_contents($base.'/public/api/offline-jobs.php');
$repo=file_get_contents($base.'/src/Services/MySqlOfflineJobRepository.php');
$ui=file_get_contents($base.'/public/analysis_workspace.php');
foreach(['Security::requireIdentity','Security::requireCsrf','ProjectRepository::activeProject','Jobs::read','Jobs::create','NOT_BILLABLE'] as $token){if(!str_contains($api,$token))throw new RuntimeException('Missing API control '.$token);}
if(str_contains($api,'Jobs::advance('))throw new RuntimeException('Unsafe client-controlled transition');
foreach(['FOR UPDATE','revision=?','beginTransaction','rollBack'] as $token){if(!str_contains($repo,$token))throw new RuntimeException('Missing repository concurrency guard '.$token);}
if(!str_contains($ui,'offline-job-lookup'))throw new RuntimeException('Missing workspace job lookup');
echo "PASS offline jobs HTTP boundary contract\n";
