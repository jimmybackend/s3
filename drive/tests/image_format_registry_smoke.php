<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/src/Media/ImageEditor/ImageFormatRegistry.php';
use ArcadeCloud\Drive\Media\ImageEditor\ImageFormatRegistry;
$cases = [
    ["\xFF\xD8\xFF" . str_repeat("\0", 9), 'image/jpeg'],
    ["\x89PNG\r\n\x1A\n" . pack('N',13) . 'IHDR', 'image/png'],
    ['GIF89a' . str_repeat("\0",6), 'image/gif'],
    ['RIFF' . pack('V',20) . 'WEBPVP8X', 'image/webp'],
    ['BM' . str_repeat("\0",12) . pack('V',40), 'image/bmp'],
    [pack('N',20) . 'ftypmif1' . pack('N',0) . 'avif', 'image/avif'],
    [pack('N',20) . 'ftypheic' . pack('N',0) . 'mif1', null],
    ['<svg xmlns="http://www.w3.org/2000/svg">', null],
    ['<?php echo "not an image";', null],
    ['RIFF' . pack('V',20) . 'WAVEfmt ', null],
    ["\x89PNG\r\n\x1A\n", null],
    ['', null],
];
foreach ($cases as [$prefix,$expected]) {
    if (ImageFormatRegistry::previewMime($prefix) !== $expected) throw new RuntimeException('Unexpected signature result');
}
$catalog = ImageFormatRegistry::catalog();
if (count($catalog)!==25 || $catalog['SVG']['preview_candidate'] || !$catalog['JPEG']['preview_candidate']) throw new RuntimeException('Registry mismatch');
foreach ($catalog as $format) {
    if ($format['decode_verified'] || $format['edit_enabled'] || $format['export_enabled']) throw new RuntimeException('Unverified capability claimed');
}
echo "Image format registry smoke passed.\n";
