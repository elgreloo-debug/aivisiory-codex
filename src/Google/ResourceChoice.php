<?php
declare(strict_types=1);
namespace AIVisiory\Google;

/** A choice is valid only for the exact account, project and list shown to this session. */
final class ResourceChoice
{
    public static function issue(array &$session,array $scope,array $resources,int $now):string
    {
        $lists=$session['google_choices']??[];
        foreach($lists as $key=>$list){
            if($list['expires']<=$now||$list['scope']===$scope)unset($lists[$key]);
        }
        $key=bin2hex(random_bytes(24));
        $ids=[];
        foreach($resources as $resource)$ids[hash('sha256',$resource['id'])]=true;
        $lists[$key]=['scope'=>$scope,'expires'=>$now+300,'ids'=>$ids];
        $session['google_choices']=array_slice($lists,-4,null,true);
        return $key;
    }

    public static function consume(array &$session,array $scope,mixed $key,string $resource,int $now):void
    {
        if(!is_string($key)||$resource==='')throw new \InvalidArgumentException('RESOURCE_REQUIRED');
        $list=$session['google_choices'][$key]??null;
        unset($session['google_choices'][$key]);
        if(!$list||$list['expires']<=$now||$list['scope']!==$scope||!isset($list['ids'][hash('sha256',$resource)]))
            throw new \RuntimeException('RESOURCE_LIST_EXPIRED');
    }

    public static function render(array $resources,string $type,string $lang,string $key,string $label,string $button,string $hostname):string
    {
        [$placeholder,$available,$missing,$notice]=match($lang){
            'ru'=>['Выберите ресурс','Запрошенный сайт есть в списке','Запрошенный сайт недоступен. Выберите другой ресурс вручную или проверьте права.','Ничего не подключается автоматически. Привязка сохраняется только в AIVisiory.'],
            'uk'=>['Виберіть ресурс','Запитаний сайт є у списку','Запитаний сайт недоступний. Виберіть інший ресурс вручну або перевірте права.','Нічого не підключається автоматично. Прив’язка зберігається лише в AIVisiory.'],
            default=>['Choose a resource','Requested site is available','Requested site unavailable. Select another resource manually or check permissions.','Nothing is linked automatically. Your choice is saved only in AIVisiory.'],
        };
        $escape=static fn(string $s)=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $html='<p>'.$escape($notice).'</p>';
        $matches=[];
        if($type==='GSC' && $hostname!==''){
            foreach($resources as $resource){
                $id=$resource['id'];
                $host=str_starts_with($id,'sc-domain:')?substr($id,10):parse_url($id,PHP_URL_HOST);
                if(is_string($host) && strcasecmp($host,$hostname)===0)$matches[$id]=true;
            }
            $html.='<p role="status">'.$escape($hostname).' — '.$escape($matches?$available:$missing).'</p>';
        }
        $html.='<input type="hidden" name="choice" value="'.$escape($key).'"><label>'.$escape($label).
            '<select name="resource" required autocomplete="off"><option value="" selected disabled>'.$escape($placeholder).'</option>';
        foreach($resources as $resource){
            $text=(isset($matches[$resource['id']])?'★ ':'').$resource['name'];
            $html.='<option value="'.$escape($resource['id']).'">'.$escape($text).'</option>';
        }
        return $html.'</select></label><button type="submit" name="action" value="bind">'.$escape($button).'</button>';
    }
}
