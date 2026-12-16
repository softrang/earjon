<?php

declare(strict_types=1);

$documentRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if ($documentRoot === false || !is_string($requestPath) || str_contains($requestPath, "\0")) {
    http_response_code(400);
    exit('Invalid request path.');
}

$decodedPath = rawurldecode($requestPath);
if (str_contains($decodedPath, '\\')) {
    http_response_code(400);
    exit('Invalid request path.');
}
$candidate = $documentRoot . DIRECTORY_SEPARATOR
    . str_replace('/', DIRECTORY_SEPARATOR, ltrim($decodedPath, '/'));
$resolvedFile = realpath($candidate);
$rootPrefix = rtrim($documentRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
$comparisonFile = DIRECTORY_SEPARATOR === '\\' ? strtolower((string) $resolvedFile) : $resolvedFile;
$comparisonPrefix = DIRECTORY_SEPARATOR === '\\' ? strtolower($rootPrefix) : $rootPrefix;
if ($resolvedFile !== false && is_file($resolvedFile) && str_starts_with($comparisonFile, $comparisonPrefix)) {
    return false;
}

require $documentRoot . DIRECTORY_SEPARATOR . 'index.php';
