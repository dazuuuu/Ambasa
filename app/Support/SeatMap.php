<?php

namespace App\Support;

class SeatMap
{
    /**
     * Returns the 49-seat layout as rows of [left pair, right pair], back row has an
     * extra centre seat (49). Each seat is ['number' => int, 'type' => vip|business|normal].
     */
    public static function layout(): array
    {
        $rows = [];
        for ($i = 0; $i < 11; $i++) {
            $left = [$i * 4 + 3, $i * 4 + 4];
            $right = [$i * 4 + 2, $i * 4 + 1];
            $type = $i >= 8 ? 'business' : 'normal';
            $rows[] = ['left' => self::seats($left, $type), 'right' => self::seats($right, $type), 'center' => null];
        }

        // Back row: 47, 48, 49 (centre), 46, 45 — all VIP.
        $rows[] = [
            'left' => self::seats([47, 48], 'vip'),
            'right' => self::seats([46, 45], 'vip'),
            'center' => ['number' => 49, 'type' => 'vip'],
        ];

        return $rows;
    }

    private static function seats(array $numbers, string $type): array
    {
        return array_map(fn ($n) => ['number' => $n, 'type' => $type], $numbers);
    }

    public static function totalSeats(): int
    {
        return 49;
    }

    public static function seatType(int $seatNumber): string
    {
        foreach (self::layout() as $row) {
            foreach (['left', 'right'] as $side) {
                foreach ($row[$side] as $seat) {
                    if ($seat['number'] === $seatNumber) {
                        return $seat['type'];
                    }
                }
            }
            if ($row['center'] && $row['center']['number'] === $seatNumber) {
                return $row['center']['type'];
            }
        }

        return 'normal';
    }
}
