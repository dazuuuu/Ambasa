<?php
namespace App\Services;

use App\Core\Request;
use App\Support\BusLayout;
use DomainException;
use PDO;

final class OfficeBooking
{
    public static function create(PDO $pdo, Request $request, int $tripId, array $actor, ?array $expected = null): array
    {
        $accountType = $actor['admin_account_type'] ?? '';
        $officeId = (int) ($actor['admin_office_id'] ?? 0);
        if ($accountType === 'frontdesk') {
            $staffId = (int) ($actor['admin_id'] ?? 0);
            $ticketTotalStmt = $pdo->prepare(
                "SELECT COALESCE(SUM(amount_paid),0)
                 FROM trip_passengers
                 WHERE created_by = :staff_id AND channel = 'office'
                   AND payment_status != 'failed'
                   AND DATE(created_at) = CURDATE() - INTERVAL 1 DAY"
            );
            $ticketTotalStmt->execute(['staff_id' => $staffId]);
            $priorTicketSales = (float) $ticketTotalStmt->fetchColumn();

            $parcelTotalStmt = $pdo->prepare(
                "SELECT COALESCE(SUM(amount_paid),0)
                 FROM parcels
                 WHERE recorded_by = :staff_id
                   AND payment_status != 'failed'
                   AND DATE(created_at) = CURDATE() - INTERVAL 1 DAY"
            );
            $parcelTotalStmt->execute(['staff_id' => $staffId]);
            $priorParcelSales = (float) $parcelTotalStmt->fetchColumn();

            $priorExtras = $pdo->prepare('SELECT SUM(amount) FROM extra_sales WHERE seller_id=? AND DATE(created_at)=CURDATE()-INTERVAL 1 DAY');
            $priorExtras->execute([$staffId]);
            if ($priorTicketSales + $priorParcelSales + (float) $priorExtras->fetchColumn() > 0) {
                $handoverStmt = $pdo->prepare(
                    "SELECT status FROM frontdesk_sales_confirmations
                     WHERE staff_id = :staff_id
                       AND sale_date = CURDATE() - INTERVAL 1 DAY
                     LIMIT 1"
                );
                $handoverStmt->execute(['staff_id' => $staffId]);
                $handoverStatus = $handoverStmt->fetchColumn();
                if ($handoverStatus !== 'collected') {
                    throw new DomainException('Yesterday’s sales are still uncollected. Confirm and wait for manager/admin payment collection before booking after midnight.',423);
                }
            }
        }
        $trip = $pdo->prepare('SELECT trips.*, buses.name AS bus_name, COALESCE(buses.total_seats,49) AS total_seats, buses.seat_layout FROM trips LEFT JOIN buses ON buses.id = trips.bus_id WHERE trips.id = :id');
        $trip->execute(['id' => $tripId]);
        $trip = $trip->fetch();

        if (in_array($accountType,['frontdesk','conductor'],true) && (!$trip || $trip['status'] !== 'scheduled')) {
            throw new DomainException('Choose a scheduled departure.',422);
        }
        if ($accountType === 'frontdesk' && $trip && $trip['travel_date'] === date('Y-m-d') && ExpenseLedger::dayLocked($pdo, $trip['travel_date'])) {
            throw new DomainException('Today’s cash has already been collected, so today’s till is closed to new bookings. You can still book trips for future dates — today reopens after tomorrow’s collection.',423);
        }
        // Each seat gets its own passenger name/phone now — seat_number[],
        // passenger_name[] and phone[] from the form are parallel arrays, one
        // entry per selected seat (a family can still share a phone by typing
        // the same number in each of their seats' phone fields).
        $seatsRaw = (array) $request->input('seat_number', []);
        $namesRaw = (array) $request->input('passenger_name', []);
        $phonesRaw = (array) $request->input('phone', []);
        $idsRaw = (array)$request->input('id_number',[]);
        $gendersRaw = (array)$request->input('gender',[]);

        $seatPassengers = [];
        foreach ($seatsRaw as $i => $seatRaw) {
            $seat = (int) $seatRaw;
            $seatName = trim((string) ($namesRaw[$i] ?? ''));
            if ($seat && $seatName !== '') {
                $identity = trim((string)($idsRaw[$i] ?? ''));
                $gender = $gendersRaw[$i] ?? '';
                if ($identity === '' || mb_strlen($identity)>30 || !in_array($gender,['','male','female'],true)) {
                    throw new DomainException('Enter an ID number for every passenger.',422);
                }
                $seatPassengers[] = ['seat' => $seat, 'name' => $seatName, 'identity'=>$identity, 'gender'=>$gender, 'phone' => Sms::localMobile((string) ($phonesRaw[$i] ?? ''))];
            }
        }
        $seats = array_values(array_unique(array_column($seatPassengers, 'seat')));
        $labels = $trip ? BusLayout::labels(BusLayout::decode($trip['seat_layout'] ?? null, (int) $trip['total_seats'])) : [];
        // The first seat's passenger is the booking's primary contact — their
        // name/phone is used for the parcel/luggage record and duplicate check.
        $name = $seatPassengers[0]['name'] ?? '';
        $phone = $seatPassengers[0]['phone'] ?? '';
        if (!$trip) { throw new DomainException('Trip not found.',404); }
        try {
            $segment = RouteStops::segment($trip, RouteStops::list($pdo,(int)$trip['route_id']),
                (string)$request->input('pickup_key'), (string)$request->input('dropoff_key'));
        } catch (DomainException $error) {
            throw new DomainException($error->getMessage(),422,$error);
        }
        $pickupPoint = $segment['start']['name'];
        $dropoffPoint = $segment['end']['name'];
        $journey = $accountType === 'frontdesk'
            ? '&'.http_build_query(['pickup'=>$pickupPoint,'dropoff'=>$dropoffPoint]) : '';
        $dropOffOfficeId = $request->input('dropoff_key') === 'direct' ? null : $segment['end']['office_id'];
        $hasLuggage = $request->input('has_luggage') ? 1 : 0;
        $luggageDesc = trim((string) $request->input('luggage_description')) ?: null;
        $hasParcel = $request->input('has_parcel') ? 1 : 0;
        $parcelDesc = trim((string) $request->input('parcel_description')) ?: null;
        $parcelWeight = $request->input('parcel_weight') !== '' && $request->input('parcel_weight') !== null ? (float) $request->input('parcel_weight') : null;
        $parcelCount = $request->input('parcel_count') !== '' && $request->input('parcel_count') !== null ? (int) $request->input('parcel_count') : null;
        $parcelPrice = $hasParcel ? ParcelPrice::parse($request->body['parcel_price'] ?? null) : null;
        if ($hasParcel && $parcelPrice === null) {
            throw new DomainException('Enter a valid parcel price.',422);
        }
        $paymentMethod = (string) $request->input('payment_method', 'cash');
        $paymentReference = trim((string) $request->input('payment_reference', ''));
        $bookingAction = (string) $request->input('action', 'pay');
        $amountPaid = (float) $request->input('amount_paid', 0);
        $mpesaMode = null;

        if ($accountType === 'frontdesk') {
            foreach ($seatPassengers as $sp) {
                if (!preg_match('/^254[17][0-9]{8}$/D', Sms::normalizePhone($sp['phone']))) {
                    throw new DomainException('Enter a valid Kenyan mobile number for each passenger to receive the ticket.',422);
                }
            }
            if ($bookingAction !== 'reserve' && (!in_array($paymentMethod, ['cash','manual','mpesa'], true)
                || ($paymentMethod === 'manual' && $paymentReference === ''))) {
                throw new DomainException('Choose a payment method and enter the payment reference for manual payments.',422);
            }
        }

        $seatFare = $segment['price'];
        $fare = $seatFare * count($seats) + (float) ($parcelPrice ?: 0);

        // "Reserve Only" holds the seats without any payment — they free up
        // again automatically at 3pm on travel day if still unpaid (see the
        // auto-release above), same as an unpaid online booking would.
        if ($bookingAction === 'reserve') {
            $amountPaid = 0;
        } elseif ($paymentMethod === 'mpesa') {
            $paymentReference = null;
            $amountPaid = 0;
            if (!Daraja::isConfigured()) {
                try {
                    $paymentReference = \App\Services\ManualMpesa::reference($request->body);
                    $mpesaMode = \App\Services\ManualMpesa::mode($request->body);
                } catch (DomainException $error) {
                    throw new DomainException($error->getMessage(),422,$error);
                }
                $amountPaid = $fare;
            }
        } elseif ($paymentMethod === 'manual' && $paymentReference !== '') {
            // A manual record means staff already confirmed payment happened
            // elsewhere (a till number, a bank transfer, a paybill SMS they read
            // themselves) — the reference is proof, so it's paid in full immediately.
            $amountPaid = $fare;
        }

        if (!$trip || empty($seatPassengers)) {
            return ['saved'=>false,'redirect'=>'/admin/bookings/trip/' . $tripId];
        }

        if ($expected !== null && ($trip['status']!=='scheduled' || (int)$trip['office_id']!==$expected['office_id'] ||
            (int)$trip['bus_id']!==$expected['bus_id'] || $trip['travel_date']!==$expected['travel_date'] ||
            $trip['visibility']==='online' || (int)$trip['route_id']!==$expected['route_id'] || (int)$trip['arrival_office_id']!==$expected['arrival_office_id'] ||
            $trip['origin']!==$expected['origin'] || $trip['destination']!==$expected['destination'] || abs($seatFare-$expected['fare'])>0.001)) {
            throw new DomainException('Trip or fare changed. Review the booking again.');
        }
        $groupToken = generate_receipt_number();
        $paymentStatus = $amountPaid >= $fare ? 'paid' : 'pending';
        $amountPaidPerSeat = round($amountPaid / count($seatPassengers), 2);
        $lastReceipt = $groupToken;
        $insertedRows = [];
        $pdo->beginTransaction();
        try {
            if (!TripSeats::available($pdo, $tripId, array_column($seatPassengers, 'seat'))) {
                $pdo->rollBack();
                return ['saved'=>false,'redirect'=>'/admin/bookings/trip/' . $tripId . '?error=seat_changed'.$journey.'#seatMap'];
            }
            if ($expected !== null) {
                $verify=$pdo->prepare('SELECT office_id,bus_id,travel_date,status,visibility,price,route_id,arrival_office_id,origin,destination FROM trips WHERE id=? FOR UPDATE');
                $verify->execute([$tripId]);
                $current=$verify->fetch();
                if (!$current || $current['status']!=='scheduled' || $current['visibility']==='online' ||
                    (int)$current['office_id']!==$expected['office_id'] || (int)$current['bus_id']!==$expected['bus_id'] ||
                    $current['travel_date']!==$expected['travel_date'] || (int)$current['route_id']!==$expected['route_id'] ||
                    (int)$current['arrival_office_id']!==$expected['arrival_office_id'] || $current['origin']!==$expected['origin'] ||
                    $current['destination']!==$expected['destination'] || (float)$current['price']!==(float)$trip['price']) {
                    throw new DomainException('Trip changed. Review the booking again.');
                }
            }
            foreach ($seatPassengers as $i => $sp) {
                $seatLabel = $labels[$sp['seat']] ?? (string) $sp['seat'];
                $receipt = $i === 0 ? $groupToken : generate_receipt_number();
                $lastReceipt = $receipt;
                // PNR is a parcel tracking reference, not a ticket code — only the
                // passenger actually carrying a parcel with their seat gets one.
                $pnr = ($i === 0 && $hasParcel) ? generate_parcel_code($officeId) : null;
                $rowAmount = $i === 0 ? $seatFare + (float) ($parcelPrice ?: 0) : $seatFare;

                $pdo->prepare(
                    'INSERT INTO trip_passengers
                        (trip_id, seat_number, seat_label, passenger_name, phone, id_number, gender, drop_off_office_id, has_luggage, luggage_description,
                         has_parcel, parcel_description, parcel_weight_kg, parcel_count, parcel_price,
                         channel, created_by, payment_method, payment_status, amount, amount_paid, payment_reference, mpesa_mode, receipt_number, pnr, pickup_point, dropoff_point, group_token)
                     VALUES
                        (:trip_id, :seat, :seat_label, :name, :phone, :identity, :gender, :drop_off_office_id, :has_luggage, :luggage_desc,
                         :has_parcel, :parcel_desc, :parcel_weight, :parcel_count, :parcel_price,
                         "office", :created_by, :payment_method, :payment_status, :amount, :amount_paid, :payment_reference, :mpesa_mode, :receipt, :pnr, :pickup_point, :dropoff_point, :group_token)'
                )->execute([
                    'trip_id' => $tripId,
                    'created_by' => $actor['admin_id'] ?? null,
                    'seat' => $sp['seat'],
                    'seat_label' => $seatLabel,
                    'name' => $sp['name'],
                    'phone' => $sp['phone'] ?: null,
                    'identity' => $sp['identity'] ?: null, 'gender' => $sp['gender'] ?: null,
                    'drop_off_office_id' => $dropOffOfficeId,
                    'has_luggage' => $hasLuggage,
                    'luggage_desc' => $luggageDesc,
                    'has_parcel' => $i === 0 ? $hasParcel : 0,
                    'parcel_desc' => $i === 0 ? $parcelDesc : null,
                    'parcel_weight' => $i === 0 ? $parcelWeight : null,
                    'parcel_count' => $i === 0 ? $parcelCount : null,
                    'parcel_price' => $i === 0 ? $parcelPrice : null,
                    'payment_method' => $paymentMethod,
                    'payment_status' => $paymentStatus,
                    'amount' => $rowAmount,
                    'amount_paid' => $paymentStatus==='paid' ? $rowAmount : $amountPaidPerSeat,
                    'payment_reference' => $bookingAction!=='reserve' && in_array($paymentMethod,['mpesa','manual'],true) ? $paymentReference : null,
                    'mpesa_mode' => $mpesaMode,
                    'receipt' => $receipt,
                    'pnr' => $pnr,
                    'pickup_point' => $pickupPoint,
                    'dropoff_point' => $dropoffPoint,
                    'group_token' => $groupToken,
                ]);

                $passengerId = (int)$pdo->lastInsertId();
                PassengerProfiles::save($pdo,$passengerId);
                $insertedRows[] = [
                    'id' => $passengerId,
                    'name' => $sp['name'], 'phone'=>$sp['phone'], 'receipt'=>$receipt,
                    'seat' => $seatLabel,
                    'pnr' => $pnr,
                    'amount' => $rowAmount,
                ];
            }

            $pdo->commit();
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
        $smsFailed = false;
        $promptSent = false;
        try {
            if ($bookingAction !== 'reserve' && $paymentMethod === 'mpesa' && $phone && Daraja::isConfigured()) {
                $result = Daraja::stkPush(Sms::normalizePhone($phone), (int) round($fare), $groupToken, 'Ambasa Liner ticket');
                if ($result['ok']) {
                    $pdo->prepare('UPDATE trip_passengers SET mpesa_checkout_id = :c WHERE group_token = :g')
                        ->execute(['c' => $result['checkout_request_id'], 'g' => $groupToken]);
                    $promptSent = true;
                }
            } elseif ($paymentStatus === 'paid' && $bookingAction !== 'reserve') {
                $template = match ($paymentMethod) {
                    'mpesa'=>'ticket_mpesa_paid', 'manual'=>'ticket_manual_paid', default=>'ticket_cash_paid',
                };
                foreach ($insertedRows as $row) {
                    $recipient = $row['phone'] ?: $phone;
                    if (!$recipient || !Sms::sendTemplate($template, $recipient, [
                        'name'=>$row['name'], 'seat'=>$row['seat'], 'origin'=>$pickupPoint, 'destination'=>$dropoffPoint,
                        'pickup'=>$pickupPoint, 'travel_date'=>date('d M Y', strtotime($trip['travel_date'])),
                        'departure_time'=>date('H:i', strtotime($trip['departure_time'])), 'pnr'=>$row['pnr'],
                        'booking_id'=>$row['id'], 'cost'=>money($row['amount']), 'amount'=>money($row['amount']),
                        'receipt'=>$row['receipt'], 'reference'=>$paymentReference, 'bus'=>$trip['bus_name'],
                    ])) $smsFailed = true;
                }
            }
        } catch (\Throwable $error) {
            $smsFailed = true;
            error_log('Ambasa booking notification or payment prompt failed after ticket was saved.');
        }

        $notice = $bookingAction !== 'reserve' && $paymentMethod === 'mpesa' && !$promptSent ? '?prompt_failed=1' : '';
        $redirect = $accountType === 'frontdesk'
            ? '/admin/bookings/ticket/' . $insertedRows[0]['id'] . $notice
            : '/admin/bookings/trip/' . $tripId . '?ticket=' . $groupToken;
        return [
            'saved'=>true,'redirect'=>$redirect,'rows'=>$insertedRows,'payment_status'=>$paymentStatus,
            'prompt_sent'=>$promptSent,'sms_failed'=>$smsFailed,
            'open_sale'=>$accountType==='frontdesk' && $bookingAction!=='reserve' && ($paymentStatus==='paid' || $promptSent),
        ];
    }
}
