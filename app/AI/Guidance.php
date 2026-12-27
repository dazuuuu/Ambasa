<?php
namespace App\AI;

final class Guidance
{
    public static function entries(Context $user): array
    {
        $common = [
            'parcel tracking' => ['Find the parcel by its code or receipt number. Check its current status, origin, destination and receipt. Use the parcel records screen for further details.', '/admin/parcels'],
            'profile' => ['Open My profile to review or update the profile fields available to your account. Use the separate credential screen for password or PIN changes.', '/admin/profile', 'Open My profile'],
            'sms or mpesa failure' => ['Confirm the phone number and payment reference. Check the actual payment confirmation or SMS gateway status. If the gateway fails, contact an administrator to review integration configuration and logs.', '/admin/notifications'],
        ];
        if ($user->type === 'conductor') return [
            'manifest' => ['Open Today’s Trips, choose your assigned bus trip, review passengers and parcel lists. Mark passengers boarded, absent or alighted, and parcels loaded or arrived.', '/admin/conductor'],
            'missing trip' => ['Check your bus and crew assignment, trip date and manifest visibility. Ask dispatch to verify the assignment.', '/admin/conductor'],
            'trip progress'=>['Open Today’s Trips, select your assigned bus journey, and use Mark departed when the bus leaves or Mark arrived when it completes the trip.','/admin/conductor','Open assigned trips'],
            'parcel loading'=>['Open Parcels for your assigned trip. Select the relevant parcel and record loading or arrival only when it physically occurs.','/admin/conductor/parcels','Open conductor parcels'],
            'lookup ticket' => ['Open the passenger manifest for your assigned trip and locate the passenger’s ticket or seat.', '/admin/conductor', 'Open assigned trips'],
            'outstanding fare' => ['Open your trip, select the passenger and use Collect Payment. Verify the amount and receipt before recording payment.', '/admin/conductor'],
        ] + ['parcel tracking'=>['Open Parcels in your assigned conductor trip to inspect loading and arrival status.','/admin/conductor/parcels']] + $common;
        $entries = [
            'book passenger' => ['1. Open Bookings and select date, origin and destination.\n2. Choose a trip and available seat.\n3. Enter passenger and pickup/drop-off details.\n4. Verify fare and payment, save and print the ticket.', '/admin/bookings'],
            'print ticket' => ['Open Booking List, search for the passenger’s receipt or PNR, and open the relevant ticket. Use the ticket’s Print or receipt option to produce the actual ticket. Review the selected passenger before printing.', '/admin/booking-list', 'Open Booking List'],
            'edit passenger' => ['Open Booking List, find the correct booking and open its ticket details. Use Edit beside the passenger or Edit Pickup for the boarding and drop-off locations. Save the verified details.', '/admin/booking-list', 'Open Booking List'],
            'lookup ticket' => ['Open Booking List and search using the passenger’s receipt number, PNR or name. Open the matching ticket to review its details.', '/admin/booking-list', 'Open Booking List'],
            'available seats' => ['Open Bookings, select the route and travel date, and choose a scheduled trip. Review the numbered seats on its seat map before selecting an available seat.', '/admin/bookings', 'Open Bookings'],
            'transfer seat' => ['Open the booking or travel list, find the passenger and choose an eligible paid, unboarded booking. Select an available seat and confirm the transfer. Access depends on your role and ownership.', '/admin/travel-list'],
            'pending payment' => ['Open Online Approvals, verify the Paybill reference and amount against the actual receipt, then approve or reject the eligible booking. Check the correct office and payment status.', '/admin/online-approvals'],
            'parcel receive' => ['Open Receive Parcel, find the parcel by its code and confirm it is destined for your office. Select the arrived parcel, then record receipt at the office. Recipient pickup is a separate action.', '/admin/parcels/receive', 'Open Receive Parcel'],
            'outstanding fare' => ['Open Booking List, search for the ticket by receipt number and select the passenger. In the ticket details use the available Collect Payment action, verify the outstanding amount and payment method, and save only after receiving payment.', '/admin/booking-list', 'Open Booking List'],
            'register parcel' => ['Open Parcels: Send. Enter sender, recipient, route, item and payment details. Confirm pricing and save the receipt and tracking code.', '/admin/parcels/send'],
            'missing trip' => ['Check the travel date, route direction, active route, fare, assigned bus and trip visibility. Ask an administrator to generate or correct a missing trip.', '/admin/bookings'],
            'seat unavailable' => ['Review the seat map, paid and pending bookings, staff seat locks and bus layout. Expired reservations may be released after a refresh. Select another available seat or contact management for corrections.', '/admin/bookings'],
            'parcel collection' => ['Open Parcel List, locate the parcel using its tracking code, confirm the destination office and Arrived status, then record pickup after verifying the recipient. The Receive screen is for parcels arriving at the office.', '/admin/parcels'],
        ] + $common;
        if (!$user->canSell()) return [
            'missing trip'=>['Ask an administrator to assign your account to the correct office and verify the trip schedule.','/admin/notifications','Open Notifications'],
            'sms or mpesa failure'=>$common['sms or mpesa failure'],
        ];
        if (!$user->superadmin && in_array($user->type,['manager','admin'],true)) {
            foreach (['book passenger','missing trip','seat unavailable','available seats'] as $key) $entries[$key][1]='/admin/bookings?all=0';
        }
        if ($user->type === 'manager') unset($entries['transfer seat']);
        if ($user->canCollect()) $entries['cancel booking']=[
            'Open Booking List and locate the exact ticket. Review its payment and trip status. Use Cancel only if the ticket is eligible and you intend to cancel that seat; this is different from refunding a payment. Confirm the cancellation in the ticket screen.',
            '/admin/booking-list','Open Booking List'
        ];
        if (in_array($user->type,['admin','superadmin'],true)) $entries['trip progress']=[
            'Open Bookings, choose the correct dated trip and verify the bus and departure or arrival. Use the trip’s departure or arrival control only after the movement occurs.',
            $user->superadmin?'/admin/bookings':'/admin/bookings?all=0','Open Bookings'
        ];
        if ($user->type==='frontdesk') unset($entries['pending payment']);
        if ($user->type === 'frontdesk') $entries += [
            'record expense' => ['Open My Expenses, enter category, description and amount in KES. Submit for review. Expenses are restricted after daily collection.', '/admin/my-expenses'],
            'reconcile sales' => ['Open Overall sales, select the same sale date in both From and To, and compare ticket, parcel and extra sales. Review cash, M-Pesa and other recorded payments. Submit expenses, then select Confirm daily handover when ready.', '/admin/reports?tab=sales'],
        ];
        if ($user->canReport()) $entries += [
            'view sales'=>['Open Daily User Sales under Reports. Select the sale date or date range and authorized office or staff member, then review ticket sales, parcel sales, extra income and total recorded sales.','/admin/reports?tab=daily','Open Daily User Sales'],
            'view finance'=>['Open Office Finances, select the authorized office and date range, and review gross collections, approved expenses and net revenue.','/admin/finances','Open Office Finances'],
            'view expenses'=>['Open Expense history, choose the date range and authorized office, and review the recorded expenses and approval status.','/admin/reports?tab=expenses','Open Expense history'],
            'reconcile sales' => ['Open Reports — Sales Collection. Choose the collection date, review each frontdesk seller’s gross sales and approved expenses, and verify the net balance before collecting payment.', '/admin/reports?tab=sales_collection'],
            'report differences' => ['Compare the same date range, office, seller, travel versus sale date, payment status and actual amount paid. Check approved expenses before collecting funds.', '/admin/reports'],
            'manifest' => ['Open Travel List, select the trip and review passengers and parcel records. Export the available XLSX manifest from the trip screen.', '/admin/travel-list'],
        ];
        if ($user->canCollect()) $entries += [
            'daily collection' => [
                "1. Open Reports → Sales Collection.\n2. Choose the collection date and click View day.\n3. In Expenses, approve or reject every pending expense for the seller.\n4. In Front desk collection, find the seller and reconcile Tickets, Parcels, Extra sales and Gross. Net (KES) equals gross sales minus approved frontdesk expenses.\n5. After receiving and verifying the actual amount, click Collect payment on that seller’s row and confirm the displayed amount.\n6. The row changes to Collected and records the collector and time. If Review expenses, Expenses exceed sales or No sales appears, resolve that condition first.",
                '/admin/reports?tab=sales_collection',
                'Open Sales Collection'
            ],
            'review expense' => ['Open Sales Collection, choose the sale date, find the expense in the Expenses section and click Approve or Reject. Enter a reason when rejecting. Review all pending expenses before collecting funds.', '/admin/reports?tab=sales_collection', 'Open Sales Collection'],
        ];
        if ($user->type==='frontdesk' && $user->canUseFrontdeskReport('my_sales')) $entries += [
            'view sales'=>['Open Overall sales, choose the sale date or date range and review your personal ticket, parcel, cash and M-Pesa totals.','/admin/reports?tab=sales','Open Overall sales'],
            'daily collection' => [
                "Your role confirms the daily handover for collection by an office manager or administrator.\n1. Open Overall sales and choose the same date in From and To.\n2. Review the total sales, actual cash and M-Pesa received, and submit applicable expenses.\n3. Click Confirm daily handover for that date.\n4. Hand over the reconciled funds to your manager. The report will show Confirmed · Awaiting collection until management records collection.",
                '/admin/reports?tab=sales',
                'Open Overall sales'
            ],
            'cash forward' => ['Open My Sales, choose the date, then scroll to Cash Forward. Select the staff recipient, enter the actual amount being forwarded and a comment, and click Forward.', '/admin/reports/my-sales', 'Open My Sales'],
        ];
        if ($user->type==='frontdesk' && !$user->canUseFrontdeskReport('my_sales')) unset($entries['reconcile sales']);
        if ($user->type==='frontdesk' && !$user->canUseFrontdeskReport('submit_agent_expenses')) unset($entries['record expense']);
        if ($user->type==='frontdesk' && $user->canUseFrontdeskReport('submit_agent_expenses')) $entries['view expenses']=['Open My Expenses to review your submitted agent expenses and their status.','/admin/my-expenses','Open My Expenses'];
        if ($user->canSell()) $entries['staff seats']=['Open Staff Seats to review existing staff seat locks, or open the appropriate trip and use the seat-lock controls. Check occupied seats and select only eligible seats.', '/admin/staff-seats', 'Open Staff Seats'];
        if ($user->superadmin || in_array('customers',$user->permissions,true)) $entries['customers']=['Open Customers and search the permitted customer records; use the available filters and export controls.','/admin/customers','Open Customers'];
        if (in_array($user->type,['admin','superadmin'],true)) $entries['website']=['Open Website, select the relevant section, edit the content, and save a draft or publish as appropriate.','/admin/website','Open Website'];
        if ($user->superadmin) $entries += [
            'offices'=>['Open Offices, choose the branch to edit or create, and verify the main location and office details before saving.','/admin/offices','Open Offices'],
            'staff accounts'=>['Open All Accounts, choose the appropriate account type, and create or edit the staff account, assigned office and permissions.','/admin/users','Open All Accounts'],
            'staff records'=>['Open Staff to review or create employee records, professions and crew details. Use All Accounts for system sign-in permissions.','/admin/staff','Open Staff Records'],
            'pickup points'=>['Open Pickup/Drop-off Points, select the point or route, and verify location and fare information before saving.','/admin/pickup-points','Open Pickup/Drop-off Points'],
            'activity logs'=>['Open Activity Logs and filter by account, date or activity to review recorded events.','/admin/activity-logs','Open Activity Logs'],
            'settings'=>['Open Settings to review the company configuration and update only the relevant system setting.','/admin/settings','Open System Settings'],
            'fleet'=>['Open Fleet, select the vehicle, review registration and seat layout, then use the available Edit action for permitted changes.','/admin/fleet','Open Fleet'],
            'generate trips' => ['Open Routes, verify active priced routes and assigned buses, then select Generate Trips. Review the resulting dated trips in Bookings.', '/admin/routes'],
            'assign bus' => ['Open the trip in Bookings, choose Assign Bus, verify the seat layout and existing bookings, then save the assignment.', '/admin/bookings'],
        ];
        return $entries;
    }

    /**
     * Resolve established workflows before fetching records or calling the model.
     * A generic word such as "collect" must never select an unrelated module.
     */
    public static function isInstructional(string $message): bool
    {
        $query=mb_strtolower(trim($message));
        if (preg_match('/\bhow (?:many|much|long|often)\b/',$query)) return false;
        return (bool)preg_match('/\b(how|where (?:do|can|should|to|is the|is sales|is daily|is collection)|help|why|guide|steps|instructions|which (?:page|screen|menu)|what (?:should|do) i|i (?:need|want) to know)\b/',$query);
    }

    public static function resolve(Context $user,string $message): ?array
    {
        $query=mb_strtolower(trim($message));
        if (!self::isInstructional($query)) return null;
        $entries=self::entries($user);
        $collection=(bool)preg_match('/\b(collect\w*|hand\s*over|handover|reconcil\w*|settle\w*|remit\w*|forward\w*)\b/',$query);
        $daily=(bool)preg_match('/\b(daily|sales|cash|funds|money|revenue|teller|front[ -]?desk|handover|hand over|takings|end[ -]of[ -]shift|cash[ -]?up)\b/',$query);
        $parcel=(bool)preg_match('/\b(parcel\w*|package\w*|consignment\w*)\b/',$query);
        $passenger=(bool)preg_match('/\b(passenger\w*|fare\w*|ticket\w*)\b/',$query);
        $key=null;
        if (preg_match('/\b(cash forward|forward cash|forward money)\b/',$query)) {
            $key='cash forward';
        } elseif ($collection && $daily && (!$parcel || preg_match('/\b(daily|sales|handover|hand over|teller|front[ -]?desk)\b/',$query))) {
            $key='daily collection';
        } elseif (preg_match('/\b(approve|reject|review)\b.*\bexpense\w*\b|\bexpense\w*\b.*\b(approval|review)\b/',$query)) {
            $key='review expense';
        } elseif ($collection && $parcel && !$daily) {
            $key='parcel collection';
        } elseif ($collection && $passenger && !$daily) {
            $key='outstanding fare';
        } elseif ($collection && !$daily) {
            return ['answer'=>'Do you mean collecting daily staff sales, collecting an outstanding passenger fare, or recording a parcel pickup?'];
        } else {
            // Specific phrases precede general module words.
            $patterns=[
                'staff seats'=>'\b(lock|unlock|block|release)\w*.*\bseat\w*|\bstaff seats\b',
                'staff accounts'=>'\b(create|add|edit|manage|suspend|permission)\w*.*\b(account|user|staff login)\w*',
                'staff records'=>'\b(create|add|edit|manage)\w*.*\b(staff|employee|crew)\w*',
                'pickup points'=>'\b(create|add|edit|manage|change)\w*.*\b(pickup|pick-up|drop-off|dropoff)\w*.*\b(point|location|fare)\w*',
                'activity logs'=>'\b(activity logs|audit log|system activity)\b',
                'settings'=>'\b(system settings|system configuration)\b',
                'profile'=>'\b(my profile|edit profile|update profile)\b',
                'website'=>'\b(edit|update|manage|publish)\w*.*\b(website|homepage|home page|blog|content)\b|\bwebsite editor\b',
                'offices'=>'\b(create|add|edit|manage)\w*\s+(?:an?\s+|the\s+|new\s+)?(?:office|branch)\w*\b',
                'customers'=>'\b(customer records|customer list|customer report|manage customers|view customers)\b',
                'sms or mpesa failure'=>'\b(sms|stk|m-pesa)\b.*\b(fail|not working|error|missing)\w*|\b(fail|error)\w*.*\b(sms|stk|m-pesa)\b',
                'generate trips'=>'\bgenerat\w*.*\btrip\w*',
                'assign bus'=>'\bassign\w*.*\bbus\w*',
                'transfer seat'=>'\b(transfer|switch|swap|change)\w*.*\b(seat|passenger|ticket)\w*',
                'seat unavailable'=>'\bseat\w*.*\b(unavailable|locked|occupied|not available)\b',
                'available seats'=>'\b(available|free|open)\w*.*\bseat\w*|\bseat\w*.*\b(availability|available|free)\b',
                'missing trip'=>'\b(trip\w*.*(?:missing|not appear|not showing|unavailable)|missing trip\w*)\b',
                'pending payment'=>'\b(approve|reject|verify)\w*.*\b(payment|m-pesa|mpesa|paybill)\b|\bpending (?:payment|approval)\w*',
                'parcel receive'=>'\b(receiv|arrival)\w*.*\bparcel\w*|\bparcel\w*.*\b(receiv|arrival)\w*',
                'parcel tracking'=>'\btrack\w*.*\bparcel\w*|\bparcel\w*.*\b(track\w*|status)\b',
                'register parcel'=>'\b(register|send|add|record)\w*.*\b(parcel|package|consignment)\w*',
                'record expense'=>'\b(record|add|submit|enter|log)\w*.*\bexpense\w*',
                'report differences'=>'\b(report\w*|totals)\b.*\b(differ|different|mismatch|incorrect)\w*',
                'manifest'=>'\bmanifest\w*|\bboard passenger\w*',
                'view finance'=>'\b(view|check|see|open|find)\w*.*\b(finances|finance|revenue)\b',
                'view expenses'=>'\b(view|check|see|open|find)\w*.*\bexpense\w*',
                'view sales'=>'\b(view|check|see|open|find)\w*.*\b(sales|teller)\b',
                'cancel booking'=>'\b(cancel|reset|void|remove)\w*.*\b(booking|ticket|reservation|seat)\w*',
                'print ticket'=>'\b(print|reprint|download)\w*.*\b(ticket|receipt)\w*',
                'edit passenger'=>'\b(edit|update|correct)\w*.*\b(passenger|pickup|dropoff|booking|ticket)\w*',
                'trip progress'=>'\b(mark|record|check)\w*.*\b(depart|arriv)\w*|\b(depart|arriv)\w*.*\btrip\w*',
                'parcel loading'=>'\b(load|unload)\w*.*\bparcel\w*',
                'lookup ticket'=>'\b(view|check|see|open|find|search|lookup|look up)\w*.*\b(ticket|booking|pnr|receipt)\w*',
                'fleet'=>'\b(fleet|vehicle|bus)\w*.*\b(edit|manage|register|add)\w*|\b(edit|manage|register|add)\w*.*\b(fleet|vehicle|bus)\w*',
                'reconcile sales'=>'\b(sales|reconcil\w*|cash handover)\b',
                'book passenger'=>'\b(book|reserve|buy|sell)\s+(?:a\s+|an\s+|the\s+)?(?:passenger|ticket|seat|trip|journey)\w*|\b(?:create|make|add|new)\s+(?:a\s+|an\s+)?booking\w*|\bhow (?:do i|can i|to) book\s*[?.!]?$',
            ];
            foreach ($patterns as $candidate=>$pattern) if (preg_match('/'.$pattern.'/',$query)) {$key=$candidate;break;}
        }
        if ($key===null) return null;
        if (!isset($entries[$key])) {
            return ['answer'=>match($key) {
                'daily collection','review expense'=>'Daily staff sales collection and expense review require an authorized office manager, administrator or superadmin. Ask your office manager to complete the collection. Your account cannot open that screen.',
                'cancel booking'=>'Cancelling a ticket requires an eligible management account. Frontdesk and conductor accounts should refer the receipt to the manager.',
                'cash forward'=>'Cash Forward is available to permitted frontdesk accounts through My Sales. Your account does not have access to that workflow.',
                'parcel collection'=>$user->type==='conductor'?'Your conductor account can record parcel loading and arrival for your assigned bus. Destination office staff record recipient pickup.':'Parcel pickup requires an eligible office account.',
                'outstanding fare'=>'To record an outstanding passenger fare, open the eligible passenger ticket through your authorized trip or ticket records. If you are unsure which payment is pending, provide the receipt reference.',
                default=>'That workflow is unavailable to your account. Please contact your manager if you need the relevant permission.',
            }];
        }
        return self::answer($user,$key);
    }


    public static function answer(Context $user,string $key): array
    {
        $entry=self::entries($user)[$key] ?? null;
        if (!$entry) throw new \DomainException('That workflow is unavailable to your account.');
        return ['answer'=>str_replace('\\n',"\n",$entry[0]),'link'=>$entry[1],'link_label'=>$entry[2] ?? 'Open relevant screen'];
    }

}
