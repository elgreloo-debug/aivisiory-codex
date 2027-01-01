<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;

use AIVisiory\Crawl\UrlReference;
use AIVisiory\Seo\UrlInventoryEvidence;
use AIVisiory\Ui\Grid;

require_once __DIR__.'/../Seo/UrlInventoryEvidence.php';
require_once __DIR__.'/ReportDetailGrid.php';

/** One row per repeated input record. URL groups are stored once in normalized byte order. */
final class InventoryGrid
{
    public static function eligible(array $r):bool
    {
        $detail=$r['detail']??null;
        $groups=$detail['duplicate_addresses']??null;
        $e=$detail['inventory']??null;
        $n=$e['provided_records']??null;
        if(($r['service']??null)!=='technical_seo'||($r['version']??null)!==UrlInventoryEvidence::REPORT_VERSION
            ||($r['source']??null)!=='USER_IMPORTED'||($r['status']??null)!=='PARTIAL'
            ||($r['scope']??null)!=='SUPPLIED_DATASET'||($r['billing_status']??null)!=='NOT_BILLABLE'
            ||($r['input_provenance']['fixture_is_demo']??null)!==false||($r['recommendations']??null)!==[]
            ||!is_array($detail)||array_diff(array_keys($detail),['method','scope','observed_at','inventory','metrics',
                'url_inventory_factor_observations','duplicate_addresses'])
            ||($detail['scope']??null)!=='SUPPLIED_URL_INVENTORY_ONLY'
            ||($detail['method']??null)!==UrlInventoryEvidence::VERSION
            ||($e['measurement_version']??null)!==UrlInventoryEvidence::VERSION
            ||!is_int($n)||$n<2||$n>UrlInventoryEvidence::MAX_RECORDS
            ||!is_array($groups)||!array_is_list($groups)||!$groups||count($groups)*2>$n
            ||!is_array($r['checks']??null)||count($r['checks'])!==1
            ||($r['checks'][0]['code']??null)!=='A14'||($r['checks'][0]['evidence']??null)!==$e
            ||($detail['url_inventory_factor_observations']['A14']['evidence']??null)!==$e)return false;
        $previous='';
        $seen=[];
        $preview=[];
        try{
            $origin=UrlReference::origin(self::address($e['root']??null));
            foreach($groups as $i=>$group){
                $positions=$group['record_numbers']??null;
                if(!is_array($group)||count($group)!==3||!is_array($positions)||!array_is_list($positions)
                    ||count($positions)<2||count($positions)>$n||($group['occurrences']??null)!==count($positions))return false;
                $url=self::address($group['normalized_url']??null);
                if(strcmp($url,$previous)<=0||UrlReference::origin($url)!==$origin)return false;
                $previous=$url;
                $last=0;
                foreach($positions as $position){
                    if(!is_int($position)||$position<=$last||$position>$n||isset($seen[$position]))return false;
                    $last=$position;
                    $seen[$position]=true;
                }
                if($i<25){
                    $group['record_numbers_truncated']=count($positions)>25;
                    $group['record_numbers']=array_slice($positions,0,25);
                    ksort($group);
                    $preview[]=$group;
                }
            }
        }catch(\InvalidArgumentException){return false;}
        $examples=$e['examples']??null;
        if(!is_array($examples)||!array_is_list($examples))return false;
        foreach($examples as &$sample){
            if(!is_array($sample))return false;
            ksort($sample);
        }
        unset($sample);
        $extra=count($seen)-count($groups);
        $expected=['provided_records'=>$n,'unique_normalized_urls'=>$n-$extra,
            'observed_duplicate_occurrences'=>$extra,'observed_duplicate_url_groups'=>count($groups)];
        foreach($expected as $key=>$value)if(($r['metrics'][$key]??null)!==$value||($detail['metrics'][$key]??null)!==$value)return false;
        return $preview===$examples&&($e['examples_truncated']??null)===(count($groups)>25)
            &&($e['duplicate_occurrences']??null)===$extra&&($e['duplicate_url_groups']??null)===count($groups)
            &&($e['unique_normalized_urls']??null)===$n-$extra;
    }

    private static function address(mixed $url):string
    {
        // The normalizer inserts a slash before a bare-host query.
        $raw=is_string($url)&&strlen($url)===2049?preg_replace('~^(https?://[^/?]+)/(?=\?)~','$1',$url):$url;
        if(Input::url($raw)!==$url)throw new \InvalidArgumentException('INVALID_NORMALIZED_ADDRESS');
        return $url;
    }

    public static function compact(array $saved):array
    {
        if(!self::eligible($saved['result']))return $saved;
        $r=&$saved['result'];
        $saved['detail_grid']=['key'=>'duplicate_addresses','count'=>$r['metrics']['observed_duplicate_occurrences']];
        unset($r['detail']['duplicate_addresses']);
        // Strip only the three verified preview copies. No raw export uses this projection.
        foreach(['examples','examples_truncated'] as $key){
            unset($r['detail']['inventory'][$key],$r['checks'][0]['evidence'][$key],
                $r['detail']['url_inventory_factor_observations']['A14']['evidence'][$key]);
        }
        return $saved;
    }

    public static function render(\PDO $db,array $scope,string $lang,array $input):string
    {
        $tr=static fn($ru,$uk,$en)=>match($lang){'ru'=>$ru,'uk','ua'=>$uk,default=>$en};
        $columns=['normalized_url'=>'URL','occurrences'=>$tr('Всего в списке','Усього у списку','Total occurrences'),
            'first_record'=>$tr('Первая строка','Перший рядок','First row'),
            'repeat_record'=>$tr('Повтор в строке','Повтор у рядку','Repeated in row')];
        $input['detail_sort']??='occurrences';
        if($input['detail_sort']==='occurrences')$input['detail_dir']??='desc';
        $grid=Grid::live($input,$lang,20,$columns,'detail','asc');
        $order=$grid->order(['normalized_url'=>'g.grp','occurrences'=>'g.n','first_record'=>'g.initial',
            'repeat_record'=>'g.position_no'],'g.grp ASC,g.position_no ASC');
        $params=$scope;
        if(preg_match('/^#([1-9][0-9]{0,3})$/D',$grid->search,$m)){
            $where=' AND (g.initial=? OR g.position_no=?)';
            array_push($params,(int)$m[1],(int)$m[1]);
        }else{
            $where=$grid->filter(['g.address','g.n','g.initial','g.position_no'],$params);
        }
        // NESTED PATH expands a single very large group without returning an array of thousands
        // of positions to PHP. Sorting uses unique group ordering even for URLs longer than 1024.
        $sql="SELECT g.address,g.n,g.initial,g.position_no,COUNT(*) OVER() AS total
            FROM service_runs r".ReportDetailGrid::SCOPE."
            CROSS JOIN JSON_TABLE(r.report_json,'$.detail.duplicate_addresses[*]' COLUMNS(
              grp FOR ORDINALITY,address VARCHAR(2049) PATH '$.normalized_url',
              n INT PATH '$.occurrences',initial INT PATH '$.record_numbers[0]',
              NESTED PATH '$.record_numbers[*]' COLUMNS(pos FOR ORDINALITY,position_no INT PATH '$')
            )) g".ReportDetailGrid::WHERE."
            AND r.service_id='technical_seo' AND g.pos>1 AND g.initial<g.position_no
            $where ORDER BY $order LIMIT $grid->limit OFFSET $grid->offset";
        $query=$db->prepare($sql);
        $query->execute($params);
        $total=0;
        $rows='';
        while($row=$query->fetch(\PDO::FETCH_ASSOC)){
            $total=(int)$row['total'];
            $pos=(int)$row['position_no'];
            $rows.='<tr data-row-id="'.$pos.'"><td class="google-metric-url">'.ReportDetailGrid::importedLink($row['address'])
                .'</td><td>'.(int)$row['n'].'</td><td>'.(int)$row['initial'].'</td><td>'.$pos.'</td></tr>';
        }
        if(!$total&&$grid->page>1&&!$grid->fragment)return self::render($db,$scope,$lang,['detail_page'=>1]+$input);
        $title=$tr('Повторы адресов','Повтори адрес','Repeated addresses');
        $table=$grid->liveTable(['project_id'=>$scope[2],'service_report_id'=>$scope[3],'lang'=>$lang],$total,
            $title,$columns,$rows,$tr('Совпадений нет.','Збігів немає.','No matches.'),
            $tr('URL или #42','URL або #42','URL or #42'));
        if($grid->fragment)return $table;
        return '<section class="service-evidence" data-report-detail="'.$scope[3].'"><h4>'.$title.'</h4><p>'.$tr(
            'Сравните строки загруженного списка. Для точного поиска строки введите #42. Повтор адреса сам по себе не доказывает, что содержимое страниц дублируется.',
            'Порівняйте рядки завантаженого списку. Для точного пошуку рядка введіть #42. Повтор адреси сам по собі не доводить, що вміст сторінок дублюється.',
            'Compare the original list entries. Enter #42 to find that exact row. A repeated address alone does not establish duplicate content.'
        ).'</p>'.$table.'</section>';
    }
}
