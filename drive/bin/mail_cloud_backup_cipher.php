<?php
declare(strict_types=1);

use ArcadeCloud\Drive\Mail\Accounts\MailCredentialKeyFile;
use ArcadeCloud\Drive\Mail\Archive\MailBackupCipher;

if (PHP_SAPI !== 'cli') exit(1);
umask(0077);

$sourceRoot = dirname(__DIR__).'/src/Mail/';
foreach (['Accounts/MailCredentialCipher','Accounts/MailCredentialKeyring','Accounts/MailCredentialKeyFile','Archive/MailBackupCipher'] as $class) {
    require_once $sourceRoot.$class.'.php';
}
$options = getopt('', ['help','mode:','owner:','account:','identity:','input:','output:','key-id:']);
if (isset($options['help'])) {
    echo "Usage: php mail_cloud_backup_cipher.php --mode seal|restore --owner ID --account ID --identity SHA256 --input PATH --output PATH [--key-id ID; required for restore]\n";
    exit(0);
}

$key = null;
$input = null;
$stage = null;
$output = null;
$outputPath = null;
$temporaryOutput = null;
$status = 0;
try {
    $mode = $options['mode'] ?? null;
    if (!in_array($mode,['seal','restore'],true)) throw new RuntimeException('Choose seal or restore.');
    $ids = [];
    foreach (['owner','account'] as $field) {
        $value = $options[$field] ?? null;
        if (!is_string($value) || !preg_match('/\A[1-9][0-9]{0,18}\z/D',$value) || (string)(int)$value !== $value) {
            throw new RuntimeException('Provide valid mail account ownership.');
        }
        $ids[$field] = (int)$value;
    }
    $identity = $options['identity'] ?? null;
    $file = $options['input'] ?? null;
    $outputPath = $options['output'] ?? null;
    $selectedKey = $options['key-id'] ?? null;
    if (!is_string($identity) || !preg_match('/\A[a-f0-9]{64}\z/D',$identity)
        || !is_string($file) || !is_file($file) || !is_readable($file) || !is_string($outputPath)
        || $outputPath === '' || file_exists($outputPath) || is_link($outputPath)
        || ($mode === 'restore' && $selectedKey === null)
        || ($selectedKey !== null && (!is_string($selectedKey) || !preg_match('/\A[a-zA-Z0-9_-]{1,32}\z/D',$selectedKey)))) {
        throw new RuntimeException('Provide an identity, readable source, and new output filename.');
    }
    $keys = MailCredentialKeyFile::load();
    $selectedKey ??= $keys->activeKeyId();
    $key = $keys->backupKey($ids['owner'],$ids['account'],$selectedKey);
    $input = @fopen($file,'rb');
    $stage = tmpfile();
    if ($input === false || $stage === false) throw new RuntimeException('Backup spool unavailable.');
    $cipher = new MailBackupCipher();
    $count = $mode === 'seal' ? $cipher->encrypt($input,$stage,hex2bin($identity),$key)
        : $cipher->restore($input,$stage,hex2bin($identity),$key);
    rewind($stage);
    $expected = fstat($stage)['size'] ?? null;
    $directory = realpath(dirname($outputPath));
    if ($directory === false) throw new RuntimeException('Output directory unavailable.');
    $temporaryOutput = @tempnam($directory, '.acmail-');
    if (!is_string($temporaryOutput) || dirname($temporaryOutput) !== $directory) {
        throw new RuntimeException('Cannot create private backup output.');
    }
    $output = @fopen($temporaryOutput, 'wb');
    if ($output === false || $expected === null || stream_copy_to_stream($stage,$output) !== $expected
        || !fflush($output) || !fsync($output)) {
        throw new RuntimeException('Cannot write backup output.');
    }
    fclose($output);
    $output = null;
    if (!@link($temporaryOutput, $outputPath)) throw new RuntimeException('Cannot publish new backup output.');
    echo json_encode(['mode'=>$mode,'bytes'=>$count,'key_id'=>$selectedKey],JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR,"Mail backup operation failed. Verify the key profile, archive identity and file permissions.\n");
    $status = 1;
} finally {
    if (is_resource($output)) fclose($output);
    if (is_string($temporaryOutput)) @unlink($temporaryOutput);
    if (is_string($key)) sodium_memzero($key);
    if (is_resource($input)) fclose($input);
    if (is_resource($stage)) fclose($stage);
}
exit($status);
