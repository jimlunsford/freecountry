<?php

declare(strict_types=1);

/**
 * Front controller. Every request that is not a static file lands here.
 *
 * The web server's document root is this public/ folder. Everything else in the
 * project (code, config, templates, logs) sits outside it and cannot be fetched.
 */

// PHP's built-in development server (bin/serve) sends every request here.
// Let it serve real files from public/ directly, as the production web server does.
if (PHP_SAPI === 'cli-server') {
    $uri = $_SERVER['REQUEST_URI'] ?? '/';
    $path = is_string($uri) ? parse_url($uri, PHP_URL_PATH) : null;
    $file = is_string($path) ? realpath(__DIR__ . urldecode($path)) : false;
    if ($file !== false && str_starts_with($file, __DIR__ . DIRECTORY_SEPARATOR) && is_file($file)) {
        return false;
    }
}

require dirname(__DIR__) . '/vendor/autoload.php';

FreeCountry\App::main(dirname(__DIR__));
