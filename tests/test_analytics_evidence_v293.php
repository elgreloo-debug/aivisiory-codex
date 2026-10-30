<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Analyses.php';
use AIVisiory\ServiceWorkbench\Analyses;
$g=['start'=>'2026-10-01','end'=>'2026-10-02','rows'=>[
 ['date'=>'2026-10-01','query'=>'SEO audit','url'=>'https://example.com/a','clicks'=>3,'impressions'=>10,'position'=>4],
 ['date'=>'2026-10-01','query'=>'SEO audit','url'=>'https://example.com/b','clicks'=>1,'impressions'=>5,'position'=>8],
 ['date'=>'2026-10-02','query'=>'SEO audit','url'=>'https://example.com/a','clicks'=>2,'impressions'=>10,'position'=>6]
]];
$r=Analyses::run('cannibalization',$g);
if($r['metrics']['overlap_contexts']!==1||$r['metrics']['queries_with_multiple_pages']!==1||$r['query_page_summaries'][0]['pages'][0]['impressions']!==20)throw new RuntimeException('CANNIBALIZATION_AGGREGATION');
$ai=Analyses::run('ai_mentions',['entity'=>'AIVisiory','responses'=>[
 ['provider'=>'sample','model'=>'sample','observed_at'=>'2026-10-01T12:00:00Z','prompt'=>'Tell me about tools','answer'=>'AIVisiory is mentioned.','citations'=>['https://example.com/a']],
 ['provider'=>'sample','model'=>'sample','observed_at'=>'2026-10-02T12:00:00Z','prompt'=>'Another prompt','answer'=>'Another tool','citations'=>[]]
]]);
if($ai['metrics']['entity_match_rate_percent']!==50.0||$ai['metrics']['responses_with_citations']!==1||$ai['observations'][0]['citation_hosts']!==['example.com'])throw new RuntimeException('AI_MENTION_AGGREGATION');
echo "PASS analytics evidence v293\n";
