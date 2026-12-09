<?php
// bs4: BeautifulSoup for phpyon, over PHP's DOMDocument.
//
//   from bs4 import BeautifulSoup
//   soup = BeautifulSoup(html, "html.parser")
//   for a in soup.find_all("a", class_="link"):
//       print(a["href"], a.get_text(strip=True))

namespace bs4;

require_once __DIR__ . '/bs4/Selector.php';

/** An element: name, attrs, text, find(), find_all(), select(), tag["href"], tag.get("href"). */
class Tag implements \ArrayAccess
{
    /** @var \DOMNode */
    public $node;

    public function __construct(\DOMNode $node)
    {
        $this->node = $node;
    }

    /** tag.name, tag.text, tag.string, tag.attrs, tag.children, tag.parent; tag.title is tag.find("title") */
    public function __get(string $name)
    {
        switch ($name) {
            case 'name': return strtolower($this->node->nodeName);
            case 'text': return $this->get_text();
            case 'string': return $this->string();
            case 'attrs': return \PyDict::fromStringKeyed($this->attributes());
            case 'children':
            case 'contents': return new \PyList($this->childTags());
            case 'parent': return $this->node->parentNode instanceof \DOMElement ? new Tag($this->node->parentNode) : null;
            case 'next_sibling': return self::sibling($this->node, 'nextSibling');
            case 'previous_sibling': return self::sibling($this->node, 'previousSibling');
        }
        return $this->find($name);
    }

    public function get(string $attribute, $default = null)
    {
        $value = $this->attribute($attribute);
        return $value ?? $default;
    }

    public function has_attr(string $attribute): bool
    {
        return $this->node instanceof \DOMElement && $this->node->hasAttribute($attribute);
    }

    /** All the text inside, joined by separator. */
    public function get_text(string $separator = '', bool $strip = false): string
    {
        $parts = [];
        $walk = function (\DOMNode $node) use (&$walk, &$parts, $strip) {
            foreach ($node->childNodes ?? [] as $child) {
                if ($child instanceof \DOMText) {
                    $text = $strip ? trim($child->textContent) : $child->textContent;
                    if ($text !== '') {
                        $parts[] = $text;
                    }
                } elseif ($child instanceof \DOMElement && !in_array(strtolower($child->nodeName), ['script', 'style'], true)) {
                    $walk($child);
                }
            }
        };
        $walk($this->node);
        return implode($separator, $parts);
    }

    /** The first match, or None: find("a"), find("div", class_="box"), find(id="main"), find("a", {"href": "/x"}) */
    public function find($name = null, $attrs = null, $class_ = null, $id = null, $string = null)
    {
        $found = $this->find_all($name, $attrs, $class_, $id, $string, 1);
        return $found->items[0] ?? null;
    }

    /** Every match below this tag. */
    public function find_all($name = null, $attrs = null, $class_ = null, $id = null, $string = null, $limit = null): \PyList
    {
        $names = $name === null ? null : array_map('strtolower', (array) bs4_plain($name));
        $attrs = (array) (bs4_plain($attrs) ?? []);
        if ($class_ !== null) {
            $attrs['class'] = $class_;
        }
        if ($id !== null) {
            $attrs['id'] = $id;
        }
        $found = [];
        foreach ($this->descendants() as $element) {
            if (($names === null || in_array(strtolower($element->nodeName), $names, true)) && self::matches($element, $attrs)
                && ($string === null || trim($element->textContent) === $string)) {
                $found[] = new Tag($element);
                if ($limit !== null && count($found) >= $limit) {
                    break;
                }
            }
        }
        return new \PyList($found);
    }

    /** CSS: select("div.card > a[href]"), select("#main p") */
    public function select(string $css, $limit = null): \PyList
    {
        $found = [];
        foreach (Selector::query($this->node, $css) as $element) {
            $found[] = new Tag($element);
            if ($limit !== null && count($found) >= $limit) {
                break;
            }
        }
        return new \PyList($found);
    }

    public function select_one(string $css)
    {
        return $this->select($css, 1)->items[0] ?? null;
    }

    public function find_parent($name = null, $class_ = null)
    {
        $attrs = $class_ !== null ? ['class' => $class_] : [];
        for ($node = $this->node->parentNode; $node instanceof \DOMElement; $node = $node->parentNode) {
            if (($name === null || strtolower($node->nodeName) === strtolower($name)) && self::matches($node, $attrs)) {
                return new Tag($node);
            }
        }
        return null;
    }

    /** The HTML of the tag. */
    public function __toString(): string
    {
        return (string) $this->node->ownerDocument->saveHTML($this->node);
    }

    public function decode_contents(): string
    {
        $html = '';
        foreach ($this->node->childNodes ?? [] as $child) {
            $html .= $this->node->ownerDocument->saveHTML($child);
        }
        return $html;
    }

    public function offsetExists($attribute): bool
    {
        return $this->has_attr((string) $attribute);
    }

    #[\ReturnTypeWillChange]
    public function offsetGet($attribute)
    {
        $value = $this->attribute((string) $attribute);
        if ($value === null) {
            throw new \PyKeyError($attribute);
        }
        return $value;
    }

    public function offsetSet($attribute, $value): void
    {
        if ($this->node instanceof \DOMElement) {
            $this->node->setAttribute((string) $attribute, is_array(bs4_plain($value)) ? implode(' ', bs4_plain($value)) : (string) $value);
        }
    }

    public function offsetUnset($attribute): void
    {
        if ($this->node instanceof \DOMElement) {
            $this->node->removeAttribute((string) $attribute);
        }
    }

    /** "class" (and rel) as a list, as BeautifulSoup gives them */
    private function attribute(string $name)
    {
        if (!$this->node instanceof \DOMElement || !$this->node->hasAttribute($name)) {
            return null;
        }
        $value = $this->node->getAttribute($name);
        return in_array($name, ['class', 'rel'], true) ? new \PyList(preg_split('/\s+/', trim($value), -1, PREG_SPLIT_NO_EMPTY)) : $value;
    }

    private function attributes(): array
    {
        $out = [];
        foreach ($this->node->attributes ?? [] as $attribute) {
            $out[$attribute->name] = $this->attribute($attribute->name);
        }
        return $out;
    }

    private function string()
    {
        $children = iterator_to_array($this->node->childNodes ?? []);
        if (count($children) === 1 && $children[0] instanceof \DOMText) {
            return $children[0]->textContent;
        }
        return count($children) === 1 && $children[0] instanceof \DOMElement ? (new Tag($children[0]))->string() : null;
    }

    private function childTags(): array
    {
        $out = [];
        foreach ($this->node->childNodes ?? [] as $child) {
            if ($child instanceof \DOMElement) {
                $out[] = new Tag($child);
            }
        }
        return $out;
    }

    /** @return \Generator<\DOMElement> */
    private function descendants(): \Generator
    {
        foreach ($this->node->childNodes ?? [] as $child) {
            if ($child instanceof \DOMElement) {
                yield $child;
                yield from (new Tag($child))->descendants();
            }
        }
    }

    private static function sibling(\DOMNode $node, string $direction)
    {
        for ($next = $node->$direction; $next !== null; $next = $next->$direction) {
            if ($next instanceof \DOMElement) {
                return new Tag($next);
            }
        }
        return null;
    }

    private static function matches(\DOMElement $element, array $attrs): bool
    {
        foreach ($attrs as $name => $wanted) {
            $wanted = bs4_plain($wanted);
            if (!$element->hasAttribute($name)) {
                if ($wanted === false) {
                    continue;
                }
                return false;
            }
            $value = $element->getAttribute($name);
            if ($wanted === true) {
                continue;
            }
            if ($name === 'class') {
                $have = preg_split('/\s+/', trim($value), -1, PREG_SPLIT_NO_EMPTY);
                if (array_diff(preg_split('/\s+/', trim((string) $wanted), -1, PREG_SPLIT_NO_EMPTY), $have)) {
                    return false;
                }
            } elseif (is_array($wanted) ? !in_array($value, $wanted, true) : $value !== (string) $wanted) {
                return false;
            }
        }
        return true;
    }
}

/** BeautifulSoup(html, "html.parser"): the whole page, searched like any tag. */
class BeautifulSoup extends Tag
{
    public function __construct(string $markup, string $features = 'html.parser')
    {
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">' . $markup, LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        parent::__construct($document);
    }

    public function __toString(): string
    {
        $html = '';
        foreach ($this->node->childNodes as $child) {
            if (!$child instanceof \DOMProcessingInstruction) {
                $html .= $this->node->saveHTML($child);
            }
        }
        return $html;
    }
}

/** phpyon's lists and dicts as plain PHP arrays. */
function bs4_plain($value)
{
    if ($value instanceof \PyList || $value instanceof \PyDict) {
        $value = $value->items;
    }
    return is_array($value) ? array_map(__NAMESPACE__ . '\bs4_plain', $value) : $value;
}
