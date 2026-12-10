<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Transport;

use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Dom\Text;
use RuntimeException;

/** Rebuilds a bounded HTML fragment from allowed tags without transferring any attributes. */
final class MailHtmlSanitizer
{
    private const INPUT_LIMIT = 524288;
    private const VISIBLE_TAGS = [
        'p','br','div','span','strong','b','em','i','u','s','blockquote','pre','code',
        'ul','ol','li','dl','dt','dd','hr','h1','h2','h3','h4','h5','h6',
        'table','thead','tbody','tfoot','tr','th','td',
    ];
    private const OMIT_SUBTREE = [
        'script','style','template','noscript','form','input','button','select','textarea',
        'iframe','object','embed','audio','video','picture','img','canvas',
    ];

    public static function sanitize(string $html): string
    {
        if (strlen($html) > self::INPUT_LIMIT) throw new RuntimeException('HTML message exceeds bounds.');
        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');
        $body = $document->getElementsByTagName('body')->item(0);
        $remaining = 12000;
        $markup = $body === null ? '' : self::childrenMarkup($body, 0, $remaining);
        if (strlen($markup) > self::INPUT_LIMIT * 3) throw new RuntimeException('HTML preview exceeds bounds.');
        return $markup;
    }

    private static function childrenMarkup(Node $parent, int $depth, int &$remaining): string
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
            $children = self::childrenMarkup($child, $depth + 1, $remaining);
            $markup .= in_array($tag, self::VISIBLE_TAGS, true) ? '<'.$tag.'>'.$children.'</'.$tag.'>' : $children;
        }
        return $markup;
    }
}
