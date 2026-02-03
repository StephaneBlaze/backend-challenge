<?php
declare(strict_types=1);

namespace ApiWeather\Controllers;

use ApiWeather\Services\WeatherGenerator;

final class WeatherController
{
    public function __construct(private WeatherGenerator $generator) {}

    //vérifie l'état de l'api
    public function health(): void
    {
        $this->json(['status' => 'ok']);
    }

    // retourne le json contenant les valeurs météo aléatoires issues de WeatherGenerator
    public function weather(string $city): void
    {
        if (trim($city) === '') {
            $this->json(['error' => 'City is required'], 400);
            return;
        }

        $data = $this->generator->generate($city);
        $this->json($data);
    }

    //encode en json le résultat des données météo aléatoires
    private function json(array $payload, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
