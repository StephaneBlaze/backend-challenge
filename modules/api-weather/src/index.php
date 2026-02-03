<?php
declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use ApiWeather\Controllers\WeatherController;
use ApiWeather\Services\WeatherGenerator;

$controller = new WeatherController(new WeatherGenerator());

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$uri = $_SERVER['REQUEST_URI'] ?? '/';
$path = parse_url($uri, PHP_URL_PATH) ?: '/';

if ($method !== 'GET') {
    http_response_code(405);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

if ($path === '/health') {
    $controller->health();
    exit;
}

if (preg_match('#^/api/weather/(.+)$#', $path, $m)) {
    $city = $m[1];
    $controller->weather($city);
    exit;
}

http_response_code(404);
header('Content-Type: application/json; charset=utf-8');
echo json_encode(['error' => 'Not found']);
