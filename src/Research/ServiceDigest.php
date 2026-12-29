<?php
declare(strict_types=1);
namespace AIVisiory\Research;

use AIVisiory\ServiceWorkbench\{Catalog,Text,ServiceJourney};
use AIVisiory\LocalAnalysis\LocalReportStore;
require_once __DIR__.'/../ServiceWorkbench/Catalog.php';
require_once __DIR__.'/../ServiceWorkbench/Text.php';
require_once __DIR__.'/../ServiceWorkbench/ServiceJourney.php';
require_once __DIR__.'/../LocalAnalysis/LocalReportStore.php';

final class ServiceDigest
{
    private static function tools():array
    {
        return array_filter(Catalog::all(),static fn(array $definition)=>!isset($definition['parent_id']));
    }

    /** One last run per tool, never a site-wide severity estimate. Executor sorts fixes by priority. */
    public static function read(\PDO $db,int $tenant,int $user,int $project):array
    {
        LocalReportStore::project($db,$tenant,$user,$project);
        // Resolve a fixed number of single-row index ranges before joining the JSON payloads.
        // A correlated JSON_TABLE plan can scan all historical rows on MySQL 8.
        $parts=$args=[];
        foreach(array_keys(Catalog::all()) as $tool){
            $parts[]='(SELECT id FROM service_runs FORCE INDEX (idx_service_owner_latest)
                WHERE tenant_id=? AND project_id=? AND user_id=? AND service_id=? ORDER BY id DESC LIMIT 1)';
            array_push($args,$tenant,$project,$user,$tool);
        }
        $latest=implode(' UNION ALL ',$parts);
        $q=$db->prepare(<<<SQL
            SELECT r.id,r.service_id,r.created_at,r.state,r.source,u.url,
                JSON_EXTRACT(r.report_json,'$.recommendations[0]') AS fix,
                JSON_EXTRACT(r.report_json,'$.detail.data_quality.recommendations_suppressed') AS suppressed,
                JSON_UNQUOTE(JSON_EXTRACT(r.report_json,'$.service')) AS tool,
                JSON_UNQUOTE(JSON_EXTRACT(r.report_json,'$.project_id')) AS scope_id,
                JSON_UNQUOTE(JSON_EXTRACT(r.report_json,'$.source')) AS origin,
                JSON_UNQUOTE(JSON_EXTRACT(r.report_json,'$.status')) AS status
            FROM ($latest) latest
            STRAIGHT_JOIN service_runs r ON r.id=latest.id
            LEFT JOIN project_urls u ON u.id=r.url_id AND u.tenant_id=r.tenant_id AND u.project_id=r.project_id
            WHERE r.url_id IS NULL OR u.id IS NOT NULL
            SQL);
        $q->execute($args);
        $rows=[];
        foreach($q as $row){
            if((string)$row['scope_id']!==(string)$project || $row['tool']!==$row['service_id']
                || $row['origin']!==$row['source'] || $row['status']!==$row['state'])continue;
            $rows[$row['tool']]=$row;
        }
        return $rows;
    }

    /** First service visit. Pages are shared, checks and saved copies are personal. */
    public static function startState(\PDO $db,int $tenant,int $user,int $project):array
    {
        LocalReportStore::project($db,$tenant,$user,$project);
        $q=$db->prepare("SELECT EXISTS(SELECT 1 FROM project_urls WHERE tenant_id=? AND project_id=?) AS has_page,
            (SELECT id FROM seo_page_checks WHERE tenant_id=? AND project_id=? AND user_id=? ORDER BY id DESC LIMIT 1) AS check_id,
            (SELECT id FROM local_page_reports WHERE tenant_id=? AND project_id=? AND user_id=? ORDER BY id DESC LIMIT 1) AS copy_id");
        $q->execute([$tenant,$project,$tenant,$project,$user,$tenant,$project,$user]);
        $state=$q->fetch(\PDO::FETCH_ASSOC);
        if(!$state['has_page'])return ['stage'=>'empty'];
        if(!$state['check_id']&&!$state['copy_id'])return ['stage'=>'ready'];
        $sql=[];
        $args=[];
        foreach(['check_id'=>['seo_page_checks','checked_at'],'copy_id'=>['local_page_reports','created_at']] as $key=>[$table,$date]){
            if(!$state[$key])continue;
            $sql[]="SELECT r.id,r.url_id,u.url,r.$date AS stamp,'$key' AS kind FROM $table r
                JOIN project_urls u ON u.id=r.url_id AND u.tenant_id=r.tenant_id AND u.project_id=r.project_id
                WHERE r.id=? AND r.tenant_id=? AND r.project_id=? AND r.user_id=?";
            array_push($args,$state[$key],$tenant,$project,$user);
        }
        $q=$db->prepare(implode(' UNION ALL ',$sql).' ORDER BY stamp DESC,kind LIMIT 1');
        $q->execute($args);
        $row=$q->fetch(\PDO::FETCH_ASSOC);
        return $row?['stage'=>'checked']+$row:['stage'=>'ready'];
    }

    private static function welcome(array $state,int $project,string $lang,callable $t,callable $e):string
    {
        $stage=$state['stage']??'empty';
        $html='<div id="project-start" data-stage="'.$e($stage).'" aria-live="polite">';
        if($stage==='checked'){
            $check=$state['kind']==='check_id';
            $query=['project_id'=>$project,'lang'=>$lang];
            $link=$check?'/aivisiory/seo-action-workspace?'.http_build_query($query+['url_id'=>$state['url_id'],'check_id'=>$state['id']])
                :'/aivisiory/analysis-workspace?'.http_build_query($query+['report_id'=>$state['id']]).'#saved-report';
            return $html.'<p>'.($check?$t('Проверка страницы','Перевірка сторінки','Page check'):$t('Анализ копии HTML','Аналіз копії HTML','Saved HTML analysis'))
                .' · '.$e($state['stamp']).'<br><bdi>'.$e($state['url']).'</bdi></p><a href="'.$e($link).'">'
                .($check?$t('Посмотреть проблемы и задачи','Переглянути проблеми й завдання','Review issues and tasks'):$t('Открыть отчёт по копии','Відкрити звіт за копією','Open saved HTML report')).'</a></div>';
        }
        return $html.'<p data-step="empty"'.($stage==='empty'?'':' hidden').'>'.$t('Добавьте адрес одной страницы сайта, чтобы узнать, что мешает её продвижению.','Додайте адресу однієї сторінки сайту, щоб з’ясувати, що заважає її просуванню.','Add one page URL to find out what could limit its visibility.').'</p>'
            .'<p data-step="ready"'.($stage==='ready'?'':' hidden').'>'.$t('Выберите сохранённую страницу и запустите проверку. В отчёте вы увидите проблемы и способы их исправить.','Виберіть збережену сторінку й запустіть перевірку. У звіті ви побачите проблеми та способи їх усунення.','Choose a saved page and run a check to see issues and how to fix them.').'</p></div>';
    }

    public static function render(array $rows,int $project,string $lang,array $start=[]):string
    {
        $i=match($lang){'ru'=>0,'uk','ua'=>1,default=>2};
        $t=static fn(...$labels)=>$labels[$i];
        $e=static fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        // Keep one card per parent, but link to the latest report in its family.
        // Child modes retain their own identifiers for guidance and saved-report lookup.
        $catalog=self::tools();
        $all=Catalog::all();
        $selected=[];
        foreach($rows as $mode=>$candidate){
            $parent=$all[$mode]['parent_id']??$mode;
            if(!isset($catalog[$parent]))continue;
            if(!isset($selected[$parent])||(int)$candidate['id']>(int)$rows[$selected[$parent]]['id'])
                $selected[$parent]=$mode;
        }
        $links=[];$next=null;$incomplete=null;$count=0;
        foreach($catalog as $tool=>$definition){
            $title=$e(Catalog::title($tool,$lang,$catalog));
            $mode=$selected[$tool]??$tool;
            $row=$rows[$mode]??null;
            if($mode!==$tool)$title.=' · '.$e(Catalog::title($mode,$lang,$all));
            $href=Text::link($project,$lang);
            $label=$t('Начать','Розпочати','Start');
            $order=6;
            if(!$row){
                $href.='&focus_service='.$tool.'#service-workbench';
            }else{
                ++$count;
                $href=Text::link($project,$lang,(int)$row['id']).'#service-content';
                $fix=json_decode($row['fix']??'null',true);
                $need=$row['state']!=='PARTIAL'||!in_array($row['suppressed'],[null,'false','0'],true);
                $label=$need?$t('Добавьте данные','Додайте дані','Add data'):$t('Посмотреть отчёт','Переглянути звіт','View report');
                $order=$need?4:5;
                if($need && (int)$row['id']>($incomplete['id']??0)){
                    $incomplete=['id'=>(int)$row['id'],'title'=>$title,'href'=>$e($href)];
                }
                if(!$need && in_array($row['source'],['USER_SUPPLIED_HTML','USER_SUPPLIED_DATA','USER_IMPORTED','USER_IMPORTED_DATA','USER_IMPORTED_AI_OBSERVATIONS'],true)
                    && is_string($fix['recommended_fix']??null) && trim($fix['recommended_fix'])!==''
                    && in_array($fix['priority']??null,['P0','P1','P2','P3'],true)){
                    $label=$fix['priority'];
                    $order=(int)$label[1];
                    $rank=[$order,-(int)$row['id']];
                    if(!$next||$rank<$next['rank']){
                        $guide=ServiceJourney::guide(['service'=>$mode,'status'=>'PARTIAL','recommendations'=>[$fix]],$lang);
                        $plan='/aivisiory/seo-action-workspace?'.http_build_query([
                            'project_id'=>$project,'lang'=>$lang,'plan'=>1,'from_report'=>(int)$row['id']
                        ]).'#service-step';
                        $next=['rank'=>$rank,'html'=>'<p><strong>'.$label.' · '.$title.'</strong> · '.$e(Text::source($row['source'],$lang))
                            .' · '.$e($row['created_at']).'</p>'.($row['url']?'<p dir="auto">'.$e($row['url']).'</p>':'')
                            .'<p>'.$e($guide['problem']).' <strong>'.$e($guide['action']).'</strong></p><p>'.$e($guide['tip']).'</p>'
                            .'<div class="line"><a class="button" href="'.$e($plan).'">'.$t('Открыть задачу в плане','Відкрити завдання в плані','Open task in plan').'</a>'
                            .'<a href="'.$e($href).'">'.$t('Проверить рекомендацию','Перевірити рекомендацію','Review recommendation').'</a></div>'];
                    }
                }
                $label.=' · '.substr($row['created_at'],0,10);
            }
            $links[$order][]='<li><a href="'.$e($href).'">'.$title.' — '.$e($label).'</a></li>';
        }
        ksort($links);
        $heading=$count?$t('Приоритет по последним отчётам','Пріоритет за останніми звітами','Priority from recent reports')
            :$t('Следующий шаг','Наступний крок','Next step');
        if($next){
            $body=$next['html'];
        }elseif($incomplete){
            $body='<p><strong>'.$incomplete['title'].'</strong> · '
                .$t('Данных пока недостаточно для вывода. Проверьте, чего не хватает в отчёте.',
                    'Даних поки недостатньо для висновку. Перевірте, чого бракує у звіті.',
                    'There is not enough evidence for a conclusion yet. Check the report for missing inputs.')
                .'</p><a href="'.$incomplete['href'].'">'.$t('Проверить данные','Перевірити дані','Check inputs').'</a>';
        }elseif($count){
            $body='<p>'.$t('Проверьте данные и даты отчётов перед выбором задачи.','Перевірте дані та дати звітів перед вибором завдання.','Check report inputs and dates before choosing a task.').'</p>';
        }else{
            $body=self::welcome($start,$project,$lang,$t,$e);
        }
        return '<section class="panel" id="report-overview"><h2>'.$heading.'</h2>'.$body
            .'<details><summary>'.$t('Последний отчёт каждого сервиса','Останній звіт кожного сервісу','Latest report per service')
            .' · '.$count.' / '.array_sum(array_map('count',$links)).'</summary><ul>'.implode('',array_merge(...array_values($links))).'</ul></details></section>';
    }
}
