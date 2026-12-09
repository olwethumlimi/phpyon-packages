<?php
// Reading Python values from templates, and the built-in filters and tests.

namespace jinja2;

class Values
{
    public static function get($target, $key)
    {
        if ($target instanceof \PyDict) { return $target->items[$key] ?? null; }
        if ($target instanceof \PyList) { return is_int($key) ? ($target->items[$key < 0 ? count($target->items) + $key : $key] ?? null) : null; }
        if (is_array($target)) { return $target[$key] ?? null; }
        if ($target instanceof \ArrayAccess && !is_object($key)) { return isset($target[$key]) ? $target[$key] : (property_exists($target, (string) $key) ? $target->$key : null); }
        if (is_object($target) && is_string($key) && isset($target->$key)) { return $target->$key; }
        if (is_string($target) && is_int($key)) { return mb_substr($target, $key, 1); }
        return null;
    }

    public static function call($function, array $args)
    {
        if (!is_callable($function)) { throw new TemplateError('Not callable'); }
        return $function(...$args);
    }

    public static function contains($haystack, $needle): bool
    {
        if (is_string($haystack)) { return strpos($haystack, (string) $needle) !== false; }
        if ($haystack instanceof \PyDict) { return array_key_exists($needle, $haystack->items); }
        return in_array(\py_to_php($needle), (array) \py_to_php($haystack), false);
    }

    public static function text($v): string
    {
        if ($v instanceof Markup) { return $v->value; }
        return $v === null ? '' : (is_string($v) ? $v : \py_str($v));
    }

    public static function test(string $name, $v): bool
    {
        switch ($name) {
            case 'defined': return $v !== null;
            case 'none': return $v === null;
            case 'odd': return $v % 2 === 1;
            case 'even': return $v % 2 === 0;
            case 'string': return is_string($v);
            case 'number': return is_int($v) || is_float($v);
        }
        throw new TemplateError("Unknown test: {$name}");
    }
}

class Filters
{
    public static function apply(string $name, $v, array $args, bool $escape)
    {
        $plain = fn($x) => \py_to_php($x);
        switch ($name) {
            case 'safe': return new Markup(Values::text($v));
            case 'e': case 'escape': return new Markup(htmlspecialchars(Values::text($v), ENT_QUOTES, 'UTF-8'));
            case 'upper': return mb_strtoupper(Values::text($v));
            case 'lower': return mb_strtolower(Values::text($v));
            case 'title': return mb_convert_case(Values::text($v), MB_CASE_TITLE);
            case 'capitalize': $t = Values::text($v); return mb_strtoupper(mb_substr($t, 0, 1)) . mb_strtolower(mb_substr($t, 1));
            case 'trim': return trim(Values::text($v));
            case 'length': case 'count': return is_string($v) ? mb_strlen($v) : \py_len($v);
            case 'default': case 'd': return ($v === null || (($args[1] ?? false) && !\py_bool($v))) ? ($args[0] ?? '') : $v;
            case 'join': return implode(Values::text($args[0] ?? ''), array_map([Values::class, 'text'], (array) ($v instanceof \PyList ? $v->items : $plain($v))));
            case 'first': $a = $v instanceof \PyList ? $v->items : (array) $plain($v); return $a === [] ? null : reset($a);
            case 'last': $a = $v instanceof \PyList ? $v->items : (array) $plain($v); return $a === [] ? null : end($a);
            case 'reverse': return is_string($v) ? strrev($v) : new \PyList(array_reverse($v->items));
            case 'sort': $a = $v->items; sort($a); return new \PyList($a);
            case 'int': return (int) $v;
            case 'float': return (float) $v;
            case 'string': return Values::text($v);
            case 'abs': return abs($v);
            case 'round': return round($v, $args[0] ?? 0);
            case 'replace': return str_replace(Values::text($args[0]), Values::text($args[1]), Values::text($v));
            case 'truncate':
                $t = Values::text($v);
                $n = $args[0] ?? 255;
                return mb_strlen($t) <= $n ? $t : rtrim(mb_substr($t, 0, $n - 3)) . '...';
            case 'striptags': return strip_tags(Values::text($v));
            case 'nl2br': return new Markup(nl2br(htmlspecialchars(Values::text($v), ENT_QUOTES, 'UTF-8')));
            case 'tojson': return new Markup(json_encode($plain($v), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP));
            case 'format': return sprintf(Values::text($v), ...$args);
        }
        throw new TemplateError("No filter named '{$name}'");
    }
}
