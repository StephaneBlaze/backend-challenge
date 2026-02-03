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
     * Cached country extracted from the validator.
     *
     * @var string | null */
    protected $country;

    /** @var LoggerInterface */
    protected $logger;

    /** @var Client */
    protected $httpClient;

    /** @var RabbitMqConnection */
    protected $rabbitMqConnection;

    /**
     * Poor man's cache. The fact is that we know that the total volume of
     * VALID data (= number of countries in the world) is fairly small.
     * We could have implemented a poor's man TTL, where we can reset the cache
     * each week.
     * For production application, we may consider a shared Redis node, for
     * instance, to share cache between multiple worker pods.
     *
     * @var array<string, string> */
    protected static $poorManCache = [];

    /** @codeCoverageIgnore */
    public function __construct(
        RabbitMqConnection $rabbitMqConnection,
        ?LoggerInterface $logger = null
    ) {
        $this->rabbitMqConnection = $rabbitMqConnection;
        $this->logger = $logger ?: new NullLogger();

        // This could have been generalized using PSR interface, but, hey,
        // that's just a test.
        $this->httpClient = new Client(['base_uri' => RESTCOUNTRIES_BASE_URI]);

        $this->country = null;
    }

    /**
     * Validate the structure and contents of the message.
     *
     * @param string $body The message body
     * @return bool TRUE if the message has been validated, FALSE otherwise.
     */
    public function validate(string $body): bool
    {
        $payload = ["country_name" => ""];

        try {
            $payload = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
            if (!isset($payload["country_name"])) return false;
        } catch (\JsonException) {
            return false;
        }

        $country = trim(strtolower($payload["country_name"]));

        // The API seems to have troubles handling non latin characters.
        // So, pretty roughly, we fail on non latin detection.
        // https://www.php.net/manual/fr/regexp.reference.unicode.php
        // It helps handling edge cases for this API with names like 日本 (Japan)
        // (urlencoded as %E6%97%A5%E6%9C%AC), which is not recognized by the API.
        if (!preg_match('`^[\p{Latin}\s]+$`u', $country)) {
            $this->logger->info('validate false: Value incorrecte, non latin characters: "' . $country . '"');
        
            return false;
        }

        
        $this->country = $country;

        return true;
    }

    /**
     * Consume a message, having a validated structure, from RabbitMQ.
     *
     * @param string $payload The message body
     * @param bool TRUE if the message could have been consumed, FALSE otherwise.
     * @throws MessageHandlerException If an exception is thrown, message will be requeued.
     */
    public function consume(string $payload): bool
    {
        if ($this->country === null) return false;

        

        // On essaye d'abord d'appeler l'API avec un nom de pays
        $result = $this->tryAsCountry($this->country);
        if ($result !== null) {
            list($capital, $countryName) = $result;
            
            $this->publish($capital, $countryName);
            return true;
        }

        // Si erreur 404, on essaye avec un nom de Capitale
        $result = $this->tryAsCapital($this->country);
        if ($result !== null) {
            list($capital, $countryName) = $result;
            
            $this->publish($capital, $countryName);
            return true;
        }

        // Sinon, ce n'est ni un pays ni une capitale, on ne publie pas le message
        $this->logger->info('Message non publié :Value incorrecte, ni un pays ni une capitale-> "' . $this->country . '"');
        return false;
    }
    /**
     * Essaye de récupérer les données issues d'un Pays
     *
     * @param string $value The value to lookup
     * @return array|null [capital, countryName] or null if 404
     * @throws MessageHandlerException For API errors (500+)
     */
    private function tryAsCountry(string $value): ?array
    {
        $this->logger->info('tryAsCountry: "' . $value . '"');
        try {
            $response = $this->httpClient
                ->request('GET', 'name/' . $value, [
                    'allow_redirects' => false,
                    'connect_timeout' => 5,
                    'timeout' => 5
                ]);

            $body = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
            $capital = $body[0]['capital'][0];
            $countryName = $body[0]['name']['common'];

            return [$capital, $countryName];

        } catch (RequestException $e) {
            $statusCode = $e->getResponse()?->getStatusCode() ?? null;

            if ($statusCode === 404) {
                return null; // ce n'est pas un pays, {"message":"Not Found","status":404}
            }

            if ($statusCode === null || $statusCode >= 500 || ($statusCode >= 300 && $statusCode < 400)) {
                throw new MessageHandlerException('API error for country lookup: ' . $statusCode);
            }

            // Erreurs 4xx autre que 404
            return null;

        } catch (\Throwable $e) {
            $this->logger->debug($e->getMessage());
            throw new MessageHandlerException('Malformed data from country API');
        }
    }

    /**
     * Essaye de récupérer les données issues d'une Capitale
     *
     * @param string $value The value to lookup
     * @return array|null [capital, countryName] or null if 404
     * @throws MessageHandlerException For API errors (500+)
     */
    private function tryAsCapital(string $value): ?array
    {
         $this->logger->info('tryAsCapital: "' . $value . '"');
        try {
            $response = $this->httpClient
                ->request('GET', 'capital/' . $value, [
                    'allow_redirects' => false,
                    'connect_timeout' => 5,
                    'timeout' => 5
                ]);

            $body = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
            $capital = $body[0]['capital'][0];
            $countryName = $body[0]['name']['common'];

            $this->logger->info('Value "' . $value . '" identified as capital of ' . $countryName);

            return [$capital, $countryName];

        } catch (RequestException $e) {
            $statusCode = $e->getResponse()?->getStatusCode() ?? null;

            if ($statusCode === 404) {
                return null; // ce n'est pas non plus une capitale, retourne {"message":"Not Found","status":404}
            }

            if ($statusCode === null || $statusCode >= 500 || ($statusCode >= 300 && $statusCode < 400)) {
                throw new MessageHandlerException('API error for capital lookup: ' . $statusCode);
            }

            // Erreurs 4xx autre que 404
            return null;

        } catch (\Throwable $e) {
            $this->logger->debug($e->getMessage());
            throw new MessageHandlerException('Malformed data from capital API');
        }
    }

    /**
     * Publish a message to the CAPITALS queue
     *
     * @codeCoverageIgnore
     * @param string $capital The capital 
     * @param string $country The country name
     * @throws MessageHandlerException
     */
    public function publish(string $capital, string $country): void
    {
        try {
            $message = json_encode([
                'capital' => $capital,
                'country' => $country
            ]);
            (new RabbitMqPublisher($this->rabbitMqConnection, $this->logger))
                ->publish(QUEUE_OUT, $message);
        } catch (\Exception $e) {
            throw new MessageHandlerException($e->getMessage());
        }
    }
}