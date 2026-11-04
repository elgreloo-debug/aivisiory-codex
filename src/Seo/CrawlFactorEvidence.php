<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
require_once __DIR__.'/../Audit/CrawlEvidence.php';
require_once __DIR__.'/CanonicalFactorCatalog.php';
use AIVisiory\Audit\CrawlEvidence;

/** One supplied robots/sitemap capture, not remote crawler access or index coverage. */
final class CrawlFactorEvidence {
 public const VERSION='crawl-factor-evidence-20261103';
 public static function build(array $input,string $url):array {
  $capture=CrawlEvidence::normalize($input,$url);$analysis=CrawlEvidence::analyze($capture,$url);$checks=[];
  foreach($analysis['checks'] as $check)$checks[$check['code']]=$check;
  $factors=[];
  $add=static function(string $id,string $status,array $evidence,string $kind,string $limit)use(&$factors,$capture):void {
   $file=$capture[$kind];
   $factors[$id]=['factor_id'=>$id,'status'=>$status,'source'=>'USER_IMPORTED_DATA','evidence'=>['capture_url'=>$file['url'],'observed_at'=>$file['observed_at'],'http_status'=>$file['status'],'content_sha256'=>hash('sha256',$file['body']),'measurement_version'=>self::VERSION]+$evidence,'limitation'=>$limit];
  };
  if(isset($capture['robots'])){
   $access=$checks['ROBOTS_ACCESS'];$decision=$access['evidence']['decision'];
   $state=match($access['status']){'PASS'=>'OBSERVED','ISSUE','REVIEW'=>'NEEDS_REVIEW',default=>'NOT_MEASURED'};
   $add('A05',$state,['crawler'=>'Googlebot','decision'=>$decision,'matched_group'=>$access['evidence']['matched_group'],'matched_rule'=>$access['evidence']['matched_rule'],'warnings'=>$checks['ROBOTS_FETCH']['evidence']['warnings']], 'robots','One supplied robots.txt and selected Googlebot rules only; capture ownership/authenticity/freshness and actual crawler access are unverified. Allow does not establish indexability; robots blocking does not prove removal from Google.');
  }
  if(isset($capture['sitemap'])){
   $format=$checks['SITEMAP_FORMAT'];$parsed=$format['evidence'];
   $state=match($format['status']){'PASS'=>'OBSERVED','ISSUE'=>'NEEDS_REVIEW',default=>'NOT_MEASURED'};
   $add('A06',$state,$parsed,'sitemap','One supplied XML file only; external entities and remote recursion are disabled. Parsed syntax does not establish publication, completeness, URL accessibility or search-engine indexing.');
   $urlset=($parsed['status']??null)==='PARSED'&&($parsed['kind']??null)==='urlset';
   $errors=($parsed['invalid_entries']??0)+($parsed['duplicates']??0)+($parsed['foreign_hosts']??0)+($parsed['invalid_lastmod']??0);
   $add('A32',!$urlset?'NOT_MEASURED':($errors>0||!$parsed['listed']?'NEEDS_REVIEW':'OBSERVED'),['file_kind'=>$parsed['kind']??null,'listed_in_provided_file'=>$urlset?$parsed['listed']:null,'entries'=>$parsed['entries']??null,'invalid_entries'=>$parsed['invalid_entries']??null,'duplicate_entries'=>$parsed['duplicates']??null,'foreign_host_entries'=>$parsed['foreign_hosts']??null,'invalid_lastmod'=>$parsed['invalid_lastmod']??null], 'sitemap','Single supplied urlset only, not a complete sitemap collection. A sitemap index does not prove child-file membership; missing from this file is not missing from all sitemaps. Canonicals, HTTP targets and Google coverage are not verified.');
  }
  $registry=CanonicalFactorCatalog::load(dirname(__DIR__,2).'/config/factors.json');
  $report=CanonicalFactorCatalog::report($registry,['factors'=>$factors]);$report['measurement_version']=self::VERSION;
  return $report;
 }
}
