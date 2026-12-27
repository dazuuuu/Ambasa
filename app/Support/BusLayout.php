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
    // A seat is the staff seat either because it's explicitly flagged (a
    // layout already decoded by this class), or — the only way a raw,
    // freshly-posted layout from the admin seat labeller marks one, since
    // that form never sends a `staff` key — because its label reads "STF".
    public static function isStaffSeat(array $seat): bool
    {
        return !empty($seat['staff']) || strcasecmp(trim((string) ($seat['label'] ?? '')), 'STF') === 0;
    }

    /** @return array{rows:int, cols:int, seats: array<int, array{number:int,label:string,row:int,col:int,vip:bool}>} */
    public static function decode(?string $json, int $totalSeats): array
    {
        if ($json) {
            $data = json_decode($json, true);

            if (is_array($data) && !empty($data['seats'])) {
                $seats = [];
                foreach (array_values($data['seats']) as $i => $seat) {
                    $label = (string) ($seat['label'] ?? ($i + 1));
                    $staff = self::isStaffSeat($seat);
                    $seats[] = [
                        'number' => $i + 1,
                        'label' => $label,
                        'staff' => $staff,
                        'row' => (int) ($seat['row'] ?? 0),
                        'col' => (int) ($seat['col'] ?? 0),
                        'vip' => !$staff && !empty($seat['vip']),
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
     * Vertical default (matches the reference coach layout): a single front
     * "STF" (staff/driver) seat, then 2 seats, aisle, 2 seats per row running
     * to the back — each row's left pair shares one number (1A/1B), the
     * right pair the next number (2A/2B), and so on — followed by a back
     * bench spanning the full width (no aisle gap, plain numbers, no
     * letters) for whatever seats are left over once full rows are filled.
     * No seat is VIP by default — every seat is the same price until the
     * admin marks some as VIP in the labeller.
     */
    public static function generateDefault(int $totalSeats): array
    {
        $seats = [];
        $seats[] = ['number' => 0, 'label' => 'STF', 'row' => 0, 'col' => 0, 'vip' => false, 'staff' => true];

        // Prefer a 5-across back bench (the common 49/53/57-seater shape)
        // when the seat count divides evenly that way; otherwise fall back
        // to whatever's left over after filling as many full rows as possible.
        if ($totalSeats >= 5 && ($totalSeats - 5) % 4 === 0) {
            $backRowSize = 5;
        } else {
            $backRowSize = $totalSeats % 4;
        }

        $seatNum = 0;
        $row = 1;
        $labelCounter = 0;
        $fullRowSeats = $totalSeats - $backRowSize;

        while ($seatNum < $fullRowSeats) {
            $leftPair = $labelCounter + 1;
            $rightPair = $labelCounter + 2;
            $labelCounter += 2;

            foreach ([0, 1, 3, 4] as $col) {
                $seatNum++;
                $pairNumber = $col < 2 ? $leftPair : $rightPair;
                $letter = in_array($col, [0, 3], true) ? 'A' : 'B';
                $seats[] = ['number' => $seatNum, 'label' => $pairNumber . $letter, 'row' => $row, 'col' => $col, 'vip' => false];
            }
            $row++;
        }

        if ($backRowSize > 0) {
            foreach (range(0, $backRowSize - 1) as $col) {
                $seatNum++;
                $labelCounter++;
                $seats[] = ['number' => $seatNum, 'label' => (string) $labelCounter, 'row' => $row, 'col' => $col, 'vip' => false];
            }
            $row++;
        }

        return ['rows' => $row, 'cols' => 5, 'seats' => $seats];
    }

    /** @param array $layout from decode() @return array<int,string> passenger seat number => label */
    public static function labels(array $layout): array
    {
        $labels = [];
        foreach ($layout['seats'] as $seat) {
            if (!empty($seat['staff'])) continue;
            $labels[$seat['number']] = $seat['label'];
        }

        return $labels;
    }
}
