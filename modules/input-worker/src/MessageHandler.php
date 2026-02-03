<?php

declare(strict_types=1);

namespace App;

use Internals\RabbitMq\IRabbitMqMessageHandler;
use Internals\RabbitMq\RabbitMqConnection;
use Internals\RabbitMq\RabbitMqPublisher;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

class MessageHandler implements IRabbitMqMessageHandler
{
    /**
     * Cached value extracted from the validator.
     *
     * @var string | null */
    protected $value;

    /** @var LoggerInterface */
    protected $logger;

    /** @var RabbitMqConnection */
    protected $rabbitMqConnection;

    /** @codeCoverageIgnore */
    public function __construct(
        RabbitMqConnection $rabbitMqConnection,
        ?LoggerInterface $logger = null
    ) {
        $this->rabbitMqConnection = $rabbitMqConnection;
        $this->logger = $logger ?: new NullLogger();
        $this->value = null;
    }

    /**
     * Validate the structure and contents of the message.
     *
     * @param string $body The message body
     * @return bool TRUE if the message has been validated, FALSE otherwise.
     */
    public function validate(string $body): bool
    {
        $payload = ["value" => ""];

        try {
            $payload = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
            if (!isset($payload["value"])) return false;
        } catch (\JsonException) {
            return false;
        }

        $value = trim($payload["value"]);

        if (empty($value)) {
            return false;
        }

        
        $this->value = $value;

        return true;
    }

    /**
     * Consume a message, having a validated structure, from RabbitMQ.
     *
     * @param string $payload The message body
     * @return bool TRUE if the message could have been consumed, FALSE otherwise.
     * @throws MessageHandlerException If an exception is thrown, message will be requeued.
     */
    public function consume(string $payload): bool
    {
        if ($this->value === null) return false;

        $this->logger->info('Input received: "' . $this->value . '"');

        // Route to countries queue
        
        $this->publish($this->value);

        return true;
    }

    /**
     * Publish a message to the countries queue.
     *
     * @codeCoverageIgnore
     * @param string $value la value entrée dans le systeme
     * @throws MessageHandlerException
     */
    public function publish(string $value): void
    {
        try {
            $message = json_encode(["country_name" => $value]);
            (new RabbitMqPublisher($this->rabbitMqConnection, $this->logger))
                ->publish(QUEUE_OUT, $message);
        } catch (\Exception $e) {
            throw new MessageHandlerException($e->getMessage());
        }
    }
}