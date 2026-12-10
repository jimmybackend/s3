<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Submission;

use ArcadeCloud\Drive\Mail\Transport\MailHtmlSanitizer;
use RuntimeException;

/** Builds the canonical wire message. The sender must come from the authorized account. */
final class MailMimeComposer
{
    public const WIRE_LIMIT = 26214400;
    private const BODY_LIMIT = 524288;
    private const ATTACHMENT_LIMIT = 18874368;

    public function compose(string $sender, #[\SensitiveParameter] array $fields, string $submissionId, int $now, array $attachments = []): array
    {
        $sender = self::address($sender);
        if (!preg_match('/\A[a-f0-9]{32}\z/D', $submissionId) || $now < 1) throw new RuntimeException('Invalid message identity.');
        $to = $this->addresses($fields['to'] ?? []);
        $cc = array_values(array_diff($this->addresses($fields['cc'] ?? []), $to));
        $bcc = $this->addresses($fields['bcc'] ?? []);
        $recipients = array_values(array_unique([...$to, ...$cc, ...$bcc]));
        if ($recipients === [] || count($recipients) > 100) throw new RuntimeException('Message requires between 1 and 100 recipients.');

        $subject = $fields['subject'] ?? '';
        $text = $fields['text'] ?? '';
        $html = $fields['html'] ?? null;
        $signature = $fields['signature'] ?? '';
        if (!is_string($subject) || strlen($subject) > 512 || preg_match('/[\x00-\x1f\x7f]/', $subject) || !preg_match('//u', $subject)
            || !$this->validBody($text) || ($html !== null && !$this->validBody($html))
            || !$this->validBody($signature) || strlen($signature) > 4096) {
            throw new RuntimeException('Invalid message content.');
        }
        if ($html !== null) {
            $html = MailHtmlSanitizer::sanitize($html);
            if ($signature !== '') $html .= '<p>-- <br>'.nl2br(htmlspecialchars($signature, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')).'</p>';
        }
        if ($signature !== '') $text .= "\r\n\r\n-- \r\n".$signature;

        $messageId = '<'.$submissionId.substr($sender, strrpos($sender, '@')).'>';
        $out = tmpfile();
        if ($out === false) throw new RuntimeException('Message spool unavailable.');
        try {
            $this->write($out, 'Date: '.gmdate('D, d M Y H:i:s +0000', $now)."\r\n");
            $this->write($out, "From: ".$sender."\r\n");
            $this->write($out, 'To: '.($to === [] ? 'undisclosed-recipients:;' : implode(",\r\n ", $to))."\r\n");
            if ($cc !== []) $this->write($out, 'Cc: '.implode(",\r\n ", $cc)."\r\n");
            $this->write($out, 'Subject: '.$this->subject($subject)."\r\n");
            $this->write($out, 'Message-ID: '.$messageId."\r\n");
            $this->writeThreadHeaders($out, $fields);
            $this->write($out, "MIME-Version: 1.0\r\n");

            if ($attachments === []) {
                $this->writeBody($out, $text, $html);
            } else {
                if (!array_is_list($attachments) || count($attachments) > 10) throw new RuntimeException('Invalid attachment list.');
                $boundary = 'mixed_'.bin2hex(random_bytes(16));
                $this->write($out, "Content-Type: multipart/mixed; boundary=\"".$boundary."\"\r\n\r\n--".$boundary."\r\n");
                $this->writeBody($out, $text, $html);
                $attachedBytes = 0;
                foreach ($attachments as $attachment) {
                    $this->write($out, '--'.$boundary."\r\n");
                    $this->writeAttachment($out, $attachment, $attachedBytes);
                }
                $this->write($out, '--'.$boundary."--\r\n");
            }
            $length = ftell($out);
            if ($length === false || $length > self::WIRE_LIMIT || !rewind($out)) throw new RuntimeException('Message exceeds the wire size limit.');
            return ['stream'=>$out, 'recipients'=>$recipients, 'message_id'=>$messageId, 'bytes'=>$length];
        } catch (\Throwable $error) {
            fclose($out);
            throw $error;
        }
    }

    public static function address(string $email): string
    {
        if (strlen($email) > 254 || preg_match('/[^\x21-\x7e]|[<>]/', $email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Invalid outbound email address.');
        }
        $domain = strrpos($email, '@');
        return substr($email, 0, $domain + 1).strtolower(substr($email, $domain + 1));
    }

    private function addresses(mixed $values): array
    {
        if (!is_array($values) || !array_is_list($values) || count($values) > 100) throw new RuntimeException('Invalid recipient list.');
        $addresses = [];
        foreach ($values as $value) {
            if (!is_string($value)) throw new RuntimeException('Invalid recipient address.');
            $addresses[] = self::address(trim($value, ' '));
        }
        return array_values(array_unique($addresses));
    }

    private function validBody(mixed $value): bool
    {
        return is_string($value) && strlen($value) <= self::BODY_LIMIT && !str_contains($value, "\0") && preg_match('//u', $value) === 1;
    }

    private function subject(string $subject): string
    {
        $words = [];
        while ($subject !== '') {
            $chunk = mb_strcut($subject, 0, 42, 'UTF-8');
            $words[] = '=?UTF-8?B?'.base64_encode($chunk).'?=';
            $subject = substr($subject, strlen($chunk));
        }
        return implode("\r\n ", $words);
    }

    private function writeThreadHeaders(mixed $out, #[\SensitiveParameter] array $fields): void
    {
        $references = $fields['references'] ?? [];
        if (!is_array($references) || !array_is_list($references) || count($references) > 20) throw new RuntimeException('Invalid message references.');
        $reply = $fields['in_reply_to'] ?? null;
        foreach ([...$references, ...($reply === null ? [] : [$reply])] as $messageId) {
            if (!is_string($messageId) || strlen($messageId) > 254
                || !preg_match('/\A<[!-;=?-~]+@[!-;=?-~]+>\z/D', $messageId)
                || substr_count($messageId, '@') !== 1) throw new RuntimeException('Invalid message reference.');
        }
        if ($reply !== null) $this->write($out, 'In-Reply-To: '.$reply."\r\n");
        if ($references !== []) $this->write($out, 'References: '.implode("\r\n ", $references)."\r\n");
    }

    private function writeBody(mixed $out, #[\SensitiveParameter] string $text, #[\SensitiveParameter] ?string $html): void
    {
        if ($html === null) {
            $this->writeText($out, 'text/plain', $text);
            return;
        }
        $boundary = 'alternative_'.bin2hex(random_bytes(16));
        $this->write($out, "Content-Type: multipart/alternative; boundary=\"".$boundary."\"\r\n\r\n--".$boundary."\r\n");
        $this->writeText($out, 'text/plain', $text);
        $this->write($out, '--'.$boundary."\r\n");
        $this->writeText($out, 'text/html', $html);
        $this->write($out, '--'.$boundary."--\r\n");
    }

    private function writeText(mixed $out, string $type, #[\SensitiveParameter] string $content): void
    {
        $this->write($out, "Content-Type: ".$type."; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n");
        $canonical = preg_replace('/\r\n|\r|\n/', "\r\n", $content);
        $this->write($out, chunk_split(base64_encode($canonical), 76, "\r\n"));
        $this->write($out, "\r\n");
    }

    private function writeAttachment(mixed $out, mixed $attachment, int &$total): void
    {
        if (!is_array($attachment)) throw new RuntimeException('Invalid attachment.');
        $name = $attachment['filename'] ?? null;
        $stream = $attachment['stream'] ?? null;
        $bytes = $attachment['bytes'] ?? null;
        if (!is_string($name) || $name === '' || strlen($name) > 180 || !preg_match('//u', $name)
            || preg_match('/[\x00-\x1f\x7f\/\\\\]/', $name) || !is_resource($stream)
            || get_resource_type($stream) !== 'stream' || !is_int($bytes) || $bytes < 0 || $bytes > self::ATTACHMENT_LIMIT - $total) {
            throw new RuntimeException('Invalid or oversized attachment.');
        }
        $total += $bytes;
        if (!rewind($stream)) throw new RuntimeException('Attachment is not readable.');
        $this->write($out, "Content-Type: application/octet-stream\r\nContent-Transfer-Encoding: base64\r\n");
        $this->write($out, "Content-Disposition: attachment;\r\n filename*=UTF-8''".rawurlencode($name)."\r\n\r\n");
        $filter = stream_filter_append($out, 'convert.base64-encode', STREAM_FILTER_WRITE, ['line-length'=>76, 'line-break-chars'=>"\r\n"]);
        if ($filter === false) throw new RuntimeException('Attachment encoding unavailable.');
        try {
            if (stream_copy_to_stream($stream, $out, $bytes + 1) !== $bytes) throw new RuntimeException('Attachment size changed.');
        } finally {
            stream_filter_remove($filter);
        }
        $this->write($out, "\r\n");
    }

    private function write(mixed $out, #[\SensitiveParameter] string $bytes): void
    {
        if (fwrite($out, $bytes) !== strlen($bytes)) throw new RuntimeException('Message spool write failed.');
    }
}
