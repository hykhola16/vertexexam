<?php
namespace App\Services\Questions;
use DomainException;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;
final class ImportFileReader {
    public const MAX_ROWS=500;
    public const CENTRAL_MAX_ROWS=5000;
    public function read(UploadedFile $file,int $maxRows=self::MAX_ROWS,int $maxBytes=2097152):array {
        if($file->getSize()>$maxBytes)throw new DomainException('IMPORT_FILE_TOO_LARGE');
        $ext=strtolower($file->getClientOriginalExtension());
        if(!in_array($ext,['csv','json','xlsx'],true))throw new DomainException('UNSUPPORTED_IMPORT_FORMAT');
        if($ext==='json'){
            $data=json_decode(file_get_contents($file->getRealPath()),true,512,JSON_THROW_ON_ERROR);
            if(!is_array($data)||!array_is_list($data))throw new DomainException('JSON_ARRAY_EXPECTED');
            return $this->limit($data,$maxRows);
        }
        if($ext==='csv'){
            $h=fopen($file->getRealPath(),'rb');if(!$h)throw new DomainException('FILE_READ_ERROR');
            try {
                $headers=fgetcsv($h,0,',', '"', '\\');
                if(!$headers)throw new DomainException('CSV_HEADER_REQUIRED');
                $headers=array_map(fn($v)=>trim(preg_replace('/^\\xEF\\xBB\\xBF/','',$v)),$headers);
                if(count($headers)!==count(array_unique($headers)))throw new DomainException('CSV_DUPLICATE_HEADERS');
                $rows=[];
                while(($cells=fgetcsv($h,0,',', '"', '\\'))!==false){
                    if(count($cells)===1&&trim((string)$cells[0])==='')continue;
                    if(count($cells)!==count($headers))throw new DomainException('CSV_COLUMN_COUNT_MISMATCH');
                    $rows[]=array_combine($headers,$cells);
                    if(count($rows)>$maxRows)throw new DomainException('IMPORT_ROW_LIMIT');
                }
                return $rows;
            } finally {fclose($h);}
        }
        // Embedded workbook drawings cannot be associated with a question row in this release.
        // Never silently lose images; first upload them as private media assets and import their IDs.
        if(class_exists(\ZipArchive::class)){
            $archive=new \ZipArchive();
            if($archive->open($file->getRealPath())===true){
                try{
                    for($i=0;$i<$archive->numFiles;$i++){
                        $name=(string)$archive->getNameIndex($i);
                        if(preg_match('~^xl/(drawings/[^/]+\.xml|media/[^/]+)$~i',$name))
                            throw new DomainException('XLSX_EMBEDDED_IMAGES_UNSUPPORTED_USE_MEDIA_ASSET_IDS');
                    }
                }finally{$archive->close();}
            }
        }
        if(!class_exists(IOFactory::class))throw new DomainException('PHPSPREADSHEET_NOT_INSTALLED');
        $reader=IOFactory::createReader('Xlsx');$reader->setReadDataOnly(true);
        $sheet=$reader->load($file->getRealPath())->getActiveSheet();
        if($sheet->getHighestDataRow()>$maxRows+1)throw new DomainException('IMPORT_ROW_LIMIT');
        $raw=$sheet->toArray(null,true,true,false);if(!$raw)return [];
        $headers=array_map(fn($v)=>trim((string)$v),array_shift($raw));
        if(count($headers)!==count(array_unique($headers)))throw new DomainException('XLSX_DUPLICATE_HEADERS');
        $rows=[];
        foreach($raw as $cells){
            if(!array_filter($cells,fn($c)=>$c!==null&&trim((string)$c)!==''))continue;
            if(count($cells)!==count($headers))throw new DomainException('XLSX_COLUMN_COUNT_MISMATCH');
            $rows[]=array_combine($headers,array_map(fn($c)=>$c===null?'':(string)$c,$cells));
        }
        return $this->limit($rows,$maxRows);
    }
    private function limit(array $data,int $maxRows):array {
        if(count($data)>$maxRows)throw new DomainException('IMPORT_ROW_LIMIT');
        foreach($data as $row)if(!is_array($row))throw new DomainException('IMPORT_ROW_NOT_OBJECT');
        return $data;
    }
}
