<?php

namespace Tests;

use PHPUnit\Framework\TestCase;
use App\WeatherGenerator;

class WeatherGeneratorTest extends TestCase
{
    //test que les valeurs générées respectent le range issues des specifications
    public function testGenerateRespectRanges(): void
    {
        $g = new WeatherGenerator();
        $w = $g->generate('Paris');

        $this->assertSame('Paris', $w['city']);
        $this->assertGreaterThanOrEqual(-10, $w['temperature']);
        $this->assertLessThanOrEqual(35, $w['temperature']);
        $this->assertGreaterThanOrEqual(20, $w['humidity']);
        $this->assertLessThanOrEqual(90, $w['humidity']);
        $this->assertGreaterThanOrEqual(0, $w['wind_speed']);
        $this->assertLessThanOrEqual(50, $w['wind_speed']);
        $this->assertContains($w['condition'], ['sunny','cloudy','rainy','snowy','stormy']);
        $this->assertNotEmpty($w['timestamp']);
    }

    
    // test qui vérifie que tous les champs demandés sont bien remplis
    public function testGenerateReturnsAllRequiredFields(): void
    {
        $g = new WeatherGenerator();
        $w = $g->generate('Paris');

        $this->assertArrayHasKey('city', $w);
        $this->assertArrayHasKey('temperature', $w);
        $this->assertArrayHasKey('condition', $w);
        $this->assertArrayHasKey('humidity', $w);
        $this->assertArrayHasKey('wind_speed', $w);
        $this->assertArrayHasKey('timestamp', $w);
    }
}