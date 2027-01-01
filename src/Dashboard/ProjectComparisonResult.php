<?php
declare(strict_types=1);
namespace AIVisiory\Dashboard;

/** A comparison adds its own observations to a page audit. Never mix their recommendations. */
final class ProjectComparisonResult
{
    /** Zero is an observation. A missing counter cannot establish that there were no matches. */
    private static function observation(array $saved,string $code):array
    {
        $row=$saved['report']['canonical_factor_report']['factors'][$code]??[];
        $evidence=$row['evidence']??[];
        $field=$code==='A19'?'selected_sample_incoming_links':'candidate_count';
        $value=$evidence[$field]??null;
        $status=$row['status']??null;
        if(!is_int($value)||$value<0||!in_array($status,['OBSERVED','NEEDS_REVIEW'],true))
            return ['NOT_MEASURED','—',[]];
        return [$status,$value,$evidence];
    }

    private static function comparable(array $saved,?array $previous):bool
    {
        if(!$previous||($saved['comparison_mode']??null)!==($previous['comparison_mode']??null)
            ||(int)($previous['id']??0)<1||(int)$previous['id']>=(int)($saved['id']??0))return false;
        if(isset($saved['target_url_id'],$previous['target_url_id']))
            return (int)$saved['target_url_id']===(int)$previous['target_url_id'];
        return !isset($saved['report']['url'],$previous['report']['url'])||
            $saved['report']['url']===$previous['report']['url'];
    }

    public static function render(array $saved,?array $previous,string $locale,int $projectId,array $d):string
    {
        $e=static fn(string $text):string=>htmlspecialchars($text,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $t=static fn(string $ru,string $uk,string $en):string=>match($locale){'uk','ua'=>$uk,'en'=>$en,default=>$ru};
        $keywords=($saved['comparison_mode']??'')==='keywords';
        $states=[
            'OBSERVED'=>$t('Проверено','Перевірено','Checked'),
            'NEEDS_REVIEW'=>$t('Требует внимания','Потребує уваги','Review needed'),
            'NOT_MEASURED'=>$t('Недостаточно данных','Недостатньо даних','Insufficient data'),
        ];
        $labels=$keywords?[
            'B26'=>$t('Общие фразы у нескольких страниц','Спільні фрази кількох сторінок','Phrases shared by multiple pages'),
            'B27'=>$t('Фразы конкурентов, которых нет в списке этой страницы',
                'Фрази конкурентів, яких немає у списку цієї сторінки','Competitor phrases missing from this page’s list'),
        ]:['A19'=>$d['incoming']];
        $title=$keywords?$t('Ключевые фразы','Ключові фрази','Keywords')
            :$t('Внутренние ссылки на страницу','Внутрішні посилання на сторінку','Internal links to this page');
        $source=$keywords?$t('Введённые списки ключевых фраз','Введені списки ключових фраз','Supplied keyword lists')
            :$t('Сохранённые ссылки выбранных страниц','Збережені посилання вибраних сторінок','Saved links from the selected pages');
        $id=(int)($saved['id']??0);
        $query=['project_id'=>$projectId,'lang'=>$locale];
        $comparison='/aivisiory/project-seo-comparison?';
        $html='<section id="comparison-result" class="panel comparison-result"><h2>'.$e($d['saved']).' #'.$id.'</h2>';
        $url=$saved['report']['url']??null;
        if(is_string($url)&&$url!=='')$html.='<p><bdi>'.$e($url).'</bdi></p>';
        $html.='<h3>'.$e($title).'</h3><p>'.$e($d['source']).' · '.$e($source).'</p>';
        $delta='';
        $tips=[];
        $pages=$saved['report']['keyword_comparison_scope']['page_count']??null;
        $hasPrevious=self::comparable($saved,$previous);
        foreach($labels as $code=>$label){
            [$status,$count,$evidence]=self::observation($saved,$code);
            $html.='<p data-factor="'.$code.'" data-status="'.$status.'">'.$e($label).' · <strong>'.$count
                .'</strong> · '.$states[$status].'</p>';
            if($hasPrevious){
                [$oldStatus,$oldCount,$oldEvidence]=self::observation($previous,$code);
                if($code==='A19'&&($evidence['self_links_excluded']??false)!==($oldEvidence['self_links_excluded']??false)){
                    $delta='<p>'.$t(
                        'Способ подсчёта изменился. Повторите сравнение тех же страниц, чтобы увидеть динамику.',
                        'Спосіб підрахунку змінився. Повторіть порівняння тих самих сторінок, щоб побачити динаміку.',
                        'The counting method changed. Compare the same pages again to see the change.').'</p>';
                }elseif($oldStatus!=='NOT_MEASURED'||$status!=='NOT_MEASURED')
                    $delta.='<p data-status-change="'.$oldStatus.' → '.$status.'">'.$e($label).' · '.$oldCount.' → '.$count
                        .'<br>'.$states[$oldStatus].' → '.$states[$status].'</p>';
            }
            if($code==='A19'){
                if(($evidence['self_links_excluded']??false)===true)$html.='<p>'.$t(
                    'Учитывается по одной ссылке с каждой другой выбранной страницы.',
                    'Враховано по одному посиланню з кожної іншої вибраної сторінки.',
                    'Each other selected page can count as a source only once.').'</p>';
                $pages=$evidence['selected_sample_page_count']??null;
                $dates=$evidence['link_snapshot_provenance']??[];
                $range=[];
                foreach(['earliest_captured_at','latest_captured_at'] as $key){
                    $date=$dates[$key]??null;
                    if(is_string($date)&&$date!=='')$range[]=$e($date);
                }
                if($range)$html.='<p>'.$e($d['captured']).' · '.implode(' — ',array_unique($range)).'</p>';
                if($status==='NEEDS_REVIEW')$tips[]=$t(
                    'Проверьте, с каких страниц посетители должны попадать сюда. Добавьте ссылки по теме и повторите проверку тех же страниц.',
                    'Перевірте, з яких сторінок відвідувачі мають потрапляти сюди. Додайте доречні посилання й повторіть перевірку тих самих сторінок.',
                    'Review links from pages where visitors would expect to find this page. Add relevant links and recheck the same pages.');
                elseif($status==='NOT_MEASURED')$tips[]=$t(
                    'Сохраните свежие проверки страниц и повторите сравнение ссылок.',
                    'Збережіть свіжі перевірки сторінок і повторіть порівняння посилань.',
                    'Save fresh page checks and compare their links again.');
            }elseif($code==='B26'){
                if($status==='NEEDS_REVIEW')$tips[]=$t(
                    'Сравните цели страниц и запросы в Search Console. Совпадение фраз само по себе не означает, что страницы мешают друг другу в поиске.',
                    'Порівняйте призначення сторінок і запити в Search Console. Збіг фраз сам по собі не означає, що сторінки заважають одна одній у пошуку.',
                    'Compare page intent and queries in Search Console. Shared phrases alone do not show that pages compete in search.');
                elseif($status==='NOT_MEASURED')$tips[]=$t(
                    'Укажите ключевые фразы для каждой сравниваемой страницы.',
                    'Укажіть ключові фрази для кожної сторінки порівняння.',
                    'Supply a keyword list for each page you want to compare.');
            }else{
                if($status==='NEEDS_REVIEW')$tips[]=$t(
                    'Проверьте спрос на пропущенные фразы и их связь с темой страницы. Добавьте материал, если он отвечает на вопросы посетителей.',
                    'Перевірте попит на пропущені фрази та їхню відповідність темі сторінки. Додайте матеріал, якщо він відповідає на запитання відвідувачів.',
                    'Check demand for missing phrases and their relevance to the page. Add content if it helps answer visitors’ questions.');
                elseif($status==='NOT_MEASURED')$tips[]=$t(
                    'Для поиска пропущенных фраз нужны списки ключевых слов конкурентов.',
                    'Для пошуку пропущених фраз потрібні списки ключових слів конкурентів.',
                    'Supply competitor keyword lists to check for missing phrases.');
            }
        }
        $graph=$saved['report']['canonical_factor_report']['factors']['E01']['site_graph_sample']??[];
        if(!$keywords&&(($graph['unreachable_from_explicit_root']??false)===true
            ||(is_int($graph['depth_from_explicit_root']??null)&&$graph['depth_from_explicit_root']>3))){
            $tips[]=$t('Проверьте путь от начальной страницы. Упростите переход через меню или раздел каталога.',
                'Перевірте шлях від початкової сторінки. Спростіть перехід через меню або розділ каталогу.',
                'Check the route from the starting page. Consider a shorter path through the menu or a category page.');
        }
        if(is_int($pages)&&$pages>0)$html.='<p>'.$t('Страниц в сравнении','Сторінок у порівнянні','Pages compared').' · '.$pages.'</p>';
        $html.='<p>'.($keywords?$t(
            'Сравнивались только указанные фразы. Позиции и показы в поиске не измерялись.',
            'Порівнювалися лише вказані фрази. Позиції та покази в пошуку не вимірювалися.',
            'Only the supplied phrases were compared. Search positions and impressions were not measured.')
            :($locale==='en'?'A zero count only applies to the selected sample. It does not prove a site-wide orphan.':$e($d['sitewide']))).'</p>';
        if($delta!==''){
            if(!$keywords){
                $sample=static function(array $item):array {
                    $proof=$item['report']['canonical_factor_report']['factors']['A19']['evidence']??[];
                    $times=$proof['link_snapshot_provenance']['captured_at_by_url']??[];
                    $urls=is_array($times)?array_keys($times):[];
                    sort($urls,SORT_STRING);
                    return $urls;
                };
                $here=$sample($saved);
                $priorPages=$sample($previous);
                if($here&&$priorPages&&$here!==$priorPages){
                    $delta='<p><strong>'.$t(
                        'Состав страниц изменился. Для оценки динамики повторите сравнение с тем же набором адресов.',
                        'Склад сторінок змінився. Щоб оцінити динаміку, повторіть порівняння з тим самим набором адрес.',
                        'The page selection changed. Compare the same set of URLs to measure a change.'
                    ).'</strong></p>';
                }
            }
            $prior=(int)$previous['id'];
            $href=$comparison.http_build_query($query+['report_id'=>$prior]).'#comparison-result';
            $html.='<section class="comparison-delta" aria-live="polite"><h3>'.$e($d['change']).'</h3><p><a href="'.$e($href).'">'
                .$e($d['previous']).' #'.$prior.'</a> → '.$e($d['current']).' #'.$id.'</p>'.$delta.'</section>';
        }
        $html.='<h3>'.$e($d['findings']).'</h3>';
        if($tips)$html.='<ol><li>'.implode('</li><li>',array_map($e,$tips)).'</li></ol>';
        else $html.='<p>'.$e($d['none']).'</p>';
        // The base audit owns unrelated HTML findings, including their evidence and advice.
        $target=(int)($saved['target_url_id']??0);
        $check=(int)($saved['base_report_id']??0);
        if($target>0&&$check>0){
            $href='/aivisiory/seo-preview?'.http_build_query($query+['url_id'=>$target,'check_id'=>$check]).'#result';
            $html.='<p><a href="'.$e($href).'">'.$t('Проверка HTML и рекомендации по странице',
                'Перевірка HTML та рекомендації для сторінки','Page HTML check and recommendations').'</a></p>';
        }
        if($keywords){
            foreach(['cannibalization'=>$t('Сравнить запросы по страницам','Порівняти запити за сторінками','Compare queries by page'),
                     'content_gaps'=>$t('Проверить фразы конкурентов','Перевірити фрази конкурентів','Check competitor phrases')] as $service=>$text){
                $href='/aivisiory/analysis-workspace?'.http_build_query($query+['focus_service'=>$service]+($target?['url_id'=>$target]:[]));
                $html.='<p><a href="'.$e($href).'">'.$text.'</a></p>';
            }
        }else $html.='<p><a href="'.$e($comparison.http_build_query($query)).'">'.$e($d['submit']).'</a></p>';
        return $html.'</section>';
    }
}
