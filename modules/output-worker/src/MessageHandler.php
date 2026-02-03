<?php
declare(strict_types=1);

namespace App;

use Internals\RabbitMq\IRabbitMqMessageHandler;
use Internals\RabbitMq\RabbitMqConnection;
use Internals\RabbitMq\RabbitMqPublisher;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

final class MessageHandler implements IRabbitMqMessageHandler
{
    public function __construct(
        private RabbitMqConnection $rabbitMqConnection,
        private ?LoggerInterface $logger = null
    ) {
        $this->rabbitMqConnection = $rabbitMqConnection;
        $this->logger = $logger ?: new NullLogger();
    }

    public function validate(string $body): bool
    {
        // On accepte JSON uniquement pour le résultat final
        try {
            json_decode($body, true, 512, JSON_THROW_ON_ERROR);
            return true;
        } catch (\JsonException) {
            return false;
        }
    }

    //on log les données issues des différents workers
    public function consume(string $payload): bool
    {
        
        $this->logger->info('FINAL RESULT: ' . $payload);
        return true;
    }
}
