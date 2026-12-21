<?php
declare(strict_types=1);
namespace AIVisiory\Research;

use AIVisiory\Platform\DataForSeoAdapter as DFS;
require_once __DIR__.'/Sample.php';

/** Synthetic Content Analysis rows joined to separate, local link observations. */
final class ContentSample {
    public const BRAND='Velo';

    public static function task(Reports $s,int $id):array {
        return ['keyword'=>match($id){71=>$s->ideas[$s->q]['keyword'],74=>self::BRAND},'limit'=>100];
    }

    public static function report(Reports $s,int $id):array {
        $task=self::task($s,$id);
        $items=[];$observations=[];
        foreach(Sample::ARTICLES as [$source,$term,$text,$day,$count,$path]){
            if($id===71&&$term!==$s->q)continue;
            $url='https://'.$source;
            $items[]=['domain'=>explode('/',$source)[0],'url'=>$url,'content_info'=>[
                'snippet'=>$text,'date_published'=>sprintf('2026-11-%02d 00:00:00 +00:00',$day)
            ]];
            $observations[$url]=['count'=>$count,'targets'=>match($path){
                null=>null,false=>[],default=>['https://'.$s->host.$path]
            }];
        }
        $fixture=Sample::envelope($task,[['items_count'=>count($items),'items'=>$items]]);
        return self::read($s,$id,$fixture,$observations);
    }

    public static function read(Reports $s,int $id,array $fixture,array $observations):array {
        $task=self::task($s,$id);
        DFS::assertFixtureBinding($task,$fixture);
        $tasks=$fixture['tasks'];
        $result=$tasks[0]['result']??null;
        $items=$result[0]['items']??null;
        if(!array_is_list($tasks)||count($tasks)!==1||($fixture['status_code']??null)!==20000
            ||($tasks[0]['status_code']??null)!==20000||($fixture['tasks_error']??0)!==0
            ||($fixture['_fixture']['cost_is_synthetic']??null)!==true
            ||!in_array($fixture['cost']??null,[0,0.0],true)||!in_array($tasks[0]['cost']??null,[0,0.0],true)
            ||!is_array($result)||!array_is_list($result)||count($result)!==1
            ||!is_array($items)||!array_is_list($items)||count($items)>$task['limit']
            ||($result[0]['items_count']??count($items))!==count($items))
            throw new \UnexpectedValueException('INVALID_CONTENT_FIXTURE');
        $rows=[];$seen=[];$known=0;$linked=0;
        foreach($items as $item){
            $url=$item['url']??null;
            $host=self::host($url);
            if(!is_string($item['domain']??null)||strcasecmp($host,$item['domain'])!==0||isset($seen[$url]))
                throw new \UnexpectedValueException('AMBIGUOUS_CONTENT_SOURCE');
            $seen[$url]=true;
            $info=$item['content_info']??null;
            $text=$info['snippet']??null;
            if(!is_string($text)||trim($text)===''||!mb_check_encoding($text,'UTF-8'))
                throw new \UnexpectedValueException('INVALID_CONTENT_SNIPPET');
            if($id===74&&!preg_match('/(?<![\pL\pN_])'.preg_quote(self::BRAND,'/').'(?![\pL\pN_])/iu',$text))continue;
            $published=$info['date_published']??null;
            $date='—';
            if($published!==null){
                $format='Y-m-d H:i:s P';
                $parsed=is_string($published)?\DateTimeImmutable::createFromFormat('!'.$format,$published):false;
                if(!$parsed||$parsed->format($format)!==$published)throw new \UnexpectedValueException('INVALID_PUBLICATION_DATE');
                $date=$parsed->format('Y-m-d');
            }
            $value='—';
            if($id===71){
                $count=$observations[$url]['count']??null;
                if($count!==null){
                    if(!is_int($count)||$count<0)throw new \UnexpectedValueException('INVALID_LINK_COUNT');
                    $value=$count;
                }
            }elseif(isset($observations[$url]['targets'])){
                $targets=$observations[$url]['targets'];
                if(!is_array($targets)||!array_is_list($targets))throw new \UnexpectedValueException('INVALID_TARGETS');
                $known++;
                $value='×';
                foreach($targets as $target){
                    if(strcasecmp(self::host($target),$s->host)===0)$value='✓';
                }
                if($value==='✓')$linked++;
            }
            $rows[]=[$date,$url,$text,$value];
        }
        usort($rows,static fn($a,$b)=>($a[0]==='—')<=>($b[0]==='—')?:strcmp($b[0],$a[0])?:strcmp($a[1],$b[1]));
        $head=['Дата|Дата|Date','URL','Материал|Матеріал|Article',$id===71?'Ссылки|Посилання|Links':'→ '.$s->host];
        $note=$task['keyword'].' · '.$s->t('Публикации|Публікації|Publications').' · '.count($rows);
        if($id===74)$note.=' · '.$s->t('Прямые ссылки|Прямі посилання|Direct links').' · '.($known?$linked.'/'.$known:'—')
            .' · '.$s->t('Проверено|Перевірено|Checked').' · '.$known.'/'.count($rows);
        return [$head,$rows,$note.' · — '.$s->t('нет данных|немає даних|unavailable')];
    }

    private static function host(mixed $url):string {
        $parts=is_string($url)&&filter_var($url,FILTER_VALIDATE_URL)?parse_url($url):false;
        if(!$parts||!isset($parts['host'])||!in_array($parts['scheme'],['https','http'],true)
            ||isset($parts['user'])||isset($parts['pass']))throw new \UnexpectedValueException('INVALID_CONTENT_URL');
        return $parts['host'];
    }

    public static function tone(string $text):string {
        if(preg_match("/\\b(?:no|never|not|hardly|without)\\b|n['’]t\\b|\\?/iu",$text))return '?';
        $positive=preg_match('/\b(?:good|excellent)\b/iu',$text);
        $negative=preg_match('/\b(?:slow|bad)\b/iu',$text);
        return $positive===$negative?'?':($positive?'+':'−');
    }
}
