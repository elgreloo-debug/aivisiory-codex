<?php
declare(strict_types=1);
namespace AIVisiory\Dashboard;

use AIVisiory\Ui\CheckScore;
use AIVisiory\Account\WorkspaceReturn;
require_once __DIR__.'/../Account/WorkspaceReturn.php';
require_once __DIR__.'/PageLanguage.php';
use AIVisiory\Seo\StoredFactorCoverage;
require_once __DIR__.'/../Seo/StoredFactorCoverage.php';
require_once __DIR__.'/../Ui/CheckScore.php';

final class ProjectOverview
{
    private const SIZE=4;
    private const FROM=' FROM project_urls pu '.CheckScore::LATEST.' WHERE pu.tenant_id=? AND pu.project_id=?';
    private const FILTERS=[
        'all'=>'1','pending'=>'c.id IS NULL','issues'=>'c.issues>0',
        'clear'=>'c.issues=0 AND c.passed>0','unrated'=>'c.issues=0 AND c.passed=0'
    ];

    private static function counts(\PDO $db,string $from,array $args):array
    {
        $q=$db->prepare('SELECT COUNT(*) AS total,COUNT(c.id) AS checked,
            COUNT(IF(c.issues>0,1,NULL)) AS issues,COUNT(IF(c.issues=0 AND c.passed>0,1,NULL)) AS clear,
            SUM(pu.id) AS url_ids,SUM(c.id) AS check_ids,
            SUM(c.issues) AS findings,MAX(c.checked_at) AS latest'.$from);
        $q->execute($args);
        $counts=$q->fetch(\PDO::FETCH_ASSOC);
        // New checks have increasing IDs even when timestamps and scores are identical.
        // Reuse the aggregate over the matched URLs, without loading the report bodies.
        $counts['revision']=hash('sha256',json_encode($counts,JSON_THROW_ON_ERROR));
        unset($counts['url_ids'],$counts['check_ids']);
        $counts['all']=$counts['total'];
        $counts['unrated']=$counts['checked']-$counts['clear']-$counts['issues'];
        $counts['pending']=$counts['total']-$counts['checked'];
        return $counts;
    }

    /** One bounded page, after the dashboard has verified active project membership. */
    public static function pageList(\PDO $db,int $tenant,int $project,array $input):array
    {
        $queue=$input['queue']??'all';
        $search=$input['queue_search']??'';
        $sort=$input['queue_sort']??'issues';
        $direction=$input['queue_dir']??'desc';
        $page=filter_var($input['queue_page']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if(!$page||!is_string($queue)||!isset(self::FILTERS[$queue])||
           !is_string($search)||!mb_check_encoding($search,'UTF-8')||mb_strlen($search,'UTF-8')>2048||
           preg_match('/[[:cntrl:]]/u',$search)||!in_array($direction,['asc','desc'],true))
            throw new \InvalidArgumentException('INVALID_FILTER');
        $search=trim($search);
        $dir=$direction==='asc'?'ASC':'DESC';
        // Keep missing scores, unchecked URLs and unrated checks after measured values.
        $order=match($sort){
            'url'=>"pu.url $dir",
            'issues'=>"c.id IS NULL,(c.issues+c.passed=0),c.issues $dir,c.checked_at DESC",
            'score'=>"score IS NULL,score $dir,c.checked_at DESC",
            'date'=>"c.checked_at IS NULL,c.checked_at $dir",
            default=>throw new \InvalidArgumentException('INVALID_SORT')
        };
        $from=self::FROM;
        $args=[$tenant,$project];
        if($search!==''){
            $from.=" AND pu.url LIKE ? ESCAPE '!'";
            $args[]='%'.strtr($search,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
        }
        $counts=self::counts($db,$from,$args);
        if(isset($input['queue_revision'])){
            $revision=$input['queue_revision'];
            if(!is_string($revision)||!preg_match('/^[0-9a-f]{64}$/D',$revision))
                throw new \InvalidArgumentException('INVALID_FILTER');
            if($revision!==$counts['revision'])$page=1;
        }
        $pages=max(1,(int)ceil($counts[$queue]/self::SIZE));
        $page=min($page,$pages);
        $offset=($page-1)*self::SIZE;
        $q=$db->prepare('SELECT pu.id,pu.url,c.id AS check_id,c.issues,c.passed,c.checked_at,'.CheckScore::VALUE.' AS score'.$from.
            ' AND '.self::FILTERS[$queue].' ORDER BY '.$order.',c.id DESC,pu.id DESC LIMIT '.self::SIZE.' OFFSET '.$offset);
        $q->execute($args);
        $rows=$q->fetchAll(\PDO::FETCH_ASSOC);
        // Read only the four visible snapshot summaries, without sorting full reports.
        $ids=array_values(array_filter(array_column($rows,'check_id')));
        if($ids){
            $marks=implode(',',array_fill(0,count($ids),'?'));
            $q=$db->prepare("SELECT c.id,c.url_id,c.report_json->'$.factor_coverage_summary' AS summary
              FROM seo_page_checks c JOIN project_urls u ON u.id=c.url_id
                AND u.project_id=c.project_id AND u.tenant_id=c.tenant_id
              WHERE c.tenant_id=? AND c.project_id=? AND c.id IN ($marks)
                AND BINARY (c.report_json->>'$.url')=BINARY u.url
                AND JSON_LENGTH(c.report_json,'$.canonical_factor_report.factors')=349");
            $q->execute([$tenant,$project,...$ids]);
            while($entry=$q->fetch(\PDO::FETCH_ASSOC)){
                $coverage=StoredFactorCoverage::read(['factor_coverage_summary'=>json_decode((string)$entry['summary'],true)]);
                if(!$coverage)continue;
                foreach($rows as $index=>$row){
                    if($row['check_id']===$entry['id']&&$row['id']===$entry['url_id']){
                        $rows[$index]['coverage']=array_intersect_key($coverage,array_flip(['measured','needs_review','not_measured']));
                    }
                }
            }
        }
        $query=['queue'=>$queue,'queue_page'=>$page,'queue_search'=>$search,'queue_sort'=>$sort,'queue_dir'=>$direction];
        PageLanguage::annotate($db,$tenant,$project,$rows);
        return compact('counts','rows','page','pages','queue','query');
    }

    /** Called only for the accessible project resolved by ProjectRepository. */
    public static function load(\PDO $db,int $tenant,int $user,int $project,mixed $queue,int $page,array $input=[]):array
    {
        $list=self::pageList($db,$tenant,$project,['queue'=>$queue,'queue_page'=>$page]+$input);
        $query=$list['query'];
        $from=self::FROM;
        $stats=$query['queue_search']===''?$list['counts']:self::counts($db,$from,[$tenant,$project]);
        // One current snapshot per URL, independent of the queue and history filters.
        // Fetch only scalar columns. Never copy report payloads into these lists.
        $recent=$priority=[];
        if($stats['checked']){
            $select='SELECT pu.id,pu.url,c.id AS check_id,c.checked_at,c.issues,c.passed'.$from;
            $q=$db->prepare($select.' AND c.id IS NOT NULL ORDER BY c.checked_at DESC,c.id DESC LIMIT 3');
            $q->execute([$tenant,$project]);
            $recent=$q->fetchAll(\PDO::FETCH_ASSOC);
            if($stats['issues']){
                if($list['page']===1&&in_array($queue,['all','issues'],true)&&$query['queue_search']===''&&
                    $query['queue_sort']==='issues'&&$query['queue_dir']==='desc'){
                    foreach(array_slice($list['rows'],0,3) as $row)if($row['issues'])$priority[]=$row;
                }else{
                    $q=$db->prepare($select.' AND c.issues>0 ORDER BY c.issues DESC,c.checked_at DESC,c.id DESC LIMIT 3');
                    $q->execute([$tenant,$project]);
                    $priority=$q->fetchAll(\PDO::FETCH_ASSOC);
                }
            }
        }
        $q=$db->prepare('SELECT COUNT(*) FROM service_runs WHERE tenant_id=? AND project_id=? AND user_id=?');
        $q->execute([$tenant,$project,$user]);
        $reports=(int)$q->fetchColumn();
        $q=$db->prepare("SELECT pu.id FROM projects p JOIN project_urls pu
          ON pu.tenant_id=p.tenant_id AND pu.project_id=p.id
          AND pu.url_hash=UNHEX(SHA2(CONCAT('https://',p.hostname,'/'),256))
          WHERE p.tenant_id=? AND p.id=?");
        $q->execute([$tenant,$project]);
        $home=(int)$q->fetchColumn();
        $imports=$reports?self::imports($db,$tenant,$user,$project):[];
        return $list+compact('imports','home','stats','reports','recent','priority');
    }

    /** Each link represents one private import, never the sum of different uploads. */
    private static function imports(\PDO $db,int $tenant,int $user,int $project):array
    {
        $q=$db->prepare("SELECT r.id,r.url_id,r.import_period_end AS end_day,
            r.report_json->>'$.detail.period.start' AS start_day,
            r.report_json->>'$.metrics.sessions' AS sessions,
            r.report_json->>'$.metrics.views' AS views,
            r.report_json->>'$.detail.method' AS method,
            r.report_json->>'$.metrics.clicks' AS clicks,
            r.report_json->>'$.metrics.impressions' AS impressions
            FROM service_runs r
            JOIN projects p ON p.tenant_id=r.tenant_id AND p.id=r.project_id AND p.archived_at IS NULL
            JOIN project_memberships pm ON pm.tenant_id=r.tenant_id AND pm.project_id=r.project_id
              AND pm.user_id=r.user_id AND pm.revoked_at IS NULL
            JOIN tenant_memberships tm ON tm.tenant_id=r.tenant_id AND tm.user_id=r.user_id AND tm.revoked_at IS NULL
            WHERE r.tenant_id=? AND r.project_id=? AND r.user_id=? AND r.service_id=?
              AND (r.url_id IS NOT NULL)=? AND r.import_period_end<=UTC_DATE()
            ORDER BY r.import_period_end DESC,r.id DESC LIMIT 1");
        $imports=[];
        foreach([0,1] as $pageOnly)foreach(['ga4'=>['sessions'],'gsc'=>['clicks','impressions']] as $key=>$fields){
            $q->execute([$tenant,$project,$user,$key,$pageOnly]);
            $row=$q->fetch(\PDO::FETCH_ASSOC);
            if(!$row)continue;
            foreach(['start_day','end_day'] as $day){
                if(!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',(string)$row[$day],$parts)
                    ||!checkdate((int)$parts[2],(int)$parts[3],(int)$parts[1]))continue 2;
            }
            if($row['start_day']>$row['end_day'])continue;
            if($key==='ga4' && $row['method']==='PROJECT_TITLE_TOTALS')$fields=['views'];
            foreach($fields as $field)if(!ctype_digit((string)$row[$field]))continue 2;
            $imports[$pageOnly?$key.'_page':$key]=$row;
        }
        return $imports;
    }

    private static function reportUrl(int $project,array $row,string $lang):string
    {
        return '/aivisiory/seo-preview?'.http_build_query(['project_id'=>$project,'url_id'=>$row['id'],
            'check_id'=>$row['check_id'],'lang'=>$lang]).'#result';
    }

    public static function highlights(array $data,int $project,string $lang):string
    {
        if(empty($data['recent']))return '';
        $t=static fn($ru,$uk,$en)=>match($lang){'ru'=>$ru,'uk'=>$uk,default=>$en};
        $e=static fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $base='/aivisiory/dashboard?'.http_build_query(['project_id'=>$project,'lang'=>$lang]);
        $out='<div class="v-pair v-equal" id="project-highlights">';
        foreach(['recent','priority'] as $kind){
            $priority=$kind==='priority';
            $title=$priority?$t('Страницы с проблемами','Сторінки з проблемами','Pages with issues'):
                $t('Последние анализы','Останні аналізи','Latest analyses');
            $all=$base.($priority?'&queue=issues#project-overview':'#recent-reports');
            $out.='<section class="v-card"><h2>'.$title.'<a class="v-more" href="'.$e($all).'">'.
                $t('Смотреть все','Переглянути всі','View all').' →</a></h2>';
            $description=$priority?
                $t('Сначала страницы с наибольшим числом ошибок HTML.','Спочатку сторінки з найбільшою кількістю помилок HTML.','Pages with the most HTML issues appear first.'):
                $t('Последняя проверка каждого адреса по дате.','Остання перевірка кожної адреси за датою.','The latest check for each URL, newest first.');
            $hint=$priority?
                $t('Откройте отчёт, исправьте замечания и повторите проверку. После успешной проверки страница исчезнет из этого списка.',
                   'Відкрийте звіт, виправте помилки й повторіть перевірку. Після успішної перевірки сторінка зникне з цього списку.',
                   'Open the report, fix the issues and check the page again. Pages leave this list after a successful recheck.'):
                $t('Здесь собраны результаты по всему проекту. Фильтры истории меняют графики и таблицу ниже, но не этот список.',
                   'Тут зібрано результати всього проєкту. Фільтри історії змінюють графіки й таблицю, але не цей список.',
                   'These results cover the entire project. History filters affect the charts and table while this list stays current.');
            $out.='<p class="av-help-subtitle">'.$description.'</p><details class="av-help-note" data-topic="'.
                ($priority?'monitor':'audit').'"><summary>'.$t('Что это и для чего','Що це і для чого','What it is and why it matters').
                '</summary><p>'.$hint.'</p></details>';
            foreach($data[$kind] as $row){
                $href=self::reportUrl($project,$row,$lang);
                $issues=(int)$row['issues'];
                $known=$issues>0||$row['passed']>0;
                $badge=$known?$t('Ошибки','Помилки','Issues').' · '.$issues:$t('Нет оценки','Немає оцінки','Not scored');
                $out.='<a class="v-row" href="'.$e($href).'"><span>'.$e($row['url']).'<time datetime="'.
                    $e(str_replace(' ','T',$row['checked_at'])).'Z">'.$e($row['checked_at']).' UTC</time></span><b class="'.
                    ($issues?'v-warn':($known?'v-ok':'av-unrated')).'">'.$badge.'</b></a>';
            }
            if(!$data[$kind]&&empty($data['stats']['clear'])){
                $out.='<p>'.$t('Нет проверок с оценкой.','Немає перевірок з оцінкою.','No scored checks yet.').'</p>';
            }elseif(!$data[$kind]){
                $out.='<p>'.$t('Последние проверки HTML пройдены.','Останні перевірки HTML пройдено.','The latest HTML checks passed.').'</p>';
            }
            $out.='</section>';
        }
        return $out.'</div>';
    }

    /** Shared by the initial dashboard and the scoped JSON response. */
    public static function listContent(array $data,int $project,string $lang):string
    {
        $t=static fn($ru,$uk,$en)=>match($lang){'ru'=>$ru,'uk'=>$uk,default=>$en};
        $e=static fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $stats=$data['counts']??$data['stats'];
        $page=$data['page']??1;
        $params=$data['query']??['queue'=>$data['queue'],'queue_sort'=>'issues','queue_dir'=>'desc','queue_search'=>''];
        $base=['lang'=>$lang,'project_id'=>$project];
        $query='?'.$e(http_build_query($base));
        $work='/aivisiory/analysis-workspace'.$query;
        $action='/aivisiory/seo-action-workspace'.$query;
        $filter=static fn(array $overrides)=>'/aivisiory/dashboard?'.$e(http_build_query(
            $base+$overrides+['queue_page'=>1]+$params+($data['keep']??[]))).'#project-overview';
        $total=(int)$stats[$data['queue']];
        $first=$total?($page-1)*self::SIZE+1:0;
        $out='<div id="av-page-results" data-revision="'.$e($stats['revision']??'').'" data-page="'.$page.'" data-first="'.$first.'" data-total="'.$total.'"><div class="av-filters">';
        $labels=['all'=>$t('Все','Усі','All'),'issues'=>$t('Ошибки HTML','Помилки HTML','HTML issues'),
            'pending'=>$t('Без проверки','Без перевірки','Unchecked'),'clear'=>$t('Без ошибок HTML','Без помилок HTML','No HTML issues')];
        if(!empty($stats['unrated'])||$data['queue']==='unrated')$labels['unrated']=$t('Нет оценки','Немає оцінки','Not scored');
        foreach($labels as $key=>$label){
            $out.='<a data-queue-nav="filter" data-key="'.$key.'" href="'.$filter(['queue'=>$key]).'"'.
                ($key===$data['queue']?' aria-current="true"':'').'>'.$label.' <b>'.(int)$stats[$key].'</b></a>';
        }
        $out.='</div><nav class="av-page-sort" aria-label="'.$t('Сортировка страниц','Сортування сторінок','Sort pages').'">';
        $columns=['url'=>'URL','issues'=>$t('Ошибки','Помилки','Issues'),
            'score'=>$t('Оценка','Оцінка','Score'),'date'=>$t('Дата проверки','Дата перевірки','Check date')];
        foreach($columns as $key=>$label){
            $active=$params['queue_sort']===$key;
            $asc=$active?$params['queue_dir']==='desc':$key==='url';
            $title=$label.' · '.($asc?$t('По возрастанию','За зростанням','Ascending'):$t('По убыванию','За спаданням','Descending'));
            $href=$filter(['queue_sort'=>$key,'queue_dir'=>$asc?'asc':'desc']);
            $out.='<a data-queue-nav="sort" data-key="'.$key.'" href="'.$href.'" title="'.$title.'"'.
                ($active?' aria-current="true"':'').'>'.$label.($active?($asc?' ↓':' ↑'):'').'</a>';
        }
        $out.='</nav>';
        if($data['queue']==='clear' && $total){
            $out.='<p class="av-check-scope">'.$t(
                'Оценка учитывает базовые проверки HTML. Дубли текста и язык страницы проверяются отдельно.',
                'Оцінка враховує базові перевірки HTML. Дублі тексту й мову сторінки перевіряємо окремо.',
                'The score covers basic HTML checks. Duplicate text and page language are checked separately.'
            ).'</p>';
        }
        if($data['rows']&&!$stats['checked']&&$params['queue_search']===''&&$page===1){
            $out.='<div class="av-first-page"><strong>'.$t('Страницы готовы к проверке','Сторінки готові до перевірки','Pages ready to check').'</strong><p>'.
                $t('Выберите страницу ниже и нажмите «Проверить». Здесь появятся её SEO-оценка и список ошибок.',
                   'Виберіть сторінку нижче й натисніть «Перевірити». Тут з’являться її SEO-оцінка та список помилок.',
                   'Choose a page below and select Analyze. Its SEO score and issues will appear here.').'</p></div>';
        }
        $out.='<div class="av-page-rows">';
        foreach($data['rows'] as $row){
            $id=(int)$row['id'];
            $run=$work.'&amp;url_id='.$id.'#check-page';
            $done=$row['check_id']!==null;
            $href=$done?$action.'&amp;url_id='.$id.'&amp;check_id='.(int)$row['check_id']:$run;
            $status=!$done?$t('Ожидает анализа','Очікує аналізу','Awaiting analysis'):
                ($row['issues']?$t('Ошибки','Помилки','Issues').' · '.(int)$row['issues']:$t('HTML в норме','HTML у нормі','HTML passed'));
            $review=isset($row['duplicate'])||isset($row['text_language'])||isset($row['language_conflict']);
            if($done && !$row['issues'] && $review)$status='HTML';
            $unrated=$done&&!$row['issues']&&!$row['passed'];
            if($unrated)$status=$t('Нет оценки','Немає оцінки','Not scored');
            $date=$done&&!empty($row['checked_at'])?
                '<time datetime="'.$e(str_replace(' ','T',$row['checked_at'])).'Z">'.$e($row['checked_at']).' UTC</time>':'';
            $out.='<div class="av-url" data-page-id="'.$id.'"><a href="'.$href.'">'.$e($row['url']).$date.'</a><a class="'.(!$done?'av-pending':($row['issues']?'av-issues':($unrated?'av-unrated':'av-clear'))).'" href="'.$href.'">'.$status.
                ($row['score']===null?'':' · '.round((float)$row['score']).'/100').'</a><a href="'.$run.'">'.
                ($done?$t('Повторить','Повторити','Recheck'):$t('Проверить','Перевірити','Analyze')).' →</a>';
            $out.='<div class="av-factor-links"><a href="'.$work.'&amp;url_id='.$id.'#page-keywords">'.
                $t('Ключевые слова','Ключові слова','Keywords').'</a>';
            if(isset($row['duplicate'])){
                $peer=$row['duplicate'];
                $out.='<a class="page-warning" href="'.$action.'&amp;url_id='.$peer['id'].'&amp;check_id='.$peer['check_id'].'">'.
                    $t('Дубль текста','Дубль тексту','Duplicate text').' · '.$e(parse_url($peer['url'],PHP_URL_PATH)).' →</a>';
            }
            if(isset($row['language_conflict'])){
                $conflict=$row['language_conflict'];
                $out.='<a class="page-warning page-language-conflict" href="'.$href.'#factor-N11">'.
                    $t('Язык HTML не совпадает с адресом','Мова HTML не збігається з адресою','Language mismatch between HTML and URL').
                    ' · '.$e($conflict['prefix']).' · lang=&quot;'.$e($conflict['tag']).'&quot; →</a>';
            }
            if(isset($row['text_language'])){
                $version=match($row['expected_language']){
                    'en'=>$t('в английской версии','в англійській версії','the English page'),
                    'ru'=>$t('в русской версии','у російській версії','the Russian page'),
                    default=>$t('в украинской версии','в українській версії','the Ukrainian page')
                };
                $observed=match($row['text_language']){
                    'en'=>$t('английский','англійську','English'),
                    'ru'=>$t('русский','російську','Russian'),
                    default=>$t('украинский','українську','Ukrainian')
                };
                $out.='<span class="page-warning">'.$t('Проверьте перевод','Перевірте переклад','Check translation').
                    ' · '.$version.$t(' текст похож на ',' текст схожий на ',' appears to be in ').$observed.'</span>';
            }
            if(isset($row['coverage'])){
                $coverage=$row['coverage'];
                $out.='<a href="'.$href.'#factor-measured">'.
                    $t('Измерено факторов','Виміряно факторів','Factors measured').' · '.$coverage['measured'].'/349</a>';
                foreach(['needs_review'=>['review',$t('Требуют внимания','Потребують уваги','To review')],
                         'not_measured'=>['missing',$t('Нужны данные','Потрібні дані','Data needed')]] as $key=>[$hash,$label]){
                    if($coverage[$key])$out.='<a href="'.$href.'#factor-'.$hash.'">'.$label.' · '.$coverage[$key].'</a>';
                }
            }
            $out.='</div></div>';
        }
        if(!$data['rows']&&!$stats['all']&&$params['queue_search']===''){
            $out.='<div class="av-first-page"><strong>'.$t('С чего начать проверку сайта','Як почати перевірку сайту','Start your site review').'</strong><p>'.
                $t('Добавьте адрес важной страницы. После проверки вы увидите ошибки в заголовках, описании и ссылках и сможете составить план исправлений.',
                   'Додайте адресу важливої сторінки. Після перевірки ви побачите помилки в заголовках, описі та посиланнях і зможете скласти план виправлень.',
                   'Add a page that matters to your business. After a check, review issues in headings, descriptions and links and build a plan to fix them.').
                '</p><a href="'.$work.'#page-intake">'.$t('Добавить страницу','Додати сторінку','Add a page').' →</a></div>';
        }elseif(!$data['rows'])$out.='<p>'.$t('Нет страниц для этого фильтра.','Немає сторінок для цього фільтра.','No pages match this filter.').'</p>';
        $out.='</div><div class="av-pages-head av-page-foot"><a href="'.$action.'&amp;plan=1">'.
            $t('План исправлений','План виправлень','Fix plan').' →</a>';
        if($page>1)$out.='<a href="'.$filter(['queue_page'=>$page-1]).'" data-queue-nav="back">← '.$t('Назад','Назад','Back').'</a>';
        $out.='<span class="av-page-range">'.($total?$first.'–'.min($total,$page*self::SIZE).' / ':'').$total.'</span>';
        if($page<$data['pages']){
            $out.='<a class="av-page-more" data-queue-nav="more" href="'.$filter(['queue_page'=>$page+1]).'">'.
                '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 6 6 6 6-6M6 13l6 6 6-6"/></svg>'.
                $t('Показать ещё','Показати ще','Show more').'</a>';
        }
        return $out.'</div></div>';
    }

    public static function render(array $scope,array $project,string $lang):string
    {
        $t=static fn($ru,$uk,$en)=>match($lang){'ru'=>$ru,'uk'=>$uk,default=>$en};
        $e=static fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $data=$scope['overview'];
        $stats=$data['stats'];
        $query='?lang='.$lang.'&amp;project_id='.(int)$project['id'];
        $work='/aivisiory/analysis-workspace'.$query;
        $params=$data['query']??['queue'=>$data['queue'],'queue_sort'=>'issues','queue_dir'=>'desc','queue_search'=>''];
        $out='<div id="project-overview"><section class="av-pages"><div class="av-pages-head"><h2>'.
            $t('Страницы сайта','Сторінки сайту','Site pages').'</h2><a href="'.$work.'#page-intake">＋ '.
            $t('Добавить страницы','Додати сторінки','Add pages').'</a></div>';
        if($stats['latest']){
            $latest=$data['recent'][0]??null;
            $href=$latest?self::reportUrl((int)$project['id'],$latest,$lang):'#recent-reports';
            $out.='<a class="av-latest" href="'.$e($href).'">'.$t('Последняя проверка','Остання перевірка','Latest check').' · '.$e($latest['checked_at']??$stats['latest']).' UTC</a> <span> · '.$t('Ошибок HTML','Помилок HTML','HTML issues').' '.(int)$stats['findings'].'</span>';
        }
        $searchLabel=$t('Поиск по адресу страницы','Пошук за адресою сторінки','Search by page URL');
        // The login handler revalidates the original identity and project membership.
        $resume=session_status()===PHP_SESSION_ACTIVE?WorkspaceReturn::issue($_SESSION,(int)$project['id']):'';
        $out.='<form id="av-page-search" data-resume="'.$e($resume).'" role="search" aria-label="'.$searchLabel.'" method="get" action="/aivisiory/dashboard#project-overview">';
        $hidden=['lang'=>$lang,'project_id'=>(int)$project['id']]+$params;
        foreach($data['keep']??[] as $name=>$value)$hidden['keep_'.$name]=$value;
        unset($hidden['queue_page'],$hidden['queue_search']);
        foreach($hidden as $key=>$value)$out.='<input type="hidden" name="'.$e($key).'" value="'.$e($value).'">';
        $out.='<input id="av-page-query" type="search" name="queue_search" value="'.$e($params['queue_search']).
            '" maxlength="2048" aria-label="'.$searchLabel.'" placeholder="'.$searchLabel.'" autocomplete="off" spellcheck="false" aria-controls="av-page-results">'.
            '<button type="submit" aria-label="'.$t('Найти страницы','Знайти сторінки','Find pages').'">'.
            '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/></svg></button></form>'.
            '<div id="av-page-notice" role="status" aria-live="polite"></div>'.self::listContent($data,(int)$project['id'],$lang);
        $out.='</section><section id="project-sources"><h2>'.$t('Домен и подключения','Домен і підключення','Domain and connections').'</h2>'.
            ($data['home']?'<a href="'.$work.'&amp;url_id='.$data['home'].'#check-page">'.$e($project['hostname']).' →</a>':'<strong>'.$e($project['hostname']).'</strong>').' · '.$t('добавлен','додано','added').' '.$e(substr($project['created_at'],0,10)).
            '<div class="av-counts"><a href="#recent-reports">'.$t('Проверки','Перевірки','Checks').' · '.(int)$project['analysis_count'].'</a>'.
            '<a href="#service-history">'.$t('Мои отчёты','Мої звіти','My reports').' · '.$data['reports'].'</a>'.
            '<a href="'.$work.'#standard-google-export">'.$t('Загрузить отчёты Google','Завантажити звіти Google','Upload Google reports').' →</a>'.
            '<a href="'.$work.'#gsc-external-links">'.$t('Внешние ссылки','Зовнішні посилання','External links').' →</a></div>';
        $services=['ga4'=>'Google Analytics 4','gsc'=>'Search Console','merchant'=>'Merchant Center'];
        $enabled=isset($scope['sources']);
        $google=$work.'&amp;google=1#';
        if($enabled){
            $cta=array_intersect(array_keys($services),$scope['sources'])
                ?$t('Настроить Google','Налаштувати Google','Google settings')
                :$t('Подключить Google','Підключити Google','Connect Google');
            $out.='<a class="btn btn-subtle w-100 mb-3 gap-2 text-wrap" href="'.$google.'google-connect">'.
                '<img src="/aivisiory/assets/vendor/simple-icons/google.svg" alt="" width="17" height="17">'.$cta.'</a>';
        }
        foreach($services as $key=>$label){
            $summary='';
            foreach(['','_page'] as $suffix){
                $import=$data['imports'][$key.$suffix]??null;
                if(!$import)continue;
                $format=static fn($n)=>number_format((int)$n,0,'.',$lang==='en'?',':"\u{00A0}");
                $values=$key==='ga4'
                    ?(($import['method']??null)==='PROJECT_TITLE_TOTALS'
                        ?$t('Просмотры','Перегляди','Views').' · '.$format($import['views'])
                        :$t('Сеансы','Сеанси','Sessions').' · '.$format($import['sessions']))
                    :$t('Клики','Кліки','Clicks').' · '.$format($import['clicks']).' / '.
                        $t('Показы','Покази','Impressions').' · '.$format($import['impressions']);
                $period=$import['start_day']===$import['end_day']?$import['end_day']:$import['start_day'].' – '.$import['end_day'];
                $scopeLabel=$suffix?$t('Страница','Сторінка','Page').' #'.(int)$import['url_id']:$t('Проект','Проєкт','Project');
                $summary.='<a class="av-import-summary" data-import="'.$key.$suffix.'" href="'.$work.'&amp;service_report_id='.(int)$import['id'].'">'.
                    '<strong>'.$scopeLabel.' · '.$values.' →</strong><small>'.$t('Данные из файла','Дані з файлу','Imported data').' · '.$e($period).'</small></a>';
            }
            if(!$enabled&&$key!=='merchant'){
                $out.='<a class="av-source" href="'.$work.'&amp;focus_service='.$key.'#service-workbench">'.$label.'<span>'.$t('Импорт','Імпорт','Import').' →</span></a>'.$summary;
                continue;
            }
            $selected=$enabled&&in_array($key,$scope['sources'],true);
            $state=!$enabled?$t('Недоступно','Недоступно','Unavailable'):
                ($selected?$t('Выбрано','Вибрано','Selected'):$t('Настроить','Налаштувати','Set up'));
            $tag=$enabled?'a':'div';
            $out.='<'.$tag.' class="av-source"'.($selected?' data-selected="true"':'').($enabled?' href="'.$google.$key.'"':'').'>'.$label.'<span>'.$state.'</span></'.$tag.'>'.$summary;
        }
        return $out.'<a class="av-source" href="'.$work.'#pagespeed-connect">PageSpeed Insights<span>'.$t('Открыть','Відкрити','Open').' →</span></a></section></div>';
    }
}
