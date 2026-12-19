<?php
declare(strict_types=1);
namespace AIVisiory\Infrastructure;

/** File inventory only. Database application and integrity have separate gates. */
final class MigrationInventory {
    public static function matches(array $files):bool {
        $review=json_decode(file_get_contents(__DIR__.'/../config/migration_inventory_v501.json'),true,32,JSON_THROW_ON_ERROR);
        $expected=$review['ordered_files'];
        $versions=array_map(static fn(string $name):int=>(int)substr($name,0,3),$expected);
        return $versions===array_merge(range(1,32),range(39,max(60,...$versions)))
            &&array_map('basename',$files)===$expected;
    }
}
