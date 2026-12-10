<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\Mail\Archive;

use ArcadeCloud\Drive\Mail\Accounts\MailCredentialKeyring;
use FilesystemIterator;
use RuntimeException;

/** Restore local EML copies from files downloaded from one account's Drive backup folder. */
final class MailBackupDirectoryRestore
{
    public function run(
        string $input, ?string $output, int $owner, int $account, MailCredentialKeyring $keys
    ): array {
        $source = realpath($input);
        if ($source === false || !is_dir($source)) throw new RuntimeException('Input directory unavailable.');
        $entries = $this->entries($source);
        if ($entries === []) throw new RuntimeException('No Mail Cloud backups found.');

        $created = [];
        $directoryCreated = false;
        if ($output !== null) {
            if (!is_dir(dirname($output)) || !@mkdir($output, 0700)) {
                throw new RuntimeException('Choose a new private output directory.');
            }
            $directoryCreated = true;
        }
        try {
            $bytes = 0;
            $cipher = new MailBackupCipher();
            foreach ($entries as [$path, $identity, $keyId]) {
                $inputStream = @fopen($path, 'rb');
                if ($inputStream === false) throw new RuntimeException('Backup file unavailable.');
                $target = tmpfile();
                if ($target === false) {
                    fclose($inputStream);
                    throw new RuntimeException('Restore spool unavailable.');
                }

                $key = null;
                try {
                    $key = $keys->backupKey($owner, $account, $keyId);
                    $length = $cipher->restore($inputStream, $target, hex2bin($identity), $key);
                    if ($output !== null) {
                        $filename = $output . '/' . $identity . '.eml';
                        $destination = @fopen($filename, 'xb');
                        if ($destination === false) throw new RuntimeException('Restore output unavailable.');
                        $created[] = $filename;
                        try {
                            if (!chmod($filename, 0600) || !rewind($target) || stream_copy_to_stream($target, $destination) !== $length
                                || !fflush($destination) || !fsync($destination)) {
                                throw new RuntimeException('Restore output write failed.');
                            }
                        } finally {
                            fclose($destination);
                        }
                    }
                    $bytes += $length;
                } finally {
                    if (is_string($key)) sodium_memzero($key);
                    fclose($inputStream);
                    fclose($target);
                }
            }
        } catch (\Throwable $error) {
            foreach ($created as $file) @unlink($file);
            if ($directoryCreated) @rmdir($output);
            throw $error;
        }

        return ['files'=>count($entries), 'bytes'=>$bytes, 'verified_only'=>$output === null];
    }

    private function entries(string $source): array
    {
        $found = [];
        foreach (new FilesystemIterator($source) as $entry) {
            if (!str_ends_with($entry->getFilename(), '.acmail')) continue;
            if (!preg_match('/\ARespaldo-([a-f0-9]{64})-([A-Za-z0-9_-]{1,32})\.acmail\z/D', $entry->getFilename(), $match)
                || $entry->isLink() || !$entry->isFile() || isset($found[$match[1]])) {
                throw new RuntimeException('Backup names must carry unique message identities.');
            }
            $found[$match[1]] = [$entry->getPathname(), $match[1], $match[2]];
        }
        ksort($found, SORT_STRING);
        return array_values($found);
    }
}
