<?php
declare(strict_types=1);
namespace AIVisiory\Research;

use AIVisiory\Ui\Grid;

/** Only use rows of the immutable version returned by History::studyPage for this user. */
final class DisavowTable {
    private static function hosts(array $rows,string $host):array {
        $host=rtrim(strtolower($host),'.');
        $domains=[];
        foreach($rows as $row){
            $name=parse_url($row['source']??'',PHP_URL_HOST);
            if(!is_string($name))continue;
            $domain=rtrim(strtolower($name),'.');
            if($domain!==$host&&filter_var($domain,FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME))$domains[]=$domain;
        }
        return $domains;
    }
    public static function download(array $post,array $rows,string $host):string {
        if(($post['confirm']??'')!=='yes')throw new \InvalidArgumentException('CONFIRM');
        $requested=$post['disavow']??[];
        if(isset($post['disavow_json'])){
            $json=$post['disavow_json'];
            if(isset($post['disavow'])||!is_string($json)||strlen($json)>270000)throw new \InvalidArgumentException('INVALID_SELECTION');
            $requested=json_decode($json,false,3,JSON_THROW_ON_ERROR);
        }
        if(!is_array($requested)||!array_is_list($requested)||!$requested||count($requested)>1000)
            throw new \InvalidArgumentException('INVALID_SELECTION');
        $allowed=array_fill_keys(self::hosts($rows,$host),true);
        $out=[];
        foreach($requested as $domain){
            if(!is_string($domain)||!isset($allowed[$domain]))throw new \InvalidArgumentException('INVALID_SELECTION');
            $out[$domain]='domain:'.$domain;
        }
        return implode("\n",$out)."\n";
    }
    public static function render(\PDO $db,array $input,string $lang,array $base,array $rows,string $host):string {
        require_once __DIR__.'/../Ui/Grid.php';
        if(($base['study']??0)!==13||empty($base['version'])||empty($base['project_id']))
            throw new \InvalidArgumentException('INVALID_STUDY');
        [$title,$heading,$hint,$empty]=match($lang){
            'ru'=>['Внешние домены','Домен','Найти домен','Нет внешних доменов.'],
            'uk'=>['Зовнішні домени','Домен','Знайти домен','Немає зовнішніх доменів.'],
            default=>['External domains','Domain','Find a domain','No external domains.']
        };
        $grid=Grid::live($input,$lang,25,['domain'=>$heading],'disavow','asc');
        // Reuse the same URL parser and eligibility rules as the TXT download.
        // Only host names reach MySQL. DISTINCT precedes counting and pagination.
        $params=[json_encode(self::hosts($rows,$host),JSON_THROW_ON_ERROR)];
        $where=$grid->filter(['d.hostname'],$params);
        $stmt=$db->prepare("SELECT d.hostname,COUNT(*) OVER() AS total
           FROM (SELECT DISTINCT jt.hostname
             FROM JSON_TABLE(?, '$[*]' COLUMNS(hostname VARCHAR(255) PATH '$')) AS jt) AS d
           WHERE 1=1 $where ORDER BY d.hostname $grid->direction LIMIT $grid->limit OFFSET $grid->offset");
        $stmt->execute($params);
        $html='';$total=0;
        foreach($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row){
            $total=(int)$row['total'];
            $name=htmlspecialchars($row['hostname'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
            $html.='<tr data-row-id="'.$name.'"><td><label><input type="checkbox" form="disavow" name="disavow[]" value="'.$name.'"> '.$name.'</label></td></tr>';
        }
        if(!$total&&$grid->offset&&!$grid->fragment)return self::render($db,['disavow_page'=>1]+$input,$lang,$base,$rows,$host);
        return $grid->liveTable($base,$total,$title,$grid->labels(),$html,$empty,$hint);
    }
}
