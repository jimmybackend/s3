<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/src/Media/ImageEditor/ImageFormatRegistry.php';
require_once dirname(__DIR__).'/src/Media/ImageEditor/ImageContainerPolicy.php';
use ArcadeCloud\Drive\Media\ImageEditor\ImageContainerPolicy as P;
$png="\x89PNG\r\n\x1a\n".pack('N',13).'IHDR'.str_repeat("\0",17);
$chunk=static fn(string $type,string $data=''):string=>pack('N',strlen($data)).$type.$data.str_repeat("\0",4);
$webp=static fn(int $flags):string=>'RIFF'.pack('V',22).'WEBPVP8X'.pack('V',10).chr($flags).str_repeat("\0",9);
$cases=[
 [$png.$chunk('acTL',str_repeat("\0",8)),'image/png','animation'],
 [$png.$chunk('IDAT'),'image/png','raster_candidate'],
 [$png,'image/png','unknown_container'],
 [$webp(2),'image/webp','animation'],
 [$webp(0),'image/webp','raster_candidate'],
 [substr($webp(0),0,21),'image/webp','unknown_container'],
 ['GIF89a','image/gif','possible_animation'],
 ['','image/avif','possible_sequence'],
 ['','image/svg+xml','specialized'],
];
foreach($cases as [$prefix,$mime,$expected]){
 $p=P::classify($prefix,$mime);
 if($p['kind']!==$expected||$p['overwrite_allowed']||$p['conversion_verified'])throw new RuntimeException('Container policy mismatch: '.$mime);
}
foreach(['SVG','PSD','TIFF','DNG','HEIC','HEIF','JXL','APNG'] as $id){
 $p=P::route($id);
 if($p['state']!=='codec_verification_required'||$p['automatic_node_start'])throw new RuntimeException('Unsafe routing');
}
if(P::route('JPEG')['engine']!=='browser')throw new RuntimeException('Browser routing mismatch');
echo "Image container policy smoke passed.\n";
