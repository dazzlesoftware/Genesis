<?php

declare(strict_types=1);

/**
 * Router of the local showcase server (bin/showcase serve, and the Playwright showcase tests): PHP's built-in server,
 * bound to 127.0.0.1, serving static files of the repository (the showcase pages, the theme and engine assets and the
 * compiled CSS they reference). Never runs PHP files and never serves hidden folders, libraries, notes or source
 * code: only the file types the pages load. Development and testing only.
 */

$root = dirname(__DIR__, 2);
$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));

if ($path === '/' || $path === '') {
    header('Location: /tests/.showcase/index.html', true, 302);
    return true;
}

$allowed = [
    'html' => 'text/html; charset=utf-8', 'css' => 'text/css; charset=utf-8', 'js' => 'text/javascript; charset=utf-8',
    'mjs' => 'text/javascript; charset=utf-8', 'map' => 'application/json', 'json' => 'application/json',
    'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp',
    'avif' => 'image/avif', 'svg' => 'image/svg+xml', 'ico' => 'image/x-icon',
    'woff' => 'font/woff', 'woff2' => 'font/woff2', 'ttf' => 'font/ttf', 'otf' => 'font/otf', 'eot' => 'application/vnd.ms-fontobject',
    'mp4' => 'video/mp4', 'webm' => 'video/webm', 'mp3' => 'audio/mpeg', 'ogg' => 'audio/ogg', 'pdf' => 'application/pdf', 'txt' => 'text/plain; charset=utf-8',
];

$file = realpath($root . $path);
$extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
$relative = $file !== false ? str_replace('\\', '/', substr($file, strlen($root))) : '';
$denied = $file === false
    || !str_starts_with($file, $root . DIRECTORY_SEPARATOR)
    || !is_file($file)
    || !isset($allowed[$extension])
    // Hidden folders except the showcase output and the shared compiled CSS of the tests.
    || (preg_match('#/\.(?!showcase/|sites/\.cache/)#', $relative) && !preg_match('#^/tests/\.sites/\.cache/[^/]+/media/#', $relative))
    || preg_match('#/(vendor|node_modules|local-notes)/#', $relative)
    // JSON only from the showcase output (manifests, catalogue, report data) and the themes' data files
    // (themes/<theme>/common/json/, e.g. the particles.js presets), never package or composer files.
    || ($extension === 'json' && !str_starts_with($relative, '/tests/.showcase/') && !preg_match('#^/themes/[^/]+/common/json/#', $relative));

if ($denied) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Not found\n";
    return true;
}

header('Content-Type: ' . $allowed[$extension]);
header('Cache-Control: no-store');
header('Content-Length: ' . filesize($file));
readfile($file);

return true;
