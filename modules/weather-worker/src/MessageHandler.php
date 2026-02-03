<?php

declare(strict_types=1);

namespace App;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;
use Internals\RabbitMq\IRabbitMqMessageHandler;
use Internals\RabbitMq\RabbitMqConnection;
use Internals\RabbitMq\RabbitMqPublisher;
use Psr\Http\Message\ResponseInterface;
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

    /** @var Client */
    protected $httpClient;

    /** @var RabbitMqConnection */
    protected $rabbitMqConnection;

    /** @codeCoverageIgnore */
    public function __construct(
        RabbitMqConnection $rabbitMqConnection,
        ?LoggerInterface $logger = null
    ) {
        $this->rabbitMqConnection = $rabbitMqConnection;
        $this->logger = $logger ?: new NullLogger();

        // HTTP client for weather API
        $this->httpClient = new Client(['base_uri' => WEATHER_API_BASE_URI]);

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
     * Call the API Weather to retreive the randoms data for weather
     * @param string $payload The message body
     * @return bool TRUE if the message could have been consumed, FALSE otherwise.
     * @throws MessageHandlerException If an exception is thrown, message will be requeued.
     */
    public function consume(string $payload): bool
    {
        if ($this->data === null) return false;

        $capital = $this->data['capital'];
        $country = $this->data['country'];

        $this->logger->info('Appel de l\api weather pour la capitale: "' . $capital . '"');

        /** @var ResponseInterface | null */
        $response = null;

        try {
            $response = $this->httpClient
                ->request('GET', '/api/weather/' . urlencode($capital), [
                    'allow_redirects' => false,
                    'connect_timeout' => 5,
                    'timeout' => 5
                ]);
        } catch (RequestException $e) {
            $this->logger->debug($e->getMessage());

            $statusCode = $e->getResponse()?->getStatusCode() ?? null;
            
            
            $this->logger->warning(
                'Weather API has returned code error ' . ($statusCode) .
                    ' for capital "' . ($capital) . '"'
            );

            if ($statusCode === null) {
                $this->logger->debug('$statusCode === null');
                throw new MessageHandlerException('No response from the Weather API.');
            } 

            if ($statusCode >= 500 || ($statusCode >= 300 && $statusCode < 400)) {
                $this->logger->debug('$statusCode =' . $statusCode);
                throw new MessageHandlerException('Incorrect behavior from the Weather API.');
            }

            return false;

        }catch (\Throwable $e) {
            $this->logger->debug($e->getMessage());
            throw new MessageHandlerException('Incorrect behavior from the Weather API.');
        }

        try {
            $weatherData = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable $e) {
            $this->logger->debug($e->getMessage());
            throw new MessageHandlerException(
                'Weather API has returned malformed or unexpected data for capital: "'
                    . ($capital) . '".'
            );
        }

        $this->publish($capital, $country, $weatherData);

        return true;
    }

    /**
     * Publish a message with weather data to the weather_results queue.
     *
     * @codeCoverageIgnore
     * @param string $capital The capital
     * @param string $country The country
     * @param array<string, mixed> $weatherData The weather data
     * @throws MessageHandlerException
     */
    public function publish(string $capital, string $country, array $weatherData): void
    {
        try {
            $message = json_encode([
                'capital' => $capital,
                'country' => $country,
                'weather' => $weatherData
            ]);
            (new RabbitMqPublisher($this->rabbitMqConnection, $this->logger))
                ->publish(QUEUE_OUT, $message);
        } catch (\Exception $e) {
            throw new MessageHandlerException($e->getMessage());
        }
    }

    
}
