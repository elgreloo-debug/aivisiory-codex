<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/src/Seo/ProjectTextSnapshotRepository.php';
use AIVisiory\Seo\ProjectTextSnapshotRepository;
try{ProjectTextSnapshotRepository::load((new ReflectionClass(PDO::class))->newInstanceWithoutConstructor(),1,1,1,1,[1]);throw new Exception('Expected rejection');}catch(InvalidArgumentException $e){if($e->getMessage()!=='DUPLICATE_OR_INVALID_URL_ID')throw $e;}
$source=file_get_contents(dirname(__DIR__).'/src/Seo/ProjectTextSnapshotRepository.php');
foreach(['tenant_memberships','project_memberships','revoked_at IS NULL','pu.tenant_id=?','pu.project_id=?','SNAPSHOT_NOT_FOUND_OR_FORBIDDEN'] as $term){if(!str_contains($source,$term))throw new Exception('Missing guard '.$term);}
echo "PASS: scope validation and SQL contract; real MySQL integration pending\n";
