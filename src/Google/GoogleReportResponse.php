<?php
declare(strict_types=1);
namespace AIVisiory\Google;
require_once __DIR__."/GoogleReadFailure.php";

/** Decode only the reporting APIs. OAuth/token endpoint responses have a different contract. */
final class GoogleReportResponse {
    public static function decode(array $response,string $host):array {
        $status=$response['http_status']??null;
        GoogleReadFailure::check($response);
        $body=$response['body']??null;
        if(($response['ok']??false)!==true||($response['overflow']??false)!==false||
            $status!==200||!is_string($body)||strlen($body)>2097152)
            throw new \RuntimeException('GOOGLE_API_UNAVAILABLE');
        try {
            // Associative decoding alone turns both {} and [] into the same PHP array.
            $object=json_decode($body,false,64,JSON_THROW_ON_ERROR);
        }catch(\JsonException){
            throw new \RuntimeException('GOOGLE_RESPONSE_INVALID');
        }
        if(!is_object($object)||property_exists($object,'error'))
            throw new \RuntimeException('GOOGLE_RESPONSE_INVALID');
        if(property_exists($object,'rows')){
            if(!is_array($object->rows))throw new \RuntimeException('GOOGLE_RESPONSE_INVALID');
            foreach($object->rows as $row)if(!is_object($row))throw new \RuntimeException('GOOGLE_RESPONSE_INVALID');
        }elseif($host==='searchconsole.googleapis.com'){
            // Google may omit rows for an empty result, but an unrelated object is not a report.
            if(array_diff(array_keys((array)$object),['responseAggregationType','metadata']))
                throw new \RuntimeException('GOOGLE_RESPONSE_INVALID');
        }
        if(property_exists($object,'metadata')&&!is_object($object->metadata))
            throw new \RuntimeException('GOOGLE_RESPONSE_INVALID');
        if(property_exists($object,'responseAggregationType')&&!is_string($object->responseAggregationType))
            throw new \RuntimeException('GOOGLE_RESPONSE_INVALID');
        unset($object);
        return json_decode($body,true,64,JSON_THROW_ON_ERROR);
    }
}
