<?php
declare(strict_types=1);
namespace AIVisiory\Account;

final class SessionTabs {
    public static function script(string $resume='',string $role=''):string {
        $signal=($_SESSION['notify_signin']??false)===true;
        unset($_SESSION['notify_signin']);
        $data='';
        if($role!=='' && isset($_SESSION['user_id'])){
            $_SESSION['dashboard_tabs'][$role]??=bin2hex(random_bytes(16));
            $data=' data-dashboard-tab="'.$_SESSION['dashboard_tabs'][$role].'"';
        }
        if($resume!=='' && isset($_SESSION['workspace_returns'][$resume])){
            // Keep keys bounded by the eight authorized return targets.
            $keys=array_intersect_key($_SESSION['workspace_keys']??[],$_SESSION['workspace_returns']);
            $keys[$resume]??=base64_encode(random_bytes(32));
            $_SESSION['workspace_keys']=$keys;
            $data=' data-draft-key="'.$keys[$resume].'"';
            $old=$_SESSION['restore_workspace']??null;
            if($signal && $old && $old['scope']===$_SESSION['workspace_returns'][$resume]){
                $data.=' data-restore-key="'.$old['key'].'"';
            }
        }
        unset($_SESSION['restore_workspace']);
        $version=hash_file('sha256',__DIR__.'/../../public/assets/js/session-tabs.js');
        return '<script defer src="/aivisiory/assets/js/session-tabs.js?v='.$version.'" data-signin="'.($signal?'1':'0').'"'.$data.'></script>';
    }
}
