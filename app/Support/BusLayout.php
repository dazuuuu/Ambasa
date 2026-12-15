<?php

namespace App\Support;

/**
 * Normalizes a bus's seat layout: either the custom grid built in the admin
 * seat labeller (buses.seat_layout JSON), or an auto-generated 2-2 grid when
 * a bus has no custom layout yet. Seat "number" is a stable 1-based index
 * (order in the layout) used for DB lookups; "label" is what's shown/printed
 * and can be numbers, letters, or any custom text the admin typed.
 */
class BusLayout
{
    /** @return array{rows:int, cols:int, seats: array<int, array{number:int,label:string,row:int,col:int,vip:bool}>} */
    public static function decode(?string $json, int $totalSeats): array
    {
        if ($json) {
            $data = json_decode($json, true);

            if (is_array($data) && !empty($data['seats'])) {
                $seats = [];
                foreach (array_values($data['seats']) as $i => $seat) {
                    $seats[] = [
                        'number' => $i + 1,
                        'label' => (string) ($seat['label'] ?? ($i + 1)),
                        'row' => (int) ($seat['row'] ?? 0),
                        'col' => (int) ($seat['col'] ?? 0),
                        'vip' => !empty($seat['vip']),
                    ];
                }

                return [
                    'rows' => (int) ($data['rows'] ?? (max(array_column($seats, 'row')) + 1)),
                    'cols' => (int) ($data['cols'] ?? (max(array_column($seats, 'col')) + 1)),
                    'seats' => $seats,
                ];
            }
        }

        return self::generateDefault($totalSeats);
    }

    /**
     * Vertical default (matches the standard coach layout): 2 seats, aisle, 2
     * seats per row, running from the front of the bus to the back. No seat
     * is VIP by default — every seat is the same price until the admin marks
     * some as VIP in the seat labeller.
     */
    public static function generateDefault(int $totalSeats): array
    {
        $seats = [];
        $seatNum = 0;
        $row = 0;

        while ($seatNum < $totalSeats) {
            $colLetter = 0;
            foreach ([0, 1, 3, 4] as $col) {
                if ($seatNum >= $totalSeats) {
                    break;
                }
                $seatNum++;
                $colLetter++;
                // Row number + column letter (1A, 1B, 1C, 1D, 2A, 2B...) — the
                // standard coach seat-numbering format.
                $label = ($row + 1) . chr(64 + $colLetter);
                $seats[] = ['number' => $seatNum, 'label' => $label, 'row' => $row, 'col' => $col, 'vip' => false];
            }
            $row++;
        }

        return ['rows' => $row, 'cols' => 5, 'seats' => $seats];
    }

    /** @param array $layout from decode() @return array<int,string> seat number => label */
    public static function labels(array $layout): array
    {
        $labels = [];
        foreach ($layout['seats'] as $seat) {
            $labels[$seat['number']] = $seat['label'];
        }

        return $labels;
    }
}
