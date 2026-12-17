<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\Application;

use RuntimeException;

/** Consume original byte ranges in order and spool the reconstructed file to disk. */
final class TextFileReconstruction
{
    private const BUFFER_BYTES = 262144;

    public static function write(object $source, $output, int $size, ?string $type, array $patches): void
    {
        $remaining = $size;
        $buffer = '';
        $previous = '';
        $read = static function () use ($source, &$buffer, &$remaining): void {
            if ($remaining === 0) return;
            $bytes = $source->read(min($remaining, self::BUFFER_BYTES));
            if ($bytes === '') {
                throw new RuntimeException('Se interrumpió la lectura del original.');
            }
            $remaining -= strlen($bytes);
            $buffer .= $bytes;
        };
        $write = static function (string $bytes) use ($output): void {
            if (fwrite($output, $bytes) !== strlen($bytes)) {
                throw new RuntimeException('No se pudo escribir el archivo temporal.', 507);
            }
        };
        while (strlen($buffer) < min(4, $size)) $read();
        if (TextBlockDecoder::resolve('auto', $type, substr($buffer, 0, 4)) !== 'UTF-8') {
            throw new RuntimeException('La codificación original permite solo lectura.', 422);
        }
        $bom = str_starts_with($buffer, "\xEF\xBB\xBF");
        $consume = static function (int $length, bool $copy) use (&$buffer, &$previous, $read, $write): void {
            while ($length > 0) {
                if (strlen($buffer) < self::BUFFER_BYTES) $read();
                $count = min($length, self::BUFFER_BYTES, strlen($buffer));
                if ($count === 0) throw new RuntimeException('Longitud inesperada del original.');
                if ($count < $length && !preg_match('//u', substr($buffer, 0, $count))) {
                    // Internal reads may split a UTF-8 character. Keep incomplete units for the next read.
                    while ($count > 0 && $count > min($length, self::BUFFER_BYTES, strlen($buffer)) - 4
                        && !preg_match('//u', substr($buffer, 0, $count))) $count--;
                }
                $bytes = substr($buffer, 0, $count);
                if ($count === 0 || !preg_match('//u', $bytes)) {
                    throw new RuntimeException('El original contiene bytes incompatibles o un cambio divide un carácter UTF-8.', 422);
                }
                if ($copy) $write($bytes);
                $previous = substr($bytes, -1);
                $buffer = substr($buffer, $count);
                $length -= $count;
            }
        };
        $checkSeam = static function () use (&$buffer, &$previous, $read): void {
            if ($buffer === '') $read();
            if ($previous === "\r" && str_starts_with($buffer, "\n")) {
                throw new RuntimeException('Un cambio divide un salto de línea CRLF.', 422);
            }
        };
        $cursor = 0;
        foreach ($patches as $patch) {
            if ($bom && $patch['inicioByte'] < 3) {
                throw new RuntimeException('Los cambios deben conservar la marca UTF-8 BOM.', 422);
            }
            $consume($patch['inicioByte'] - $cursor, true);
            $checkSeam();
            $consume($patch['finByte'] - $patch['inicioByte'], false);
            $checkSeam();
            $write($patch['texto']);
            $cursor = $patch['finByte'];
        }
        $consume($size - $cursor, true);
    }
}
