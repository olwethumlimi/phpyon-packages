<?php
// bs4.Selector: CSS selectors as XPath. Supports tag, #id, .class, [attr], [attr=value], [attr^=], [attr$=], [attr*=],
// descendant (space), child (>), and lists (a, b).

namespace bs4;

final class Selector
{
    /** @return \DOMNodeList<\DOMElement> */
    public static function query(\DOMNode $context, string $css): \DOMNodeList
    {
        $document = $context instanceof \DOMDocument ? $context : $context->ownerDocument;
        return (new \DOMXPath($document))->query(self::xpath($css), $context);
    }

    public static function xpath(string $css): string
    {
        $paths = [];
        foreach (explode(',', $css) as $group) {
            $path = '.';
            $axis = '//';
            preg_match_all('/\s*(>)\s*|\s+|([^\s>]+)/', trim($group), $parts, PREG_SET_ORDER);
            foreach ($parts as $part) {
                if (($part[1] ?? '') === '>') {
                    $axis = '/';
                } elseif (($part[2] ?? '') !== '') {
                    $path .= $axis . self::step($part[2]);
                    $axis = '//';
                }
            }
            $paths[] = $path;
        }
        return implode(' | ', $paths);
    }

    private static function step(string $simple): string
    {
        preg_match('/^[a-zA-Z][\w-]*|^\*/', $simple, $tag);
        $step = $tag[0] ?? '*';
        $rest = substr($simple, strlen($tag[0] ?? ''));
        preg_match_all('/#([\w-]+)|\.([\w-]+)|\[([\w-]+)(?:([\^$*]?=)["\']?([^"\'\]]*)["\']?)?\]/', $rest, $conditions, PREG_SET_ORDER);
        foreach ($conditions as $c) {
            if (($c[1] ?? '') !== '') {
                $step .= "[@id='{$c[1]}']";
            } elseif (($c[2] ?? '') !== '') {
                $step .= "[contains(concat(' ', normalize-space(@class), ' '), ' {$c[2]} ')]";
            } else {
                $name = $c[3];
                $value = str_replace("'", '', $c[5] ?? '');
                switch ($c[4] ?? '') {
                    case '=': $step .= "[@{$name}='{$value}']"; break;
                    case '^=': $step .= "[starts-with(@{$name}, '{$value}')]"; break;
                    case '$=': $step .= "[substring(@{$name}, string-length(@{$name}) - " . (strlen($value) - 1) . ")='{$value}']"; break;
                    case '*=': $step .= "[contains(@{$name}, '{$value}')]"; break;
                    default: $step .= "[@{$name}]";
                }
            }
        }
        return $step;
    }
}
