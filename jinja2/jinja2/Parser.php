<?php
// Template text => a tree of nodes: text, out, if, for, set, include, block, extends.

namespace jinja2;

class Parser
{
    private $parts;
    private $at = 0;

    public static function parse(string $source): array
    {
        $parser = new Parser();
        $parser->parts = preg_split('/(\{\{-?.*?-?\}\}|\{%-?.*?-?%\}|\{#.*?#\})/s', $source, -1, PREG_SPLIT_DELIM_CAPTURE);
        self::trim($parser->parts);
        [$nodes, $end] = $parser->body([]);
        if ($end !== null) { throw new TemplateSyntaxError("Unexpected {% {$end} %}"); }
        return $nodes;
    }

    /** {%- and -%} take away the whitespace next to them. */
    private static function trim(array &$parts): void
    {
        foreach ($parts as $i => $part) {
            if ($i % 2 === 0) { continue; }
            if (($part[2] ?? '') === '-' && isset($parts[$i - 1])) { $parts[$i - 1] = rtrim($parts[$i - 1]); }
            if (substr($part, -3, 1) === '-' && isset($parts[$i + 1])) { $parts[$i + 1] = ltrim($parts[$i + 1]); }
        }
    }

    /** Reads nodes until one of the $ends tags; returns [nodes, the tag that ended them]. */
    private function body(array $ends): array
    {
        $nodes = [];
        while ($this->at < count($this->parts)) {
            $part = $this->parts[$this->at++];
            if ($this->at % 2 === 1) {
                if ($part !== '') { $nodes[] = ['text', $part]; }
                continue;
            }
            $kind = substr($part, 0, 2);
            $inner = trim(substr($part, 2, -2), " \t\r\n-");
            if ($kind === '{#') { continue; }
            if ($kind === '{{') { $nodes[] = ['out', Expr::parse($inner)]; continue; }
            $word = strtok($inner, " \t\r\n");
            $rest = trim((string) substr($inner, strlen($word)));
            if (in_array($word, $ends, true)) { return [$nodes, $word, $rest]; }
            $nodes[] = $this->statement($word, $rest);
        }
        if ($ends !== []) { throw new TemplateSyntaxError('Missing {% ' . end($ends) . ' %}'); }
        return [$nodes, null, ''];
    }

    private function statement(string $word, string $rest): array
    {
        switch ($word) {
            case 'if':
                $branches = [];
                $test = Expr::parse($rest);
                while (true) {
                    [$body, $end, $next] = $this->body(['elif', 'else', 'endif']);
                    $branches[] = [$test, $body];
                    if ($end === 'endif') { return ['if', $branches, []]; }
                    if ($end === 'else') { return ['if', $branches, $this->body(['endif'])[0]]; }
                    $test = Expr::parse($next);
                }
            case 'for':
                if (!preg_match('/^(.+?)\s+in\s+(.+)$/s', $rest, $m)) { throw new TemplateSyntaxError("Bad for: {$rest}"); }
                $names = array_map('trim', explode(',', $m[1]));
                [$body, $end] = $this->body(['else', 'endfor']);
                $else = $end === 'else' ? $this->body(['endfor'])[0] : [];
                return ['for', $names, Expr::parse($m[2]), $body, $else];
            case 'set':
                [$name, $value] = array_map('trim', explode('=', $rest, 2));
                return ['set', $name, Expr::parse($value)];
            case 'include':
                return ['include', Expr::parse($rest)];
            case 'extends':
                return ['extends', Expr::parse($rest)];
            case 'block':
                return ['block', $rest, $this->body(['endblock'])[0]];
        }
        throw new TemplateSyntaxError("Unknown tag {% {$word} %}");
    }
}
