<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;

require_once __DIR__.'/SavedMetricComparison.php';
require_once __DIR__.'/DatasetComparison.php';
require_once __DIR__.'/ComparisonPresentation.php';
require_once __DIR__.'/ServicePageCopy.php';
require_once __DIR__.'/ReportLocale.php';

/** Derived at read time. Never write comparison hints into immutable reports. */
final class ServiceJourney
{
    private const GROUPS=[
        'html'=>'page_seo technical_seo metadata content mobile schema images internal_links broken_links indexability robots_sitemap fix_verification',
        'keywords'=>'keyword_recommendations keyword_research competitor_analysis content_gaps search_intent',
        'search'=>'gsc_queries rank_tracking gsc ctr_opportunities ranking_opportunities cannibalization',
        'geo'=>'ai_page_analysis geo_readiness ai_mentions',
        'speed'=>'pagespeed',
        'links'=>'backlinks',
        'business'=>'ga4 conversion_opportunities post_fix_impact revenue_attribution',
        'trend'=>'decline_detection growth_opportunities monitoring',
        'plan'=>'action_plan history reports seo_copilot'
    ];

    public static function group(string $service):?string
    {
        foreach(self::GROUPS as $group=>$ids)if(in_array($service,explode(' ',$ids),true))return $group;
        return null;
    }

    public static function read(\PDO $db,int $tenant,int $user,int $project,int $id,string $lang,string $view="full"):array
    {
        $saved=Store::get($db,$tenant,$user,$project,$id,gridSummary:in_array($view,['compact','html'],true));
        $r=$saved['result'];
        if(!self::group($r['service']))return $saved;
        $saved['journey']=self::guide($r,$lang);
        if(($saved['detail_grid']['key']??null)==='gsc_table'||isset($r['detail']['gsc_table']))$saved['journey']['export_gsc_table']=true;
        if(($saved['detail_grid']['key']??null)==='ga_table'||isset($r['detail']['ga_table']))$saved['journey']['export_ga_table']=true;
        // The HTML renderer localizes its own copy. Keep comparisons on the full stored report.
        if($view!=='html'){
            if($view==='compact'){
                require_once __DIR__.'/CompactServiceResponse.php';
                $saved=CompactServiceResponse::prepare($saved,'compact');
            }
            $saved['presentation']=ReportLocale::patch($saved['result'],$lang);
        }
        if($saved['journey']['needs_data'])return $saved;
        $q=$db->prepare('SELECT id FROM service_runs WHERE tenant_id=? AND user_id=? AND project_id=?
            AND service_id=? AND url_id <=> ? AND id<? ORDER BY id DESC LIMIT 1');
        $q->execute([$tenant,$user,$project,$r['service'],$saved['url_id'],$id]);
        $previous=(int)$q->fetchColumn();
        if(!$previous)return $saved;
        $saved['journey']['previous']=$previous;
        // These grouped CSV files lack the URL/channel or source/target pairs required for comparisons.
        if(!empty($saved['journey']['export_gsc_table']))return $saved;
        if(in_array($r['detail']['method']??null,['PROJECT_TITLE_TOTALS','PROJECT_LANDING_TOTALS','GSC_LINKING_PAGES'],true))return $saved;
        if(!isset(DatasetComparison::DIMENSIONS[$r['service']])
            &&!in_array($r['service'],SavedMetricComparison::SERVICES,true))return $saved;
        try{
            $before=Store::get($db,$tenant,$user,$project,$previous);
            $saved['journey']['changes']=self::measure($before,['result'=>$r]+$saved,$project,$lang);
        }catch(\InvalidArgumentException|\JsonException){
            // Old formats or incompatible inputs cannot establish a change.
        }
        return $saved;
    }

    public static function measure(array $before,array $current,int $project,string $lang):array
    {
        $a=$before['result']; $b=$current['result'];
        foreach([$a,$b] as $row){
            if(($row['project_id']??null)!==$project||($row['status']??null)!=='PARTIAL'
                ||!empty($row['detail']['data_quality']['recommendations_suppressed']))return [];
        }
        $service=$b['service'];
        if($service!==$a['service']||($before['url_id']??null)!==($current['url_id']??null)
            ||($before['page_url']??null)!==($current['page_url']??null))return [];
        if(isset(DatasetComparison::DIMENSIONS[$service])){
            $comparison=DatasetComparison::compare($a,$b,['url']);
        }elseif(in_array($service,SavedMetricComparison::SERVICES,true)){
            if(in_array($service,SavedDatasetScope::PAGE_BOUND,true)){
                if(empty($current['page_url']))return [];
                $a['url']=$b['url']=$current['page_url'];
            }
            $comparison=SavedMetricComparison::compare($a,$b);
        }else return [];
        if(!in_array($comparison['status'],['COMPARABLE','PARTIAL_COMPARISON'],true))return [];
        $changes=[];
        foreach($comparison['groups'] as $group){
            foreach($group['changes']??[$group['change']??null] as $row){
                if(!is_array($row)||!isset($row['before'],$row['after']))continue;
                $prefix=isset($group['dimensions']['url'])?$group['dimensions']['url'].' · ':'';
                $changes[]=$prefix.ComparisonPresentation::measurement($row,$lang);
                if(count($changes)===4)return $changes;
            }
        }
        return $changes;
    }

    /** Standard files contain project aggregates, without URL-level source context. */
    private static function exportGuide(array $r,int $i):?array
    {
        $method=$r['detail']['method']??null;
        if ($r['service']==='backlinks' && $method==='GSC_LINKING_PAGES') {
            require_once __DIR__.'/../Google/LinkSummary.php';
            return [
                'tip'=>\AIVisiory\Google\LinkSummary::note(['ru','uk','en'][$i]),
                'upload'=>['Загрузить новые ссылки','Завантажити нові посилання','Upload new links'][$i].' · Search Console · CSV →',
                'missing'=>['Для сравнения нужны одинаковые выборки.','Для порівняння потрібні однакові вибірки.','Use matching samples for comparison.'][$i],
                'links'=>true
            ];
        }
        $tip=match([$r['service'],$method]){
            ['gsc','PROJECT_DAILY_TOTALS']=>[
                'Сверьте клики и показы по датам с графиком Search Console. Для сравнения недель загрузите минимум 14 дней подряд.',
                'Звірте кліки й покази за датами з графіком Search Console. Для порівняння тижнів завантажте щонайменше 14 днів поспіль.',
                'Check daily clicks and impressions against the Search Console chart. Upload at least 14 consecutive days to compare weeks.'
            ],
            ['gsc_queries','PROJECT_DISCLOSED_QUERIES']=>[
                'Проверьте запросы с большим числом показов. В этой таблице нет связи между запросом и конкретной страницей.',
                'Перевірте запити з великою кількістю показів. У цій таблиці немає зв’язку між запитом і конкретною сторінкою.',
                'Review queries with many impressions. This table does not link queries to individual pages.'
            ],
            ['ga4','PROJECT_LANDING_TOTALS']=>[
                'Сначала проверьте строки с расхождениями. Затем найдите страницы с большим числом сеансов без ключевых событий.',
                'Спершу перевірте рядки з розбіжностями. Потім знайдіть сторінки з багатьма сеансами без ключових подій.',
                'Check inconsistent rows first. Then look for pages with many sessions and no key events.'
            ],
            ['ga4','PROJECT_TITLE_TOTALS']=>[
                'Сверьте просмотры с отчётом GA4 по заголовкам. Для проверки сеансов выберите в GA4 отчёт по целевым страницам.',
                'Звірте перегляди зі звітом GA4 за заголовками. Для перевірки сеансів виберіть у GA4 звіт за цільовими сторінками.',
                'Check views against the GA4 page title report. To check sessions, use the landing page report in GA4.'
            ],
            default=>null
        };
        if(!$tip)return null;
        return [
            'tip'=>$tip[$i],
            'upload'=>['Загрузить новый отчёт','Завантажити новий звіт','Upload a new report'][$i].' · '.($r['service']==='ga4'?'GA4 · CSV':'Search Console · ZIP').' →',
            'missing'=>[
                'Автоматическое сравнение по страницам недоступно. В файле нет разбивки этих показателей по URL. Сверьте период и фильтры в исходных отчётах.',
                'Автоматичне порівняння за сторінками недоступне. У файлі немає розподілу цих показників за URL. Звірте період і фільтри у вихідних звітах.',
                'Automatic page comparison is unavailable. These metrics have no URL breakdown in the file. Check the dates and filters in the original reports.'
            ][$i]
        ];
    }

    public static function guide(array $r,string $lang):array
    {
        // Only the leading recommendation appears in the guide. Resolve ties by query priority.
        if(in_array($r['service']??null,['ctr_opportunities','ranking_opportunities'],true)){
            require_once __DIR__.'/GrowthPresentation.php';
            $lead=null;
            $rank=static fn($v)=>[$v['priority']??'P9',-(float)($v['evidence']['observations']['priority_score']??0),
                $v['evidence']['observations']['source_index']??PHP_INT_MAX];
            foreach($r['recommendations']??[] as $rec){
                if(empty($rec['recommended_fix']))continue;
                if(!$lead||$rank($rec)<$rank($lead))$lead=$rec;
            }
            $r['recommendations']=$lead?[$lead]:[];
            $r=GrowthPresentation::localize($r,$lang,true);
        }
        $r=ReportLocale::result($r,$lang);
        $i=match($lang){'ru'=>0,'uk','ua'=>1,default=>2};
        $tips=[
          'html'=>['После публикации проверьте тот же URL и сравните ошибки в HTML.','Після публікації перевірте ту саму URL-адресу й порівняйте помилки в HTML.','Check the same URL after publishing and compare HTML issues.'],
          'keywords'=>['Сравните охват тех же запросов для одной страницы, страны и языка.','Порівняйте охоплення тих самих запитів для однієї сторінки, країни й мови.','Compare coverage for the same queries, page, country and language.'],
          'search'=>['Сравните клики и позицию по тем же запросам, стране и устройству. Меньший номер позиции лучше.','Порівняйте кліки й позицію за тими самими запитами, країною та пристроєм. Менший номер позиції кращий.','Compare clicks and rank for the same queries, country and device. A lower rank number is better.'],
          'geo'=>['Повторите те же вопросы в той же модели. Считайте долю ответов со ссылкой на страницу отдельно от оценки текста.','Повторіть ті самі запитання в тій самій моделі. Рахуйте частку відповідей із посиланням окремо від оцінки тексту.','Repeat the same prompts on the same model. Measure the share of answers citing the page separately from content readiness.'],
          'speed'=>['Повторите замер на том же устройстве. Сравнивайте лабораторные и полевые данные отдельно.','Повторіть вимірювання на тому самому пристрої. Порівнюйте лабораторні й польові дані окремо.','Retest on the same device. Keep lab and field measurements separate.'],
          'links'=>['Сравните ссылающиеся домены для того же адреса в одном ссылочном индексе.','Порівняйте домени-донори для тієї самої адреси в одному індексі посилань.','Compare referring domains for the same target in one link index.'],
          'business'=>['Сравните сеансы и конверсии за равные периоды с одинаковым событием и моделью атрибуции.','Порівняйте сеанси й конверсії за рівні періоди з однаковою подією та моделлю атрибуції.','Compare sessions and conversions over equal periods with the same event and attribution model.'],
          'trend'=>['Сравните полные недели без пересечений. Проверьте сезонность и пропуски в данных.','Порівняйте повні тижні без перетинів. Перевірте сезонність і прогалини в даних.','Compare complete non-overlapping weeks. Check for seasonality and data gaps.'],
          'plan'=>['Откройте план проекта и проверьте, какие исправления подтверждены повторным анализом.','Відкрийте план проєкту й перевірте, які виправлення підтверджено повторним аналізом.','Open the project plan to see which fixes were verified by a recheck.']
        ];
        $needed=in_array($r['status'],['NEEDS_DATA','NEEDS_CONNECTION'],true)||!empty($r['detail']['data_quality']['recommendations_suppressed']);
        $rec=null;
        foreach($needed?[]:($r['recommendations']??[]) as $item){
            if(empty($item['recommended_fix']))continue;
            if(!$rec||($item['priority']??'P9')<($rec['priority']??'P9'))$rec=$item;
        }
        $export=$needed?null:self::exportGuide($r,$i);
        return [
            'export_links'=>$export['links']??false,
            'export_upload'=>$export['upload']??null,
            'needs_data'=>$needed,
            'action'=>$needed?['Проверьте источник и добавьте полные данные для этого отчёта.','Перевірте джерело й додайте повні дані для цього звіту.','Check the source and provide complete data for this report.'][$i]:
              ($rec['recommended_fix']??['Сверьте источник и период перед повторным анализом.','Звірте джерело та період перед повторним аналізом.','Review the source and dates before repeating this analysis.'][$i]),
            'problem'=>$rec['problem']??'','tip'=>$export['tip']??(ServicePageCopy::forService($r['service'],$lang)['next']??$tips[self::group($r['service'])][$i]),
            'changes'=>[],'previous'=>null,
            'labels'=>[
                ['Следующий шаг','Наступний крок','Next step'][$i],
                ['План проекта','План проєкту','Project plan'][$i],
                ['Предыдущий отчёт','Попередній звіт','Previous report'][$i],
                $export['missing']??['Нет сопоставимых измерений. Результат не подтверждён.','Немає зіставних вимірювань. Результат не підтверджено.','No comparable measurements. Outcome unverified.'][$i],
                ['Примеры изменений. Причина не установлена.','Приклади змін. Причину не встановлено.','Selected measurements. Cause not established.'][$i]
            ]
        ];
    }
}
