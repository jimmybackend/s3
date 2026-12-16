<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/src/Media/ImageEditor/ImageFormatRegistry.php';
require_once dirname(__DIR__) . '/src/System/NodeImageCapabilityService.php';
use ArcadeCloud\Drive\System\NodeImageCapabilityService;
function check(bool $ok): void { if (!$ok) throw new RuntimeException('Image capability contract failed'); }
$rows = array_column(NodeImageCapabilityService::summarize(['jpeg','PNG'], ['JPEG Support'=>true,'PNG Support'=>false]), null, 'format');
check($rows['JPEG']['imagick']==='registered' && $rows['JPEG']['gd']==='registered');
check($rows['PNG']['gd']==='not_listed' && $rows['HEIC']['imagick']==='not_listed');
check($rows['PSD']['gd']==='unknown');
$unknown = array_column(NodeImageCapabilityService::summarize(null,null), null, 'format');
check($unknown['JPEG']['imagick']==='unknown' && $unknown['JPEG']['gd']==='unknown');
$snapshot = (new NodeImageCapabilityService())->snapshot();
check($snapshot['scope']==='local_php_runtime' && array_column($snapshot['formats'], 'format') === ['JPEG','PNG','WEBP','GIF','BMP','TIFF','ICO','SVG','AVIF','HEIC','HEIF','JP2','JXL','APNG','TGA','PSD','DNG','CR2','CR3','NEF','ARW','PCX','PPM','PGM','PBM']);
echo "Image capability smoke passed.\n";
