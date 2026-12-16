<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Transport;

use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Dom\Text;
use RuntimeException;

/** Rebuilds bounded mail HTML; rich previews are isolated by the reader CSP. */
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

    public static function sanitize(string $html, bool $preservePresentation = false): string
    {
        if (strlen($html) > self::INPUT_LIMIT) throw new RuntimeException('HTML message exceeds bounds.');
        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');
        $body = $document->getElementsByTagName('body')->item(0);
        $remaining = 12000;
        $markup = $body === null ? '' : self::childrenMarkup($body, 0, $remaining, $preservePresentation);
        if ($preservePresentation && $body !== null) {
            $styles = '';
            foreach ($document->getElementsByTagName('style') as $style) {
                $css = $style->textContent;
                // CSS stays inside the sandbox; prevent raw-text termination on serialization.
                if (stripos($css, '</style') === false) $styles .= '<style>'.$css.'</style>';
            }
            $markup = $styles.'<div'.self::presentationAttributes($body, 'body').'>'.$markup.'</div>';
        }
        if (strlen($markup) > self::INPUT_LIMIT * 3) throw new RuntimeException('HTML preview exceeds bounds.');
        return $markup;
    }

    private static function childrenMarkup(Node $parent, int $depth, int &$remaining, bool $preservePresentation): string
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
            if ($preservePresentation && $tag === 'img') {
                $src = self::webUrl($child->getAttribute('src') ?? '');
                if ($src !== '') {
                    $markup .= '<img src="'.htmlspecialchars($src, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8').'" referrerpolicy="no-referrer"'.self::presentationAttributes($child, 'img').'>';
                }
                continue;
            }
            if (in_array($tag, self::OMIT_SUBTREE, true)) continue;
            if ($tag === 'br' || $tag === 'hr') {
                $markup .= '<'.$tag.'>';
                continue;
            }
            $children = self::childrenMarkup($child, $depth + 1, $remaining, $preservePresentation);
            $visible = in_array($tag, self::VISIBLE_TAGS, true) || ($preservePresentation && in_array($tag, ['a','center','font','caption','colgroup','col','section','article','header','footer','main','small','sup','sub','figure','figcaption','wbr'], true));
            $attributes = $preservePresentation && $visible ? self::presentationAttributes($child, $tag) : '';
            $markup .= $visible ? '<'.$tag.$attributes.'>'.$children.(in_array($tag, ['col','wbr'], true) ? '' : '</'.$tag.'>') : $children;
        }
        return $markup;
    }

    /** Presentation-only attributes. No remote resources, event handlers or active CSS. */
    private static function presentationAttributes(Element $element, string $tag): string
    {
        $attributes = [];
        foreach (['align','valign','bgcolor','color','face','size','width','height','border','cellpadding','cellspacing','colspan','rowspan'] as $name) {
            $value = trim($element->getAttribute($name) ?? '');
            if ($value !== '' && strlen($value) <= 120 && preg_match('/\A[a-zA-Z0-9 #%,.\-]+\z/D', $value)) $attributes[$name] = $value;
        }
        // Inline CSS is confined to the opaque-origin iframe by CSP.
        foreach (['class','id','style','title','alt','dir','lang'] as $name) {
            $value = $element->getAttribute($name) ?? '';
            if ($value !== '' && strlen($value) <= 16384) $attributes[$name] = $value;
        }
        if ($tag === 'a') {
            $href = self::webUrl($element->getAttribute('href') ?? '');
            if ($href !== '') {
                $attributes['href'] = $href;
                $attributes['target'] = '_blank';
                $attributes['rel'] = 'noopener noreferrer';
            }
        }
        $markup = '';
        foreach ($attributes as $name => $value) {
            $markup .= ' '.$name.'="'.htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8').'"';
        }
        return $markup;
    }

    private static function webUrl(string $url): string
    {
        $url = trim($url);
        return strlen($url) <= 4096 && preg_match('~\Ahttps?://~iD', $url)
            && !preg_match('/[\x00-\x20\x7f\\\\]/', $url) && filter_var($url, FILTER_VALIDATE_URL)
            ? $url : '';
    }

}
