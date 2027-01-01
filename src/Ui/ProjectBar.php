<?php
declare(strict_types=1);
namespace AIVisiory\Ui;

final class ProjectBar
{
    private const SIZE=20;

    public static function options(\PDO $db,int $tenant,int $user,int $selected=0):array
    {
        return self::fetch($db,$tenant,$user,$selected,'',1,false);
    }

    public static function search(\PDO $db,int $tenant,int $user,int $selected,mixed $term,mixed $number):array
    {
        $page=filter_var($number,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100000]]);
        if(!$page||!is_string($term)||!mb_check_encoding($term,'UTF-8')||strlen($term)>2048||preg_match('/[[:cntrl:]]/u',$term))
            throw new \InvalidArgumentException('INVALID_FILTER');
        $term=trim($term);
        if(preg_match('~^(?:https?:)?//~i',$term))$term=parse_url($term,PHP_URL_HOST)?:throw new \InvalidArgumentException('INVALID_FILTER');
        if(mb_strlen($term,'UTF-8')>253)throw new \InvalidArgumentException('INVALID_FILTER');
        $projects=self::fetch($db,$tenant,$user,$selected,$term,$page,true);
        $more=(int)($projects[0]['project_total']??0)>$page*self::SIZE;
        foreach($projects as $i=>$row)$projects[$i]=['id'=>(string)$row['id'],'hostname'=>$row['hostname']];
        return compact('projects','page','more');
    }

    private static function fetch(\PDO $db,int $tenant,int $user,int $selected,string $term,int $page,bool $withCount):array
    {
        $sql='SELECT p.id,p.hostname'.($withCount?',COUNT(*) OVER() AS project_total':'').' FROM projects p
            JOIN project_memberships m ON m.tenant_id=p.tenant_id AND m.project_id=p.id AND m.user_id=? AND m.revoked_at IS NULL
            JOIN tenant_memberships t ON t.tenant_id=m.tenant_id AND t.user_id=m.user_id AND t.revoked_at IS NULL
            WHERE p.tenant_id=? AND p.archived_at IS NULL';
        $args=[$user,$tenant];
        if($term!==''){
            $sql.=" AND p.hostname LIKE ? ESCAPE '!'";
            $args[]='%'.strtr($term,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
        }
        // Pin only an accessible match. The same ordering applies to every batch.
        $sql.=' ORDER BY ';
        if($selected>0){
            $sql.='(p.id=?) DESC,';
            $args[]=$selected;
        }
        $q=$db->prepare($sql.'p.hostname,p.id LIMIT '.self::SIZE.' OFFSET '.(($page-1)*self::SIZE));
        $q->execute($args);
        return $q->fetchAll(\PDO::FETCH_ASSOC);
    }

    public static function render(array $projects,int $active,string $lang,string $mode,int $service=0,bool $site=false,bool $history=false):string
    {
        if (!$projects) return '';
        [$label,$submit,$overview,$plan,$reports,$actions,$about,$help]=match($lang){
            'ru'=>['Проект','Выбрать','Обзор','SEO-план','Отчёты','Рекомендации','Как читать оценку','Оценка страницы — доля пройденных HTML-проверок. Оценка проекта — среднее по последним проверкам отдельных URL. Страницы без подходящего отчёта пропущены. Позиции и трафик оцениваются отдельно.'],
            'uk'=>['Проєкт','Обрати','Огляд','SEO-план','Звіти','Рекомендації','Як читати оцінку','Оцінка сторінки — частка успішних HTML-перевірок. Оцінка проєкту — середнє за останніми перевірками окремих URL. Сторінки без звіту пропущено. Позиції та трафік оцінюються окремо.'],
            default=>['Project','Select','Overview','SEO plan','Reports','Recommendations','How scores work','Page scores show the share of HTML checks passed. Project scores average the latest results of individual URLs. Pages without a suitable report are skipped. Rankings and traffic are measured separately.']
        };
        $tabs=['dashboard'=>['dashboard',$overview],'plan'=>['seo-action-workspace',$plan],
               'reports'=>['seo-reports',$reports],'actions'=>['seo-reports',$actions]];
        if(in_array($mode,['plan','progress'],true))$tabs['progress']=['seo-action-workspace',match($lang){
            'ru'=>'Изменения по страницам','uk'=>'Зміни за сторінками',default=>'Changes by page'
        }];
        $path=($service?'analysis-workspace':$tabs[$mode][0]);
        $html='<header class="project-bar"><form method="get" action="/aivisiory/'.$path.'"><label>'.$label.' <select name="project_id">';
        foreach ($projects as $p) {
            $id=(int)$p['id'];
            $html.='<option value="'.$id.'"'.($id===$active?' selected':'').'>'.htmlspecialchars($p['hostname'],ENT_QUOTES,'UTF-8').'</option>';
        }
        $html.='</select></label><input type="hidden" name="lang" value="'.$lang.'">';
        if ($history)$html.='<input type="hidden" name="view" value="history">';
        elseif ($site)$html.='<input type="hidden" name="view" value="site">';
        if ($service)$html.='<input type="hidden" name="'.$mode.'" value="'.$service.'">';
        if (in_array($mode,['plan','actions','progress'],true)) $html.='<input type="hidden" name="'.$mode.'" value="1">';
        $tabs['study']=['analysis-workspace',match($lang){'ru'=>'Исследования','uk'=>'Дослідження',default=>'Research'}];
        $tabs['research']=['analysis-workspace',match($lang){'ru'=>'Инструменты','uk'=>'Інструменти',default=>'Tools'}];
        $html.='<button>'.$submit.'</button></form><nav aria-label="'.$label.'">';
        foreach ($tabs as $key=>[$path,$text]) {
            $extra=in_array($key,['plan','actions','progress'],true)?'&amp;'.$key.'=1':'';
            if ($key==='study')$extra='&amp;study=10';
            if ($key==='research')$extra='&amp;research=44&amp;view=site';
            $html.='<a '.($key===$mode?'aria-current="page" ':'').'href="/aivisiory/'.$path.'?project_id='.$active.'&amp;lang='.$lang.$extra.'">'.$text.'</a>';
        }
        if (!$site && $mode==='research' && $service && !in_array($service,[48,49,75,76,77,89,90,92],true)) {
            $study=match(true) {
                in_array($service,[44,45,46,47,57,58,59,82],true)=>14,
                $service>=60&&$service<=70=>13,
                in_array($service,[72,91],true)=>15,
                $service===87=>16, $service===80=>19, $service===78||$service===79=>20,
                in_array($service,[73,74,88],true)=>11,
                default=>10
            };
            $action=match($lang){'ru'=>'Загрузить свои данные','uk'=>'Завантажити власні дані',default=>'Import your data'};
            require_once __DIR__.'/../Research/Study.php';
            $section=explode('|',\AIVisiory\Research\Study::TYPES[$study])[['ru'=>0,'uk'=>1,'en'=>2][$lang]];
            $html.='<a class="own-study" href="/aivisiory/analysis-workspace?project_id='.$active.'&amp;lang='.$lang.'&amp;study='.$study.'&amp;open_import=1#import">'.$action.' · '.$section.'</a>';
        }
        return $html.'</nav><details><summary>'.$about.'</summary><p>'.$help.'</p></details></header>';
    }
}
