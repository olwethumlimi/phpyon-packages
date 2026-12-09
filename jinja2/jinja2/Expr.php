<?php
// Expressions inside {{ }} and {% %}: parsed into small arrays, then evaluated against the context.

namespace jinja2;

class Expr
{
    private $tokens;
    private $at = 0;

    public static function parse(string $text): array
    {
        $parser = new Expr();
        preg_match_all('/\s*("(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\'|\d+(?:\.\d+)?|[A-Za-z_]\w*|==|!=|<=|>=|\/\/|\*\*|[-+*\/%~<>()\[\]{}.,|:=])/', $text, $m);
        $parser->tokens = $m[1];
        $node = $parser->ternary();
        if ($parser->at < count($parser->tokens)) {
            throw new TemplateSyntaxError("Unexpected '{$parser->tokens[$parser->at]}' in: {$text}");
        }
        return $node;
    }

    private function peek(): ?string { return $this->tokens[$this->at] ?? null; }
    private function next(): ?string { return $this->tokens[$this->at++] ?? null; }
    private function take(string $token): bool
    {
        if ($this->peek() !== $token) { return false; }
        $this->at++;
        return true;
    }

    private function ternary(): array
    {
        $value = $this->binary(0);
        if ($this->take('if')) {
            $test = $this->binary(0);
            $else = $this->take('else') ? $this->ternary() : ['lit', ''];
            return ['if', $test, $value, $else];
        }
        return $value;
    }

    const LEVELS = [['or'], ['and'], ['==', '!=', '<', '>', '<=', '>=', 'in', 'not'], ['~'], ['+', '-'], ['*', '/', '//', '%'], ['**']];

    private function binary(int $level): array
    {
        if ($level === count(self::LEVELS)) { return $this->unary(); }
        $left = $this->binary($level + 1);
        while (in_array($this->peek(), self::LEVELS[$level], true)) {
            $op = $this->next();
            if ($op === 'not') { $this->take('in'); $op = 'not in'; }
            $left = ['op', $op, $left, $this->binary($level + 1)];
        }
        return $left;
    }

    private function unary(): array
    {
        if ($this->take('not')) { return ['not', $this->unary()]; }
        if ($this->take('-')) { return ['op', '-', ['lit', 0], $this->unary()]; }
        $node = $this->postfix($this->primary());
        while ($this->take('|')) {
            $name = $this->next();
            $node = ['filter', $name, $node, $this->peek() === '(' ? $this->args() : []];
        }
        if ($this->peek() === 'is') {
            $this->next();
            $negate = $this->take('not');
            $node = ['test', $this->next(), $node, $negate];
        }
        return $node;
    }

    private function postfix(array $node): array
    {
        while (true) {
            if ($this->take('.')) { $node = ['get', $node, ['lit', $this->next()]]; }
            elseif ($this->take('[')) { $node = ['get', $node, $this->ternary()]; $this->take(']'); }
            elseif ($this->peek() === '(') { $node = ['call', $node, $this->args()]; }
            else { return $node; }
        }
    }

    private function args(): array
    {
        $this->take('(');
        $args = [];
        while (!$this->take(')')) {
            if (preg_match('/^[A-Za-z_]\w*$/', (string) $this->peek()) && ($this->tokens[$this->at + 1] ?? '') === '=') {
                $name = $this->next();
                $this->next();
                $args[$name] = $this->ternary();
            } else {
                $args[] = $this->ternary();
            }
            $this->take(',');
        }
        return $args;
    }

    private function primary(): array
    {
        $token = $this->next();
        if ($token === null) { throw new TemplateSyntaxError('Expression ends too early'); }
        if ($token === '(') { $node = $this->ternary(); $this->take(')'); return $node; }
        if ($token === '[') { return ['list', $this->items(']')]; }
        if ($token === '{') {
            $pairs = [];
            while (!$this->take('}')) { $key = $this->ternary(); $this->take(':'); $pairs[] = [$key, $this->ternary()]; $this->take(','); }
            return ['dict', $pairs];
        }
        if ($token[0] === '"' || $token[0] === "'") { return ['lit', stripcslashes(substr($token, 1, -1))]; }
        if (is_numeric($token)) { return ['lit', strpos($token, '.') === false ? (int) $token : (float) $token]; }
        $words = ['true' => true, 'True' => true, 'false' => false, 'False' => false, 'none' => null, 'None' => null];
        return array_key_exists($token, $words) ? ['lit', $words[$token]] : ['name', $token];
    }

    private function items(string $end): array
    {
        $items = [];
        while (!$this->take($end)) { $items[] = $this->ternary(); $this->take(','); }
        return $items;
    }
}
