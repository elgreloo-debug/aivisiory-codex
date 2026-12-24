<?php
declare(strict_types=1);

use AIVisiory\ServiceWorkbench\{Executor,ServiceInputProtocol,View};

require_once __DIR__.'/../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/support/ServiceCases32.php';

// Exercise the same supplied-data processor as Store, never the mock response gateway.
$cases=cases32();
$ids=array_column(json_decode(file_get_contents(__DIR__.'/../config/services.json'),true,512,JSON_THROW_ON_ERROR),'id');
if(count(array_unique($ids))!==35 || count($ids)!==35)throw new RuntimeException('Invalid launch registry');

function changeInput(string $name,array &$d,array &$ctx):array
{
    [$id,$mode]=explode('/',$name);
    switch($mode){
        case 'html':
            if($id==='mobile'){
                $d['html']=str_replace('name="viewport"','name="other"',$d['html']);
                return ['metrics.issues',0,1];
            }
            $d['query']='engine';
            return ['metrics.title_coverage_percent',100,0];
        case 'site_graph':
            array_pop($d['site_graph']['edges']);
            return ['metrics.unique_edges',2,1];
        case 'url_inventory':
            array_pop($d['url_inventory']['records']);
            return ['metrics.observed_duplicate_occurrences',2,1];
        case 'lab':
            $d['lighthouse_performance']=0.45;
            return ['metrics.lighthouse_performance',0.8,0.45];
        case 'topic':
            // Only a checklist, never invent demand.
            $d['topic']='brake discs';
            return ['detail.topic','brake parts','brake discs'];
        case 'schedule':
            $d['rules'][]=array_replace($d['rules'][0],['id'=>'other','threshold'=>30]);
            return ['metrics.configured_rules',1,2];
        case 'native_envelope':
            if($id==='gsc'){
                $d['response']['rows'][0]['clicks']=0;
                return ['metrics.clicks',2,0];
            }
            $d['response']['rows'][0]['metricValues'][0]['value']='80';
            return ['metrics.sessions',100,80];
        case 'numeric':
            $d['pages'][0]['keywords'][]='07';
            return ['metrics.missing_terms',4,3];
        case 'content_daily':
        case 'base':
            break;
        default: throw new RuntimeException("Missing mode $name");
    }
    switch($id){
        case 'seo_copilot':
            $ctx['report']['result']['recommendations']=[];
            return ['metrics.referenced_actions',3,0];
        case 'revenue_attribution':
            $d['orders'][0]['revenue_cents']=111;
            return ['metrics.revenue_cents',101,111];
        case 'cannibalization':
            array_pop($d['rows']);
            return ['metrics.overlap_contexts',1,0];
        case 'page_seo': case 'fix_verification': case 'metadata':
            $d['html']=str_replace('<title>Page title</title>','',$d['html']);
            return $id==='metadata'?['metrics.issues',1,2]:['metrics.issues',3,4];
        case 'geo_readiness': case 'content':
            $d['html']=str_replace('<h1>Page</h1>','',$d['html']);
            return $id==='content'?['metrics.issues',1,2]:['metrics.issues',0,1];
        case 'technical_seo': case 'indexability': case 'robots_sitemap':
            $d['html']=str_replace('</head>','<meta name="robots" content="noindex"></head>',$d['html']);
            return ['metrics.issues',0,1];
        case 'schema':
            $d['html']=str_replace('</head>','<script type="application/ld+json">{</script></head>',$d['html']);
            return ['metrics.issues',0,1];
        case 'images':
            $d['html']=str_replace('<img src="x">','',$d['html']);
            return ['metrics.elements_to_review',1,0];
        case 'internal_links':
            $d['html']=str_replace('>Details<','><',$d['html']);
            return ['metrics.elements_to_review',0,1];
        case 'broken_links':
            $d['link_responses'][0]['status']=200;
            return ['metrics.broken_observations',1,0];
        case 'keyword_research': case 'keyword_recommendations':
            array_pop($d['rows']);
            return ['metrics.keywords',2,1];
        case 'gsc_queries': case 'gsc':
            ++$d['rows'][0]['clicks'];
            return ['metrics.clicks',3,4];
        case 'ga4':
            $d['rows'][0]['sessions']+=25;
            return ['metrics.sessions',100,125];
        case 'rank_tracking':
            $d['rows'][]=['url'=>'https://example.org/other','position'=>10];
            return ['metrics.ranked_urls',1,2];
        case 'content_gaps': case 'competitor_analysis':
            $d['pages'][0]['keywords'][]='brake pads';
            return ['metrics.missing_terms',1,0];
        case 'ai_page_analysis': case 'search_intent':
            $d['suggestions'][]=['problem'=>'Missing heading','suggested_content'=>'Add a heading','fact_ids'=>['f1']];
            return ['metrics.reviewable_suggestions',1,2];
        case 'ai_mentions':
            $d['responses'][0]['answer']='Only a competitor was mentioned.';
            return ['metrics.entity_matches',1,0];
        case 'pagespeed':
            $d['lcp_ms']=[1100,1200,1300,1400];
            return ['metrics.lcp_ms',4500,1300];
        case 'mobile':
            $d['content_width']=375;
            return ['metrics.horizontal_overflow',true,false];
        case 'backlinks':
            $d['rows'][0]['nofollow']=true;
            return ['metrics.follow_links',1,0];
        case 'ctr_opportunities':
            $d['gsc_metrics'][0]['clicks']=500;
            return ['metrics.opportunities',1,0];
        case 'ranking_opportunities':
            $d['gsc_metrics'][0]['position']=1;
            return ['metrics.opportunities',1,0];
        case 'conversion_opportunities':
            $d['ga4']['conversions']=5;
            return ['metrics.ga4_conversions',0.0,5.0];
        case 'decline_detection':
            $d['history'][1]['value']=105;
            return ['metrics.alerts',1,0];
        case 'growth_opportunities':
            $d['keywords'][]='brake pads';
            return ['metrics.keyword_count',2,3];
        case 'action_plan':
            $d['findings'][]=['code'=>'MISSING_TITLE','severity'=>'high'];
            return ['metrics.actions_count',1,2];
        case 'post_fix_impact':
            $d['gsc']['clicks']=5;
            return ['metrics.gsc.clicks.absolute_change',10.0,-5.0];
        case 'history':
            $ctx['records'][]=['id'=>2,'service_id'=>'metadata'];
            return ['metrics.records',1,2];
        case 'monitoring':
            $d['readings']['clicks']=20;
            return ['metrics.alerts',1,0];
        case 'reports':
            $d['report_id']=$ctx['report']['id']=2;
            return ['detail.report.id',1,2];
        default: throw new RuntimeException("Missing alternative for $id");
    }
}

foreach(['ru','en','ua'] as $lang){
    $base=['url'=>'https://example.org/page','records'=>[['id'=>1,'service_id'=>'page_seo']]];
    $base['report']=['id'=>1,'created_at'=>'2026-10-26 10:00:00','result'=>Executor::run('page_seo',$cases['page_seo/base'],7,$lang,$base)];
    foreach($ids as $id)if(!isset($cases[$id.'/base']))throw new RuntimeException("Missing $id");
    foreach($cases as $name=>$before){
        $id=explode('/',$name)[0];
        $after=$before;
        $context=$base;
        [$path,$first,$second]=changeInput($name,$after,$context);
        foreach([[$before,$base,$first],[$after,$context,$second]] as [$input,$ctx,$expected]){
            $r=Executor::run($id,ServiceInputProtocol::normalize($id,$input),7,$lang,$ctx);
            $value=$r;
            foreach(explode('.',$path) as $part)$value=$value[$part]??null;
            if($value!==$expected || $r['service']!==$id || $r['project_id']!==7 || $r['status']!=='PARTIAL'){
                throw new RuntimeException("$lang $name $path expected ".json_encode($expected)." got ".json_encode($value)." ".$r['status']);
            }
            $html=View::render(['id'=>3,'created_at'=>'2026-10-27 10:00:00','result'=>$r],$lang);
            if(trim(strip_tags($html))==='')throw new RuntimeException("$id empty view");
            $dom=new DOMDocument();
            if(!$dom->loadHTML('<?xml encoding="UTF-8"><html><body>'.$html.'</body></html>',LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING))throw new RuntimeException("$lang $name invalid report markup");
            $xpath=new DOMXPath($dom);
            foreach($xpath->query('//a|//summary|//button') as $control){
                if(trim($control->textContent)===''&&trim($control->getAttribute('aria-label'))==='')throw new RuntimeException("$lang $name unnamed report control");
            }
            $heading=$xpath->query('//h3')->item(0);
            $expectedTitle=\AIVisiory\ServiceWorkbench\Catalog::title($id,$lang);
            if(!$heading||!str_contains($heading->textContent,$expectedTitle))throw new RuntimeException("$lang $name missing localized report heading");
        }
        echo "PASS $lang $name $path\n";
    }
}
