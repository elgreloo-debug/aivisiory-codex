<?php
declare(strict_types=1);
namespace AIVisiory\Seo;

/** Read only the first worksheet of an uploaded XLSX. Never extract archive entries to disk. */
final class KeywordWorkbook
{
    private const BYTES=2_000_000, CELLS=100_000, ROWS=10_001, COLUMNS=32;
    private const OPEN=1, TEXT=0, CLOSE=-1;
    private const CELL='worksheet/sheetData/row/c';
    private const REL='http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    private const STRICT_REL='http://purl.oclc.org/ooxml/officeDocument/relationships';

    /** @return list<list<string>> */
    public static function rows(string $path):array
    {
        // Keep even malformed XML, archive and filesystem warnings out of the response.
        set_error_handler(static fn()=>throw new \InvalidArgumentException('INVALID'),E_WARNING|E_NOTICE);
        $previous=libxml_use_internal_errors(false);
        try {
            clearstatcache(true,$path);
            if ($path==='' || str_contains($path,':') || str_contains($path,"\0") || is_link($path) || !is_file($path))
                throw new \InvalidArgumentException('INVALID');
            if (filesize($path)>self::BYTES) throw new \InvalidArgumentException('LIMIT');
            $zip=new \ZipArchive();
            if ($zip->open($path,\ZipArchive::RDONLY|\ZipArchive::CHECKCONS)!==true)
                throw new \InvalidArgumentException('INVALID');
            try {
                $entries=self::index($zip);
                $sheet=self::firstSheet($zip,$entries);
                $strings=isset($entries['xl/sharedStrings.xml'])?self::strings($zip,$entries):[];
                return self::table($zip,$entries,$sheet,$strings);
            } finally {
                $zip->close();
            }
        } catch (\Throwable $error) {
            throw new \InvalidArgumentException($error instanceof \InvalidArgumentException && $error->getMessage()==='LIMIT'?'LIMIT':'INVALID');
        } finally {
            libxml_use_internal_errors($previous);
            restore_error_handler();
        }
    }

    private static function index(\ZipArchive $zip):array
    {
        if ($zip->numFiles>256) throw new \InvalidArgumentException('LIMIT');
        $entries=$seen=[];
        $total=0;
        for ($i=0;$i<$zip->numFiles;++$i) {
            $stat=$zip->statIndex($i);
            $name=$stat['name'];
            if ($name==='' || strlen($name)>512 || str_starts_with($name,'/') || strpbrk($name,"\\:\0")!==false
                || str_starts_with(strtolower($name),'xl/externallinks/')
                || preg_match('~(?:^|/)\.{1,2}(?:/|$)~D',$name) || isset($seen[strtolower($name)])
                || ($stat['encryption_method']??0)!==0 || !in_array($stat['comp_method'],[0,8],true))
                throw new \InvalidArgumentException('INVALID');
            $total+=$stat['size'];
            if ($stat['size']<0 || $stat['size']>16_000_000 || $total>24_000_000
                || $stat['size']>max(1_000_000,300*$stat['comp_size']))
                throw new \InvalidArgumentException('LIMIT');
            $seen[strtolower($name)]=true;
            $entries[$name]=$stat;
        }
        return $entries;
    }

    /** Stream bounded XML events, including a closing event for self-closing elements. */
    private static function events(\ZipArchive $zip,array $entries,string $name,string $root):\Generator
    {
        $entry=$entries[$name]??throw new \InvalidArgumentException('INVALID');
        $stream=$zip->getStream($name);
        if (!$stream) throw new \InvalidArgumentException('INVALID');
        try {
            $xml=stream_get_contents($stream,$entry['size']+1);
        } finally {
            fclose($stream);
        }
        if (!is_string($xml) || $xml==='' || strlen($xml)!==$entry['size'] || crc32($xml)!==$entry['crc']
            || str_contains($xml,"\0") || !mb_check_encoding($xml,'UTF-8')
            || preg_match('~<!DOCTYPE|<!ENTITY|<\?xml\s+[^?]*encoding\s*=\s*["\'](?!utf-?8["\'])~i',$xml))
            throw new \InvalidArgumentException('INVALID');
        $reader=new \XMLReader();
        if (!$reader->XML($xml,'UTF-8',LIBXML_NONET|LIBXML_COMPACT)) throw new \InvalidArgumentException('INVALID');
        unset($xml);
        try {
            $stack=[];
            $seen=false;
            $count=0;
            while ($reader->read()) {
                if (++$count>1_000_000 || $reader->depth>32 || strlen($reader->localName)>128)
                    throw new \InvalidArgumentException('LIMIT');
                switch ($reader->nodeType) {
                    case \XMLReader::ELEMENT:
                        $tag=$reader->localName;
                        if (!$stack) {
                            if ($tag!==$root || $seen) throw new \InvalidArgumentException('INVALID');
                            $seen=true;
                        }
                        $path=$stack?end($stack).'/'.$tag:$tag;
                        $stack[]=$path;
                        yield [self::OPEN,$path,$reader];
                        if ($reader->isEmptyElement) yield [self::CLOSE,array_pop($stack),$reader];
                        break;
                    case \XMLReader::END_ELEMENT:
                        yield [self::CLOSE,array_pop($stack),$reader];
                        break;
                    case \XMLReader::TEXT:
                    case \XMLReader::CDATA:
                    case \XMLReader::SIGNIFICANT_WHITESPACE:
                    case \XMLReader::WHITESPACE:
                        if ($stack) yield [self::TEXT,end($stack),$reader];
                        break;
                    case \XMLReader::DOC_TYPE:
                    case \XMLReader::ENTITY_REF:
                        throw new \InvalidArgumentException('INVALID');
                }
            }
            if (!$seen || $stack) throw new \InvalidArgumentException('INVALID');
        } finally {
            $reader->close();
        }
    }

    private static function firstSheet(\ZipArchive $zip,array $entries):string
    {
        $manifest='xl/workbook.xml';
        $links='xl/_rels/workbook.xml.rels';
        // Some single-sheet producers omit workbook metadata entirely.
        if (!isset($entries[$manifest]) && !isset($entries[$links])) return 'xl/worksheets/sheet1.xml';
        $ids=$targets=[];
        foreach (self::events($zip,$entries,$manifest,'workbook') as [$kind,$path,$node]) {
            if ($path==='workbook/externalReferences') throw new \InvalidArgumentException('INVALID');
            if ($kind!==self::OPEN || $path!=='workbook/sheets/sheet') continue;
            $id=$node->getAttributeNs('id',self::REL)??$node->getAttributeNs('id',self::STRICT_REL);
            if (!$id || isset($ids[$id])) throw new \InvalidArgumentException('INVALID');
            if (count($ids)>=256) throw new \InvalidArgumentException('LIMIT');
            $ids[$id]=true;
        }
        foreach (self::events($zip,$entries,$links,'Relationships') as [$kind,$path,$node]) {
            if ($kind!==self::OPEN || $path!=='Relationships/Relationship') continue;
            $id=$node->getAttribute('Id');
            $type=$node->getAttribute('Type');
            if (!$id || isset($targets[$id]) || ($node->getAttribute('TargetMode')??'Internal')!=='Internal')
                throw new \InvalidArgumentException('INVALID');
            if (count($targets)>=512) throw new \InvalidArgumentException('LIMIT');
            $targets[$id]='';
            if (!in_array($type,[self::REL.'/worksheet',self::STRICT_REL.'/worksheet'],true)) continue;
            $target=$node->getAttribute('Target')??'';
            if (!preg_match('~^(?:/xl/)?(worksheets/[a-zA-Z0-9_.-]+\.xml)$~D',$target,$match))
                throw new \InvalidArgumentException('INVALID');
            $targets[$id]='xl/'.$match[1];
        }
        foreach ($ids as $id=>$_) {
            if (!isset($targets[$id])) throw new \InvalidArgumentException('INVALID');
            if ($targets[$id]!=='') return $targets[$id];
        }
        throw new \InvalidArgumentException('INVALID');
    }

    private static function strings(\ZipArchive $zip,array $entries):array
    {
        $strings=[];
        $bytes=0;
        foreach (self::events($zip,$entries,'xl/sharedStrings.xml','sst') as [$kind,$path,$node]) {
            if ($path==='sst/si') {
                if ($kind===self::OPEN) $text='';
                if ($kind===self::CLOSE) {
                    if (count($strings)>=self::CELLS) throw new \InvalidArgumentException('LIMIT');
                    $strings[]=$text;
                }
            } elseif ($kind===self::TEXT && ($path==='sst/si/t' || $path==='sst/si/r/t')) {
                $text.=$node->value;
                if (($bytes+=strlen($node->value))>self::BYTES) throw new \InvalidArgumentException('LIMIT');
            }
        }
        return $strings;
    }

    private static function table(\ZipArchive $zip,array $entries,string $sheet,array $strings):array
    {
        $rows=[];
        $cells=$dense=$bytes=$previous=0;
        $type='';
        $data=false;
        foreach (self::events($zip,$entries,$sheet,'worksheet') as [$kind,$path,$node]) {
            if ($kind===self::OPEN && (($node->localName==='c' && $path!==self::CELL)
                || ($node->localName==='row' && $path!=='worksheet/sheetData/row')))
                throw new \InvalidArgumentException('INVALID');
            if ($kind===self::OPEN && $path==='worksheet/sheetData') {
                if ($data) throw new \InvalidArgumentException('INVALID');
                $data=true;
            } elseif ($path==='worksheet/sheetData/row') {
                if ($kind===self::OPEN) {
                    $row=[];
                    $number=$node->getAttribute('r');
                    if ($number!==null && (!preg_match('/^[1-9][0-9]{0,6}$/D',$number)
                        || (int)$number<=$previous || (int)$number>1048576)) throw new \InvalidArgumentException('INVALID');
                } elseif ($kind===self::CLOSE) {
                    $previous=(int)($number??($previous+1));
                    if (array_filter($row,static fn($v)=>trim($v)!=='')) {
                        if (count($rows)>=self::ROWS || ($dense+=count($row))>self::CELLS)
                            throw new \InvalidArgumentException('LIMIT');
                        $rows[]=$row;
                    }
                }
            } elseif ($path===self::CELL && $kind===self::OPEN) {
                if (++$cells>self::CELLS) throw new \InvalidArgumentException('LIMIT');
                $column=count($row)+1;
                $ref=$node->getAttribute('r');
                if ($ref!==null) {
                    if (!preg_match('/^([A-Z]{1,3})([1-9][0-9]{0,6})$/D',$ref,$m)) throw new \InvalidArgumentException('INVALID');
                    $number??=$m[2];
                    if ($number!==$m[2] || (int)$number<=$previous || (int)$number>1048576)
                        throw new \InvalidArgumentException('INVALID');
                    $column=0;
                    foreach (str_split($m[1]) as $letter) $column=$column*26+ord($letter)-64;
                    if ($column<=count($row)) throw new \InvalidArgumentException('INVALID');
                }
                if ($column>self::COLUMNS) throw new \InvalidArgumentException('LIMIT');
                while (count($row)<$column) $row[]='';
                $type=$node->getAttribute('t')??'n';
                if (!in_array($type,['s','inlineStr','str','n','b','d','e'],true)) throw new \InvalidArgumentException('INVALID');
                $ignore=$type==='e';
                $hasValue=false;
                $raw='';
            } elseif ($kind===self::OPEN && ($path===self::CELL.'/v' || $path===self::CELL.'/is')) {
                if ($hasValue || ($type==='inlineStr')!==($node->localName==='is'))
                    throw new \InvalidArgumentException('INVALID');
                $hasValue=true;
            } elseif ($path===self::CELL.'/f') {
                $ignore=true;
            } elseif ($kind===self::TEXT && ($type==='inlineStr'
                ? ($path===self::CELL.'/is/t' || $path===self::CELL.'/is/r/t') : $path===self::CELL.'/v')) {
                $raw.=$node->value;
                if (strlen($raw)>self::BYTES) throw new \InvalidArgumentException('LIMIT');
            } elseif ($path===self::CELL && $kind===self::CLOSE && !$ignore) {
                if ($type==='s' && $raw!=='') {
                    if (!preg_match('/^[0-9]{1,6}$/D',$raw) || !isset($strings[(int)$raw]))
                        throw new \InvalidArgumentException('INVALID');
                    $raw=$strings[(int)$raw];
                }
                if (($bytes+=strlen($raw))>self::BYTES) throw new \InvalidArgumentException('LIMIT');
                $row[$column-1]=$raw;
            }
        }
        if (!$data) throw new \InvalidArgumentException('INVALID');
        return $rows;
    }
}
