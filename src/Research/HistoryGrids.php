<?php
declare(strict_types=1);
namespace AIVisiory\Research;

use AIVisiory\Ui\Grid;
require_once __DIR__.'/../Ui/Grid.php';

/** Private, immutable imports. All reads share History's membership lock and scope. */
trait HistoryGrids
{
    private static function historyText(string $lang,string $text):string
    {
        return explode('|',$text)[match($lang){'ru'=>0,'uk','ua'=>1,default=>2}];
    }

    private static function historyEscape(string $text):string
    {
        return htmlspecialchars($text,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    }

    /** $actions may return trusted action markup for the given authorized version. */
    public function versionTable(int $kind,int $before,array $query,string $lang,array $base,?callable $actions=null):string
    {
        if(!in_array($kind,[1,2],true)&&!isset(Study::TYPES[$kind])&&!isset(DecisionLab::NAMES[$kind]))
            throw new \InvalidArgumentException('INVALID_REQUEST');
        $t=static fn($v)=>self::historyText($lang,$v);
        $labels=['id'=>'#','label'=>$t('Название|Назва|Name'),'size'=>$t('Строки|Рядки|Rows'),
            'created_at'=>$t('Дата|Дата|Date').' UTC'];
        $grid=Grid::live($query,$lang,20,$labels,'versions');
        $max=$query['versions_max']??null;
        if($max!==null&&(!is_string($max)||!preg_match('/^[1-9][0-9]{0,18}$/D',$max)||(string)(int)$max!==$max))
            throw new \InvalidArgumentException('INVALID_REQUEST');
        [$snapshot,$rows,$total]=$this->transaction(function()use($kind,$before,$max,$grid,$base){
            // Fragment calls can bypass the full study page. Verify the selected context too.
            if($grid->fragment)foreach(['version','forecast_version'] as $key){
                if(!empty($base[$key])&&!$this->query('SELECT 1 FROM research_history WHERE '.self::SCOPE
                    .' AND kind=? AND id=?',[$kind,(int)$base[$key]])->fetchColumn())throw new \RuntimeException('FORBIDDEN');
            }
            $scope=' FROM research_history WHERE '.self::SCOPE.' AND kind=? AND (?=0 OR id<?)';
            $args=[$kind,$before,$before];
            // Keep the same upper bound if a new upload arrives between two pages.
            $snapshot=(int)($max??$this->query('SELECT MAX(id)'.$scope,$args)->fetchColumn());
            $args[]=$snapshot;
            $label="COALESCE(NULLIF(IF(JSON_TYPE(payload->'$.label')='STRING',JSON_UNQUOTE(payload->'$.label'),NULL),''),CONCAT('#',id))";
            $size="JSON_LENGTH(payload,'$.rows')";
            $where=$scope.' AND id<=?'.$grid->filter(["CONCAT('#',id)",$label,$size,"CONCAT(created_at,' UTC')"],$args);
            $order=$grid->order(['id'=>'id','label'=>'label','size'=>'size','created_at'=>'created_at'],'id DESC');
            $rows=$this->query("SELECT id,created_at,$label AS label,$size AS size,COUNT(*) OVER() AS total"
                .$where." ORDER BY $order LIMIT $grid->limit OFFSET $grid->offset",$args)->fetchAll(\PDO::FETCH_ASSOC);
            $total=(int)($rows[0]['total']??($grid->offset?$this->query('SELECT COUNT(*)'.$where,$args)->fetchColumn():0));
            return [$snapshot,$rows,$total];
        });
        $route=array_intersect_key($base,array_flip(['lang','project_id','research','study','from_tool','market','device','term','depth','rival','view']));
        $anchor=$kind<=2?'#private-history':(isset(DecisionLab::NAMES[$kind])?'#decision-result':'#results');
        if($snapshot)$base['versions_max']=$snapshot;
        if($before)$base['before']=$before;
        if($actions)$labels['actions']=$t('Действия|Дії|Actions');
        $html='';
        foreach($rows as $v){
            $id=(int)$v['id'];
            $href=self::historyEscape('?'.http_build_query($route+['version'=>$id])).$anchor;
            $html.='<tr><td>#'.$id.'</td><td><a href="'.$href.'">'.self::historyEscape($v['label']).'</a></td>'
                .'<td>'.(int)$v['size'].'</td><td>'.self::historyEscape($v['created_at']).'</td>'
                .($actions?'<td>'.$actions($v).'</td>':'').'</tr>';
        }
        return $grid->liveTable($base,$total,$t('История версий|Історія версій|Version history'),$labels,$html,
            $t('Нет сохранённых версий.|Немає збережених версій.|No saved versions.'));
    }

    /** Only project the visible columns of this one snapshot. Never fetch the full payload. */
    private function savedRows(int $kind,int $id,array $query,string $lang,array $base):array
    {
        $t=static fn($v)=>self::historyText($lang,$v);
        $labels=['seq'=>'#']+($kind===1?[
            'keyword'=>$t('Запрос|Запит|Keyword'),'target'=>'URL','volume'=>$t('Спрос|Попит|Volume'),
            'clicks'=>$t('Клики|Кліки|Clicks'),'impressions'=>$t('Показы|Покази|Impressions')
        ]:[
            'prompt'=>$t('Вопрос|Запитання|Prompt'),'system'=>$t('Система|Система|System'),
            'model'=>$t('Модель|Модель|Model'),'date'=>$t('Дата|Дата|Date'),
            'text'=>$t('Ответ|Відповідь|Answer'),'links'=>$t('Ссылки|Посилання|Links')
        ]);
        $grid=Grid::live($query,$lang,25,$labels,'saved','asc');
        $types=$kind===1?['keyword'=>'VARCHAR(200)','target'=>'VARCHAR(2048)','volume'=>'BIGINT','clicks'=>'BIGINT','impressions'=>'BIGINT']
            :['prompt'=>'VARCHAR(1000)','system'=>'VARCHAR(100)','model'=>'VARCHAR(100)','date'=>'VARCHAR(10)','text'=>'TEXT'];
        $cols=['seq FOR ORDINALITY'];
        $fields=['seq'=>'r.seq'];
        foreach($types as $key=>$type){
            $cols[]="`$key` $type PATH '$.$key'";
            $fields[$key]="r.`$key`";
        }
        if($kind===2)$fields['links']="JSON_EXTRACT(h.payload,CONCAT('$.rows[',r.seq-1,'].links'))";
        [$meta,$rows,$total]=$this->transaction(function()use($kind,$id,$grid,$cols,$fields,$query){
            $scope=self::SCOPE.' AND kind=? AND id=?';
            $args=[$kind,$id];
            // Compare the complete normalized rows only on full views. Limit before comparing
            // so a match further back cannot hide changes in the preceding version.
            $previous=isset($query['saved_fragment'])?'NULL':"(
                SELECT IF(p.payload->'$.rows'=h.payload->'$.rows',p.id,NULL)
                FROM research_history p WHERE p.tenant_id=h.tenant_id AND p.user_id=h.user_id
                  AND p.project_id=h.project_id AND p.hostname=h.hostname AND p.kind=h.kind AND p.id<h.id
                ORDER BY p.id DESC LIMIT 1)";
            $meta=$this->query("SELECT h.payload->>'$.label' AS label,$previous AS previous_id
                FROM research_history h WHERE ".$scope,$args)->fetch(\PDO::FETCH_ASSOC);
            if(!$meta)throw new \RuntimeException('FORBIDDEN');
            $where=" FROM research_history h CROSS JOIN JSON_TABLE(h.payload,'$.rows[*]' COLUMNS("
                .implode(',',$cols).')) AS r WHERE '.$scope.$grid->filter($fields,$args);
            $order=$grid->order($fields,'r.seq ASC');
            if(in_array($grid->sort,['volume','clicks','impressions'],true))$order=$fields[$grid->sort].' IS NULL,'.$order;
            $links=isset($fields['links'])?','.$fields['links'].' AS links':'';
            $rows=$this->query("SELECT r.*$links,COUNT(*) OVER() AS total".$where
                ." ORDER BY $order LIMIT $grid->limit OFFSET $grid->offset",$args)->fetchAll(\PDO::FETCH_ASSOC);
            $total=(int)($rows[0]['total']??($grid->offset?$this->query('SELECT COUNT(*)'.$where,$args)->fetchColumn():0));
            return [$meta,$rows,$total];
        });
        $html='';
        foreach($rows as $row){
            $html.='<tr>';
            foreach($labels as $key=>$_){
                $value=$row[$key]??null;
                if($key==='links'){
                    $links=json_decode($value??'null',true,8,JSON_THROW_ON_ERROR);
                    $value=$links===null?'?':($links?implode(', ',$links):'—');
                }
                $html.='<td>'.self::historyEscape((string)($value??'—')).'</td>';
            }
            $html.='</tr>';
        }
        return $meta+['table'=>$grid->liveTable($base,$total,$t('Сохранённые строки|Збережені рядки|Saved rows'),
            $labels,$html,$t('Нет строк.|Немає рядків.|No rows.'))];
    }

    public function livePage(int $kind,int $id,int $before,array $query,string $lang):array
    {
        if(!in_array($kind,[1,2],true))throw new \InvalidArgumentException('INVALID_REQUEST');
        $base=['project_id'=>$this->project,'lang'=>$lang,'research'=>$kind===1?50:73,'view'=>($query['view']??'')==='history'?'history':'demo'];
        if($before)$base['before']=$before;
        if($id)$base['version']=$id;
        foreach(['market','device','term','rival','depth'] as $key)
            if(isset($query[$key])&&is_string($query[$key])&&preg_match('/^[0-9]{1,3}$/D',$query[$key]))$base[$key]=$query[$key];
        $versions=isset($query['versions_fragment']);
        $saved=isset($query['saved_fragment']);
        if(($saved&&(!$id||$versions||$query['saved_fragment']!=='1'))||($versions&&$query['versions_fragment']!=='1'))
            throw new \InvalidArgumentException('INVALID_REQUEST');
        if(isset($query['geo_fragment'])){
            if($kind!==2||$saved||$versions||$query['geo_fragment']!=='1')throw new \InvalidArgumentException('INVALID_REQUEST');
            return ['fragment'=>$this->scheduleTable(2,$query,$lang,$base)];
        }
        if($saved||$versions){
            return ['fragment'=>$saved?$this->savedRows($kind,$id,$query,$lang,$base)['table']
                :$this->versionTable($kind,$before,$query,$lang,$base)];
        }
        $result=['selected'=>$id?$this->savedRows($kind,$id,$query,$lang,$base):null,
            'versions'=>$this->versionTable($kind,$before,$query,$lang,$base)];
        if($kind===2){
            $schedule=$this->transaction(fn()=>$this->query("SELECT due_at, payload->>'$.days' AS days FROM research_history WHERE "
                .self::SCOPE.' AND kind=3 AND due_at IS NOT NULL')->fetch(\PDO::FETCH_ASSOC));
            $result['next']=$schedule['due_at']??null;
            $result['interval']=(int)($schedule['days']??0);
            $result['scheduled']=$this->scheduleTable(2,$query,$lang,$base);
        }
        return $result;
    }
}
