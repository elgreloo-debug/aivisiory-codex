<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;

/** Validate the supplied envelope before replacing rows or stripping paging details. */
final class NativeResponseGuard
{
    public static function check(array $response):void
    {
        if(($response!==[]&&array_is_list($response))||array_key_exists('error',$response))
            throw new \InvalidArgumentException('INVALID_NATIVE_RESPONSE');
        if(array_key_exists('rows',$response)&&(!is_array($response['rows'])||!array_is_list($response['rows'])))
            throw new \InvalidArgumentException('INVALID_NATIVE_RESPONSE');
        if(array_key_exists('metadata',$response)){
            $meta=$response['metadata'];
            if(!is_array($meta)||($meta!==[]&&array_is_list($meta)))
                throw new \InvalidArgumentException('INVALID_NATIVE_RESPONSE');
        }
    }
}
