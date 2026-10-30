<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/ActionProgress.php';
require_once __DIR__.'/../src/Seo/ActionProgressRepository.php';
use AIVisiory\Seo\ActionProgressRepository;
$reflection=new ReflectionClass(ActionProgressRepository::class);
foreach(['load','save'] as $method){if(!$reflection->hasMethod($method))throw new RuntimeException('MISSING_METHOD');}
$sql=file_get_contents(__DIR__.'/../sql/023_action_progress.sql');
$repo=file_get_contents(__DIR__.'/../src/Seo/ActionProgressRepository.php');
foreach(['PRIMARY KEY (tenant_id,project_id,url_id,user_id,finding_id)','FOREIGN KEY (url_id,tenant_id,project_id)','FOREIGN KEY (tenant_id,project_id,user_id)'] as $needle){if(!str_contains($sql,$needle))throw new RuntimeException('SCHEMA_SCOPE_MISSING');}
foreach(['pm.revoked_at IS NULL','tm.revoked_at IS NULL','INSERT INTO seo_action_progress','ON DUPLICATE KEY UPDATE','ActionProgress::update','ActionProgress::apply'] as $needle){if(!str_contains($repo,$needle))throw new RuntimeException('REPO_GUARD_MISSING');}
try{(new ActionProgressRepository((new ReflectionClass(PDO::class))->newInstanceWithoutConstructor()))->load(0,1,1,1);throw new RuntimeException('INVALID_SCOPE_ACCEPTED');}catch(InvalidArgumentException $e){}
echo "PASS: action progress repository schema, scoped read/write contracts and validation\n";
