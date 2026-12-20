<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/src/Seo/ProjectLinkSnapshotRepository.php';
require_once dirname(__DIR__).'/src/Seo/TrustedInternalLinks.php';
require_once dirname(__DIR__).'/src/Seo/ProjectGraphFactorIntegration.php';
use AIVisiory\Seo\ProjectLinkSnapshotRepository as R;
function ck397(bool $ok):void{if(!$ok)throw new RuntimeException('ASSERTION_FAILED');}

$ref=new ReflectionMethod(R::class,'graph');ck397($ref->isPublic());
$src=file_get_contents(dirname(__DIR__).'/src/Seo/ProjectLinkSnapshotRepository.php');ck397(str_contains($src,'tm.revoked_at IS NULL')&&str_contains($src,'pm.revoked_at IS NULL')&&str_contains($src,'pu.project_id=?')&&str_contains($src,'LINK_SNAPSHOT_NOT_FOUND_OR_FORBIDDEN'));
$endpoint=file_get_contents(dirname(__DIR__).'/public/project_seo_comparison.php');ck397(str_contains($endpoint,'Security::requireCsrf')&&str_contains($endpoint,'ProjectRepository::activeProject')&&str_contains($endpoint,'ProjectScopedKeywordReport::attach')&&str_contains($endpoint,'ProjectGraphFactorIntegration::attach')&&str_contains($endpoint,'ProjectComparisonReportStore::save'));
$readEndpoint=file_get_contents(dirname(__DIR__).'/public/project_seo_comparison_report.php');$rules=file_get_contents(dirname(__DIR__).'/.htaccess');ck397(str_contains($readEndpoint,'ProjectComparisonReportStore::get')&&str_contains($readEndpoint,'Security::requireIdentity')&&str_contains($rules,'RewriteRule ^project\-seo\-comparison\-report/?$ public/project_seo_comparison_report.php [END,NC]'));
echo "PASS link ACL static and HTTP route contract\n";
