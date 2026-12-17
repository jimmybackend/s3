<?php
declare(strict_types=1);
// Isolated S3 double; no AWS credentials or live writes.
namespace Aws\S3 {
    final class S3Client {
        public array $puts=[];
        public string $status='Enabled';
        public bool $conflict=false;
        public bool $lateConflict=false;
        public bool $ambiguous=false;
        public int $heads=0;
        public function __construct(public string $png){}
        public function getBucketVersioning(array $args):array{return ['Status'=>$this->status];}
        public function headObject(array $args):array{
            $this->heads++;
            return ['ETag'=>$this->conflict||($this->lateConflict&&$this->heads>1)?'"changed"':'"old"','VersionId'=>'v1','ContentType'=>'image/png','ContentLength'=>strlen($this->png)];
        }
        public function getObject(array $args):array{
            if(($args['VersionId']??null)!=='v1'||($args['IfMatch']??null)!=='"old"')throw new \LogicException('Unconditional read');
            return ['VersionId'=>'v1','ETag'=>'"old"','Body'=>new class($this->png){
                private int $offset=0;
                public function __construct(private string $bytes){}
                public function eof():bool{return $this->offset>=strlen($this->bytes);}
                public function read(int $count):string{$out=substr($this->bytes,$this->offset,$count);$this->offset+=strlen($out);return $out;}
                public function close():void{}
            }];
        }
        public function putObject(array $args):array{
            $this->puts[]=$args;
            if($this->ambiguous)throw new \RuntimeException('Connection lost');
            return ['VersionId'=>'v2','ETag'=>'"new"'];
        }
    }
}
namespace {
    use ArcadeCloud\Drive\Media\ImageEditor\ImageVersionedReplacement;
    use Aws\S3\S3Client;
    foreach(['ImageFormatRegistry','ImageContainerPolicy','ImageExportPolicy','ImageVersionedReplacement'] as $class)require_once dirname(__DIR__).'/src/Media/ImageEditor/'.$class.'.php';
    $png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a2ioAAAAASUVORK5CYII=',true);
    $path=tempnam(sys_get_temp_dir(),'image-version-');
    if($path===false)throw new RuntimeException('No temporary file');
    $text="Comment\0Edited fixture";
    $chunk='tEXt'.$text;
    $edited=substr($png,0,-12).pack('N',strlen($text)).$chunk.pack('N',crc32($chunk)).substr($png,-12);
    file_put_contents($path,$edited);
    $operation=str_repeat('a',32);
    $check=static function(bool $ok,string $message):void{if(!$ok)throw new LogicException($message);};
    $reject=static function(callable $fn):void{try{$fn();}catch(RuntimeException){return;}throw new LogicException('Expected refusal');};
    try{
        $run=static fn(S3Client $s3,callable $persist)=>(new ImageVersionedReplacement($s3,'test'))->replace('Data/test.png','"old"','v1',$path,static function():void{},$persist,$operation);
        $s3=new S3Client($png);$s3->status='Suspended';$reject(fn()=>$run($s3,fn()=>true));$check(!$s3->puts,'Suspended bucket write');
        $s3=new S3Client($png);$s3->conflict=true;$reject(fn()=>$run($s3,fn()=>true));$check(!$s3->puts,'Conflict write');
        $s3=new S3Client($png);$reject(fn()=>$run($s3,fn()=>false));$check(!$s3->puts,'Write without journal');
        $s3=new S3Client($png);$s3->lateConflict=true;$reject(fn()=>$run($s3,fn()=>true));$check(!$s3->puts,'Late conflict write');
        $s3=new S3Client($png);
        $result=$run($s3,function(array $record)use($check,$s3,$png):bool{$check(!$s3->puts,'Journal ordering');$check($record['previous_sha256']===hash('sha256',$png),'Backup digest');return true;});
        $check(count($s3->puts)===1&&$s3->puts[0]['IfMatch']==='"old"','Conditional write');
        $check($s3->puts[0]['@retries']===0,'SDK retries disabled');
        $check($s3->puts[0]['Metadata']['arcadecloud-image-operation']===$operation,'Operation marker');
        $check($result['version']==='v2','New version');
        $s3=new S3Client($png);$check($result['sha256']===hash('sha256',$edited),'Edited digest');
        file_put_contents($path,$png);$reject(fn()=>$run($s3,fn()=>true));$check(!$s3->puts,'Identical bytes write');
        file_put_contents($path,$edited);
        $s3=new S3Client($png);$s3->ambiguous=true;$reject(fn()=>$run($s3,fn()=>true));$check(count($s3->puts)===1,'Unexpected replay');
        echo "Image replacement isolated tests passed.\n";
    }finally{unlink($path);}
}
