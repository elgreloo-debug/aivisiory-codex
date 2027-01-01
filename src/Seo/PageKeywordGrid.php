<?php
declare(strict_types=1);
namespace AIVisiory\Seo;

use AIVisiory\Ui\Grid;
require_once __DIR__.'/../Ui/Grid.php';

/** The editor replaces a whole revision. A filtered window is never a replacement list. */
final class PageKeywordGrid
{
    private const SIZE=20;
    private const FIELDS=['title','h1','description'];

    /** Run only inside PageKeywordStore's locked project, URL and keyword revision. */
    public static function window(\PDO $db,array $scope,int $revision,array $rows,string $lang,array $params):array
    {
        $columns=['original'=>'original','term'=>'term','title'=>'title','h1'=>'h1','description'=>'description'];
        if (array_diff(array_keys($params),['pk_q','pk_sort','pk_dir','pk_page','pk_snapshot']))
            throw new \InvalidArgumentException('INVALID_FILTER');
        $grid=Grid::live($params,$lang,self::SIZE,$columns,'pk','asc');
        if ($grid->page>ceil(PageKeywords::MAX_TERMS/self::SIZE)) throw new \InvalidArgumentException('INVALID_PAGE');
        $snapshot=hash('sha256',json_encode([$scope,$revision,$rows],JSON_THROW_ON_ERROR));
        if ($params && ($params['pk_snapshot']??null)!==$snapshot)
            throw new \DomainException('KEYWORDS_CONFLICT');
        $meta=['snapshot'=>$snapshot,'page'=>$grid->page,'size'=>self::SIZE,'total'=>count($rows),
            'sort'=>$grid->sort,'dir'=>strtolower($grid->direction),'q'=>$grid->search];
        $flags=[];
        $unmatched=[];
        $hasEvidence=false;
        foreach ($rows as $row) {
            $checks=[];
            foreach (self::FIELDS as $field) $checks[$field]=$row[$field]===null?null:(int)$row[$field];
            $flags[]=$checks;
            $hasEvidence=$hasEvidence||in_array(1,$checks,true)||in_array(0,$checks,true);
            if (in_array(0,$checks,true)&&!in_array(1,$checks,true)) $unmatched[]=$row['term'];
        }
        $meta+=['has_fields'=>$hasEvidence,'unmatched'=>count($unmatched),'examples'=>array_slice($unmatched,0,3)];
        $visible=[];
        $matches=0;
        if ($rows) {
            [$yes,$no]=match($lang){'ru'=>['Да','Нет'],'uk','ua'=>['Так','Ні'],default=>['Yes','No']};
            $sort=['original'=>'t.n','term'=>'t.term COLLATE utf8mb4_unicode_ci'];
            $search=['t.term'];
            $paths=[];
            foreach (self::FIELDS as $field) {
                $paths[]="f_$field TINYINT PATH '$.$field'";
                $sort[$field]="c.f_$field";
                $search[]="CASE c.f_$field WHEN 1 THEN ".$db->quote($yes)." WHEN 0 THEN ".$db->quote($no)." ELSE '—' END";
            }
            $bindings=[json_encode($flags,JSON_THROW_ON_ERROR),...$scope,$revision];
            $sql="SELECT t.n,COUNT(*) OVER() AS matched
                  FROM page_keywords k
                  JOIN JSON_TABLE(k.keywords_json,'$[*]' COLUMNS(n FOR ORDINALITY,
                      term VARCHAR(120) CHARACTER SET utf8mb4 PATH '$')) t ON TRUE
                  JOIN JSON_TABLE(?,'$[*]' COLUMNS(n FOR ORDINALITY,".implode(',',$paths).")) c ON c.n=t.n
                  WHERE k.tenant_id=? AND k.project_id=? AND k.user_id=? AND k.url_id=? AND k.revision=?"
                .$grid->filter($search,$bindings).' ORDER BY '
                .(in_array($grid->sort,self::FIELDS,true)?$sort[$grid->sort].' IS NULL, ':'')
                .$grid->order($sort,'t.n ASC').' LIMIT '.$grid->limit.' OFFSET '.$grid->offset;
            $stmt=$db->prepare($sql);
            $stmt->execute($bindings);
            while ($item=$stmt->fetch(\PDO::FETCH_ASSOC)) {
                $matches=(int)$item['matched'];
                $visible[]=$rows[(int)$item['n']-1];
            }
        }
        if (!$visible&&$grid->page!==1) throw new \InvalidArgumentException('INVALID_PAGE');
        return ['keywords'=>$visible,'review'=>$meta+['matched'=>$matches]];
    }
}
