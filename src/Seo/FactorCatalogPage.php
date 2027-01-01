<?php
declare(strict_types=1);
namespace AIVisiory\Seo;

require_once __DIR__.'/FactorLocale.php';
require_once __DIR__.'/FactorCoverageSummary.php';
require_once __DIR__.'/FactorGuide.php';
require_once __DIR__.'/IssueLinks.php';
require_once __DIR__.'/../Ui/Grid.php';
use AIVisiory\Ui\Grid;

/** The caller has authorized the tenant, project, page and immutable check ID. */
final class FactorCatalogPage
{
    private const SIZE=25;
    // These checks require private product, stock or checkout records.
    private const STORE_INPUTS=['M11','M18','M22'];
    private const PRIMARY=['A01','B01','B02','B03','A07','B14','N11','A16'];

    /** Only the references needed by issue links. Omit evidence and the full catalog from the initial page. */
    public static function summary(?array $coverage,string $lang):?array
    {
        if (!$coverage) return null;
        $rows=$coverage['factors'];
        unset($coverage['factors']);
        $coverage['has_catalog']=count($rows)===349;
        $coverage['links']=[];
        if (!$coverage['has_catalog']) return $coverage;
        $names=FactorLocale::names($lang);
        $guide=FactorGuide::routes($lang);
        $routes=IssueLinks::routes();
        $groups=[];
        foreach ($rows as $row) {
            $id=$row['factor_id'];
            $needed=in_array($id,self::PRIMARY,true);
            if ($row['status']==='NEEDS_REVIEW') {
                // The UI suggests up to two other checks. One may be the current check.
                foreach (['guide'=>$guide[$id]['service']??null,'issue'=>$routes[$id][0]??null] as $type=>$group) {
                    if ($group===null||($groups[$type][$group]??0)>=3) continue;
                    $groups[$type][$group]=($groups[$type][$group]??0)+1;
                    $needed=true;
                }
            }
            if ($needed) $coverage['links'][]=['factor_id'=>$id,'name'=>$names[$id]??$id,
                'status'=>$row['status'],'service'=>$guide[$id]['service']??null];
        }
        return $coverage;
    }

    /** The directory is available even if this particular URL has not been checked yet. */
    public static function directory(\PDO $db,int $tenant,int $project,int $urlId,array $input,string $lang):array
    {
        require_once __DIR__.'/PageCheckHistory.php';
        require_once __DIR__.'/StoredFactorCoverage.php';
        $coverage=null;$check=0;$time=null;$unavailable=false;
        if($urlId>0){
            $urlQuery=$db->prepare('SELECT url FROM project_urls WHERE tenant_id=? AND project_id=? AND id=?');
            $urlQuery->execute([$tenant,$project,$urlId]);
            $url=$urlQuery->fetchColumn();
            if(!$url)throw new \RuntimeException('FORBIDDEN');
            $pinned=filter_var($input['check_id']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
            if($pinned===false)throw new \InvalidArgumentException('INVALID_CHECK');
            $check=$pinned?:(int)(PageCheckHistory::recent($db,$tenant,$project,$urlId,1)[0]['id']??0);
            if($check){
                $snapshot=PageCheckHistory::reportById($db,$tenant,$project,$urlId,$check);
                if(!$snapshot||($snapshot['report']['url']??null)!==$url)throw new \InvalidArgumentException('INVALID_CHECK');
                $time=$snapshot['checked_at'];
                $coverage=StoredFactorCoverage::read($snapshot['report']);
                if(count($coverage['factors']??[])!==349){
                    if($pinned)throw new \InvalidArgumentException('NO_CATALOG');
                    $coverage=null;$check=0;$unavailable=true;
                }
            }
        }elseif(isset($input['check_id']))throw new \InvalidArgumentException('INVALID_CHECK');
        if(!$coverage){
            $coverage=['factors'=>[]];
            foreach(FactorLocale::names($lang) as $id=>$label)
                $coverage['factors'][]=['factor_id'=>$id,'name'=>$label,'status'=>'UNCHECKED','source'=>null,'category'=>$id[0]];
        }
        $page=self::read($db,$coverage,$input,$lang,true);
        return ['status'=>'OK','project_id'=>$project,'url_id'=>$urlId,'check_id'=>$check,'checked_at'=>$time,
            'unavailable'=>$unavailable,'counts'=>$check?array_intersect_key($coverage,array_flip(['observed','needs_review','not_measured'])):null]+$page;
    }

    public static function read(\PDO $db,array $coverage,array $input,string $lang,bool $directory=false):array
    {
        $rows=$coverage['factors']??[];
        if (count($rows)!==349) throw new \InvalidArgumentException('NO_CATALOG');
        $site=$input['factor_site']??'all';
        if(!in_array($site,['all','non_store'],true))throw new \InvalidArgumentException('INVALID_SITE_FILTER');
        $excluded=[];
        $state=$input['factor_state']??'all';
        if (!in_array($state,['all','measured','NEEDS_REVIEW','OBSERVED','NOT_MEASURED'],true))
            throw new \InvalidArgumentException('INVALID_STATE');
        $order=['priority'=>'FIELD(state_name,\'NEEDS_REVIEW\',\'OBSERVED\',\'NOT_MEASURED\')',
            'id'=>'code','name'=>'title','source'=>'origin_label'];
        $grid=Grid::live(['factor_fragment'=>'1']+$input,$lang,self::SIZE,$order,'factor','asc');
        if ($grid->page>14) throw new \InvalidArgumentException('INVALID_PAGE');

        $guide=FactorGuide::routes($lang);
        $names=FactorLocale::names($lang);
        $projected=[];
        $sourceNames=array_combine(FactorCoverageSummary::MEASURED_SOURCES,match($lang){
            'ru'=>['HTML','Ответ сервера','Тексты страниц проекта','Ключевые слова клиента','Загруженные данные','Ссылки страниц проекта'],
            'uk','ua'=>['HTML','Відповідь сервера','Тексти сторінок проєкту','Ключові слова клієнта','Завантажені дані','Посилання сторінок проєкту'],
            default=>['HTML','HTTP response','Project page text','Client keywords','Imported data','Project page links'],
        });
        foreach ($rows as $row) {
            $id=$row['factor_id'];
            // Never mask a recorded finding. Only the list changes, never the saved coverage or score.
            if($site==='non_store' && in_array($id,self::STORE_INPUTS,true)
                && in_array($row['status'],['NOT_MEASURED','UNCHECKED'],true))$excluded[]=$id;
            $route=$guide[$id]??null;
            $origin=$sourceNames[$row['source']??'']??$route['input']??'—';
            // Project localized scalar fields only. No evidence, raw HTML or user input enters SQL text.
            $projected[]=[$id,$names[$id]??$id,$row['status'],$origin,$route['title']??'',(string)$row['category']];
        }
        $params=[json_encode($projected,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)];
        $where=match($state){
            'all'=>'',
            'measured'=>" AND state_name IN ('NEEDS_REVIEW','OBSERVED')",
            default=>' AND state_name=?'
        };
        if($state!=='all'&&$state!=='measured') $params[]=$state;
        if($excluded){
            $where.=' AND code NOT IN ('.implode(',',array_fill(0,count($excluded),'?')).')';
            array_push($params,...$excluded);
        }
        if(preg_match('/^[a-p][0-9]{2}$/iD',$grid->search)){
            $where.=' AND code=?';$params[]=strtoupper($grid->search);
        }else $where.=$grid->filter(['code','title','origin_label','service_title','category_label'],$params);
        $sort=$order[$grid->sort].' '.$grid->direction.($grid->sort==='id'?'':',code ASC');
        $query=$db->prepare("SELECT seq,COUNT(*) OVER() AS matches_total FROM JSON_TABLE(?, '$[*]' COLUMNS(
            seq FOR ORDINALITY, code CHAR(3) PATH '$[0]', title TEXT PATH '$[1]',
            state_name VARCHAR(24) PATH '$[2]', origin_label TEXT PATH '$[3]',
            service_title TEXT PATH '$[4]', category_label TEXT PATH '$[5]')) AS catalog
            WHERE 1=1 $where ORDER BY $sort LIMIT $grid->limit OFFSET $grid->offset");
        $query->execute($params);
        $total=0;$items=[];
        foreach($query->fetchAll(\PDO::FETCH_ASSOC) as $item){
            $row=$rows[(int)$item['seq']-1];
            $total=(int)$item['matches_total'];
            if(!$directory)$row['source_label']=$projected[(int)$item['seq']-1][3];
            if($directory){
                $row=['factor_id'=>$row['factor_id'],'name'=>$names[$row['factor_id']]??$row['factor_id'],'status'=>$row['status']];
            }
            if(!$directory||$total===1)$row['guide']=$guide[$row['factor_id']]??null;
            $items[]=$row;
        }
        if($grid->offset&&!$items)throw new \InvalidArgumentException('INVALID_PAGE');
        if(!$directory)$items=FactorLocale::coverage(['factors'=>$items],$lang)['factors'];
        return ($site==='non_store'?['excluded_store'=>$excluded]:[])+['total'=>$total,'offset'=>$grid->offset,'items'=>$items,'more'=>$grid->offset+count($items)<$total];
    }
}
