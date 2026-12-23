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
        foreach(array_keys(self::tools()) as $tool){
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

    public static function render(array $rows,int $project,string $lang):string
    {
        $i=match($lang){'ru'=>0,'uk','ua'=>1,default=>2};
        $t=static fn(...$labels)=>$labels[$i];
        $e=static fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $catalog=self::tools();
        $links=[];$next=null;$count=0;
        foreach($catalog as $tool=>$definition){
            $title=$e(Catalog::title($tool,$lang,$catalog));
            $row=$rows[$tool]??null;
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
                if(!$need && in_array($row['source'],['USER_SUPPLIED_HTML','USER_SUPPLIED_DATA','USER_IMPORTED','USER_IMPORTED_DATA','USER_IMPORTED_AI_OBSERVATIONS'],true)
                    && is_string($fix['recommended_fix']??null) && trim($fix['recommended_fix'])!==''
                    && in_array($fix['priority']??null,['P0','P1','P2','P3'],true)){
                    $label=$fix['priority'];
                    $order=(int)$label[1];
                    $rank=[$order,-(int)$row['id']];
                    if(!$next||$rank<$next['rank']){
                        $guide=ServiceJourney::guide(['service'=>$tool,'status'=>'PARTIAL','recommendations'=>[$fix]],$lang);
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
        $fallback=$count?$t('Проверьте данные и даты отчётов перед выбором задачи.','Перевірте дані та дати звітів перед вибором завдання.','Check report inputs and dates before choosing a task.')
            :$t('Начните с проверки одной страницы.','Почніть з перевірки однієї сторінки.','Start by checking one page.').' <a href="#page-intake">'.$t('Добавить URL','Додати URL','Add a URL').'</a>';
        return '<section class="panel" id="report-overview"><h2>'
            .$t('Приоритет по последним отчётам','Пріоритет за останніми звітами','Priority from recent reports').'</h2>'.($next['html']??'<p>'.$fallback.'</p>')
            .'<details><summary>'.$t('Последний отчёт каждого сервиса','Останній звіт кожного сервісу','Latest report per service')
            .' · '.$count.' / '.array_sum(array_map('count',$links)).'</summary><ul>'.implode('',array_merge(...array_values($links))).'</ul></details></section>';
    }
}
