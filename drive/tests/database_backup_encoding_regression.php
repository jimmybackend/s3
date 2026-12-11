<?php
declare(strict_types=1);

use ArcadeCloud\Drive\Admin\DatabaseSqlDumpWriter;

if (PHP_SAPI !== 'cli') exit;
require dirname(__DIR__) . '/src/Admin/DatabaseSqlDumpWriter.php';

$writer = new DatabaseSqlDumpWriter();
$literal = new ReflectionMethod($writer, 'dumpValue');
$write = new ReflectionMethod($writer, 'write');
$check = static function (bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
};

$binary = "\0\xFF\xAC'ab\\\r\n\x1A";
$hex = strtoupper(bin2hex($binary));
$exported = $literal->invoke($writer, $hex, 'hex');
$check($exported === "X'{$hex}'" && hex2bin(substr($exported, 2, -1)) === $binary, 'Binary bytes round-trip through a SQL hex literal');
$check($literal->invoke($writer, '', 'hex') === "X''", 'Empty binary differs from NULL');
$check($literal->invoke($writer, null, 'hex') === 'NULL', 'Null binary');
$check($literal->invoke($writer, '18446744073709551615', 'bit') === '18446744073709551615', 'Unsigned 64-bit BIT remains exact');
$text = "ñ🙂\u{00AD}\u{200A}\\'\0\r\n\x1A";
$check($literal->invoke($writer, $text, 'text') === "'ñ🙂\u{00AD}\u{200A}\\\\\\'\\0\\r\\n\\Z'", 'UTF-8 and invisible characters remain intact');

foreach ([['hex', 'A'], ['hex', 'nohex'], ['bit', '-1']] as [$mode, $value]) {
    $rejected = false;
    try {
        $literal->invoke($writer, $value, $mode);
    } catch (RuntimeException) {
        $rejected = true;
    }
    $check($rejected, 'Invalid binary representation should fail before export');
}
$handle = fopen('php://temp', 'w+b');
$write->invoke($writer, $handle, $exported);
$expectedLength = ftell($handle);
try {
    $write->invoke($writer, $handle, "raw\xFF");
    throw new LogicException('Writer accepted an invalid UTF-8 statement');
} catch (RuntimeException) {
    $check(ftell($handle) === $expectedLength, 'Invalid statement was rejected before writing');
}
fclose($handle);
echo "Backup UTF-8, byte-preserving binary literals, BIT and rejection checks passed.\n";
