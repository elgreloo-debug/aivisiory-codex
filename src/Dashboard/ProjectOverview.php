<?php
declare(strict_types=1);
namespace AIVisiory\Dashboard;

use AIVisiory\Ui\CheckScore;

final class ProjectOverview
{
    /** Called only for the accessible project resolved by ProjectRepository. */
    public static function load(\PDO $db,int $tenant,int $user,int $project,mixed $queue,int $page):array
    {
        $filters=['all'=>'1','pending'=>'c.id IS NULL','issues'=>'c.issues>0','clear'=>'c.issues=0 AND c.passed>0'];
        if(!is_string($queue)||!isset($filters[$queue]))throw new \InvalidArgumentException('INVALID_FILTER');
        $from=' FROM project_urls pu '.CheckScore::LATEST.' WHERE pu.tenant_id=? AND pu.project_id=?';
        $q=$db->prepare('SELECT COUNT(*) AS total,COUNT(c.id) AS checked,
            COUNT(IF(c.issues>0,1,NULL)) AS issues,COUNT(IF(c.issues=0 AND c.passed>0,1,NULL)) AS clear,
            SUM(c.issues) AS findings,MAX(c.checked_at) AS latest'.$from);
        $q->execute([$tenant,$project]);
        $stats=$q->fetch(\PDO::FETCH_ASSOC);
        $stats['all']=$stats['total'];
        $stats['pending']=$stats['total']-$stats['checked'];
        $pages=max(1,(int)ceil($stats[$queue]/4));
        $page=min($page,$pages);
        $q=$db->prepare('SELECT pu.id,pu.url,c.id AS check_id,c.issues,c.checked_at,'.CheckScore::VALUE.' AS score'.$from.
            ' AND '.$filters[$queue].' ORDER BY c.issues DESC,pu.id DESC LIMIT 4 OFFSET '.(($page-1)*4));
        $q->execute([$tenant,$project]);
        $rows=$q->fetchAll(\PDO::FETCH_ASSOC);
        $q=$db->prepare('SELECT COUNT(*) FROM service_runs WHERE tenant_id=? AND project_id=? AND user_id=?');
        $q->execute([$tenant,$project,$user]);
        $reports=(int)$q->fetchColumn();
        $q=$db->prepare("SELECT pu.id FROM projects p JOIN project_urls pu
          ON pu.tenant_id=p.tenant_id AND pu.project_id=p.id
          AND pu.url_hash=UNHEX(SHA2(CONCAT('https://',p.hostname,'/'),256))
          WHERE p.tenant_id=? AND p.id=?");
        $q->execute([$tenant,$project]);
        $home=(int)$q->fetchColumn();
        return compact('home','stats','rows','reports','page','pages','queue');
    }

    public static function render(array $scope,array $project,string $lang):string
    {
        $t=static fn($ru,$uk,$en)=>match($lang){'ru'=>$ru,'uk'=>$uk,default=>$en};
        $e=static fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $data=$scope['overview'];
        $stats=$data['stats'];
        $query='?lang='.$lang.'&amp;project_id='.(int)$project['id'];
        $work='/aivisiory/analysis-workspace'.$query;
        $action='/aivisiory/seo-action-workspace'.$query;
        $filter=static fn($key,$page=1)=>'/aivisiory/dashboard'.$query.'&amp;queue='.$key.'&amp;queue_page='.$page.'#project-overview';
        $out='<div id="project-overview"><section class="av-pages"><div class="av-pages-head"><h2>'.
            $t('Страницы сайта','Сторінки сайту','Site pages').'</h2><a href="'.$work.'#page-intake">＋ '.
            $t('Добавить страницы','Додати сторінки','Add pages').'</a></div><div class="av-filters">';
        foreach(['all'=>$t('Все','Усі','All'),'issues'=>$t('С ошибками','З помилками','With issues'),
            'pending'=>$t('Без проверки','Без перевірки','Unchecked'),'clear'=>$t('Без ошибок','Без помилок','Clear')] as $key=>$label){
            $out.='<a href="'.$filter($key).'"'.($key===$data['queue']?' aria-current="true"':'').'>'.$label.' <b>'.(int)$stats[$key].'</b></a>';
        }
        $out.='</div>';
        if($stats['latest']){
            $out.='<a class="av-latest" href="#recent-reports">'.$t('Последняя проверка','Остання перевірка','Latest check').' · '.$e($stats['latest']).' UTC</a> <span> · '.$t('Ошибок на проверенных страницах','Помилок на перевірених сторінках','Issues across pages').' '.(int)$stats['findings'].'</span>';
        }
        foreach($data['rows'] as $row){
            $id=(int)$row['id'];
            $run=$work.'&amp;url_id='.$id.'#check-page';
            $done=$row['check_id']!==null;
            $href=$done?$action.'&amp;url_id='.$id.'&amp;check_id='.(int)$row['check_id']:$run;
            $status=!$done?$t('Ожидает анализа','Очікує аналізу','Awaiting analysis'):
                ($row['issues']?$t('Ошибки','Помилки','Issues').' · '.(int)$row['issues']:$t('Нет ошибок','Без помилок','No issues'));
            $out.='<div class="av-url"><a href="'.$href.'">'.$e($row['url']).'</a><a class="'.(!$done?'av-pending':($row['issues']?'av-issues':'av-clear')).'" href="'.$href.'">'.$status.
                ($row['score']===null?'':' · '.round((float)$row['score']).'/100').'</a><a href="'.$run.'">'.
                ($done?$t('Повторить','Повторити','Recheck'):$t('Проверить','Перевірити','Analyze')).' →</a></div>';
        }
        if(!$data['rows'])$out.='<p>'.$t('Нет страниц для этого фильтра.','Немає сторінок для цього фільтра.','No pages match this filter.').'</p>';
        $out.='<div class="av-pages-head"><a href="'.$action.'&amp;plan=1">'.$t('План исправлений','План виправлень','Fix plan') .' →</a>';
        if($data['pages']>1){
            $page=$data['page'];
            if($page>1)$out.='<a href="'.$filter($data['queue'],$page-1).'">← '.$t('Назад','Назад','Back').'</a>';
            $out.='<span>'.$page.' / '.$data['pages'].'</span>';
            if($page<$data['pages'])$out.='<a href="'.$filter($data['queue'],$page+1).'">'.$t('Далее','Далі','Next').' →</a>';
        }
        $out.='</div></section><section id="project-sources"><h2>'.$t('Домен и подключения','Домен і підключення','Domain and connections').'</h2>'.
            ($data['home']?'<a href="'.$work.'&amp;url_id='.$data['home'].'#check-page">'.$e($project['hostname']).' →</a>':'<strong>'.$e($project['hostname']).'</strong>').' · '.$t('добавлен','додано','added').' '.$e(substr($project['created_at'],0,10)).
            '<div class="av-counts"><a href="#recent-reports">'.$t('Проверки','Перевірки','Checks').' · '.(int)$project['analysis_count'].'</a>'.
            '<a href="#service-history">'.$t('Мои отчёты','Мої звіти','My reports').' · '.$data['reports'].'</a></div>';
        foreach(['ga4'=>'Google Analytics 4','gsc'=>'Search Console','merchant'=>'Merchant Center'] as $key=>$label){
            $enabled=isset($scope['sources']);
            if(!$enabled&&$key!=='merchant'){
                $out.='<a class="av-source" href="'.$work.'&amp;focus_service='.$key.'#service-workbench">'.$label.'<span>'.$t('Импорт','Імпорт','Import').' →</span></a>';
                continue;
            }
            $state=!$enabled?$t('Недоступно','Недоступно','Unavailable'):
                (in_array($key,$scope['sources'],true)?$t('Выбрано','Вибрано','Selected'):$t('Настроить','Налаштувати','Set up'));
            $tag=$enabled?'a':'div';
            $out.='<'.$tag.' class="av-source"'.($enabled?' href="'.$work.'&amp;google=1"':'').'>'.$label.'<span>'.$state.'</span></'.$tag.'>';
        }
        return $out.'<a class="av-source" href="'.$work.'#pagespeed-connect">PageSpeed Insights<span>'.$t('Открыть','Відкрити','Open').' →</span></a></section></div>';
    }
}
