<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/src/Media/ImageEditor/ImageFormatRegistry.php';
require_once dirname(__DIR__).'/src/Media/ImageEditor/ImageContainerPolicy.php';
require_once dirname(__DIR__).'/src/Media/ImageEditor/ImageExportPolicy.php';
use ArcadeCloud\Drive\Media\ImageEditor\ImageExportPolicy as P;
$path=tempnam(sys_get_temp_dir(),'image-export-test-');
if($path===false)throw new RuntimeException('Temporary file unavailable');
try{
 $png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a2ioAAAAASUVORK5CYII=',true);
 file_put_contents($path,$png);
 $info=P::inspect($path);
 if($info['mime']!=='image/png'||$info['width']!==1||$info['height']!==1)throw new LogicException('PNG mismatch');
 $reject=static function(string $bytes)use($path):void{
   file_put_contents($path,$bytes);clearstatcache(true,$path);
   try{P::inspect($path);}catch(RuntimeException){return;}
   throw new LogicException('Invalid export accepted');
 };
 $reject(substr($png,0,-12));
 $reject($png.'trailing');
 $reject(substr($png,0,33).pack('N',8).'acTL'.str_repeat("\0",12).substr($png,33));
 $reject('<svg xmlns="http://www.w3.org/2000/svg"/>');
 echo "Image export policy smoke passed.\n";
}finally{unlink($path);}

$controller=file_get_contents(dirname(__DIR__).'/src/Http/Controller/ImageEditorSaveController.php');
foreach (['$sourceRoute','$physicalRoute','resolve($user,$sourceRoute)',"'copia-'","'source-folder'"] as $contract) {
 if(!str_contains($controller,$contract))throw new LogicException('Copy destination contract missing: '.$contract);
}
echo "Image copy destination contract passed.\n";

if(!str_contains($controller,"'selected-folder'")||!str_contains($controller,'NativeDrivePolicy::route'))throw new LogicException('New drawing destination validation missing');
