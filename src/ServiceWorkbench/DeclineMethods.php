<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
/** New computations get distinct IDs; legacy reports retain their read/presentation budgets. */
final class DeclineMethods {
 public const GENERIC='decline-exact-percent-20261122';
 public const CONTENT='decline-content-exact-percent-20261122';
 public static function isGeneric(mixed $version):bool{return in_array($version,[self::GENERIC,'decline-strict-input-20261113'],true);}
 public static function isContent(mixed $version):bool{return in_array($version,[self::CONTENT,'decline-content-daily-20261115'],true);}
 public static function isLegacy(mixed $version):bool{return in_array($version,['decline-strict-input-20261113','decline-content-daily-20261115'],true);}
 public static function supportsPresentation(mixed $version):bool{return self::isGeneric($version)||self::isContent($version);}
}
