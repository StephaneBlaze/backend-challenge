<?php
declare(strict_types=1);

namespace ApiWeather\Services;

final class WeatherGenerator
{
    // liste de conditions issues des spec
    private const CONDITIONS = ['sunny', 'cloudy', 'rainy', 'snowy', 'stormy'];

    // retourne une liste de données aléatoires météorologiques issues des spécifications avec contraintes
    public function generate(string $city): array
    {
        return [
            'city' => $city,
            'temperature' => random_int(-10, 35),
            'condition' => self::CONDITIONS[array_rand(self::CONDITIONS)],
            'humidity' => random_int(20, 90),
            'wind_speed' => random_int(0, 50),
            'timestamp' => gmdate("Y-m-d\TH:i:s\Z"), 
        ];
    }

}
