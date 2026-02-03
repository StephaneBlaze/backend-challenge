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
     * Cached data extracted from the validator.
     *
     * @var array<string, string> | null */
    protected $data;

    /** @var LoggerInterface */
    protected $logger;

    /** @var RabbitMqConnection */
    protected $rabbitMqConnection;

    public function __construct(
        RabbitMqConnection $rabbitMqConnection,
        ?LoggerInterface $logger = null
    ) {
        $this->rabbitMqConnection = $rabbitMqConnection;
        $this->logger = $logger ?: new NullLogger();
        $this->data = null;
    }

    /**
     * Validate the structure and contents of the message.
     *
     * @param string $body The message body
     * @return bool TRUE if the message has been validated, FALSE otherwise.
     */
    public function validate(string $body): bool
    {
        $payload = ["capital" => "", "country" => ""];

        try {
            $payload = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
            if (!isset($payload["capital"]) || !isset($payload["country"])) return false;
        } catch (\JsonException) {
            return false;
        }

        $capital = trim($payload["capital"]);
        $country = trim($payload["country"]);

        if (empty($capital) || empty($country)) {
            return false;
        }

        
        $this->data = [
            'capital' => $capital,
            'country' => $country
        ];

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
        if ($this->data === null) return false;

        $capital = $this->data['capital'];
        $country = $this->data['country'];

        $this->logger->info('Capital received: "' . $capital . '" for country "' . $country . '"');

        // Instead of just logging, we publish to weather_results with processed flag
        $this->publish($capital, $country);

        return true;
    }

    /**
     * Publish a message to the capitals_processed queue
     *
     * @codeCoverageIgnore
     * @param string $capital The capital
     * @param string $country The country
     * @throws MessageHandlerException
     */
    public function publish(string $capital, string $country): void
    {
        try {
            $message = json_encode([
                'capital' => $capital,
                'country' => $country,
                'processed' => true // ne sera pas utilisé
            ]);
            (new RabbitMqPublisher($this->rabbitMqConnection, $this->logger))
                ->publish(QUEUE_OUT, $message);
        } catch (\Exception $e) {
            throw new MessageHandlerException($e->getMessage());
        }
    }
}
