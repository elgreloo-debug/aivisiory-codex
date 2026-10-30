<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/src/Seo/ProjectTextSnapshotRepository.php';
require_once dirname(__DIR__).'/src/Services/OfflineServiceGateway.php';
use AIVisiory\Seo\ProjectTextSnapshotRepository;
use AIVisiory\Services\OfflineServiceGateway;
function expectReject(callable $f):void {try{$f();throw new Exception('Expected rejection');}catch(InvalidArgumentException|DomainException $e){}}
$db=(new ReflectionClass(PDO::class))->newInstanceWithoutConstructor();
expectReject(fn()=>ProjectTextSnapshotRepository::storeAnalyzedText($db,1,1,1,1,['source'=>'MOCK_FIXTURE','url'=>'https://a.test','canonical_factor_report'=>['factors'=>[]]],'text'));
expectReject(fn()=>ProjectTextSnapshotRepository::storeAnalyzedText($db,1,1,1,1,['source'=>'LIVE_HTML','url'=>'https://a.test','canonical_factor_report'=>['factors'=>[]]],''));
$source=file_get_contents(dirname(__DIR__).'/src/Seo/ProjectTextSnapshotRepository.php');
foreach(['INSERT INTO seo_page_text_snapshots','tenant_memberships','project_memberships','pu.url=?','revoked_at IS NULL'] as $term)if(!str_contains($source,$term))throw new Exception('Missing write guard: '.$term);
$gateway=new OfflineServiceGateway(dirname(__DIR__).'/config/services.json');
$r=$gateway->evaluateCannibalization([['url'=>'https://example.org/a','keywords'=>['SEO audit','unique']],['url'=>'https://example.org/b','keywords'=>['seo audit','another']]]);
if($r['result']['overlap_count']!==1||$r['result']['overlaps'][0]['page_count']!==2||$r['billable']!==false)throw new Exception('Overlap wrong');
expectReject(fn()=>$gateway->evaluateCannibalization([['url'=>'https://example.org/a','keywords'=>['a']],['url'=>'https://example.org/a','keywords'=>['b']]]));
echo "PASS: trusted snapshot write guards and offline keyword-overlap evaluator; MySQL not tested\n";
