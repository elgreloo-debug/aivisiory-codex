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

    public static function coversHost(string $id,string $hostname):bool
    {
        $host=strtolower($hostname);
        if($host==='')return false;
        if(str_starts_with($id,'sc-domain:')){
            $domain=strtolower(substr($id,10));
            return $domain!=='' && ($host===$domain || str_ends_with($host,'.'.$domain));
        }
        return preg_match('~^https?://'.preg_quote($host,'~').'(/|$)~iD',$id)===1;
    }

    public static function render(array $resources,string $type,string $lang,string $key,string $label,string $button,string $hostname):string
    {
        [$placeholder,$available,$missing,$notice]=match($lang){
            'ru'=>['Выберите ресурс','Запрошенный сайт есть в списке','Запрошенный сайт недоступен. Проверьте права или подключите другой аккаунт.','Ничего не подключается автоматически. Привязка сохраняется только в AIVisiory.'],
            'uk'=>['Виберіть ресурс','Запитаний сайт є у списку','Запитаний сайт недоступний. Перевірте права або підключіть інший обліковий запис.','Нічого не підключається автоматично. Прив’язка зберігається лише в AIVisiory.'],
            default=>['Choose a resource','Requested site is available','Requested site unavailable. Check permissions or connect another account.','Nothing is linked automatically. Your choice is saved only in AIVisiory.'],
        };
        $escape=static fn(string $s)=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $html='<p>'.$escape($notice).'</p>';
        $matches=[];
        if($type==='GSC' && $hostname!==''){
            foreach($resources as $resource){
                $id=$resource['id'];
                if(self::coversHost($id,$hostname))$matches[$id]=true;
            }
            $html.='<p role="status">'.$escape($hostname).' — '.$escape($matches?$available:$missing).'</p>';
        }
        if($type==='GSC' && !$matches)return $html;
        $html.='<input type="hidden" name="choice" value="'.$escape($key).'"><label>'.$escape($label).
            '<select name="resource" required autocomplete="off"><option value="" selected disabled>'.$escape($placeholder).'</option>';
        foreach($resources as $resource){
            if($type==='GSC' && !isset($matches[$resource['id']]))continue;
            $text=(isset($matches[$resource['id']])?'★ ':'').$resource['name'];
            $html.='<option value="'.$escape($resource['id']).'">'.$escape($text).'</option>';
        }
        return $html.'</select></label><button type="submit" name="action" value="bind">'.$escape($button).'</button>';
    }
}
