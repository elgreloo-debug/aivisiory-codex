<?php
declare(strict_types=1);
namespace AIVisiory\Research;

use AIVisiory\LocalAnalysis\LocalReportStore;
use AIVisiory\Seo\{StoredActionPlan,ActionProgress,PageReportIntegrity,FixVerification};
require_once __DIR__.'/../LocalAnalysis/LocalReportStore.php';
require_once __DIR__.'/../Seo/StoredActionPlan.php';
require_once __DIR__.'/../Seo/ActionProgress.php';
require_once __DIR__.'/../Seo/FixVerification.php';

/** Read only. Never start a billable scan or modify the client's completion marker. */
final class CompletedReviews
{
    public static function recent(\PDO $db,int $tenant,int $user,int $project):array
    {
        LocalReportStore::project($db,$tenant,$user,$project);
        $q=$db->prepare(<<<'SQL'
            SELECT a.url_id,a.finding_id,a.fingerprint,a.updated_at,u.url,
                   b.id AS baseline,b.checked_at AS baseline_at,b.report_json AS before_json,
                   c.id AS latest,c.checked_at AS latest_at,c.report_json AS after_json
            FROM (
                SELECT tenant_id,project_id,url_id,finding_id,fingerprint,updated_at
                FROM seo_action_progress
                WHERE tenant_id=? AND project_id=? AND user_id=? AND status='DONE'
                ORDER BY updated_at DESC,url_id DESC,finding_id DESC LIMIT 5
            ) a
            JOIN project_urls u ON u.tenant_id=a.tenant_id AND u.project_id=a.project_id AND u.id=a.url_id
            LEFT JOIN seo_page_checks b ON b.id=(
                SELECT id FROM seo_page_checks WHERE tenant_id=a.tenant_id AND project_id=a.project_id
                AND url_id=a.url_id AND checked_at<=a.updated_at ORDER BY id DESC LIMIT 1)
            LEFT JOIN seo_page_checks c ON c.id=(
                SELECT id FROM seo_page_checks WHERE tenant_id=a.tenant_id AND project_id=a.project_id
                AND url_id=a.url_id ORDER BY id DESC LIMIT 1)
            ORDER BY a.updated_at DESC,a.url_id DESC,a.finding_id DESC
            SQL);
        $q->execute([$tenant,$project,$user]);
        $result=[];
        foreach($q as $row){
            $state='PENDING';
            if($row['latest_at']>$row['updated_at']){
                try{$state=self::verify($row);}
                catch(\JsonException|\InvalidArgumentException|\DomainException){$state='UNKNOWN';}
            }
            $result[]=['state'=>$state,'url'=>$row['url'],'id'=>(int)$row['url_id'],'finding'=>$row['finding_id'],
                'baseline'=>$row['baseline'],'latest'=>$row['latest'],'at'=>$row['latest_at']];
        }
        return $result;
    }

    private static function verify(array $row):string
    {
        if(!$row['baseline']||$row['baseline']>=$row['latest'])return 'UNKNOWN';
        $checks=[];
        foreach(['before_json'=>'baseline','after_json'=>'latest'] as $key=>$prefix){
            $report=json_decode($row[$key],true,64,JSON_THROW_ON_ERROR);
            if(($report['url']??null)!==$row['url']||($report['source']??null)!=='LIVE_HTML')return 'UNKNOWN';
            PageReportIntegrity::validate($report);
            $checks[]=['report'=>$report,'checked_at'=>$row[$prefix.'_at'],'id'=>(int)$row[$prefix]];
        }
        $plan=StoredActionPlan::prepare($checks[0]['report']);
        $steps=array_column($plan['action_plan']??[],null,'finding_id');
        $step=$steps[$row['finding_id']]??null;
        if(!$step||!hash_equals($row['fingerprint'],ActionProgress::fingerprint($step)))return 'UNKNOWN';
        foreach(FixVerification::verify(...$checks)['changes'] as $change){
            if($change['finding_id']===$row['finding_id'])return match($change['outcome']){
                'VERIFIED_FIXED'=>'FIXED','STILL_PRESENT'=>'RETRY',default=>'UNKNOWN'
            };
        }
        return 'UNKNOWN';
    }

    public static function render(array $rows,int $project,string $lang):string
    {
        if(!$rows)return '';
        $i=match($lang){'ru'=>0,'ua','uk'=>1,default=>2};
        $e=static fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $labels=[
            'FIXED'=>['Проверка пройдена','Перевірку пройдено','Check passed'],
            'RETRY'=>['Ошибка осталась','Проблема залишилася','Issue still present'],
            'PENDING'=>['Нужна повторная проверка','Потрібна повторна перевірка','Recheck required'],
            'UNKNOWN'=>['Нет сопоставимых данных','Немає зіставних даних','No comparable evidence']
        ];
        $title=['Последние выполненные задачи','Останні виконані завдання','Recently completed tasks'][$i];
        $html='<details class="panel" id="completed-reviews"><summary>'.$title.' · '.count($rows).'</summary><ul>';
        foreach($rows as $row){
            $href='/aivisiory/seo-action-workspace?'.http_build_query(['project_id'=>$project,'url_id'=>$row['id'],
                'lang'=>$lang,'finding'=>$row['finding']]).($row['state']==='FIXED'?'#project-progress':'#recheck-run');
            $html.='<li><strong>'.$labels[$row['state']][$i].'</strong> · <a href="'.$e($href).'">'.$e($row['url'])
                .' · '.$e($row['finding']).'</a> · '.$e($row['at']).'</li>';
        }
        return $html.'</ul><p>'.['Сравниваем сохранённые проверки до и после отметки. Новый платный анализ не запускается.',
            'Порівнюємо збережені перевірки до та після позначки. Новий платний аналіз не запускається.',
            'Compares saved checks before and after completion. No paid scan is started.'][$i].'</p></details>';
    }
}
