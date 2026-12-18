<?php
declare(strict_types=1);
namespace AIVisiory\Account;
final class SessionTabs {
 public static function script():string {
  $signal=($_SESSION['notify_signin']??false)===true;
  unset($_SESSION['notify_signin']);
  return '<script defer src="/aivisiory/assets/js/session-tabs.js" data-signin="'.($signal?'1':'0').'"></script>';
 }
}
