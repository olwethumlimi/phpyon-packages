<?php
// bcrypt: hashpw / checkpw / gensalt, over PHP's own bcrypt.

namespace bcrypt;

function raw($v): string { return $v instanceof \PyBytes ? $v->value : (string) $v; }

function gensalt(int $rounds = 12, $prefix = null): \PyBytes
{
    $chars = './ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';
    $salt = '';
    for ($i = 0; $i < 22; $i++) { $salt .= $chars[random_int(0, 63)]; }
    return new \PyBytes(sprintf('$2b$%02d$', $rounds) . $salt);
}

function hashpw($password, $salt): \PyBytes
{
    $hash = crypt(raw($password), str_replace('$2b$', '$2y$', raw($salt)));
    if (strlen($hash) < 60) { throw new \ValueError('Invalid salt'); }
    return new \PyBytes(str_replace('$2y$', '$2b$', $hash));
}

function checkpw($password, $hashed): bool
{
    return password_verify(raw($password), str_replace('$2b$', '$2y$', raw($hashed)));
}
