<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Transport;

use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Dom\Text;
use RuntimeException;

/** Builds an inert preview from a bounded, spooled message. */
final class MailMessageReader
{
    public const RAW_LIMIT = 26214400;
    private const BODY_LIMIT = 524288;
    private const VISIBLE_TAGS = [
        'p','br','div','span','strong','b','em','i','u','s','blockquote','pre','code',
        'ul','ol','li','dl','dt','dd','hr','h1','h2','h3','h4','h5','h6',
        'table','thead','tbody','tfoot','tr','th','td',
    ];
    private const OMIT_SUBTREE = [
        'script','style','template','noscript','form','input','button','select','textarea',
        'iframe','object','embed','audio','video','picture','img','canvas',
    ];

    public function __construct(private readonly MimeDecoder $decoder)
    {
    }

    public function preview(mixed $source): array
    {
        $message = $this->decoder->inspect($source, self::RAW_LIMIT, 256);
        $result = ['text'=>null, 'html'=>null, 'attachments'=>[]];
        foreach ($this->visibleParts($message['parts']) as $part) {
            $id = $part['id'];
            $type = strtolower($part['content_type']);
            if ($this->isAttachment($part)) {
                $result['attachments'][] = $this->attachmentMetadata($part);
                continue;
            }
            $format = match ($type) {
                'text/plain'=>'text',
                'text/html'=>'html',
                default=>null,
            };
            if ($format === null || $result[$format] !== null || $part['encoded_bytes'] > self::BODY_LIMIT * 2) continue;
            $body = $this->readPart($source, $id, $part['charset']);
            $result[$format] = $format === 'html' ? $this->sanitizeHtml($body) : $body;
        }

        $result['headers'] = [];
        foreach (['from','to','cc','subject','date'] as $name) {
            $value = $message['headers'][$name] ?? '';
            $result['headers'][$name] = is_string($value) ? $this->headerText($value) : '';
        }
        return $result;
    }

    public function extractAttachment(mixed $source, string $partId, mixed $destination): array
    {
        $message = $this->decoder->inspect($source, self::RAW_LIMIT, 256);
        foreach ($this->visibleParts($message['parts']) as $part) {
            if ($part['id'] !== $partId || !$this->isAttachment($part)) continue;
            if (!rewind($source)) throw new RuntimeException('MIME attachment source unavailable.');
            $this->decoder->extract($source, $partId, $destination, self::RAW_LIMIT);
            $length = ftell($destination);
            if ($length === false || !rewind($destination)) throw new RuntimeException('MIME attachment unavailable.');
            return $this->attachmentMetadata($part) + ['length'=>$length];
        }
        throw new RuntimeException('MIME attachment unavailable.');
    }

    private function visibleParts(array $parts): iterable
    {
        $blocked = [];
        foreach ($parts as $part) {
            $id = $part['id'];
            $parent = str_contains($id, '.') ? substr($id, 0, strrpos($id, '.')) : null;
            if ($parent !== null && isset($blocked[$parent])) {
                $blocked[$id] = true;
                continue;
            }
            if ($this->isAttachment($part)) $blocked[$id] = true;
            yield $part;
        }
    }

    private function isAttachment(array $part): bool
    {
        return strtolower($part['disposition'] ?? '') === 'attachment'
            || !empty($part['filename']) || strtolower($part['content_type']) === 'message/rfc822';
    }

    private function attachmentMetadata(array $part): array
    {
        $type = strtolower($part['content_type']);
        return [
            'part_id'=>$part['id'],
            'filename'=>$this->headerText($part['filename'] ?? '') ?: 'Adjunto '.$part['id'],
            'content_type'=>preg_match('~\A[a-z0-9!#$&^_.+-]+/[a-z0-9!#$&^_.+-]+\z~D', $type) ? $type : 'application/octet-stream',
            'encoded_bytes'=>$part['encoded_bytes'],
        ];
    }

    private function readPart(mixed $source, string $partId, ?string $charset): string
    {
        $destination = fopen('php://memory', 'w+b');
        if ($destination === false) throw new RuntimeException('MIME preview buffer unavailable.');
        try {
            if (!rewind($source)) throw new RuntimeException('MIME preview source unavailable.');
            $this->decoder->extract($source, $partId, $destination, self::BODY_LIMIT);
            rewind($destination);
            $body = stream_get_contents($destination);
            if ($body === false) throw new RuntimeException('MIME preview unavailable.');
        } finally {
            fclose($destination);
        }
        $encoding = $charset ?: 'UTF-8';
        try {
            $converted = mb_convert_encoding($body, 'UTF-8', $encoding);
        } catch (\ValueError) {
            $converted = mb_scrub($body, 'UTF-8');
        }
        return mb_strcut($converted, 0, self::BODY_LIMIT, 'UTF-8');
    }

    private function headerText(string $value): string
    {
        $value = substr($value, 0, 4096);
        $decoded = function_exists('iconv_mime_decode') ? @iconv_mime_decode($value, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8') : false;
        return trim(preg_replace('/[\x00-\x1f\x7f]/', ' ', mb_scrub($decoded === false ? $value : $decoded, 'UTF-8')));
    }

    private function sanitizeHtml(string $html): string
    {
        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');
        $body = $document->getElementsByTagName('body')->item(0);
        $remaining = 12000;
        $markup = $body === null ? '' : $this->childrenMarkup($body, 0, $remaining);
        if (strlen($markup) > self::BODY_LIMIT * 3) throw new RuntimeException('HTML preview exceeds bounds.');
        return $markup;
    }

    private function childrenMarkup(Node $parent, int $depth, int &$remaining): string
    {
        if ($depth > 48) return '';
        $markup = '';
        foreach ($parent->childNodes as $child) {
            if (--$remaining < 0) throw new RuntimeException('HTML preview exceeds node limit.');
            if ($child instanceof Text) {
                $markup .= htmlspecialchars($child->data, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
                continue;
            }
            if (!$child instanceof Element || $child->namespaceURI !== 'http://www.w3.org/1999/xhtml') continue;
            $tag = $child->localName;
            if (in_array($tag, self::OMIT_SUBTREE, true)) continue;
            if ($tag === 'br' || $tag === 'hr') {
                $markup .= '<'.$tag.'>';
                continue;
            }
            $children = $this->childrenMarkup($child, $depth + 1, $remaining);
            $markup .= in_array($tag, self::VISIBLE_TAGS, true) ? '<'.$tag.'>'.$children.'</'.$tag.'>' : $children;
        }
        return $markup;
    }
}
