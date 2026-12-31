<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
require_once __DIR__.'/Input.php';

/** Compare only the observed scope. Never infer the project's page from list order. */
final class SavedDatasetScope {
    public const PAGE_BOUND=['search_intent','ai_page_analysis','competitor_analysis','content_gaps','pagespeed','mobile'];
    public const SERVICES=['cannibalization','search_intent','ai_page_analysis','pagespeed','mobile','rank_tracking','competitor_analysis','content_gaps','ai_mentions',
        'backlinks','keyword_research','keyword_recommendations','revenue_attribution'];

    private static function present(mixed $value):bool {
        return is_string($value)&&trim($value)!=='';
    }

    private static function rows(mixed $rows,array $keys):?array {
        if(!is_array($rows)||!array_is_list($rows)||!$rows)return null;
        $out=[];
        foreach($rows as $row){
            if(!is_array($row))return null;
            $values=[];
            foreach($keys as $key){
                if(!self::present($row[$key]??null))return null;
                if($key==='prompt_sha256'&&!preg_match('/^[a-f0-9]{64}$/D',$row[$key]))return null;
                $values[]=$row[$key];
            }
            $out[]=json_encode($values,JSON_THROW_ON_ERROR);
        }
        // Keep repeated observations. A set would conflate different prompt weights.
        sort($out,SORT_STRING);
        return $out;
    }

    /** One best position per URL. Reject stale details inconsistent with the saved counters. */
    private static function positions(array $report):?array {
        $detail=$report['detail']??[];
        $rows=$detail['observations']??null;
        $at=$detail['observed_at']??null;
        if(!is_array($rows)||!array_is_list($rows)||!$rows||count($rows)>1000||!self::present($at))return null;
        $best=$seen=[];
        foreach($rows as $row){
            $url=$row['url']??null;
            $position=$row['position']??null;
            if(!self::present($url)||!is_int($position)||$position<1||$position>1000
                ||isset($seen[$url][$position]))return null;
            $seen[$url][$position]=true;
            $best[$url]=min($best[$url]??1000,$position);
        }
        ksort($best,SORT_STRING);
        foreach(['observations'=>count($rows),'ranked_urls'=>count($best)] as $key=>$count){
            $meta=$report['metric_provenance'][$key]??[];
            if(($report['metrics'][$key]??null)!==$count||($meta['value']??null)!==$count
                ||($meta['period']['start']??null)!==$at||($meta['period']['end']??null)!==$at
                ||($meta['sample_scope']['url']??null)!==array_keys($best))return null;
        }
        return $best;
    }

    public static function rankSummary(array $left,array $right):array {
        $a=self::positions($left);
        $b=self::positions($right);
        if(!$a||!$b||array_keys($a)!==array_keys($b))return [];
        $counts=['up'=>0,'down'=>0,'same'=>0];
        foreach($a as $url=>$position){
            $next=$b[$url];
            ++$counts[$next<$position?'up':($next>$position?'down':'same')];
        }
        if(count($a)===1)$counts['single']=[reset($a),reset($b)];
        return $counts;
    }

    public static function rankText(array $counts,string $lang):string {
        $format=match($lang){
            'ru'=>'Лучшая позиция каждого URL в выборке. Выше — %d, ниже — %d, без изменений — %d.',
            'uk','ua'=>'Найкраща позиція кожного URL у вибірці. Вище — %d, нижче — %d, без змін — %d.',
            default=>'Best position per URL in the sample. Improved — %d, declined — %d, unchanged — %d.'
        };
        $text=sprintf($format,$counts['up'],$counts['down'],$counts['same']);
        return isset($counts['single'])?$text.' '.implode(' → ',$counts['single']):$text;
    }

    /** Only multi-page queries survive in the stored summary. Compare that cohort, never the entire site. */
    private static function overlapScope(array $report):?array {
        $d=$report['detail'];
        $scope=$report['metric_provenance']['overlap_contexts']['sample_scope']??null;
        if(!is_array($scope)||!is_array($scope['url']??null)||!is_array($d['period']??null))return null;
        $groups=$d['query_page_summaries']??null;
        $contexts=$d['overlaps']??null;
        if(!is_array($groups)||!array_is_list($groups)||!$groups||!is_array($contexts)||!array_is_list($contexts))return null;
        $cohort=$flags=$observed=$seen=[];
        foreach($groups as $group){
            if(!self::present($group['query']??null)||!is_bool($group['same_context_overlap']??null))return null;
            $query=Input::key($group['query']);
            $pages=self::rows($group['pages']??null,['url']);
            if($query===''||isset($cohort[$query])||!$pages||count(array_unique($pages))!==count($pages)||count($pages)<2)return null;
            foreach($group['pages'] as $page)if(!in_array($page['url'],$scope['url'],true))return null;
            $cohort[$query]=$pages;
            $flags[$query]=$group['same_context_overlap'];
        }
        foreach($contexts as $context){
            foreach(['query','date','device','country'] as $key)if(!self::present($context[$key]??null))return null;
            try{Input::date($context['date']);}catch(\InvalidArgumentException){return null;}
            foreach(['device','country'] as $dim){
                $allowed=$scope[$dim]??['all'];
                if(!is_array($allowed)||!in_array($context[$dim],$allowed,true))return null;
            }
            $query=Input::key($context['query']);
            $key=json_encode([$query,$context['date'],$context['device'],$context['country']],JSON_THROW_ON_ERROR);
            $pages=self::rows($context['pages']??null,['url']);
            if(isset($seen[$key])||!isset($cohort[$query])||!$pages||count($pages)<2
                ||count(array_unique($pages))!==count($pages)||array_diff($pages,$cohort[$query])
                ||$context['date']<($d['period']['start']??'9999')||$context['date']>($d['period']['end']??''))return null;
            foreach($context['pages'] as $row){
                if(!self::present($row['query']??null)||Input::key($row['query'])!==$query)return null;
                foreach(['date','device','country'] as $dimension)if(($row[$dimension]??null)!==$context[$dimension])return null;
            }
            $observed[$query]=$seen[$key]=true;
        }
        foreach($flags as $query=>$flag)if($flag!==isset($observed[$query]))return null;
        foreach(['overlap_contexts'=>count($contexts),'queries_with_multiple_pages'=>count($groups),
                 'queries_with_same_context_overlap'=>count($observed)] as $key=>$count){
            $provenance=$report['metric_provenance'][$key]??null;
            if(($provenance['sample_scope']??null)!==$scope||($provenance['period']??null)!==$d['period'])return null;
            if(($d['metrics'][$key]??null)!==$count||($report['metrics'][$key]??null)!==$count)return null;
        }
        ksort($cohort,SORT_STRING);
        return $cohort;
    }

    private static function identity(array $r):?array {
        $d=$r['detail']??null;
        if(!is_array($d))return null;
        switch($r['service']){
            case 'cannibalization':return self::overlapScope($r);
            case 'search_intent':
            case 'ai_page_analysis':
                $url=$r['url']??null;
                $facts=$d['facts']??null;
                if(!self::present($url)||!filter_var($url,FILTER_VALIDATE_URL)
                    ||!in_array(parse_url($url,PHP_URL_SCHEME),['http','https'],true)
                    ||!self::present($d['observed_at']??null)||!self::present($d['provider']??null)
                    ||!self::present($d['model']??null)||!is_array($facts)||!$facts
                    ||!is_array($d['suggestions']??null)||!array_is_list($d['suggestions'])
                    ||($r['metrics']['reviewable_suggestions']??null)!==count($d['suggestions']))return null;
                foreach($facts as $key=>$observation)
                    if(!self::present((string)$key)||!self::present($observation))return null;
                ksort($facts,SORT_STRING);
                return [$url,$d['provider'],$d['model'],$facts];
            case 'pagespeed':
            case 'mobile':
                $url=$r['url']??null;
                if(!self::present($url)||!filter_var($url,FILTER_VALIDATE_URL)
                    ||!in_array(parse_url($url,PHP_URL_SCHEME),['http','https'],true)
                    ||!self::present($d['observed_at']??null))return null;
                if($r['service']==='mobile'){
                    $width=$d['metrics']['viewport_width']??null;
                    if((!is_int($width)&&!is_float($width))||!is_finite($width)||$width<1||$width>10000)return null;
                    return [$url,(float)$width];
                }
                $kind=$d['kind']??null;
                if(!in_array($kind,['field_samples','lab'],true))return null;
                $metrics=$d['metrics']??null;
                if(!is_array($metrics)||!$metrics)return null;
                $keys=array_keys($metrics);
                sort($keys,SORT_STRING);
                if($kind==='lab'?$keys!==['lighthouse_performance']:array_diff($keys,['lcp_ms','inp_ms','cls','ttfb_ms','fcp_ms']))return null;
                if($kind==='lab'&&array_key_exists('pagespeed_lab',$d)){
                    $lab=$d['pagespeed_lab'];
                    if(!is_array($lab)||!in_array($lab['device']??null,['desktop','mobile'],true))return null;
                    if(($lab['origin']??null)==='USER_IMPORTED'){
                        if(($lab['target_sha256']??null)!==hash('sha256',$url)
                            ||!self::present($lab['version']??null)||!self::present($lab['throttling']??null))return null;
                        return [$url,$kind,$keys,$lab['device'],$lab['version'],$lab['throttling']];
                    }
                    return [$url,$kind,$keys,$lab['device']];
                }
                return [$url,$kind,$keys];
            case 'rank_tracking':
                if(!self::present($d['keyword']??null)||!self::present($d['location']??null)
                    ||!is_string($d['source_label']??null)||self::positions($r)===null)return null;
                return [$d['keyword'],$d['location'],$d['source_label']];
            case 'competitor_analysis':
            case 'content_gaps':
                if(!self::present($r['url']??null)||!is_array($d['pages']??null)
                    ||count($d['pages'])<2||!isset($d['pages'][$r['url']]))return null;
                $urls=array_keys($d['pages']);
                foreach($urls as $url)if(!self::present($url)||!parse_url($url,PHP_URL_HOST))return null;
                sort($urls,SORT_STRING);
                return [$r['url'],$urls];
            case 'ai_mentions':
                $inputs=self::rows($d['observations']??null,['provider','model','prompt_sha256']);
                return $inputs&&self::present($d['entity']??null)?[$d['entity'],$inputs]:null;
            case 'keyword_research':
            case 'keyword_recommendations':
                $rows=$d['keywords']??null;
                if(!is_array($rows)||!array_is_list($rows)||!$rows)return null;
                $terms=[];
                foreach($rows as $row){
                    if(!is_array($row)||!self::present($row['keyword']??null)
                        ||!array_key_exists('target_url',$row)
                        ||($row['target_url']!==null&&!self::present($row['target_url'])))return null;
                    $terms[]=json_encode([$row['keyword'],$row['target_url']],JSON_THROW_ON_ERROR);
                }
                sort($terms,SORT_STRING);
                return $terms;
            case 'revenue_attribution':
                if(!in_array($d['model']??null,['first_touch','last_touch','linear'],true)
                    ||!is_string($d['currency']??null)||!preg_match('/^[A-Z]{3}$/D',$d['currency'])
                    ||$d['currency']!==($r['metric_provenance']['revenue_cents']['currency']??null))return null;
                $paths=self::rows($d['allocations']??null,['url','channel']);
                return $paths?[$d['model'],$d['currency'],$paths]:null;
            case 'backlinks':
                // ReportComparison also verifies the target, sampling and backlink scope.
                return self::present($d['target_url']??null)?[$d['target_url']]:null;
        }
        return null;
    }

    public static function note(string $service,string $lang):?string {
        $notes=match($service){
            'cannibalization'=>[
                'Сравниваются те же запросы и страницы. Пересечение означает показ нескольких URL в один день для одной страны и устройства. Это не доказывает потерю трафика.',
                'Порівнюються ті самі запити й сторінки. Перетин означає показ кількох URL за день для однієї країни й пристрою. Це не доводить втрату трафіку.',
                'Same queries and pages. An overlap means several URLs appeared on one day for the same country and device. It does not prove traffic loss.'],
            'search_intent','ai_page_analysis'=>[
                'Сравнивается число рекомендаций для одной страницы, модели, поставщика и набора фактов. По количеству нельзя оценить качество страницы.',
                'Порівнюється кількість рекомендацій для однієї сторінки, моделі, постачальника й набору фактів. Кількість не визначає якість сторінки.',
                'Counts cover suggestions for the same page, model, provider and facts. They do not measure page quality.'],
            'pagespeed'=>[
                'Сравнивайте одинаковые показатели одной страницы. Лабораторный балл и 75-й процентиль полевых замеров рассчитываются отдельно. Проверьте условия замеров.',
                'Порівнюйте однакові показники однієї сторінки. Лабораторний бал і 75-й процентиль польових вимірювань обчислюються окремо. Перевірте умови вимірювань.',
                'Compare the same metrics on one page. Lab scores and field sample percentiles (p75) are separate. Check measurement conditions.'],
            'mobile'=>[
                'Сравнивается ширина содержимого одной страницы при одинаковой ширине экрана. Проверьте переполнение на устройстве.',
                'Порівнюється ширина вмісту однієї сторінки за однакової ширини екрана. Перевірте переповнення на пристрої.',
                'Content widths cover one page at the same viewport width. Verify overflow on the device.'],
            'rank_tracking'=>[
                'Сравниваются число наблюдений и число URL для одной фразы, региона и метки источника. Рост счётчика не означает улучшения позиции.',
                'Порівнюються кількість спостережень і кількість URL для однієї фрази, регіону й позначки джерела. Збільшення кількості не означає покращення позиції.',
                'Counts cover observations and URLs for one keyword, location and source label. A higher count does not imply a better ranking.'],
            'competitor_analysis','content_gaps'=>[
                'Для оценки пробелов нужны одна и та же страница проекта и одинаковый список страниц конкурентов.',
                'Для оцінки прогалин потрібні та сама сторінка проєкту та однаковий список сторінок конкурентів.',
                'Gap counts require the same project page and the same set of competing pages.'],
            'ai_mentions'=>[
                'Для сравнения упоминаний должны совпадать объект, поставщики, модели, вопросы и число повторов. Данные относятся только к загруженным ответам.',
                'Для порівняння згадок мають збігатися об’єкт, постачальники, моделі, запитання й кількість повторів. Дані стосуються лише завантажених відповідей.',
                'Mention counts require the same subject, providers, models, prompts and repetitions. They cover only the supplied responses.'],
            'backlinks'=>[
                'Сравниваются ссылки на один URL в загруженных данных. Общее число ссылок в интернете неизвестно.',
                'Порівнюються посилання на один URL у завантажених даних. Загальна кількість посилань в інтернеті невідома.',
                'Link counts cover one target URL in the supplied data. The total across the web is unknown.'],
            'keyword_research','keyword_recommendations'=>[
                'Для сравнения количества кластеров нужны одинаковые фразы и целевые URL.',
                'Для порівняння кількості кластерів потрібні однакові фрази й цільові URL.',
                'Cluster counts require matching keywords and target URLs.'],
            'revenue_attribution'=>[
                'Суммы сопоставимы только при одной валюте, модели атрибуции и одинаковых сочетаниях URL и каналов.',
                'Суми можна порівняти лише за однакової валюти, моделі атрибуції та поєднань URL і каналів.',
                'Revenue requires the same currency, attribution model and URL–channel pairs.'],
            default=>null
        };
        return $notes[match($lang){'ru'=>0,'ua','uk'=>1,default=>2}]??null;
    }

    public static function check(array $left,array $right,array $comparison):array {
        if(!in_array($left['service'],self::SERVICES,true)||$left['service']!==$right['service'])return $comparison;
        // Field and lab reports share no metric keys. Surface the scope conflict before per-key omissions.
        if($comparison['reason']!==null&&!(
            $comparison['reason']==='NO_COMPARABLE_METRICS'&&in_array($left['service'],['mobile','pagespeed'],true)
        ))return $comparison;
        $a=self::identity($left);
        $b=self::identity($right);
        if($a!==null&&$a===$b)return $comparison;
        return ['status'=>'INCOMPARABLE','reason'=>$a===null||$b===null?'MISSING_SOURCE_CONTEXT':'SAMPLE_SCOPE_MISMATCH',
            'changes'=>[],'not_measured'=>[],'mismatched_fields'=>[]]+$comparison;
    }
}
