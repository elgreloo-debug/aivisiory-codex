<?php
declare(strict_types=1);
namespace AIVisiory\Account;
require_once __DIR__.'/../Dashboard/ProjectRepository.php';

final class WorkspaceReturn {
    /** Store only the authorized project scope. Never accept a destination URL. */
    public static function issue(array &$session,int $project):string {
        if($project<1||!isset($session['user_id'],$session['tenant_id']))return '';
        $scope=[$session['user_id'],$session['tenant_id'],$project];
        $recent=$session['workspace_returns']??[];
        $key=array_search($scope,$recent,true);
        if($key!==false)unset($recent[$key]);
        else $key=bin2hex(random_bytes(16));
        $recent[$key]=$scope;
        $session['workspace_returns']=array_slice($recent,-8,null,true);
        return (string)$key;
    }
    public static function token(array $session,mixed $token):string {
        return is_string($token)&&preg_match('/^[a-f0-9]{32}$/D',$token)&&isset($session['workspace_returns'][$token])?$token:'';
    }
    public static function destination(array $session,mixed $token,array $identity,string $locale,callable $allowed):string {
        $lang=in_array($locale,['ru','uk','en'],true)?$locale:'en';
        $fallback='/aivisiory/dashboard?lang='.$lang;
        $key=self::token($session,$token);
        if($key==='')return $fallback;
        [$user,$tenant,$project]=$session['workspace_returns'][$key];
        if($identity['user_id']!==$user||$identity['tenant_id']!==$tenant||!$allowed($tenant,$user,$project))return $fallback;
        return '/aivisiory/analysis-workspace?project_id='.$project.'&lang='.$lang;
    }
    public static function label(string $locale):string {
        return match($locale){
            'ru'=>'Войти снова. Перед переходом скопируйте несохранённые данные.',
            'uk','ua'=>'Увійти знову. Перед переходом скопіюйте незбережені дані.',
            default=>'Sign in again. Copy unsaved input before leaving this page.'
        };
    }
}
