<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;

require_once __DIR__.'/NativeLargeImportFile.php';

/** Validate native rows before reserving the user's single active dataset slot. */
final class NativeCliPreflight {
    public static function validate(string $file, string $service, array $inspection): void {
        PilotLimits::rows($inspection['rows']);
        $meta=BatchImport::metadata($service,$inspection['metadata_input']);
        unset($meta['lang'],$meta['_reader']);
        $stream=NativeLargeImportFile::chunks($file,$inspection);
        $scope=new SearchScope();$seen=[];
        $bytes=$count=0;
        foreach ($stream as $payload) {
            Input::clean($payload);
            $mapped=NativeBatchImport::normalize($service,$meta,$payload);
            $data=$meta+['rows'=>$mapped['rows']];
            $rows=($service==='gsc' ? Analytics::gsc($data) : Analytics::ga4($data))['rows'];
            $bytes+=strlen(\AIVisiory\Serialization\Json::encode($rows,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_PRESERVE_ZERO_FRACTION));
            if ($bytes>BatchImport::MAX_BYTES) throw new \InvalidArgumentException('IMPORT_TOTAL_LIMIT');
            foreach ($rows as $row) {
                if($service==='gsc')$scope->add($row['date'],$row['query'],$row['url'],$row['device'],$row['country']);
                $identity=$service==='gsc'
                    ? [$row['date'],Input::key($row['query']),$row['url'],$row['device'],$row['country']]
                    : [$row['date'],$row['url'],$row['channel']];
                // Retain only bounded keys across chunks, never the full file.
                $key=hash('sha256',json_encode($identity,JSON_THROW_ON_ERROR),true);
                if (isset($seen[$key])) throw new \DomainException('DUPLICATE_LARGE_ROW');
                $seen[$key]=true;
            }
            $count++;
        }
        $read=$stream->getReturn();
        if (!hash_equals($inspection['sha256'],$read['sha256']) || $read['rows']!==$inspection['rows']
            || $count!==$inspection['chunks'] || count($seen)!==$read['rows']) {
            throw new \RuntimeException('LARGE_SOURCE_CHANGED');
        }
    }
}
