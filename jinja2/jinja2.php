<?php
// jinja2: templates for phpyon. {{ value|filter }}, {% if %}/{% elif %}/{% else %}, {% for x in items %},
// {% set %}, {% include %}, {% extends %}/{% block %}, {# comments #}. Output is escaped unless |safe.

namespace jinja2;

require_once __DIR__ . '/jinja2/Expr.php';

class TemplateError extends \Exception {}
class TemplateNotFound extends TemplateError {}
class TemplateSyntaxError extends TemplateError {}

class Markup
{
    public $value;
    public function __construct($value) { $this->value = (string) $value; }
    public function __toString(): string { return $this->value; }
}

class FileSystemLoader
{
    public $folder;
    public function __construct($searchpath) { $this->folder = rtrim((string) $searchpath, '/\\'); }
    public function source(string $name): string
    {
        $path = $this->folder . '/' . $name;
        if (!is_file($path)) { throw new TemplateNotFound($name); }
        return file_get_contents($path);
    }
}

class DictLoader
{
    public $mapping;
    public function __construct($mapping) { $this->mapping = \py_to_php($mapping); }
    public function source(string $name): string
    {
        if (!isset($this->mapping[$name])) { throw new TemplateNotFound($name); }
        return $this->mapping[$name];
    }
}

class Environment
{
    public $loader;
    public $autoescape;
    public $globals = [];
    public function __construct($loader = null, $autoescape = true)
    {
        $this->loader = $loader;
        $this->autoescape = (bool) $autoescape;
    }
    public function get_template(string $name): Template
    {
        if ($this->loader === null) { throw new TemplateNotFound($name); }
        return new Template($this->loader->source($name), $this);
    }
    public function from_string(string $source): Template { return new Template($source, $this); }
}

class Template
{
    private $nodes;
    private $env;

    public function __construct(string $source, ?Environment $env = null)
    {
        $this->env = $env ?? new Environment();
        $this->nodes = Parser::parse($source);
    }

    public function render(...$vars): string
    {
        $context = $this->env->globals;
        foreach ($vars as $key => $value) {
            if (is_int($key)) { $context = array_merge($context, py_to_php_shallow($value)); } else { $context[$key] = $value; }
        }
        return (new Renderer($this->env))->document($this->nodes, $context);
    }
}

function py_to_php_shallow($dict): array { return $dict instanceof \PyDict ? $dict->items : (array) $dict; }

require_once __DIR__ . '/jinja2/Parser.php';
require_once __DIR__ . '/jinja2/Renderer.php';
require_once __DIR__ . '/jinja2/Values.php';
