<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
require_once __DIR__.'/ProjectTextSnapshotRepository.php';
require_once __DIR__.'/CrossPageFactorIntegration.php';
require_once dirname(__DIR__).'/Services/LocalCannibalizationEvaluator.php';
require_once dirname(__DIR__).'/Services/LocalContentGapEvaluator.php';
use AIVisiory\Services\LocalCannibalizationEvaluator;
use AIVisiory\Services\LocalContentGapEvaluator;
/** Trusted orchestration: all target pages are resolved from authorized project snapshots,
  * never from caller-provided URLs. Keyword lists are explicitly user supplied. */
final class ProjectScopedKeywordReport {
 public static function attach(\PDO $db,array $report,int $tenant,int $project,int $user,int $targetId,array $otherIds,array $keywordsById,array $competitors=[]):array {
  if(!array_is_list($otherIds)||count($otherIds)<1||count($otherIds)>25)throw new \InvalidArgumentException('INVALID_PAGE_SELECTION');
  $ids=array_merge([$targetId],$otherIds);
  if(count($keywordsById)!==count($ids))throw new \InvalidArgumentException('KEYWORD_PAGE_COUNT_MISMATCH');
  foreach($ids as $id){if(!is_int($id)||!array_key_exists($id,$keywordsById)||!is_array($keywordsById[$id]))throw new \InvalidArgumentException('INVALID_KEYWORD_PAGE_MAPPING');}
  $data=ProjectTextSnapshotRepository::load($db,$tenant,$project,$user,$targetId,$otherIds);
  if(($report['url']??null)!==$data['target']['url'])throw new \DomainException('TARGET_URL_MISMATCH');
  $pages=[];
  foreach(array_merge([$data['target']],$data['comparisons']) as $i=>$snapshot)$pages[]=['url'=>$snapshot['url'],'keywords'=>$keywordsById[$ids[$i]]];
  $can=LocalCannibalizationEvaluator::evaluate($pages);
  $gap=$competitors!==[]?LocalContentGapEvaluator::evaluate($data['target']['url'],$keywordsById[$targetId],$competitors):null;
  $result=CrossPageFactorIntegration::attach($report,$can,$gap);
  $result['keyword_comparison_scope']=['scope'=>'SQL_VERIFIED_PROJECT_SNAPSHOTS','page_count'=>count($pages),'keywords_source'=>'USER_SUPPLIED','search_performance_verified'=>false];
  return $result;
 }
}
