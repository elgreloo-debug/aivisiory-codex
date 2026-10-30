<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/MySqlOfflineJobRepository.php';
use AIVisiory\Services\MySqlOfflineJobRepository as R;
use AIVisiory\Services\OfflineJobLifecycle as L;
$r=L::create('job_1','seo_audit');
if($r['revision']!==0||$r['billable']!==false)throw new RuntimeException('baseline');
$source=file_get_contents(__DIR__.'/../src/Services/MySqlOfflineJobRepository.php');
$sql=file_get_contents(__DIR__.'/../sql/029_offline_analysis_jobs.sql');
foreach(['FOR UPDATE','AND revision=?','project_id=?','user_id=?','rollBack()','encodeSnapshot','decodeSnapshot'] as $fragment){if(!str_contains($source,$fragment))throw new RuntimeException('missing boundary '.$fragment);}
foreach(['ENGINE=InnoDB','UNIQUE KEY uq_offline_job_scope','CHECK (JSON_VALID(snapshot_json))'] as $fragment){if(!str_contains($sql,$fragment))throw new RuntimeException('missing DDL '.$fragment);}
try{R::read((new ReflectionClass(PDO::class))->newInstanceWithoutConstructor(),0,1,'job_1');throw new RuntimeException('scope not checked');}catch(InvalidArgumentException $expected){}
echo "PASS mysql offline job repository static contracts v344 (MySQL integration NOT run)\n";
