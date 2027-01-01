<?php
declare(strict_types=1);
namespace AIVisiory\LocalAnalysis;

/** Shared controls for the three independent lists on the analysis page. */
final class WorkspaceFilters
{
    private const TARGETS=['url'=>'project-pages','report'=>'project-reports','network'=>'network-history'];

    public static function read(string $kind,array $input):array
    {
        $manual=($input['workspace_filter']??null)===$kind;
        $q=$input[$manual?'q':$kind.'_search']??'';
        $state=$kind==='url'?'all':($input[$manual?'state':$kind.'_state']??'all');
        $sort=$input[$manual?'sort':$kind.'_sort']??'newest';
        if(!is_string($q)||!is_string($state)||!is_string($sort))throw new \InvalidArgumentException('INVALID_FILTER');
        return ['search'=>$q,'state'=>$state,'sort'=>$sort];
    }

    public static function render(string $kind,array $values,string $lang,array $text,array $context):string
    {
        $escape=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $copy=static fn($ru,$uk,$en)=>match($lang){'ru'=>$ru,'uk'=>$uk,default=>$en};
        $options=static function(array $labels,string $selected)use($escape):string{
            $out='';
            foreach($labels as $key=>$label){
                $out.='<option value="'.$escape($key).'"'.($key===$selected?' selected':'').'>'.$escape($label).'</option>';
            }
            return $out;
        };
        $sorts=['newest'=>$text['newest'],'oldest'=>$text['oldest'],'url'=>'URL ↑','url_desc'=>'URL ↓'];
        if($kind==='url'){
            $sorts['unchecked']=$copy('Сначала без проверки','Спочатку без перевірки','Unchecked first');
            $sorts['checked']=$copy('Сначала проверенные','Спочатку перевірені','Checked first');
        }else{
            $sorts['most_issues']=$text['most_issues'];
            $sorts['fewest_issues']=$text['fewest_issues'];
        }
        if($kind==='network'){
            $source=$copy('Источник','Джерело','Source');
            $sorts['source']=$source.' ↑';
            $sorts['source_desc']=$source.' ↓';
        }

        $out='<form id="'.$kind.'-filter" class="workspace-filters '.($kind==='url'?'line':'filters').
            '" method="get" action="/aivisiory/analysis-workspace#'.self::TARGETS[$kind].'">';
        // A native GET has to keep the current page/report. Async requests use only list fields.
        $out.='<noscript>';
        foreach(['project_id','lang','url_id','focus_service','report_id','network_report_id','service_report_id','set_report_id'] as $key){
            if(isset($context[$key])&&is_scalar($context[$key])){
                $out.='<input type="hidden" name="'.$key.'" value="'.$escape($context[$key]).'">';
            }
        }
        $out.='<input type="hidden" name="workspace_filter" value="'.$kind.'"></noscript>';
        $out.='<label>'.$escape($text['search']).'<input type="search" name="q" maxlength="200" autocomplete="off" value="'.$escape($values['search']).'"></label>';
        if($kind!=='url'){
            $states=['all'=>$text['all'],'issues'=>$text['with_issues'],'clear'=>$text['clear']];
            $out.='<label>'.$escape($text['issues']).'<select name="state">'.$options($states,$values['state']).'</select></label>';
        }
        return $out.'<label>'.$escape($text['sort']).'<select name="sort">'.$options($sorts,$values['sort']).
            '</select></label><button type="submit">'.$escape($text['apply']).'</button></form>';
    }
}
