<?php
declare(strict_types=1);
namespace AIVisiory\Research;

use AIVisiory\Ui\Grid;

/** Immutable reports written by History::tick. Read a single dimension per request. */
trait ScheduledResults
{
    private static function scheduleId(array $input,string $key):?int
    {
        if(!array_key_exists($key,$input))return null;
        $v=$input[$key];
        if(!is_string($v)||!preg_match('/^[1-9][0-9]{0,18}$/D',$v)||(string)(int)$v!==$v)
            throw new \InvalidArgumentException('INVALID_REQUEST');
        return (int)$v;
    }

    private static function scheduleColumns(string $view,callable $t,\PDO $db):array
    {
        // key => [title, SQL display value, optional numeric sort expression]
        $fields=['time'=>[$t('Проверка|Перевірка|Checked').' UTC','h.created_at']];
        $join='';
        if($view==='runs'){
            $fields['id']=['#','h.id'];
            $fields['metrics']=['GEO',"JSON_LENGTH(h.payload,'$.metrics')"];
            $fields['overviews']=['AI Overviews',"JSON_LENGTH(h.payload,'$.overviews')"];
        }elseif($view==='alerts'){
            $join=" CROSS JOIN JSON_TABLE(h.payload,'$.metrics[*]' COLUMNS(
                seq FOR ORDINALITY,v BIGINT PATH '$.version',n INT PATH '$.count',retries INT PATH '$.retry',
                failed TINYINT PATH '$.failed' DEFAULT '0' ON EMPTY)) m";
            $fields['version']=[$t('Версия|Версія|Version'),'m.v'];
            $fields['review']=[$t('Проверить|Перевірити|Review'),'IF(m.failed, NULL, m.n)'];
            $fields['retry']=[$t('Повторить|Повторити|Retry'),'IF(m.failed, NULL, m.retries)'];
            $failed=$db->quote($t('Ошибка формата. Нужен новый файл.|Помилка формату. Потрібен новий файл.|Invalid format. Upload a new file.'));
            $review=$db->quote($t('Есть замечания|Є зауваження|Needs review'));
            $retry=$db->quote($t('Повторить проверку|Повторити перевірку|Retry check'));
            $clear=$db->quote($t('Нет замечаний|Без зауважень|No issues'));
            $fields['status']=[$t('Статус|Стан|Status'),"CASE WHEN m.failed THEN $failed WHEN m.n>0 THEN $review WHEN m.retries>0 THEN $retry ELSE $clear END"];
        }elseif($view==='metrics'){
            $cols=['seq FOR ORDINALITY',"v BIGINT PATH '$.version'"];
            $fields['version']=[$t('Версия|Версія|Version'),'m.v'];
            foreach(['system_name','model','day','market','lang','mode'] as $index=>$name){
                $cols[]="$name VARCHAR(100) CHARACTER SET utf8mb4 PATH '$.slice[$index]'";
            }
            $fields['provider']=[$t('Система и модель|Система й модель|System and model'),"CONCAT_WS(' · ',m.system_name,m.model)"];
            $fields['day']=[$t('Дата ответа|Дата відповіді|Response date'),'m.day'];
            $fields['scope']=[$t('Рынок, язык и режим|Ринок, мова й режим|Market, language and mode'),
                "CONCAT_WS(' · ',m.market,m.lang,m.mode)"];
            foreach(['mentions'=>'Упоминания|Згадки|Mentions','citations'=>'Цитаты|Цитати|Citations',
                'recommendations'=>'Рекомендации|Рекомендації|Recommendations','voice'=>'Доля голоса|Частка голосу|Voice share'] as $key=>$title){
                $cols[]="n_$key INT PATH '$.{$key}[0]'";
                $cols[]="d_$key INT PATH '$.{$key}[1]'";
                $fields[$key]=[$t($title),"IF(m.d_$key>0,CONCAT(m.n_$key,' / ',m.d_$key),NULL)",
                    "CAST(m.n_$key AS DECIMAL(30,15))/NULLIF(m.d_$key,0)"];
            }
            $join=" CROSS JOIN JSON_TABLE(h.payload,'$.metrics[*]' COLUMNS(".implode(',',$cols).')) m';
        }else{
            $join=" CROSS JOIN JSON_TABLE(h.payload,'$.overviews[*]' COLUMNS(seq FOR ORDINALITY,
                captured VARCHAR(50) PATH '$.at',phrase TEXT CHARACTER SET utf8mb4 PATH '$.keyword')) m";
            $fields['date']=[$t('Снимок|Знімок|Snapshot').' UTC','m.captured'];
            $fields['keyword']=[$t('Запрос|Запит|Query'),'m.phrase'];
            $fields['sources']=[$t('Источники|Джерела|Sources'),
                "CAST(JSON_EXTRACT(h.payload,CONCAT('$.overviews[',m.seq-1,'].sources')) AS CHAR CHARACTER SET utf8mb4)"];
        }
        return [$fields,$join];
    }

    /** A selected upload or check must belong to this private project, including for AJAX. */
    public function scheduleTable(int $kind,array $input,string $lang,array $base):string
    {
        $geo=$kind===2;
        if(!$geo&&!in_array($kind,[11,13,14],true))throw new \InvalidArgumentException('INVALID_REQUEST');
        $t=static fn($v)=>self::historyText($lang,$v);
        $prefix=$geo?'geo':'alerts';
        $view=$geo?($input['geo_view']??'runs'):'alerts';
        $titles=$geo?['runs'=>$t('Все проверки|Усі перевірки|All checks'),
            'metrics'=>$t('Ответы ИИ|Відповіді ШІ|AI responses'),'overviews'=>'AI Overviews']
            :['alerts'=>$t('Результаты проверок|Результати перевірок|Check results')];
        if(!is_string($view)||!isset($titles[$view])||($input[$prefix.'_blocks']??'1')!=='1')
            throw new \InvalidArgumentException('INVALID_REQUEST');
        $run=$geo?self::scheduleId($input,'geo_run'):null;
        $max=self::scheduleId($input,$prefix.'_max');
        if($run&&($view==='runs'||($max&&$max<$run)))throw new \InvalidArgumentException('INVALID_REQUEST');
        $type=$geo?4:$kind+40;
        [$columns,$join]=self::scheduleColumns($view,$t,$this->db);
        $labels=array_map(static fn($field)=>$field[0],$columns);
        $grid=Grid::live($input,$lang,20,$labels,$prefix,'desc',254);
        [$bound,$rows,$total]=$this->transaction(function()use($grid,$base,$kind,$type,$view,$max,$run,$columns,$join){
            $scope=' FROM research_history h'.$join.' WHERE '.self::SCOPE.' AND h.kind=?';
            $private=' FROM research_history WHERE '.self::SCOPE.' AND kind=?';
            if(!empty($base['version'])&&!$this->query('SELECT 1'.$private.' AND id=?',[$kind,$base['version']])->fetchColumn())
                throw new \RuntimeException('FORBIDDEN');
            if($run&&!$this->query('SELECT 1'.$private.' AND id=?',[$type,$run])->fetchColumn())
                throw new \RuntimeException('FORBIDDEN');
            $bound=$max??(int)$this->query('SELECT MAX(id)'.$private,[$type])->fetchColumn();
            if(!$bound)return [0,[],0];
            $args=[$type,$run??$bound];
            $scope.=$run?' AND h.id=?':' AND h.id<=?';
            $order=$values=$search=[];
            foreach($columns as $key=>$col){
                $values[]=$col[1]." AS x_$key";
                $search[$key]=in_array($key,['version','id'],true)?"CONCAT('#',$col[1])":$col[1];
                $order[$key]=$col[2]??$col[1];
            }
            $scope.=$grid->filter($search,$args);
            $seq=$view==='runs'?'1':'m.seq';
            $sort=$grid->order($order,$view==='runs'?'h.id DESC':'h.id DESC,m.seq ASC');
            if(isset($columns[$grid->sort][2])||in_array($grid->sort,['review','retry'],true))
                $sort='('.$order[$grid->sort].') IS NULL ASC,'.$sort;
            $sql="SELECT h.id,$seq AS seq,".($view==='alerts'?'m.failed,':'').implode(',',$values).',COUNT(*) OVER() AS total'
                .$scope." ORDER BY $sort LIMIT $grid->limit OFFSET $grid->offset";
            $rows=$this->query($sql,$args)->fetchAll(\PDO::FETCH_ASSOC);
            $total=(int)($rows[0]['total']??($grid->offset?$this->query('SELECT COUNT(*)'.$scope,$args)->fetchColumn():0));
            return [$bound,$rows,$total];
        });
        if(!$bound&&!$grid->fragment)return '';
        $route=array_intersect_key($base,array_flip(['lang','project_id','study','research','from_tool','view','market','device','term','rival','depth']));
        if($bound)$base[$prefix.'_max']=$bound;
        $link=static fn(array $data,string $anchor)=>self::historyEscape('?'.http_build_query($data).'#'.$anchor);
        $notice='';
        if($geo){
            $notice='<nav class="schedule-tabs" aria-label="GEO">';
            foreach($titles as $name=>$title){
                $notice.='<a href="'.$link(['geo_view'=>$name]+$base,'geo_rows').'"'
                    .($view===$name&&!$run?' aria-current="page"':'').'>'.$title.'</a>';
            }
            $notice.='</nav>';
            $base['geo_view']=$view;
            if($run){
                $base['geo_run']=$run;
                $notice.='<p>'.$t('Проверка|Перевірка|Check').' #'.$run.' · <a href="'
                    .$link(['geo_view'=>$view]+$route,'geo_rows').'">'.$t('Снять фильтр|Зняти фільтр|Clear filter').'</a></p>';
            }
        }
        $html='';
        foreach($rows as $row){
            $id=(int)$row['id'];
            $html.='<tr data-row-id="'.$id.'-'.(int)$row['seq'].'">';
            foreach($labels as $key=>$label){
                $v=$row['x_'.$key];
                if($key==='sources')$v=implode(', ',json_decode($v??'[]',true,8,JSON_THROW_ON_ERROR))?:null;
                $value=self::historyEscape((string)($v??'—'));
                if($key==='id')$value='#'.$value;
                if($key==='version'){
                    $value='#'.$value;
                    if(empty($row['failed']))$value='<a href="'.$link(['version'=>$v]+$route,$geo?'saved_rows':'results').'">'.$value.'</a>';
                }
                if($view==='runs'&&in_array($key,['metrics','overviews'],true)&&(int)$v>0){
                    $value='<a href="'.$link(['geo_view'=>$key,'geo_run'=>$id]+$base,'geo_rows').'" aria-label="'
                        .$label.' · '.$value.' · #'.$id.'">'.$value.' →</a>';
                }
                $html.='<td>'.$value.'</td>';
            }
            $html.='</tr>';
        }
        return $grid->liveTable($base,$total,$titles[$view],$labels,$html,
            $t('Нет записей.|Немає записів.|No records.'),$t('Поиск по результатам|Пошук за результатами|Search results'),$notice);
    }
}
