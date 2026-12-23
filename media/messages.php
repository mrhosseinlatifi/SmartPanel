<?php

/**
 * Shared text indexed by section and name. Named placeholders use {name}.
 */
function media_text(string $key, array $values = [])
{
    static $catalogs = [];

    [$section, $name] = explode('.', $key, 2);
    $scope = in_array($section, ['admin', 'jobs', 'diagnostics'], true) ? 'admin' : 'user';
    $catalogs[$scope] ??= require __DIR__ . '/' . $scope . '/messages.php';
    $text = $catalogs[$scope][$section][$name];
    if (!$values) {
        return $text;
    }

    $placeholders = [];
    foreach ($values as $name => $value) {
        $placeholders['{' . $name . '}'] = (string) $value;
    }

    return strtr($text, $placeholders);
}
