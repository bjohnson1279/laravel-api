<?php

namespace App\Domain\Sales\ValueObjects;

use InvalidArgumentException;

final class GeoCoordinate
{
    public readonly float $lat;
    public readonly float $lng;

    public function __construct(float $lat, float $lng)
    {
        if ($lat < -90.0 || $lat > 90.0) {
            throw new InvalidArgumentException("Invalid latitude '{$lat}': must be between -90 and 90.");
        }
        if ($lng < -180.0 || $lng > 180.0) {
            throw new InvalidArgumentException("Invalid longitude '{$lng}': must be between -180 and 180.");
        }

        $this->lat = $lat;
        $this->lng = $lng;
    }

    public function equals(GeoCoordinate $other): bool
    {
        return abs($this->lat - $other->lat) < 1e-7 && abs($this->lng - $other->lng) < 1e-7;
    }

    public function __toString(): string
    {
        return "({$this->lat}, {$this->lng})";
    }
}
