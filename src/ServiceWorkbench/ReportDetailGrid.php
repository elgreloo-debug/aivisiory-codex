<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;

use AIVisiory\Ui\Grid;
require_once __DIR__.'/../Ui/Grid.php';
require_once __DIR__.'/DeclineObservations.php';
require_once __DIR__.'/MetricText.php';

/** Project access is checked by the controller and again in each scoped report query. */
final class ReportDetailGrid
{
    private const SETS=[
        'broken_links'=>'link_responses',
        'action_plan'=>'actions',
        'technical_seo'=>'duplicate_addresses',
        'decline_detection'=>'alerts',
        'revenue_attribution'=>'allocations',
        'rank_tracking'=>'observations',
        'ai_mentions'=>'observations',
        'keyword_research'=>'keywords',
        'keyword_recommendations'=>'keywords',
        'backlinks'=>'links',
        'cannibalization'=>'query_page_summaries',
        'content_gaps'=>'gap_evidence',
        'competitor_analysis'=>'gap_evidence',
        'gsc'=>'rows',
        'gsc_queries'=>'rows',
        'ga4'=>'rows',
        'ctr_opportunities'=>'opportunities',
        'ranking_opportunities'=>'opportunities',
    ];
    public const SCOPE=" JOIN projects p ON p.id=r.project_id AND p.tenant_id=r.tenant_id AND p.archived_at IS NULL
        JOIN project_memberships pm ON pm.tenant_id=r.tenant_id AND pm.project_id=r.project_id
            AND pm.user_id=r.user_id AND pm.revoked_at IS NULL
        JOIN tenant_memberships tm ON tm.tenant_id=r.tenant_id AND tm.user_id=r.user_id AND tm.revoked_at IS NULL";
    public const WHERE=" WHERE r.tenant_id=? AND r.user_id=? AND r.project_id=? AND r.id=?
        AND BINARY (r.report_json->>'$.service')=BINARY r.service_id
        AND BINARY (r.report_json->>'$.source')=BINARY r.source
        AND (r.service_id<>'gsc' OR JSON_CONTAINS_PATH(r.report_json,'one','$.detail.gsc_table')=0 OR (
            BINARY r.source='USER_IMPORTED' AND r.state='PARTIAL' AND r.url_id IS NULL
            AND BINARY (r.report_json->>'$.status')='PARTIAL'
            AND BINARY (r.report_json->>'$.scope')='SUPPLIED_DATASET'
            AND BINARY (r.report_json->>'$.billing_status')='NOT_BILLABLE'
            AND JSON_CONTAINS_PATH(r.report_json,'one','$.detail.provider_execution','$.detail.groq_import_receipt')=0
            AND BINARY (r.report_json->>'$.version')='gsc-project-export-v2'
            AND BINARY (r.report_json->>'$.detail.method')='PROJECT_DAILY_TOTALS'
            AND BINARY (r.report_json->>'$.detail.dimension')='date'
            AND BINARY (r.report_json->>'$.detail.gsc_table.version')='gsc-project-tables-v1'
            AND JSON_TYPE(r.report_json->'$.detail.rows')='ARRAY'
            AND JSON_LENGTH(r.report_json,'$.detail.rows') BETWEEN 1 AND 1000
            AND JSON_TYPE(r.report_json->'$.detail.gsc_table.sets.pages')='ARRAY'
            AND JSON_LENGTH(r.report_json,'$.detail.gsc_table.sets.pages')=r.report_json->'$.detail.projections.page.rows'
            AND JSON_TYPE(r.report_json->'$.detail.gsc_table.sets.queries')='ARRAY'
            AND JSON_LENGTH(r.report_json,'$.detail.gsc_table.sets.queries') BETWEEN 1 AND 1000))
        AND (r.service_id<>'ga4' OR JSON_CONTAINS_PATH(r.report_json,'one','$.detail.ga_table')=0 OR (
            BINARY r.source='USER_IMPORTED' AND r.state='PARTIAL' AND r.url_id IS NULL
            AND BINARY (r.report_json->>'$.status')='PARTIAL'
            AND BINARY (r.report_json->>'$.scope')='SUPPLIED_DATASET'
            AND BINARY (r.report_json->>'$.billing_status')='NOT_BILLABLE'
            AND JSON_CONTAINS_PATH(r.report_json,'one','$.detail.provider_execution','$.detail.groq_import_receipt','$.detail.rows')=0
            AND BINARY (r.report_json->>'$.detail.ga_table.version')='ga4-csv-table-v1'
            AND JSON_TYPE(r.report_json->'$.detail.ga_table.rows')='ARRAY'
            AND JSON_LENGTH(r.report_json,'$.detail.ga_table.rows') BETWEEN 1 AND 10000
            AND ((BINARY (r.report_json->>'$.detail.ga_table.kind')='titles'
            AND BINARY (r.report_json->>'$.detail.method')='PROJECT_TITLE_TOTALS'
            AND BINARY (r.report_json->>'$.version')='ga4-title-totals-v1'
            AND JSON_LENGTH(r.report_json,'$.detail.ga_table.rows')=r.report_json->'$.metrics.title_count')
            OR (BINARY (r.report_json->>'$.detail.ga_table.kind')='landing'
            AND BINARY (r.report_json->>'$.detail.method')='PROJECT_LANDING_TOTALS'
            AND BINARY (r.report_json->>'$.version')='ga4-landing-totals-v1'))))
        AND (r.service_id NOT IN ('keyword_research','keyword_recommendations','backlinks') OR (
            BINARY r.source IN ('USER_IMPORTED','USER_SUPPLIED_DATA') AND r.state='PARTIAL'
            AND BINARY (r.report_json->>'$.status')='PARTIAL'
            AND COALESCE(JSON_TYPE(r.report_json->'$.detail.provider_execution'),'NULL')='NULL'
            AND COALESCE(JSON_TYPE(r.report_json->'$.detail.groq_import_receipt'),'NULL')='NULL'
            AND IF(r.service_id='backlinks',
                ((BINARY r.source='USER_IMPORTED' AND r.url_id IS NULL
                AND BINARY (r.report_json->>'$.version')='gsc-link-sources-v1'
                AND BINARY (r.report_json->>'$.scope')='SUPPLIED_DATASET'
                AND BINARY (r.report_json->>'$.billing_status')='NOT_BILLABLE'
                AND BINARY (r.report_json->>'$.detail.method')='GSC_LINKING_PAGES'
                AND BINARY (r.report_json->>'$.detail.source_inventory.version')='gsc-source-lists-v1'
                AND JSON_TYPE(r.report_json->'$.detail.source_inventory.hosts')='ARRAY'
                AND JSON_TYPE(r.report_json->'$.detail.source_inventory.pages')='ARRAY'
                AND JSON_LENGTH(r.report_json,'$.detail.source_inventory.hosts') BETWEEN 1 AND 20000
                AND JSON_LENGTH(r.report_json,'$.detail.source_inventory.pages') BETWEEN 1 AND 20000
                AND JSON_LENGTH(r.report_json,'$.detail.source_inventory.hosts')=r.report_json->'$.metrics.source_hosts'
                AND JSON_LENGTH(r.report_json,'$.detail.source_inventory.pages')=r.report_json->'$.metrics.source_pages'
                AND JSON_CONTAINS_PATH(r.report_json,'one','$.detail.links','$.detail.target_url')=0)
                OR (COALESCE(r.report_json->>'$.version','')<>'gsc-link-sources-v1'
                AND COALESCE(r.report_json->>'$.detail.method','')<>'GSC_LINKING_PAGES'
                AND JSON_TYPE(r.report_json->'$.detail.target_url')='STRING'
                AND JSON_TYPE(r.report_json->'$.detail.observed_at')='STRING'
                AND JSON_TYPE(r.report_json->'$.detail.links')='ARRAY'
                AND JSON_TYPE(r.report_json->'$.detail.links[0].source_url')='STRING')),
                JSON_TYPE(r.report_json->'$.detail.period.start')='STRING'
                AND JSON_TYPE(r.report_json->'$.detail.period.end')='STRING'
                AND JSON_TYPE(r.report_json->'$.detail.clusters')='ARRAY'
                AND JSON_TYPE(r.report_json->'$.detail.keywords')='ARRAY'
                AND JSON_TYPE(r.report_json->'$.detail.keywords[0].keyword')='STRING')))
        AND (r.service_id<>'cannibalization' OR (
            BINARY r.source IN ('USER_IMPORTED','USER_SUPPLIED_DATA') AND r.state='PARTIAL'
            AND BINARY (r.report_json->>'$.status')='PARTIAL'
            AND COALESCE(JSON_TYPE(r.report_json->'$.detail.provider_execution'),'NULL')='NULL'
            AND COALESCE(JSON_TYPE(r.report_json->'$.detail.groq_import_receipt'),'NULL')='NULL'
            AND JSON_TYPE(r.report_json->'$.detail.period.start')='STRING'
            AND JSON_TYPE(r.report_json->'$.detail.period.end')='STRING'
            AND JSON_TYPE(r.report_json->'$.detail.query_page_summaries')='ARRAY'
            AND JSON_TYPE(r.report_json->'$.detail.query_page_summaries[0].pages[1].url')='STRING'
            AND JSON_TYPE(r.report_json->'$.detail.overlaps')='ARRAY'))
        AND (r.service_id NOT IN ('content_gaps','competitor_analysis') OR (
            BINARY r.source IN ('USER_IMPORTED','USER_SUPPLIED_DATA') AND r.state='PARTIAL'
            AND BINARY (r.report_json->>'$.status')='PARTIAL'
            AND COALESCE(JSON_TYPE(r.report_json->'$.detail.provider_execution'),'NULL')='NULL'
            AND COALESCE(JSON_TYPE(r.report_json->'$.detail.groq_import_receipt'),'NULL')='NULL'
            AND JSON_TYPE(r.report_json->'$.detail.period.start')='STRING'
            AND JSON_TYPE(r.report_json->'$.detail.period.end')='STRING'
            AND JSON_TYPE(r.report_json->'$.detail.gap_evidence')='ARRAY'
            AND JSON_TYPE(r.report_json->'$.detail.gap_evidence[0].keyword')='STRING'
            AND JSON_TYPE(r.report_json->'$.detail.pages')='OBJECT'
            AND JSON_LENGTH(r.report_json,'$.detail.pages') BETWEEN 2 AND 25
            AND NOT EXISTS (SELECT 1 FROM JSON_TABLE(r.report_json,'$.detail.pages.*'
                COLUMNS(first_term LONGTEXT PATH '$[0]')) AS lists
                WHERE lists.first_term IS NULL OR lists.first_term='')))
        AND (r.service_id<>'ai_mentions' OR (BINARY r.source='USER_IMPORTED_AI_OBSERVATIONS'
            AND COALESCE(JSON_TYPE(r.report_json->'$.detail.groq_import_receipt'),'NULL')='NULL'
            AND JSON_TYPE(r.report_json->'$.detail.observations')='ARRAY'))
        AND (r.service_id<>'broken_links' OR (BINARY r.source='USER_SUPPLIED_HTML' AND r.state='PARTIAL'
            AND BINARY (r.report_json->>'$.status')='PARTIAL'
            AND BINARY (r.report_json->>'$.detail.link_response_analysis.source')='USER_IMPORTED_DATA'
            AND COALESCE(JSON_TYPE(r.report_json->'$.detail.provider_execution'),'NULL')='NULL'
            AND COALESCE(JSON_TYPE(r.report_json->'$.detail.groq_import_receipt'),'NULL')='NULL'
            AND JSON_TYPE(r.report_json->'$.detail.broken_links')='ARRAY'
            AND JSON_TYPE(r.report_json->'$.detail.link_response_analysis.observations')='ARRAY'
            AND JSON_LENGTH(r.report_json,'$.detail.link_response_analysis.observations') BETWEEN 1 AND 200))
        AND (r.service_id<>'technical_seo' OR (
            BINARY r.source='USER_IMPORTED' AND r.state='PARTIAL'
            AND BINARY (r.report_json->>'$.status')='PARTIAL'
            AND BINARY (r.report_json->>'$.scope')='SUPPLIED_DATASET'
            AND BINARY (r.report_json->>'$.billing_status')='NOT_BILLABLE'
            AND JSON_CONTAINS_PATH(r.report_json,'one','$.detail.provider_execution','$.detail.groq_import_receipt')=0
            AND ((BINARY (r.report_json->>'$.version')='technical-inventory-rows-v1'
            AND BINARY (r.report_json->>'$.detail.scope')='SUPPLIED_URL_INVENTORY_ONLY'
            AND BINARY (r.report_json->>'$.detail.method')='url-inventory-20261106'
            AND BINARY (r.report_json->>'$.checks[0].code')='A14'
            AND JSON_TYPE(r.report_json->'$.detail.duplicate_addresses')='ARRAY'
            AND JSON_LENGTH(r.report_json,'$.detail.duplicate_addresses') BETWEEN 1 AND 2500
            AND JSON_LENGTH(r.report_json,'$.detail.duplicate_addresses')=r.report_json->'$.metrics.observed_duplicate_url_groups')
            OR (BINARY (r.report_json->>'$.version')='technical-graph-pages-v1'
            AND BINARY (r.report_json->>'$.detail.scope')='SUPPLIED_SITE_GRAPH'
            AND BINARY (r.report_json->>'$.detail.method')='site-graph-20261105'
            AND JSON_TYPE(r.report_json->'$.detail.graph_pages')='ARRAY'
            AND JSON_LENGTH(r.report_json,'$.detail.graph_pages') BETWEEN 1 AND 5000
            AND JSON_LENGTH(r.report_json,'$.detail.graph_pages')=r.report_json->'$.metrics.provided_pages'
            AND JSON_LENGTH(r.report_json,'$.detail.site_graph_factor_observations.E10.evidence.link_distribution')=r.report_json->'$.metrics.provided_pages'))))
        AND (r.service_id<>'action_plan' OR (
            BINARY r.source IN ('USER_IMPORTED','USER_SUPPLIED_DATA') AND r.state='PARTIAL'
            AND BINARY (r.report_json->>'$.status')='PARTIAL'
            AND BINARY (r.report_json->>'$.scope')='SUPPLIED_DATASET'
            AND BINARY (r.report_json->>'$.version') IN ('action-plan-rules-v3','action-plan-priority-v2','service-workbench-20261105-html')
            AND BINARY (r.report_json->>'$.detail.method_version')='local-data-series-20261104'
            AND JSON_CONTAINS_PATH(r.report_json,'one','$.detail.provider_execution','$.detail.groq_import_receipt')=0
            AND JSON_TYPE(r.report_json->'$.detail.actions')='ARRAY'
            AND JSON_LENGTH(r.report_json,'$.detail.actions') BETWEEN 1 AND 500
            AND JSON_LENGTH(r.report_json,'$.detail.actions')=JSON_LENGTH(r.report_json,'$.recommendations')
            AND JSON_LENGTH(r.report_json,'$.detail.actions')=JSON_LENGTH(r.report_json,'$.checks')))
        AND (r.service_id NOT IN ('ctr_opportunities','ranking_opportunities')
            OR (JSON_TYPE(r.report_json->'$.detail.opportunities')='ARRAY'
                AND COALESCE(CAST(r.report_json->'$.detail.data_quality.recommendations_suppressed' AS CHAR),'false')='false'))";

    public static function rowKey(string $service):?string
    {
        return self::SETS[$service]??null;
    }

    public static function eligible(?array $saved):bool
    {
        $key=self::rowKey($saved['service_id']??'');
        $grid=$saved['detail_grid']??null;
        if(in_array($grid['key']??null,['ga_table','gsc_table','source_inventory'],true)){
            $r=$saved['result']??[];
            $d=$r['detail']??[];
            $n=$grid['count']??null;
            if(!is_int($n)||$n<1||isset($saved['url_id'])||($saved['state']??'')!=='PARTIAL'
                ||($r['status']??'')!=='PARTIAL'||($r['service']??null)!==($saved['service_id']??'')
                ||($r['source']??'')!=='USER_IMPORTED'||($r['scope']??'')!=='SUPPLIED_DATASET'
                ||($r['billing_status']??'')!=='NOT_BILLABLE'||isset($d['provider_execution'])||isset($d['groq_import_receipt']))return false;
            if($grid['key']==='gsc_table')return $r['service']==='gsc'&&$n<=1000&&($r['version']??null)==='gsc-project-export-v2'
                &&($d['method']??null)==='PROJECT_DAILY_TOTALS'&&($d['dimension']??null)==='date'
                &&($d['projections']['page']['rows']??0)===$n;
            if($grid['key']==='source_inventory')return $key==='links'&&$n<=20000
                &&($r['version']??'')==='gsc-link-sources-v1'&&($d['method']??'')==='GSC_LINKING_PAGES'
                &&($r['metrics']['source_pages']??null)===$n&&($r['metrics']['source_hosts']??null)===($grid['hosts_count']??0);
            return $r['service']==='ga4'&&$n<=10000&&match([$r['version']??null,$d['method']??null]){
                ['ga4-title-totals-v1','PROJECT_TITLE_TOTALS']=>($r['metrics']['title_count']??null)===$n,
                ['ga4-landing-totals-v1','PROJECT_LANDING_TOTALS']=>isset($r['metrics']['sessions']),
                default=>false
            };
        }
        if(($saved['service_id']??null)==='gsc'&&isset($saved['result']['detail']['gsc_table'])){
            require_once __DIR__.'/../Google/GscTable.php';
            return ($saved['state']??'PARTIAL')==='PARTIAL'&&!isset($saved['url_id'])
                &&\AIVisiory\Google\GscTable::eligible($saved['result']);
        }
        if(($saved['service_id']??null)==='ga4'&&isset($saved['result']['detail']['ga_table'])){
            require_once __DIR__.'/../Google/GaTable.php';
            return ($saved['state']??'PARTIAL')==='PARTIAL'&&!isset($saved['url_id'])
                &&\AIVisiory\Google\GaTable::eligible($saved['result']);
        }
        if($key==='links'&&isset($saved['result']['detail']['source_inventory'])){
            require_once __DIR__.'/../Google/LinkInventory.php';
            return ($saved['state']??'PARTIAL')==='PARTIAL'&&!isset($saved['url_id'])
                &&\AIVisiory\Google\LinkInventory::eligible($saved['result']);
        }
        if($key==='duplicate_addresses'){
            if(isset($saved['result']['detail']['graph_pages'])){
                require_once __DIR__.'/GraphPages.php';
                return GraphPages::eligible($saved['result']);
            }
            require_once __DIR__.'/InventoryGrid.php';
            return InventoryGrid::eligible($saved['result']??[]);
        }
        if($key==='actions'){
            require_once __DIR__.'/ActionPlanRows.php';
            return ActionPlanRows::eligible($saved['result']??[]);
        }
        if($key==='link_responses'){
            require_once __DIR__.'/LinkResponseGrid.php';
            return LinkResponseGrid::eligible($saved);
        }
        $detail=$saved['result']['detail']??[];
        if(in_array($key,['keywords','links','gap_evidence','query_page_summaries'],true)){
            // Other branches (heading phrases, topic suggestions, GSC source inventories)
            // are not observations of imported keywords or source-target pairs.
            $result=$saved['result']??[];
            if(($result['service']??null)!==$saved['service_id']||($result['status']??null)!=='PARTIAL'
                ||($saved['state']??'PARTIAL')!=='PARTIAL'
                ||!in_array($result['source']??null,['USER_IMPORTED','USER_SUPPLIED_DATA'],true)
                ||isset($detail['provider_execution'])||isset($detail['groq_import_receipt'])
                ||!is_array($detail[$key]??null)||!array_is_list($detail[$key]))return false;
            if($key==='query_page_summaries'){
                return is_string($detail['period']['start']??null)&&is_string($detail['period']['end']??null)
                    &&is_string($detail[$key][0]['pages'][1]['url']??null)
                    &&is_array($detail['overlaps']??null)&&array_is_list($detail['overlaps']);
            }
            if($key==='gap_evidence'){
                if(!is_string($detail['period']['start']??null)||!is_string($detail['period']['end']??null)
                    ||!is_string($detail[$key][0]['keyword']??null)||!is_array($detail['pages']??null)
                    ||array_is_list($detail['pages'])||count($detail['pages'])<2||count($detail['pages'])>25)return false;
                foreach($detail['pages'] as $list){
                    if(!is_array($list)||!array_is_list($list)||!is_string($list[0]??null)||$list[0]==='')return false;
                }
                return true;
            }
            if($key==='links')return ($result['version']??null)!=='gsc-link-sources-v1'
                &&($detail['method']??null)!=='GSC_LINKING_PAGES'
                &&is_string($detail['target_url']??null)&&is_string($detail['observed_at']??null)
                &&is_string($detail['links'][0]['source_url']??null);
            return is_string($detail['period']['start']??null)&&is_string($detail['period']['end']??null)
                &&is_array($detail['clusters']??null)&&array_is_list($detail['clusters'])
                &&is_string($detail['keywords'][0]['keyword']??null);
        }
        if(($saved['service_id']??null)==='ai_mentions'&&(($saved['result']['source']??null)!=='USER_IMPORTED_AI_OBSERVATIONS'
            ||isset($detail['groq_import_receipt'])||!is_array($detail[$key]??null)||!array_is_list($detail[$key])))return false;
        if($key==='opportunities'&&(($detail['data_quality']['recommendations_suppressed']??false)!==false
            ||!is_array($detail[$key]??null)||!array_is_list($detail[$key])))return false;
        return $key!==null&&!empty($detail[$key]);
    }

    private static function escape(mixed $value):string
    {
        return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    }

    public static function importedLink(mixed $value):string
    {
        // Recheck older records. Normalization can add a slash before a 2048-byte URL's query.
        try{
            if(is_string($value)&&strlen($value)===2049)$value=preg_replace('~^(https?://[^/?]+)/(?=\?|$)~','$1',$value);
            $url=self::escape(Input::url($value));
            return '<a rel="nofollow noopener noreferrer" href="'.$url.'">'.$url.'</a>';
        }catch(\InvalidArgumentException){
            return '—';
        }
    }

    private static function citationList(mixed $urls):string
    {
        if(!is_array($urls)||!array_is_list($urls))return '—';
        if(!$urls)return '0';
        $items='';
        foreach($urls as $value)$items.='<li>'.self::importedLink($value).'</li>';
        return '<details class="ai-citations"><summary>'.count($urls).' URL</summary><ul>'.$items.'</ul></details>';
    }

    public static function render(\PDO $db,int $tenant,int $user,int $project,int $id,string $lang,array $input):string
    {
        if(min($tenant,$user,$project,$id)<1)throw new \InvalidArgumentException('INVALID_REPORT');
        $scope=[$tenant,$user,$project,$id];
        $meta=$db->prepare("SELECT r.service_id,r.report_json->>'$.detail.currency' AS currency,
            r.report_json->>'$.detail.scope' AS data_scope,
            r.report_json->>'$.detail.method' AS detail_method,
            r.report_json->>'$.detail.ga_table.kind' AS ga_kind,
            IF(r.service_id='gsc' AND JSON_CONTAINS_PATH(r.report_json,'one','$.detail.gsc_table'),
                JSON_OBJECT('days',JSON_LENGTH(r.report_json,'$.detail.rows'),
                    'pages',JSON_LENGTH(r.report_json,'$.detail.gsc_table.sets.pages'),
                    'queries',JSON_LENGTH(r.report_json,'$.detail.gsc_table.sets.queries'),
                    'countries',JSON_LENGTH(r.report_json,'$.detail.gsc_table.sets.countries'),
                    'devices',JSON_LENGTH(r.report_json,'$.detail.gsc_table.sets.devices'),
                    'appearance',JSON_LENGTH(r.report_json,'$.detail.gsc_table.sets.appearance')),NULL) AS search_sets,
            JSON_TYPE(r.report_json->'$.metrics.equal_hash_groups')='INTEGER' AS hash_coverage,
            IF(r.service_id='decline_detection',JSON_LENGTH(r.report_json,'$.detail.alerts')>20
                AND r.report_json->>'$.detail.data_quality.recommendations_suppressed'='false'
                AND JSON_LENGTH(r.report_json,'$.detail.alerts')=JSON_LENGTH(r.report_json,'$.recommendations'),0) AS decline_advice,
            r.report_json->>'$.detail.model' AS model,r.report_json->>'$.detail.source_label' AS source_label,
            r.report_json->>'$.detail.dimension' AS dimension_name,
            r.report_json->>'$.detail.entity' AS entity_name,
            r.report_json->>'$.detail.period.start' AS period_start,r.report_json->>'$.detail.period.end' AS period_end,
            r.report_json->>'$.detail.observed_at' AS observed_at,
            IF(r.service_id='cannibalization',JSON_LENGTH(r.report_json,'$.detail.overlaps'),0) AS overlap_groups,
            IF(r.service_id='cannibalization',r.report_json->>'$.metric_provenance.overlap_contexts.sample_scope.source_context.complete',NULL) AS overlap_complete,
            JSON_CONTAINS_PATH(r.report_json,'one','$.detail.rows[0].url') AS has_url,
            JSON_CONTAINS_PATH(r.report_json,'one','$.detail.opportunities[*].date') AS segment_date,
            JSON_CONTAINS_PATH(r.report_json,'one','$.detail.opportunities[*].url') AS segment_url,
            JSON_CONTAINS_PATH(r.report_json,'one','$.detail.opportunities[*].device') AS segment_device,
            JSON_CONTAINS_PATH(r.report_json,'one','$.detail.opportunities[*].country') AS segment_country
            FROM service_runs r".self::SCOPE.self::WHERE.' LIMIT 1');
        $meta->execute($scope);
        $record=$meta->fetch(\PDO::FETCH_ASSOC);
        $service=$record['service_id']??'';
        if(!isset(self::SETS[$service]))throw new \RuntimeException('LOCAL_REPORT_NOT_FOUND');
        if((isset($input['detail_set'])||isset($input['detail_mode']))&&!isset($record['search_sets']))throw new \InvalidArgumentException('INVALID_REQUEST');
        if($service==='backlinks'&&($record['detail_method']??null)==='GSC_LINKING_PAGES'){
            if(isset($input['overlap_fragment'])||isset($input['detail_fragment'],$input['hosts_fragment']))
                throw new \InvalidArgumentException('INVALID_REQUEST');
            require_once __DIR__.'/LinkInventoryGrid.php';
            return LinkInventoryGrid::render($db,$scope,$lang,$input);
        }
        if(isset($input['hosts_fragment']))throw new \InvalidArgumentException('INVALID_REQUEST');
        if($service==='cannibalization'){
            require_once __DIR__.'/OverlapGrid.php';
            return OverlapGrid::render($db,$scope,$lang,$input,$record);
        }
        if(isset($input['overlap_fragment']))throw new \InvalidArgumentException('INVALID_REQUEST');
        if($service==='gsc'&&isset($record['search_sets'])){
            require_once __DIR__.'/GscTableGrid.php';
            return GscTableGrid::render($db,$scope,$lang,$input,json_decode($record['search_sets'],true,4,JSON_THROW_ON_ERROR));
        }
        if($service==='ga4'&&isset($record['ga_kind'])){
            require_once __DIR__.'/GaTableGrid.php';
            return GaTableGrid::render($db,$scope,$lang,$input,$record['ga_kind']==='landing');
        }
        if($service==='technical_seo'){
            if($record['data_scope']==='SUPPLIED_SITE_GRAPH'){
                require_once __DIR__.'/GraphGrid.php';
                return GraphGrid::render($db,$scope,$lang,$input,(bool)$record['hash_coverage']);
            }
            require_once __DIR__.'/InventoryGrid.php';
            return InventoryGrid::render($db,$scope,$lang,$input);
        }
        if($service==='broken_links'){
            require_once __DIR__.'/LinkResponseGrid.php';
            return LinkResponseGrid::render($db,$scope,$lang,$input);
        }
        $tr=static fn($ru,$uk,$en)=>match($lang){'ru'=>$ru,'uk','ua'=>$uk,default=>$en};
        $e=self::escape(...);
        $before=$after=$unit='';
        $devices=['mobile'=>$tr('Телефон','Телефон','Phone'),'desktop'=>$tr('Компьютер',"Комп’ютер",'Desktop'),
            'tablet'=>$tr('Планшет','Планшет','Tablet'),'all'=>$tr('Все','Усі','All')];
        $decimal=$tr(',',',','.');
        $money=$service==='ga4'&&MetricText::displayCents($record['currency']??null);
        $opportunities=self::SETS[$service]==='opportunities';
        $plan=$service==='action_plan';
        $declines=$service==='decline_detection';
        $datedAdvice=$declines&&!empty($record['decline_advice']);
        $mentions=$service==='ai_mentions';
        $keywords=self::SETS[$service]==='keywords';
        $backlinks=$service==='backlinks';
        $choices=[];
        $gaps=self::SETS[$service]==='gap_evidence';
        if($mentions||$keywords||$backlinks||$gaps)require_once __DIR__.'/Input.php';
        if($plan){
            $class='service-evidence';
            $caption=$tr('Задачи по приоритету','Завдання за пріоритетом','Tasks by priority');
            require_once __DIR__.'/RecommendationPolicy.php';
            $titles=RecommendationPolicy::planLabels($lang);
            $columns=['finding_code'=>$tr('Замечание','Зауваження','Finding'),
                'priority'=>$tr('Приоритет','Пріоритет','Priority'),
                'severity'=>$tr('Важность','Важливість','Severity'),
                'source_index'=>$tr('Строка данных','Рядок даних','Input row')];
            $choices['severity']=['critical'=>$tr('Критическая','Критична','Critical'),
                'high'=>$tr('Высокая','Висока','High'),'medium'=>$tr('Средняя','Середня','Medium'),
                'low'=>$tr('Низкая','Низька','Low')];
            $unknown='—';
            $numeric=['source_index'];
            $before='<h4>'.$e($caption).'</h4><p>'.$e($tr(
                'Начните с P0. Номер строки соответствует порядку замечаний при загрузке.',
                'Почніть із P0. Номер рядка відповідає порядку зауважень під час завантаження.',
                'Start with P0. Row numbers follow the order of the imported findings.'
            )).'</p>';
        }elseif($gaps){
            $class='service-evidence';
            $caption=$tr('Пропущенные фразы','Пропущені фрази','Missing phrases');
            $columns=['keyword'=>$tr('Фраза','Фраза','Phrase'),
                'competitor_pages'=>$tr('Страниц конкурентов','Сторінок конкурентів','Competitor pages'),
                'competitor_coverage_percent'=>$tr('Доля страниц','Частка сторінок','Share of pages'),
                'evidence_urls'=>$tr('Адреса страниц','Адреси сторінок','Page URLs')];
            $numeric=['competitor_pages','competitor_coverage_percent'];
            $guide=$tr(
                'Эти фразы есть в списках конкурентов и отсутствуют в вашем списке. Доля показывает, на скольких страницах конкурентов встречается фраза. Проверьте, подходит ли она вашей странице. Спрос не измерялся.',
                'Ці фрази є у списках конкурентів і відсутні у вашому списку. Частка показує, на скількох сторінках конкурентів трапляється фраза. Перевірте, чи підходить вона вашій сторінці. Попит не вимірювався.',
                'These phrases occur in competitors’ lists and are missing from yours. The share shows how many competitor pages include the phrase. Check whether it fits your page. Search demand was not measured.'
            );
            $before='<h4>'.$e($caption).'</h4><p>'.$e($record['period_start']).' – '.$e($record['period_end']).'</p>';
            $after='<small class="muted">'.$e($guide).'</small>';
        }elseif($keywords||$backlinks){
            $class='service-evidence';
            $unknown=$tr('Неизвестно','Невідомо','Unknown');
            if($keywords){
                $caption=$tr('Ключевые фразы','Ключові фрази','Keywords');
                $columns=['keyword'=>$tr('Фраза','Фраза','Keyword'),'volume'=>$tr('Частотность','Частотність','Search volume'),
                    'difficulty'=>$tr('Сложность','Складність','Difficulty'),'intent'=>$tr('Цель поиска','Мета пошуку','Search intent'),
                    'cluster'=>$tr('Кластер','Кластер','Cluster'),'target_url'=>$tr('Целевая страница','Цільова сторінка','Target page')];
                $numeric=['volume','difficulty','cluster'];
                $choices['intent']=['informational'=>$tr('Информационный','Інформаційний','Informational'),
                    'commercial'=>$tr('Коммерческий','Комерційний','Commercial'),
                    'transactional'=>$tr('Транзакционный','Транзакційний','Transactional'),
                    'navigational'=>$tr('Навигационный','Навігаційний','Navigational'),
                    'local'=>$tr('Локальный','Локальний','Local'),'unknown'=>$unknown];
                $guide=$tr('Частотность, сложность и цель поиска взяты из ваших данных. Фразы сгруппированы по общим словам. Прочерк означает, что данных нет.',
                    'Частотність, складність і мету пошуку взято з ваших даних. Фрази згруповано за спільними словами. Риска означає, що даних немає.',
                    'Search volume, difficulty and intent come from your data. Clusters group phrases by shared words. A dash means the value was not supplied.');
                $period=$e($record['period_start']).' – '.$e($record['period_end']);
            }else{
                $caption=$tr('Обратные ссылки','Зворотні посилання','Backlinks');
                $columns=['source_url'=>$tr('Источник','Джерело','Source page'),
                    'target_url'=>$tr('Целевая страница','Цільова сторінка','Target page'),
                    'anchor'=>$tr('Текст ссылки','Текст посилання','Anchor text'),
                    'anchor_status'=>$tr('Статус текста','Статус тексту','Anchor status'),'nofollow'=>'nofollow'];
                $numeric=[];
                $choices['anchor_status']=['PROVIDED'=>$tr('С текстом','З текстом','With text'),
                    'EMPTY'=>$tr('Пустой','Порожній','Empty'),'unknown'=>$unknown];
                $labels=MetricText::labels($lang);
                $guide=$tr('Каждая строка связывает страницу-источник с целевой страницей. Если в выгрузке нет текста или признака nofollow, их статус неизвестен. Ссылки не перепроверялись.',
                    'Кожен рядок пов’язує сторінку-джерело з цільовою сторінкою. Якщо у файлі немає тексту чи ознаки nofollow, їхній статус невідомий. Посилання не перевіряли повторно.',
                    'Each row pairs a source page with a target page. Missing anchor text or nofollow data is marked unknown. Links have not been checked independently.');
                try{
                    $period=$e(str_replace(['T','Z'],[' ',' UTC'],Input::stamp($record['observed_at'])));
                }catch(\InvalidArgumentException){
                    $period='—';
                }
            }
            $before='<h4>'.$e($caption).'</h4><p class="muted"><strong>'.$period.'</strong> · '.$e($guide).'</p>';
        }elseif($mentions){
            $labels=MetricText::labels($lang);
            $caption=$tr('Упоминания в ответах ИИ','Згадки у відповідях ШІ','Mentions in AI responses');
            $guide=$tr(
                'Название ищем в тексте каждого ответа. Нажмите на число ссылок, чтобы увидеть адреса. Содержимое сайтов не проверялось.',
                'Шукаємо назву в тексті кожної відповіді. Натисніть на кількість посилань, щоб побачити адреси. Вміст сайтів не перевірено.',
                'Each imported response is checked for the exact name. Expand the link count to see the supplied URLs. Their content has not been verified.'
            );
            $class='service-evidence';
            $before='<h4>'.$e($caption).'</h4><p class="muted"><strong>'.$e($record['entity_name']??'—').'</strong> · '.$e($guide).'</p>';
            $columns=['provider'=>$tr('Провайдер','Провайдер','Provider'),'model'=>$tr('Модель','Модель','Model'),
                'observed_at'=>$labels['observed_at'],'entity_text_match'=>$tr('Название найдено','Назву знайдено','Name found'),
                'citations'=>$tr('Ссылки','Посилання','Links')];
            $numeric=[];
        }elseif($opportunities){
            // Never fall back to suppressed_candidates, checks or unfiltered source metrics.
            $ctr=$service==='ctr_opportunities';
            $caption=$ctr?$tr('Запросы с низким CTR','Запити з низьким CTR','Queries with low CTR')
                :$tr('Запросы на позициях 4–20','Запити на позиціях 4–20','Queries in positions 4–20');
            $rule=$ctr?$tr(
                'От 100 показов, средняя позиция до 10 включительно и CTR ниже 3% до округления. Сравните запрос с заголовком и описанием страницы.',
                'Від 100 показів, середня позиція до 10 включно та CTR нижче 3% до округлення. Порівняйте запит із заголовком і описом сторінки.',
                'At least 100 impressions, an average position of 10 or better and CTR below 3% before rounding. Compare the query with the page title and description.'
            ):$tr(
                'От 50 показов и средняя позиция от 4 до 20 включительно. Проверьте, отвечает ли страница на запрос.',
                'Від 50 показів і середня позиція від 4 до 20 включно. Перевірте, чи відповідає сторінка на запит.',
                'At least 50 impressions and an average position from 4 to 20 inclusive. Check whether the page answers the query.'
            );
            $guide=$tr('Оценка приоритета помогает выбрать, что проверить первым. Рост кликов не гарантирован.',
                'Оцінка пріоритету допомагає вибрати, що перевірити спочатку. Зростання кліків не гарантоване.',
                'Use the priority score to decide what to check first. It does not predict extra clicks.');
            $class='service-evidence';
            $before='<h4>'.$e($caption).'</h4><p class="muted">'.$e($rule.' '.$guide).'</p>';
            $columns=['query'=>$tr('Запрос','Запит','Query')];
            // Optional dimensions can first appear on any page of a mixed export.
            foreach(['date'=>$tr('Дата','Дата','Date'),'url'=>'URL','device'=>$tr('Устройство','Пристрій','Device'),
                     'country'=>$tr('Страна','Країна','Country')] as $key=>$label){
                if(!empty($record['segment_'.$key]))$columns[$key]=$label;
            }
            $columns+=['clicks'=>$tr('Клики','Кліки','Clicks'),'impressions'=>$tr('Показы','Покази','Impressions'),
                'ctr_percent'=>'CTR','position'=>$tr('Средняя позиция','Середня позиція','Average position'),
                'priority_score'=>$tr('Оценка приоритета','Оцінка пріоритету','Priority score')];
            $numeric=['clicks','impressions','ctr_percent','position','priority_score'];
        }elseif($service==='gsc'||$service==='gsc_queries'){
            $caption=$tr('Данные Search Console','Дані Search Console','Search Console data');
            // Separate exports have only one dimension. Never imply a query/date join.
            $dim=$record['dimension_name']??null;
            $columns=[];
            if($dim!=='query')$columns['date']=$tr('Дата','Дата','Date');
            if($dim!=='date')$columns['query']=$tr('Запрос','Запит','Query');
            if($record['has_url'])$columns['url']='URL';
            if($dim===null){
                $columns['device']=$tr('Устройство','Пристрій','Device');
                $columns['country']=$tr('Страна','Країна','Country');
            }
            $columns+=['clicks'=>$tr('Клики','Кліки','Clicks'),'impressions'=>$tr('Показы','Покази','Impressions'),
                'ctr'=>'CTR','position'=>$tr('Средняя позиция','Середня позиція','Average position')];
            $numeric=['clicks','impressions','ctr','position'];
            $class='service-evidence';
            $before='<h4>'.$e($caption).'</h4>';
        }elseif($service==='ga4'){
            $caption=$tr('Данные GA4','Дані GA4','GA4 data');
            $columns=['date'=>$tr('Дата','Дата','Date'),'url'=>'URL','channel'=>$tr('Канал','Канал','Channel'),
                'sessions'=>$tr('Сеансы','Сеанси','Sessions'),
                'converted_sessions'=>$tr('Сеансы с конверсией','Сеанси з конверсією','Converted sessions'),
                'conversions'=>$tr('Конверсии','Конверсії','Conversions'),'revenue_cents'=>$tr('Доход','Дохід','Revenue')];
            $numeric=['sessions','converted_sessions','conversions','revenue_cents'];
            $unit=$money?' '.$record['currency']:' '.MetricText::labels($lang)['minor_currency_units'].' '.($record['currency']??'');
            $class='service-evidence';
            $before='<h4>'.$e($caption).'</h4>';
        }elseif($service==='decline_detection'){
            $columns=DeclineObservations::labels($lang);
            $caption=$datedAdvice?$tr('Снижения по датам','Зниження за датами','Declines by date'):$columns['caption'];
            unset($columns['caption']);
            $class='decline-observations';
            $before='<h4>'.$e($caption).'</h4>';
            $numeric=['previous','current','change_percent','comparison_days'];
        }elseif($service==='revenue_attribution'){
            $labels=MetricText::labels($lang);
            $columns=['url'=>$labels['url'],'channel'=>$labels['channel'],'revenue_cents'=>$labels['attributed_revenue']];
            $numeric=['revenue_cents'];
            $unit=' '.$labels['minor_currency_units'].' '.($record['currency']??'');
            $model=$record['model']??'';
            $caption=$labels['attribution_model'].': '.($labels[$model]??$model);
            $class='allocation-evidence';
            $before='<h4>'.$e($labels['allocation_breakdown']).'</h4><p>'.$e($caption).'</p>';
        }else{
            $caption=$tr('Снимок SERP из импорта','Імпортований знімок SERP','Imported SERP snapshot');
            $columns=['position'=>$tr('Позиция','Позиція','Position'),'url'=>'URL',
                'title'=>$tr('Заголовок','Заголовок','Title'),'snippet'=>$tr('Фрагмент','Фрагмент','Snippet'),
                'features'=>$tr('Особенности результата','Особливості результату','Result features')];
            $numeric=['position'];
            $class='service-evidence';
            $source=($record['source_label']??'')?:$tr('Импортировано пользователем','Імпортовано користувачем','User import');
            $before='<h4>'.$e($caption).'</h4><p>'.$e($tr('Подпись источника','Мітка джерела','Source label')).': '.$e($source).'</p>';
            $after='<small class="muted">'.$e($tr(
                'Позиции и описания взяты из загруженной выдачи. Независимая проверка не проводилась. Каждая пара позиции и URL учитывается один раз. Отсутствие адреса в файле ничего не говорит о других результатах поиска.',
                'Позиції й описи взято із завантаженої видачі. Незалежної перевірки не проводили. Кожну пару позиції та URL враховано один раз. Відсутність адреси у файлі не дає відомостей про інші результати пошуку.',
                'Positions and descriptions come from the uploaded search results and have not been independently verified. Each position and URL pair counts once. A missing URL may still appear in other searches.'
            )).'</small>';
        }
        $sorts=['original'=>$tr('Исходный порядок','Початковий порядок','Original order')]+$columns;
        if($plan){
            $input['detail_sort']??='priority';
        }elseif($gaps){
            $input['detail_sort']??='competitor_pages';
            if($input['detail_sort']==='competitor_pages')$input['detail_dir']??='desc';
        }elseif($keywords){
            $input['detail_sort']??='volume';
            if($input['detail_sort']==='volume')$input['detail_dir']??='desc';
        }elseif($backlinks){
            $input['detail_sort']??='source_url';
        }elseif($mentions){
            $input['detail_sort']??='observed_at';
            if($input['detail_sort']==='observed_at')$input['detail_dir']??='desc';
        }elseif($declines&&!isset($input['detail_sort'])){
            // Percentage changes are negative. The largest loss is the smallest number.
            $input['detail_sort']='change_percent';
            $input['detail_dir']??='asc';
        }elseif($opportunities){
            $input['detail_sort']??='priority_score';
            if($input['detail_sort']==='priority_score')$input['detail_dir']??='desc';
        }elseif(!isset($input['detail_sort'])&&self::SETS[$service]==='rows'){
            $input['detail_sort']=isset($columns['date'])?'date':'impressions';
            $input['detail_dir']??='desc';
        }
        $grid=Grid::live($input,$lang,20,$sorts,'detail','asc');
        // Column and path names come only from the finite sets above. Project, owner, search
        // and report identifiers are always bound parameters. Never deserialize the entire
        // report for an AJAX page. Only the requested window is sent to PHP.
        $path='$.detail.'.self::SETS[$service];
        $rowPath="CONCAT('{$path}[',d.seq-1,']')";
        $fields=['seq FOR ORDINALITY'];
        $order=['original'=>'d.seq'];
        $search=[];
        $columnIndex=array_flip(array_keys($columns));
        foreach($columnIndex as $key=>$index){
            if($key==='ctr'){
                $clicks='d.f'.$columnIndex['clicks'];
                $impressions='d.f'.$columnIndex['impressions'];
                $expr="(100e0*$clicks/NULLIF($impressions,0))";
                $order[$key]=$expr;
                $display="IF($expr>0 AND $expr<0.005,'<0.01%',COALESCE(CONCAT(CAST($expr AS DECIMAL(6,2)),'%'),'—'))";
                $search[]=$display;
                if($decimal===',')$search[]="REPLACE($display,'.',',')";
                continue;
            }
            if($key==='evidence_urls'){
                // Sort by the first visible URL. A match on any additional URL also selects this phrase.
                $citationPath="CONCAT($rowPath,'.evidence_urls')";
                $fields[]="f$index LONGTEXT PATH '$.evidence_urls[0]'";
                $order[$key]='d.f'.$index;
                $search[]="CONCAT(d.f".$columnIndex['competitor_pages'].",' URL')";
                continue;
            }
            if($key==='citations'){
                $citationPath="CONCAT($rowPath,'.citations')";
                $count="JSON_LENGTH(r.report_json,$citationPath)";
                $order[$key]=$count;
                $search[]="COALESCE(IF($count>0,CONCAT($count,' URL'),CAST($count AS CHAR)),'—')";
                continue;
            }
            if($key==='features'){
                $expr="JSON_UNQUOTE(JSON_EXTRACT(r.report_json,CONCAT($rowPath,'.features')))";
            }else{
                $fields[]="f$index LONGTEXT PATH '$.$key'";
                $expr='d.f'.$index;
            }
            if($plan&&$key==='finding_code'){
                $search[]=$expr;
                $expr=Grid::eventLabels($db,$expr,$titles);
            }
            if($plan&&$key==='source_index')$expr="(CAST($expr AS UNSIGNED)+1)";
            if($plan&&$key==='severity'){
                $order[$key]="FIELD($expr,'critical','high','medium','low')";
                $search[]=Grid::eventLabels($db,$expr,$choices[$key]);
                $search[]=$expr;
                continue;
            }
            if(isset($choices[$key]))$expr=Grid::eventLabels($db,$expr,$choices[$key]);
            if($key==='anchor')$expr="NULLIF($expr,'')";
            if($key==='entity_text_match'||$key==='nofollow'){
                $order[$key]="CASE WHEN $expr IN ('true','1') THEN 1 WHEN $expr IN ('false','0') THEN 0 END";
                $search[]='CASE '.$order[$key].' WHEN 1 THEN '.$db->quote($labels['true']).
                    ' WHEN 0 THEN '.$db->quote($labels['false']).' ELSE '.$db->quote($backlinks?$unknown:'—').' END';
                continue;
            }
            if($key==='observed_at')$search[]="REPLACE(REPLACE($expr,'T',' '),'Z',' UTC')";
            if($key==='device'||$key==='country'){
                if(!$opportunities)$search[]=$expr;
                $expr=Grid::eventLabels($db,$opportunities?"LOWER($expr)":$expr,$key==='device'?$devices:['all'=>$devices['all']]);
            }
            if($key==='competitor_coverage_percent'){
                $order[$key]="($expr+0e0)";
                $display="CONCAT(TRIM(TRAILING '.' FROM TRIM(TRAILING '0' FROM CAST(CAST($expr AS DECIMAL(6,2)) AS CHAR))),'%')";
                $search[]=$display;
                if($decimal===',')$search[]="REPLACE($display,'.',',')";
                continue;
            }
            if($key==='ctr_percent'){
                $order[$key]="($expr+0e0)";
                $clicks='d.f'.$columnIndex['clicks'];
                $display="IF($expr+0e0<0.005 AND $clicks+0e0>0,'<0.01%',COALESCE(CONCAT(CAST($expr AS DECIMAL(6,2)),'%'),'—'))";
                $search[]=$display;
                if($decimal===',')$search[]="REPLACE($display,'.',',')";
                continue;
            }
            if($decimal===','&&in_array($key,['position','conversions','priority_score','difficulty'],true))$search[]="REPLACE($expr,'.',',')";
            if($declines&&$key==='change_percent'){
                $search[]="CONCAT($expr,'%')";
                if($decimal===',')$search[]="REPLACE(CONCAT($expr,'%'),'.',',')";
            }
            $text=$key==='revenue_cents'?'CONCAT('.$expr.','.$db->quote($unit).')':$expr;
            if($money&&$key==='revenue_cents'){
                $text='CONCAT(CAST(CAST('.$expr.' AS SIGNED)/100 AS DECIMAL(20,2)),'.$db->quote($unit).')';
                if($decimal===',')$search[]="REPLACE($text,'.',',')";
            }
            $search[]="COALESCE($text,'—')";
            $order[$key]=in_array($key,$numeric,true)?($key==='revenue_cents'?"CAST($expr AS SIGNED)":"($expr+0e0)"):$expr;
        }
        $from=' FROM service_runs r'.self::SCOPE." CROSS JOIN JSON_TABLE(r.report_json,'{$path}[*]' COLUMNS(".
            implode(',',$fields).')) d'.self::WHERE.' AND r.service_id=?';
        $params=[...$scope,$service];
        $filter=$grid->filter($search,$params);
        if(($mentions||$gaps)&&$grid->search!==''){
            // Match each URL separately. Expanding citations in the outer join would multiply observations.
            $links=$grid->filter(['c.link_url'],$params);
            $filter=" AND ((1=1$filter) OR EXISTS (
                SELECT 1 FROM JSON_TABLE(JSON_EXTRACT(r.report_json,$citationPath),'$[*]'
                    COLUMNS(link_url LONGTEXT PATH '$')) c
                WHERE (c.link_url LIKE 'https://%' OR c.link_url LIKE 'http://%')$links))";
        }
        $from.=$filter;
        $orderBy=(($mentions||$gaps||$keywords||$backlinks||$opportunities||in_array($grid->sort,['ctr','position','converted_sessions'],true))
            ?$order[$grid->sort].' IS NULL, ':'').$grid->order($order,'d.seq ASC');
        $limit=' LIMIT '.$grid->limit.' OFFSET '.$grid->offset;
        if($declines&&$grid->sort==='change_percent')$orderBy=$grid->order($order,'d.seq DESC');
        if($opportunities||$mentions||$keywords||$backlinks||$gaps||$declines||$plan){
            // Rank only the scoped ordinals. A full report can be 6 MiB. Extract original
            // observations (including the CTR interval) only for this page, by scoped PK.
            $sql="WITH visible_rows AS (
                SELECT r.id AS report_id,d.seq,COUNT(*) OVER() AS total,ROW_NUMBER() OVER(ORDER BY $orderBy) AS display_rank"
                .$from." ORDER BY display_rank".$limit.")
                SELECT d.seq,JSON_EXTRACT(r.report_json,$rowPath) AS datum,d.total
                FROM visible_rows d JOIN service_runs r ON r.id=d.report_id ORDER BY d.display_rank";
        }else{
            $sql="SELECT d.seq,JSON_EXTRACT(r.report_json,$rowPath) AS datum,COUNT(*) OVER() AS total".$from.
                ' ORDER BY '.$orderBy.$limit;
        }
        $statement=$db->prepare($sql);
        $statement->execute($params);
        $rows='';
        $total=0;
        $window=$recommendations=[];
        while($entry=$statement->fetch(\PDO::FETCH_ASSOC)){
            $total=(int)$entry['total'];
            $window[(int)$entry['seq']]=json_decode($entry['datum'],true,32,JSON_THROW_ON_ERROR);
        }
        if($plan&&$window){
            require_once __DIR__.'/ActionPlanRows.php';
            $recommendations=ActionPlanRows::recommendations($db,$scope,$lang,$window);
        }
        if($datedAdvice&&$window){
            require_once __DIR__.'/DeclineRows.php';
            $recommendations=DeclineRows::recommendations($db,$scope,$lang,$window);
        }
        if($opportunities&&$window){
            require_once __DIR__.'/OpportunityRows.php';
            $recommendations=OpportunityRows::recommendations($db,$tenant,$user,$project,$id,$lang,array_values($window));
        }
        foreach($window as $seq=>$row){
            $rows.='<tr data-row-id="'.$seq.'">';
            foreach($columns as $key=>$label){
                $value=$row[$key]??'—';
                if($key==='citations'||$key==='evidence_urls'){
                    $rows.='<td class="ai-citation-count">'.self::citationList($value).'</td>';
                    continue;
                }
                if($key==='observed_at'){
                    try{
                        $time=Input::stamp($value);
                        $rows.='<td><time datetime="'.$e($time).'">'.$e(str_replace(['T','Z'],[' ',' UTC'],$time)).'</time></td>';
                    }catch(\InvalidArgumentException){
                        $rows.='<td>—</td>';
                    }
                    continue;
                }
                if($key==='source_url'||$key==='target_url'){
                    $rows.='<td class="google-metric-url">'.self::importedLink($value).'</td>';
                    continue;
                }
                if($plan&&$key==='source_index')$value=is_int($value)?$value+1:'—';
                if(($plan||$keywords||$backlinks||$gaps)&&!is_scalar($value))$value='—';
                if($key==='competitor_coverage_percent'&&is_numeric($value))
                    $value=str_replace('.',$decimal,(string)(float)$value).'%';
                if(isset($choices[$key]))$value=$choices[$key][$value]??$unknown;
                if($key==='anchor'&&$value==='')$value='—';
                if($key==='entity_text_match'||$key==='nofollow')$value=is_bool($value)?$labels[$value?'true':'false']:($backlinks?$unknown:'—');
                if($mentions&&!is_string($value))$value='—';
                if($key==='ctr')$value=empty($row['impressions'])?'—':MetricText::percentage(100*$row['clicks']/$row['impressions'],$decimal);
                if($money&&$key==='revenue_cents'&&is_int($value))$value=number_format($value/100,2,$decimal,'');
                if($key==='ctr_percent'&&is_numeric($value)){
                    $value=(float)$value<0.005&&($row['clicks']??0)>0?'<0'.$decimal.'01%':MetricText::percentage((float)$value,$decimal);
                }
                if($key==='device')$value=$devices[strtolower((string)$value)]??$value;
                if($key==='country')$value=strtolower((string)$value)==='all'?$devices['all']:strtoupper((string)$value);
                if($decimal===','&&in_array($key,['position','conversions','priority_score','difficulty'],true))$value=str_replace('.',',',(string)$value);
                if($key==='features')$value=is_array($value)?implode(', ',$value):'—';
                if($service==='decline_detection'&&(is_int($value)||is_float($value)))$value=DeclineRecommendations::number($value);
                $cell=$e($value).($key==='revenue_cents'?$e($unit):'');
                if($key==='url'&&$service==='rank_tracking'&&preg_match('~^https?://~i',(string)$value))
                    $cell='<a rel="nofollow noreferrer" href="'.$cell.'">'.$cell.'</a>';
                $attrs='';
                if($datedAdvice&&$key==='date'&&isset($recommendations[$seq])){
                    $attrs=' class="opportunity-query"';
                    $cell.=$recommendations[$seq];
                }
                if($plan&&$key==='finding_code'){
                    $title=isset($titles[$value])?$e($titles[$value]).'<br>':'';
                    $cell=$title.'<span class="plan-row-code">'.$cell.'</span>';
                }
                if($plan&&$key==='priority'&&in_array($value,['P0','P1','P2','P3'],true)){
                    $cell='<span class="plan-row-priority" data-priority="'.$value.'">'.$cell.'</span>';
                }
                if(($opportunities&&$key==='query')||($plan&&$key==='finding_code')){
                    $attrs=' class="opportunity-query"';
                    if(is_int($row['source_index']??null))$cell.=$recommendations[$row['source_index']]??'';
                }
                if($opportunities||$gaps||$keywords||self::SETS[$service]==='rows'){
                    if($key==='url')$attrs=' class="google-metric-url"';
                    if(in_array($key,$numeric,true))$attrs=' class="google-metric-number"';
                }
                $rows.='<td'.$attrs.'>'.$cell.'</td>';
            }
            $rows.='</tr>';
        }
        if(!$total&&$grid->page>1&&!$grid->fragment){
            return self::render($db,$tenant,$user,$project,$id,$lang,['detail_page'=>1]+$input);
        }
        $table=$grid->liveTable(['project_id'=>$project,'service_report_id'=>$id,'lang'=>$lang],$total,
            $caption,$columns,$rows,$tr('Нет строк.','Немає рядків.','No rows.'),
            $tr('Поиск по таблице','Пошук у таблиці','Search table'));
        if($grid->fragment)return $table;
        return '<section class="'.$class.'" data-report-detail="'.$id.'"'.($datedAdvice?' data-decline-advice="1"':'').'>'.$before.$table.$after.'</section>';
    }
}
