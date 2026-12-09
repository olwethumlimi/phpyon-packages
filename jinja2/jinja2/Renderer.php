<?php
// Runs the node tree against a context (an array of name => value).

namespace jinja2;

class Renderer
{
    private $env;
    private $blocks = [];

    public function __construct(Environment $env) { $this->env = $env; }

    public function document(array $nodes, array $context): string
    {
        foreach ($nodes as $node) {
            if ($node[0] === 'extends') {
                $this->collect($nodes);
                $parent = $this->env->get_template((string) $this->value($node[1], $context));
                return $this->document((function () { return $this->nodes; })->call($parent), $context);
            }
        }
        return $this->nodes($nodes, $context);
    }

    /** A child template's blocks win over its parent's (the first one seen is the most derived). */
    private function collect(array $nodes): void
    {
        foreach ($nodes as $node) {
            if ($node[0] === 'block' && !isset($this->blocks[$node[1]])) { $this->blocks[$node[1]] = $node[2]; }
        }
    }

    private function nodes(array $nodes, array &$context): string
    {
        $out = '';
        foreach ($nodes as $node) {
            switch ($node[0]) {
                case 'text': $out .= $node[1]; break;
                case 'out': $out .= $this->show($this->value($node[1], $context)); break;
                case 'set': $context[$node[1]] = $this->value($node[2], $context); break;
                case 'block': $out .= $this->nodes($this->blocks[$node[1]] ?? $node[2], $context); break;
                case 'include':
                    $template = $this->env->get_template((string) $this->value($node[1], $context));
                    $out .= (new Renderer($this->env))->document((function () { return $this->nodes; })->call($template), $context);
                    break;
                case 'if':
                    $chosen = $node[2];
                    foreach ($node[1] as [$test, $body]) {
                        if (\py_bool($this->value($test, $context))) { $chosen = $body; break; }
                    }
                    $out .= $this->nodes($chosen, $context);
                    break;
                case 'for': $out .= $this->loop($node, $context); break;
            }
        }
        return $out;
    }

    private function loop(array $node, array $context): string
    {
        [, $names, $source, $body, $else] = $node;
        $items = [];
        foreach (\py_iter($this->value($source, $context)) as $item) { $items[] = $item; }
        if ($items === []) { return $this->nodes($else, $context); }
        $out = '';
        $count = count($items);
        foreach ($items as $i => $item) {
            $scope = $context;
            $scope['loop'] = ['index' => $i + 1, 'index0' => $i, 'first' => $i === 0, 'last' => $i === $count - 1, 'length' => $count];
            if (count($names) === 1) {
                $scope[$names[0]] = $item;
            } else {
                $parts = array_values(\py_to_php($item));
                foreach ($names as $k => $name) { $scope[$name] = $parts[$k] ?? null; }
            }
            $out .= $this->nodes($body, $scope);
        }
        return $out;
    }

    private function show($value): string
    {
        if ($value instanceof Markup) { return $value->value; }
        $text = $value === null ? '' : (is_string($value) ? $value : \py_str($value));
        return $this->env->autoescape ? htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : $text;
    }

    public function value(array $node, array $context)
    {
        switch ($node[0]) {
            case 'lit': return $node[1];
            case 'name': return $context[$node[1]] ?? null;
            case 'list': return new \PyList(array_map(fn($n) => $this->value($n, $context), $node[1]));
            case 'dict':
                $items = [];
                foreach ($node[1] as [$k, $v]) { $items[$this->value($k, $context)] = $this->value($v, $context); }
                return new \PyDict($items);
            case 'not': return !\py_bool($this->value($node[1], $context));
            case 'if': return \py_bool($this->value($node[1], $context)) ? $this->value($node[2], $context) : $this->value($node[3], $context);
            case 'get': return Values::get($this->value($node[1], $context), $this->value($node[2], $context));
            case 'op': return $this->op($node, $context);
            case 'test': return Values::test($node[1], $this->value($node[2], $context)) !== $node[3];
            case 'filter':
                $args = array_map(fn($n) => $this->value($n, $context), $node[3]);
                return Filters::apply($node[1], $this->value($node[2], $context), $args, $this->env->autoescape);
            case 'call':
                $args = array_map(fn($n) => $this->value($n, $context), $node[2]);
                if ($node[1][0] === 'name' && $node[1][1] === 'range' && !isset($context['range'])) {
                    return new \PyList(count($args) === 1 ? ($args[0] > 0 ? range(0, $args[0] - 1) : []) : range($args[0], $args[1] - 1));
                }
                if ($node[1][0] === 'get') {
                    $target = $this->value($node[1][1], $context);
                    $method = $this->value($node[1][2], $context);
                    if (is_object($target) && method_exists($target, $method)) { return $target->$method(...$args); }
                }
                return Values::call($this->value($node[1], $context), $args);
        }
        throw new TemplateError('Unknown expression');
    }

    private function op(array $node, array $context)
    {
        [, $op, $l, $r] = $node;
        $a = $this->value($l, $context);
        if ($op === 'and') { return \py_bool($a) ? $this->value($r, $context) : $a; }
        if ($op === 'or') { return \py_bool($a) ? $a : $this->value($r, $context); }
        $b = $this->value($r, $context);
        switch ($op) {
            case '==': return \py_to_php($a) == \py_to_php($b);
            case '!=': return \py_to_php($a) != \py_to_php($b);
            case '<': return $a < $b;
            case '>': return $a > $b;
            case '<=': return $a <= $b;
            case '>=': return $a >= $b;
            case 'in': return Values::contains($b, $a);
            case 'not in': return !Values::contains($b, $a);
            case '~': return Values::text($a) . Values::text($b);
            case '+': return is_string($a) ? $a . $b : $a + $b;
            case '-': return $a - $b;
            case '*': return $a * $b;
            case '/': return $a / $b;
            case '//': return intdiv((int) $a, (int) $b);
            case '%': return $a % $b;
            case '**': return $a ** $b;
        }
        throw new TemplateError("Unknown operator {$op}");
    }
}
