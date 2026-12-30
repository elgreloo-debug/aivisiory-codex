<?php
declare(strict_types=1);
namespace AIVisiory\Navigation;

final class ClientRail {
    /** The caller supplies the explicitly selected, accessible project only. */
    public static function html(string $screen,string $lang,int $project,string $host,bool $create=false):string {
        $text=static fn($ru,$uk,$en)=>match($lang){'ru'=>$ru,'uk'=>$uk,default=>$en};
        $escape=static fn($v)=>htmlspecialchars($v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $query='?'.http_build_query(['lang'=>$lang]+($project?['project_id'=>$project]:[]));
        $home='/aivisiory/dashboard'.$query;
        $workspace='/aivisiory/analysis-workspace'.$query;
        $items=[
            'home'=>[$home,$text('Мои проекты','Мої проєкти','My projects'),'M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z'],
            'audit'=>[$workspace,$text('Анализ сайта','Аналіз сайту','Site analysis'),'M18 10a7 7 0 1 1-14 0 7 7 0 0 1 14 0ZM16 15l5 6M8 12v-2m3 2V7m3 5v-2']
        ];
        if($project){
            $items+=[
                'study'=>[$workspace.'&study=10',$text('Исследования','Дослідження','Research'),'M4 20V9m5 11V4m5 16v-7m5 7V6'],
                'compare'=>['/aivisiory/project-seo-comparison'.$query,$text('Внутренние ссылки','Внутрішні посилання','Internal links'),'M4 7h16m-5-5 5 5-5 5M20 17H4m5-5-5 5 5 5'],
                'reports'=>['/aivisiory/seo-reports'.$query,$text('SEO-отчёты','SEO-звіти','SEO reports'),'M5 2h9l5 5v15H5zM14 2v6h5M9 12h6m-6 5h6']
            ];
        }
        $shortcuts=match($screen){
            'home'=>['service-history'=>$text('Отчёты сервисов','Звіти сервісів','Service reports'),'recent-reports'=>$text('История SEO','Історія SEO','SEO history'),'create-site'=>$text('Добавить сайт','Додати сайт','Add site')],
            'audit'=>$project?['project-audit'=>$text('Аудит проекта','Аудит проєкту','Project audit'),'seo-menu'=>$text('Все сервисы','Усі сервіси','All services'),'page-intake'=>$text('Добавить URL','Додати URL','Add URL'),'project-pages'=>$text('Страницы','Сторінки','Pages'),'monitor-panel'=>$text('Мониторинг','Моніторинг','Monitoring')]:[],
            'study'=>['import'=>$text('Импорт данных','Імпорт даних','Import data'),'versions'=>$text('Мои версии','Мої версії','My versions'),'results'=>$text('Результаты','Результати','Results')],
            default=>[]
        };
        if(!$create)unset($shortcuts['create-site']);
        if($screen==='audit'&&$project){
            $shortcuts+=['project-reports'=>$text('История','Історія','History'),'service-workbench'=>$text('Анализ данных','Аналіз даних','Analyze data')];
        }
        $out='<nav class="client-rail" aria-label="'.$text('Навигация кабинета','Навігація кабінету','Workspace navigation').'">';
        $out.='<a class="cr-brand" href="'.$escape($home).'"><svg aria-hidden="true" viewBox="0 0 36 36"><rect width="36" height="36" rx="10" fill="#1560d3"/><path d="m6 25 8-10 6 5 10-11M23 9h7v7" stroke="white" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" fill="none"/></svg>AIVisiory</a>';
        $out.='<div class="cr-heading">'.$text('Кабинет','Кабінет','Workspace').'</div>';
        foreach($items as $key=>[$href,$name,$path]){
            $out.='<a href="'.$escape($href).'"'.($key===$screen?' aria-current="page"':'').'><svg aria-hidden="true" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" fill="none"><path d="'.$path.'"/></svg>'.$name.'</a>';
        }
        if($shortcuts){
            $out.='<div class="cr-heading">'.$text('На странице','На сторінці','On this page').'</div>';
            foreach($shortcuts as $id=>$label)$out.='<a class="cr-anchor" href="#'.$id.'">'.$label.'</a>';
        }
        if($project)$out.='<div class="cr-host">'.$text('Проект','Проєкт','Project').'<strong>'.str_replace(['.','-'],['.<wbr>','-<wbr>'],$escape($host)).'</strong></div>';
        if($project){
            require_once __DIR__.'/../Research/Menu.php';
            $large=getenv('AIVISIORY_ENV')==='test' && getenv('AIVISIORY_LARGE_DATASET_ENABLED')==='YES';
            $out.='<script type="application/json" id="client-tool-directory"'.($large?' data-large-enabled="yes"':'').'>'.json_encode(
                \AIVisiory\Research\Menu::directory($lang),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP
            ).'</script>';
        }
        return $out.'</nav>';
    }
}
