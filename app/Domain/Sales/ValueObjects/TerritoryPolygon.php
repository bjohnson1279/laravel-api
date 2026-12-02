<?php

namespace App\Domain\Sales\ValueObjects;

use InvalidArgumentException;

final class TerritoryPolygon
{
    /** @var GeoCoordinate[] */
    public readonly array $coordinates;

    public function __construct(array $coordinates)
    {
        if (count($coordinates) < 3) {
            throw new InvalidArgumentException("Territory polygon must contain at least 3 coordinates. Received: " . count($coordinates));
        }

        $parsed = [];
        foreach ($coordinates as $coord) {
            if ($coord instanceof GeoCoordinate) {
                $parsed[] = $coord;
            } elseif (is_array($coord) && count($coord) >= 2 && isset($coord[0], $coord[1])) {
                $parsed[] = new GeoCoordinate((float)$coord[0], (float)$coord[1]);
            } elseif (is_array($coord) && isset($coord['lat'], $coord['lng'])) {
                $parsed[] = new GeoCoordinate((float)$coord['lat'], (float)$coord['lng']);
            } else {
                throw new InvalidArgumentException("Malformed coordinate in polygon.");
            }
        }

        $this->coordinates = $parsed;
    }

    public function containsPoint(GeoCoordinate $point): bool
    {
        $inside = false;
        $n = count($this->coordinates);
        $j = $n - 1;

        for ($i = 0; $i < $n; $i++) {
            $xi = $this->coordinates[$i]->lng;
            $yi = $this->coordinates[$i]->lat;
            $xj = $this->coordinates[$j]->lng;
            $yj = $this->coordinates[$j]->lat;

            $intersect = (($yi > $point->lat) !== ($yj > $point->lat)) &&
                ($point->lng < ($xj - $xi) * ($point->lat - $yi) / ($yj - $yi) + $xi);

            if ($intersect) {
                $inside = !$inside;
            }
            $j = $i;
        }

        return $inside;
    }
}
