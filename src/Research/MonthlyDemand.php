<?php
declare(strict_types=1);
namespace AIVisiory\Research;

/** Shared calendar checks for monthly_searches in Ads and Labs result rows. */
final class MonthlyDemand {
    public static function ordered(mixed $series):array {
        if (!is_array($series)||!array_is_list($series))
            throw new \UnexpectedValueException('INVALID_MONTHLY_SERIES');
        $months=[];
        foreach ($series as $row) {
            if (!is_array($row)||!is_int($row['year']??null)||$row['year']<1000||$row['year']>9999
                ||!is_int($row['month']??null)||$row['month']<1||$row['month']>12
                ||!array_key_exists('search_volume',$row)
                ||($row['search_volume']!==null&&(!is_int($row['search_volume'])||$row['search_volume']<0)))
                throw new \UnexpectedValueException('INVALID_MONTHLY_VALUE');
            $index=$row['year']*12+$row['month'];
            if (isset($months[$index])) throw new \UnexpectedValueException('DUPLICATE_MONTH');
            $months[$index]=$row;
        }
        ksort($months,SORT_NUMERIC);
        return $months;
    }

    public static function rows(array $series):array {
        $result=[];
        $months=self::ordered($series);
        foreach ($months as $index=>$row) {
            $volume=$row['search_volume'];
            $previous=$months[$index-1]['search_volume']??null;
            $change=$previous!==null&&$previous>0&&$volume!==null?round(($volume/$previous-1)*100,1):'—';
            $result[]=[sprintf('%04d-%02d',$row['year'],$row['month']),$volume??'—',$change];
        }
        return $result;
    }
}
