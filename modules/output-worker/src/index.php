<?php
declare(strict_types=1);

namespace App;

require_once __DIR__ . '/../vendor/autoload.php';

use Internals\RabbitMq\RabbitMqConnection;
use Internals\RabbitMq\RabbitMqConsumer;
use Monolog\Handler\StreamHandler;
use Monolog\Level;
use Monolog\Logger;

define('WORKER_ID', uniqid('worker-output'));
define('QUEUE_IN', $_ENV['RABBITMQ_QUEUE_WEATHER_RESULTS']);

$logger = new Logger(WORKER_ID);
$logger->pushHandler(new StreamHandler('php://stdout'), Level::Debug);
$logger->pushProcessor(function ($record) {
    $record->extra['worker_id'] = WORKER_ID;
    return $record;
});

try {
    $rabbitMqConnection = new RabbitMqConnection($logger);
    $rabbitMqConnection->connect();

    (new RabbitMqConsumer(WORKER_ID, $rabbitMqConnection, $logger))
        ->listen(QUEUE_IN, new MessageHandler($rabbitMqConnection, $logger));
} catch (\Exception $e) {
    $logger->error($e->getMessage());
}
