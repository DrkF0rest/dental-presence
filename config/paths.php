<?php

function appBasePath(): string
{
    $scriptName = $_SERVER['SCRIPT_NAME'] ?? '/';
    $scriptPath = parse_url($scriptName, PHP_URL_PATH);
    $scriptPath = is_string($scriptPath) ? str_replace('\\', '/', $scriptPath) : '/';
    $scriptPath = '/' . ltrim($scriptPath, '/');

    $basePath = null;
    foreach (['/app/', '/api/', '/errors/'] as $marker) {
        $markerPosition = strpos($scriptPath, $marker);
        if ($markerPosition !== false && ($basePath === null || $markerPosition < $basePath)) {
            $basePath = $markerPosition;
        }
    }

    if ($basePath !== null) {
        return rtrim(substr($scriptPath, 0, $basePath), '/');
    }

    $directory = rtrim(str_replace('\\', '/', dirname($scriptPath)), '/.');
    return $directory === '' ? '' : $directory;
}

function appUrl(string $path = ''): string
{
    $path = ltrim($path, '/');
    $basePath = appBasePath();

    return $basePath . ($path === '' ? '/' : '/' . $path);
}
