<?php
declare(strict_types=1);
namespace AIVisiory\Ui;

/** GET only. Keys are defined by the caller. Values never become SQL identifiers. */
final class Grid
{
    public readonly int $page;
    public readonly int $offset;
    public readonly int $blocks;
    public readonly int $limit;
    public readonly string $sort;
    public readonly string $direction;
    private string $prefix;

    public function __construct(private array $query,private string $lang,private int $size,
                                private array $columns,string $prefix='grid',string $default='desc')
    {
        $this->prefix=$prefix.'_';
        $num=function($name,$max) {
            $v=filter_var($this->query[$this->prefix.$name]??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>$max]]);
            if (!$v) throw new \InvalidArgumentException('INVALID_PAGE');
            return $v;
        };
        $this->page=$num('page',100000);
        $this->blocks=$num('blocks',5);
        $this->limit=$size*$this->blocks;
        $this->offset=($this->page-1)*$size;
        $sort=$query[$this->prefix.'sort']??array_key_first($columns);
        $dir=$query[$this->prefix.'dir']??$default;
        if (!is_string($sort)||!isset($columns[$sort])||!in_array($dir,['asc','desc'],true))
            throw new \InvalidArgumentException('INVALID_SORT');
        $this->sort=$sort;
        $this->direction=$dir==='desc'?'DESC':'ASC';
    }

    public function labels():array { return $this->columns; }

    public function order(array $fields,string $tie):string
    {
        return $fields[$this->sort].' '.$this->direction.', '.$tie;
    }

    private function link(array $base,string $text,int $page,int $blocks,string $sort,string $dir,string $attrs=''):string
    {
        $p=$this->prefix;
        $q=[$p.'page'=>$page,$p.'blocks'=>$blocks,$p.'sort'=>$sort,$p.'dir'=>strtolower($dir)]+$base;
        $href=htmlspecialchars('?'.http_build_query($q),ENT_QUOTES,'UTF-8');
        return '<a '.$attrs.' href="'.$href.'#'.$p.'rows">'.htmlspecialchars($text,ENT_QUOTES,'UTF-8').'</a>';
    }

    public function controls(array $base,int $total):string
    {
        [$sort,$prev,$next,$more]=match($this->lang){
            'ru'=>['Сортировка','Назад','Далее','Показать ещё'],
            'uk','ua'=>['Сортування','Назад','Далі','Показати ще'],
            default=>['Sort by','Previous','Next','Show more']
        };
        $out='<div class="grid-tools" id="'.$this->prefix.'rows"><span>'.$sort.'</span> ';
        foreach ($this->columns as $key=>$label) {
            $active=$this->sort===$key;
            $out.=$this->link($base,$label.($active?($this->direction==='ASC'?' ↑':' ↓'):''),1,1,$key,
                $active&&$this->direction==='ASC'?'desc':'asc',$active?'aria-current="true"':'').' ';
        }
        $out.='<b>'.($total?min($total,$this->offset+1):0).'–'.min($total,$this->offset+$this->limit).' / '.$total.'</b> ';
        if ($this->page>1) $out.=$this->link($base,$prev,$this->page-1,1,$this->sort,$this->direction,'rel="prev"').' ';
        if ($this->offset+$this->limit<$total) {
            $out.=$this->link($base,$next,$this->page+$this->blocks,1,$this->sort,$this->direction,'rel="next"').' ';
            if ($this->blocks<5) $out.=$this->link($base,$more,$this->page,$this->blocks+1,$this->sort,$this->direction,'class="grid-more"');
        }
        return $out.'</div>';
    }

    /** MySQL 8 ranks computed report rows. Only the selected column is bound. */
    public function slice(\PDO $db,array $rows):array
    {
        $keys=[];
        $index=(int)substr($this->sort,1);
        foreach ($rows as $i=>$row) {
            $v=array_values($row)[$index]??null;
            $keys[]=[$i,is_numeric($v)?(string)$v:null,(string)$v];
        }
        if (!$keys) return [];
        $dir=$this->direction;
        $q=$db->prepare("SELECT idx FROM JSON_TABLE(?, '$[*]' COLUMNS(
            idx INT PATH '$[0]', n DECIMAL(40,12) PATH '$[1]', txt VARCHAR(2048) PATH '$[2]')) AS g
            ORDER BY ".($this->sort==='original'?'idx':"n IS NULL,n $dir,txt")." $dir,idx ASC LIMIT $this->limit OFFSET $this->offset");
        $q->execute([json_encode($keys,JSON_THROW_ON_ERROR)]);
        $selection=[];
        foreach ($q->fetchAll(\PDO::FETCH_COLUMN) as $i) $selection[$i]=$rows[$i];
        return $selection;
    }

    public static function computed(\PDO $db,array $query,string $lang,array $labels,array $rows,array $base):array
    {
        $columns=['original'=>match($lang){'ru'=>'По умолчанию','uk'=>'За замовчуванням',default=>'Original'}];
        foreach(array_values($labels) as $i=>$label)$columns['c'.$i]=$label;
        $grid=new self($query,$lang,25,$columns,'grid','asc');
        $controls=$grid->controls($base,count($rows));
        if(count($rows)>25)$controls.='<p>'.match($lang){
            'ru'=>'Поиск в таблице и CSV охватывают показанные строки.',
            'uk'=>'Пошук у таблиці та CSV охоплюють показані рядки.',
            default=>'Table search and CSV cover the rows shown.'
        }.'</p>';
        return [$grid->slice($db,$rows),$controls];
    }
}
