<?php
namespace App\AI;

use App\Services\{ActivityLog, ExpenseLedger, Inbox, OfficeBooking, OfficeFinance, OnlineApproval, ParcelRegistration, RouteStops, SeatTransfer, Sms, StaffBroadcast, UserSales};
use App\Core\Request;
use App\Support\BusLayout;
use DateTimeImmutable;
use DomainException;
use PDO;

final class Tools
{
    public function __construct(private PDO $db, private Context $user) {}

    public function definitions(): array
    {
        $tools = [
            'trips' => ['Trips, occupancy, available seats, departure status and passenger counts by travel date', ['from','to','trip_id']],
            'booking' => ['Exact booking lookup by receipt or PNR; returns scoped operational details', ['reference']],
            'pending_bookings' => ['Pending passenger payment balances and booking references within the authorized scope; optional sale date range', ['from','to']],
            'parcels' => ['Parcel status counts and overdue in-transit counts; optional exact tracking reference', ['reference']],
            'manifest' => ['Passenger and parcel manifest summary for a trip ID', ['trip_id']],
            'notifications' => ['Count unread operational notifications', []],
        ];
        if ($this->user->type==='frontdesk') unset($tools['trips'],$tools['manifest']);
        if ($this->user->canReport() || $this->user->canUseFrontdeskReport('my_sales')) $tools['sales'] = ['Sales totals for authorized office or own account on sale dates', ['from','to']];
        if ($this->user->canReport() || $this->user->canUseFrontdeskReport('finance_report')) {
            // Manager/admin/superadmin get their authorized office (or all
            // offices, for superadmin) scope; a frontdesk account always
            // gets only their own office and their own sales — never the
            // whole company's figures, regardless of what dataset is asked
            // for.
            $tools['export_report'] = ['Generate a downloadable Excel file, or a print-ready page for saving as PDF, of a finance/sales/parcel report for an exact date range. Dataset is passengers, frontdesk_sales, frontdesk_parcels or finances.', ['dataset','format','from','to']];
        }
        if ($this->user->canReport()) {
            $tools['staff_sales'] = ['Individual staff sales totals within the authorized office and date range', ['from','to']];
            $tools['finance'] = ['Office finance, gross revenue, net revenue, expenses, and handovers', ['from','to']];
            $tools['pending_expenses'] = ['Pending expense counts and totals by office', ['from','to']];
            $tools['route_performance'] = ['Revenue and passenger counts by route for sale dates', ['from','to']];
        }
        if ($this->user->canCollect() || $this->user->canUseFrontdeskReport('my_sales')) {
            $tools['sales_collection'] = ['Daily frontdesk handover and collection status, gross sales, approved deductions, pending expenses and net amount on a specific sale date. Frontdesk sees only own handover.', ['from','seller_id']];
        }
        if ($this->user->canCollect()) {
            $tools['review_expense'] = ['Prepare approval or rejection of a pending expense by ID for confirmation', ['expense_id','decision','note']];
            $tools['collect_sales'] = ['Prepare daily collection for the exact frontdesk seller and sale date. The server calculates the current net. Optional amount is the amount the user reports physically receiving.', ['seller_id','from','amount']];
        }
        if ($this->user->superadmin || ($this->user->office && in_array($this->user->type,['manager','admin'],true))) {
            $tools['send_notification'] = ['Prepare an internal staff notification with the exact user-approved message. Scope is own_office or all_staff (superadmin only)', ['audience','message']];
        }
        if ($this->user->superadmin) $tools['recent_activity'] = ['Activity counts by account type and date; superadmin only', ['from','to']];
        if ($this->user->superadmin) $tools['staff_overview'] = ['Active and suspended staff/account counts by office and account type', []];
        if ($this->user->superadmin) {
            $tools['staff_directory'] = ['List active staff (admin, superadmin, manager, frontdesk, conductor) with their ID, office and phone, to find who to message or SMS. Optional name search.', ['query']];
            $tools['send_sms'] = ['Prepare a real SMS, sent over the live SMS gateway, to one named active staff member by exact ID, or to every active staff member', ['audience','recipient_id','message']];
        }
        if ($this->user->canCollect()) {
            $tools['review_payment'] = ['Prepare approval or rejection of a manual online payment by receipt reference, only after the operator verifies payment', ['reference','decision']];
            $tools['pending_approvals'] = ['Pending manual online payment approvals for eligible office', []];
        }
        if ($this->user->canSell()) {
            $tools['register_parcel'] = ['Prepare a direct-route parcel registration for an authorized scheduled trip; the private form collects item, sender, recipient and payment details directly on the server.', ['trip_id']];
            $tools['create_booking'] = ['Prepare a single-passenger office booking on an authorized scheduled trip and seat. The private form collects passenger details and payment directly on the server.', ['trip_id','seat']];
        }
        if ($this->user->office && $this->user->canUseFrontdeskReport('submit_agent_expenses')) $tools['record_expense'] = ['Prepare an expense for explicit confirmation', ['category','description','amount']];
        if ($this->user->canSell() && $this->user->type !== 'manager') $tools['transfer_seat'] = ['Prepare a same-trip seat transfer for confirmation using exact booking reference and new seat number', ['reference','seat']];
        return $tools;
    }

    public const MUTATIONS = ['record_expense','transfer_seat','review_expense','collect_sales','review_payment','send_notification','create_booking','register_parcel','send_sms'];

    public function schema(bool $allowActions = true): array
    {
        $definitions=[];
        foreach ($this->definitions() as $name=>[$description,$fields]) {
            if (!$allowActions && in_array($name,self::MUTATIONS,true)) continue;
            $properties=[];
            foreach ($fields as $field) {
                $integer=in_array($field,['trip_id','seat','expense_id','seller_id','recipient_id'],true);
                $optional=($field==='from' && $name!=='collect_sales')
                    || $field==='to' || ($name==='parcels' && $field==='reference')
                    || ($name==='review_expense' && $field==='note') || ($name==='trips' && $field==='trip_id')
                    || ($name==='sales_collection' && $field==='seller_id') || ($name==='collect_sales' && $field==='amount')
                    || ($name==='staff_directory' && $field==='query') || ($name==='send_sms' && $field==='recipient_id');
                $type=$integer?'integer':'string';
                $property=['type'=>$optional?[$type,'null']:$type,'description'=>match($field) {
                    'from','to'=>'ISO date YYYY-MM-DD; null uses the default date when optional.',
                    'reference'=>'Exact PNR, receipt or tracking code.',
                    'amount'=>'Positive KES amount as a decimal string.',
                    'trip_id'=>'Exact trip ID from the authorized trip results.',
                    'seller_id'=>'Exact frontdesk seller ID from authorized staff or collection results.',
                    'seat'=>'Seat number from the authorized trip layout.',
                    'dataset'=>'Which report to export.',
                    'format'=>'excel for a downloadable .xlsx file, pdf for a print-ready page the user saves as PDF.',
                    'recipient_id'=>'Exact staff admin_users ID from staff_directory results; null when audience is all_staff.',
                    'query'=>'Optional name search; null lists every active staff member.',
                    default=>$field,
                }];
                if ($field==='decision') $property['enum']=['approved','rejected'];
                if ($field==='audience' && $name==='send_sms') $property['enum']=['one','all_staff'];
                elseif ($field==='audience') $property['enum']=$this->user->superadmin?['all_staff']:['own_office'];
                if ($field==='dataset') $property['enum']=array_keys(\App\Services\TransactionRegister::DATASETS);
                if ($field==='format') $property['enum']=['excel','pdf'];
                $properties[$field]=$property;
            }
            // The Responses strict schema requires every property to be listed.
            // Optional fields use null and are removed before server validation.
            $definitions[]=['type'=>'function','name'=>$name,'description'=>$description,'strict'=>true,
                'parameters'=>['type'=>'object','properties'=>(object)$properties,'required'=>$fields,'additionalProperties'=>false]];
        }
        return $definitions;
    }

    private function rows(string $sql, array $args = []): array
    {
        $q = $this->db->prepare($sql);
        $q->execute($args);
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    private function dates(array $args): array
    {
        $today = date('Y-m-d');
        $from = $args['from'] ?? $today;
        $to = $args['to'] ?? $from;
        foreach ([$from,$to] as $day) {
            if (!is_string($day) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D',$day) || date('Y-m-d',strtotime($day)) !== $day) throw new DomainException('Choose valid dates in YYYY-MM-DD format.');
        }
        if ($from > $to || (new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->days > 366) throw new DomainException('Choose an ordered date range of at most 367 days.');
        return [$from,$to];
    }

    private function reference(mixed $value): string
    {
        if (!is_string($value) || !preg_match('/^[A-Za-z0-9-]{3,40}$/D',trim($value))) throw new DomainException('Enter an exact receipt, PNR or tracking code.');
        return strtoupper(trim($value));
    }

    private function booking(string $reference, bool $internal = false): array
    {
        [$scope,$params] = $this->user->passengerScope();
        $fields = $internal ? 'p.*,t.status,t.office_id' : 'p.id,p.passenger_name,p.receipt_number,p.pnr,p.seat_number,p.seat_label,p.payment_status,p.amount_paid,t.origin,t.destination,t.travel_date,t.status trip_status,p.boarded';
        return $this->rows("SELECT $fields FROM trip_passengers p JOIN trips t ON t.id=p.trip_id WHERE ($scope) AND (p.receipt_number=? OR p.pnr=?) LIMIT 2", [...$params,$reference,$reference]);
    }

    public function run(string $name, array $args): array
    {
        if (!isset($this->definitions()[$name])) throw new DomainException('This operation is unavailable for your account.');
        $fields = $this->definitions()[$name][1];
        if (array_diff(array_keys($args),$fields)) throw new DomainException('Unexpected tool arguments.');
        foreach ($args as $value) if (!is_scalar($value)) throw new DomainException('Invalid tool arguments.');
        $action = match($name) {
            'booking' => ['bookings'=>$this->booking($this->reference($args['reference'] ?? null))],
            'pending_bookings' => $this->pendingBookings($args),
            'export_report' => $this->exportReport($args),
            'sales','finance','route_performance','pending_expenses','staff_sales' => $this->financial($name,$args),
            'trips' => $this->trips($args),
            'manifest' => $this->manifest($args),
            'parcels' => $this->parcels($args),
            'notifications' => ['unread'=>Inbox::poll($this->db,$this->user->id,-1)['unread']],
            'pending_approvals' => $this->approvals(),
            'sales_collection' => $this->salesCollection($args),
            'recent_activity' => $this->recentActivity($args),
            'staff_overview' => ['accounts'=>$this->rows("SELECT COALESCE(o.name,'Unassigned') office,u.account_type,u.status,COUNT(*) count FROM admin_users u LEFT JOIN offices o ON o.id=u.office_id GROUP BY o.id,o.name,u.account_type,u.status ORDER BY office,u.account_type")],
            'staff_directory' => $this->staffDirectory($args),
            'record_expense','transfer_seat','review_expense','collect_sales','review_payment','send_notification','create_booking','register_parcel','send_sms' => $this->prepare($name,$args),
        };
        ActivityLog::record($this->db,$this->user->id,null,$this->user->type,'POST','/admin/ai/tool/'.$name);
        return $action;
    }

    private function exportReport(array $args): array
    {
        [$from,$to] = $this->dates($args);
        $dataset = (string) ($args['dataset'] ?? 'finances');
        if (!isset(\App\Services\TransactionRegister::DATASETS[$dataset])) throw new DomainException('Unknown report dataset.');
        $format = (string) ($args['format'] ?? 'excel');
        if (!in_array($format, ['excel','pdf'], true)) throw new DomainException('Format must be excel or pdf.');

        $query = ['dataset'=>$dataset,'from'=>$from,'to'=>$to];
        if ($this->user->type === 'frontdesk') {
            // Never the whole company — a frontdesk account can only ever
            // export their own office and their own sales, no matter what
            // they ask for.
            $query['office'] = $this->user->office;
            $query['agent'] = $this->user->id;
        }
        $path = $format === 'excel' ? '/admin/finances/export.xlsx' : '/admin/finances';
        return ['dataset'=>$dataset,'format'=>$format,'from'=>$from,'to'=>$to,'link_path'=>$path.'?'.http_build_query($query)];
    }

    private function financial(string $name,array $args): array
    {
        [$from,$to] = $this->dates($args);
        $office = $this->user->superadmin ? 0 : $this->user->office;
        $base = compact('from','to');
        if ($name === 'sales') {
            $staff = in_array($this->user->type,['frontdesk','conductor'],true) ? $this->user->id : 0;
            $report = UserSales::report($this->db,$from,$to,$staff,$staff ? 0 : $office,false,(bool)$staff);
            $countScope = $staff ? 'p.created_by=? AND p.channel=\'office\'' : ($office ? "p.channel='office' AND EXISTS (SELECT 1 FROM admin_users seller WHERE seller.id=p.created_by AND seller.office_id=?)" : '1=1');
            $countParams = $staff ? [$staff] : ($office ? [$office] : []);
            $count = $this->rows("SELECT COUNT(*) tickets_sold FROM trip_passengers p JOIN trips t ON t.id=p.trip_id WHERE $countScope AND p.payment_status='paid' AND p.created_at>=? AND p.created_at<DATE_ADD(?,INTERVAL 1 DAY)", [...$countParams,$from,$to]);
            $breakdown=[];
            if (!$staff) foreach ($report['groups'] as $group) foreach ($group as $seller) {
                if (!$seller['sales']) continue;
                $breakdown[]=['staff_name'=>$seller['name'],'office'=>$seller['office'] ?? 'Online',
                    'tickets_kes'=>$seller['tickets'],'parcels_kes'=>$seller['parcels'],
                    'other_sales_kes'=>round($seller['sales']-$seller['tickets']-$seller['parcels'],2),
                    'total_kes'=>$seller['sales']];
            }
            return $base + ($staff ? [] : ['staff_breakdown'=>array_slice($breakdown,0,100),'breakdown_truncated'=>count($breakdown)>100]) + ['scope'=>$staff ? 'Personal sales' : ($office ? 'Assigned office' : 'Company'),'currency'=>'KES','totals'=>$report['totals'],'paid_ticket_count'=>(int)$count[0]['tickets_sold']];
        }
        if ($name === 'staff_sales') {
            $report=UserSales::report($this->db,$from,$to,0,$office);
            $rows=[];
            foreach ($report['groups'] as $staffRows) foreach ($staffRows as $staff) {
                if (!isset($staff['id'])) continue;
                $rows[]=['seller_id'=>(int)$staff['id'],'staff_name'=>$staff['name'],'office'=>$staff['office'],
                    'ticket_sales_kes'=>$staff['tickets'],'parcel_sales_kes'=>$staff['parcels'],'total_sales_kes'=>$staff['sales']];
            }
            usort($rows,static fn($a,$b)=>$b['total_sales_kes']<=>$a['total_sales_kes']);
            return $base+['staff'=>array_slice($rows,0,50),'truncated'=>count($rows)>50];
        }
        if ($name === 'finance') {
            $report = OfficeFinance::report($this->db,$this->user->id,$from,$to,$office);
            $convert = static fn(array $totals) => array_map(static fn($cents)=>$cents/100,$totals);
            $offices = [];
            foreach ($report['branches'] as $branch) $offices[] = ['office'=>$branch['name'],'gross_kes'=>$branch['totals']['gross']/100,'net_kes'=>$branch['totals']['net']/100];
            usort($offices,static fn($a,$b)=>$b['gross_kes']<=>$a['gross_kes']);
            return $base + ['currency'=>'KES','totals'=>$convert($report['totals']),'offices'=>array_slice($offices,0,25)];
        }
        if ($name === 'pending_expenses') return $base + [
            'totals'=>$this->rows("SELECT o.name office,COUNT(*) pending_count,SUM(e.amount) amount_kes FROM expenses e JOIN offices o ON o.id=e.office_id WHERE e.approval_status='pending' AND e.expense_date BETWEEN ? AND ? AND (?=0 OR e.office_id=?) GROUP BY o.id,o.name",[$from,$to,$office,$office]),
            'expenses'=>$this->rows("SELECT e.id,e.recorded_by seller_id,o.name office,e.expense_date,e.category,e.amount amount_kes FROM expenses e JOIN offices o ON o.id=e.office_id WHERE e.approval_status='pending' AND e.expense_date BETWEEN ? AND ? AND (?=0 OR e.office_id=?) ORDER BY e.expense_date,e.id LIMIT 50",[$from,$to,$office,$office])
        ];
        $tickets = \App\Services\RecordCleanup::TICKETS;
        return $base + ['routes'=>$this->rows("SELECT t.origin,t.destination,COUNT(*) tickets,SUM(p.amount_paid) revenue_kes FROM $tickets p JOIN trips t ON t.id=p.trip_id LEFT JOIN admin_users u ON u.id=p.created_by WHERE p.payment_status!='failed' AND p.amount_paid>0 AND p.created_at>=? AND p.created_at<DATE_ADD(?,INTERVAL 1 DAY) AND (?=0 OR COALESCE(u.office_id,t.office_id)=?) GROUP BY t.origin,t.destination ORDER BY revenue_kes DESC LIMIT 25",[$from,$to,$office,$office])];
    }

    private function salesCollection(array $args): array
    {
        $day=$args['from'] ?? ExpenseLedger::today();
        if (!is_string($day) || !ExpenseLedger::validDay($day)) throw new DomainException('Choose a valid collection date today or earlier.');
        $office=$this->user->superadmin?0:$this->user->office;
        $seller=isset($args['seller_id'])?filter_var($args['seller_id'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]):0;
        if ($seller===false) throw new DomainException('Choose a valid frontdesk account.');
        if ($this->user->type==='frontdesk') {
            if ($seller && $seller!==$this->user->id) throw new DomainException('You can only view your own handover.');
            $seller=$this->user->id;
        }
        if ($seller && !$this->rows("SELECT id FROM admin_users WHERE id=? AND account_type='frontdesk' AND (?=0 OR office_id=?)",[$seller,$office,$office])) {
            throw new DomainException('Frontdesk account unavailable in your authorized office.');
        }
        $report=ExpenseLedger::collectionData($this->db,$office,$seller,$day);
        $confirmations=array_column($report['salesConfirmations'],null,'staff_id');
        $rows=[];
        foreach ($report['dailyStaffSales'] as $sale) {
            $id=(int)$sale['staff_id'];
            $confirmation=$confirmations[$id] ?? null;
            $costs=$report['ledger']['desk'][$sale['office_id']][$id] ?? [];
            $amounts=ExpenseLedger::collectionAmounts($sale,$confirmation,$costs);
            if (!$amounts['closed'] && !$sale['grand_total'] && !$costs) continue;
            $rows[]=[
                'seller_id'=>$id,'staff_name'=>$sale['name'],'office'=>$sale['office_name'],
                'tickets_kes'=>$amounts['tickets'],'parcels_kes'=>$amounts['parcels'],
                'gross_kes'=>$amounts['gross'],'approved_expenses_kes'=>$amounts['deduction'],
                'pending_expenses_kes'=>($costs['pending'] ?? 0)/100,'net_kes'=>$amounts['net'],
                'status'=>$amounts['status'],'collected_at'=>$confirmation['collected_at'] ?? null,
            ];
        }
        $collected=array_filter($rows,static fn($row)=>$row['status']==='collected');
        $collectible=array_filter($rows,static fn($row)=>in_array($row['status'],['confirmed','unconfirmed'],true));
        return ['sale_date'=>$day,'currency'=>'KES','seller_count'=>count($rows),
            'collected_count'=>count($collected),'collected_kes'=>array_sum(array_column($collected,'net_kes')),
            'ready_for_collection_count'=>count($collectible),'ready_for_collection_kes'=>array_sum(array_column($collectible,'net_kes')),
            'pending_expense_reviews_count'=>count(array_filter($rows,static fn($row)=>$row['status']==='review_expenses')),
            'rows'=>array_slice($rows,0,100),'truncated'=>count($rows)>100];
    }

    private function trips(array $args): array
    {
        [$from,$to] = $this->dates($args);
        [$scope,$params] = $this->user->tripScope();
        if (isset($args['trip_id'])) {
            $id=filter_var($args['trip_id'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if (!$id) throw new DomainException('Provide a valid trip ID.');
            $scope.=' AND t.id=?';
            $params[]=$id;
            if (!isset($args['from']) && !isset($args['to'])) {
                $date=$this->rows("SELECT t.travel_date FROM trips t WHERE $scope",$params);
                if (!$date) throw new DomainException('Trip unavailable for your account.');
                $from=$to=$date[0]['travel_date'];
            }
        }
        $rows = $this->rows("SELECT t.id,t.origin,t.destination,t.travel_date,t.departure_time,t.status,t.locked_seats,b.total_seats,b.seat_layout,
            GROUP_CONCAT(DISTINCT p.seat_number) occupied,
            COUNT(p.id) passengers,COALESCE(SUM(p.boarded=1),0) boarded
            FROM trips t JOIN buses b ON b.id=t.bus_id
            LEFT JOIN trip_passengers p ON p.trip_id=t.id AND p.payment_status!='failed'
            WHERE ($scope) AND t.travel_date BETWEEN ? AND ?
            GROUP BY t.id,b.id ORDER BY t.travel_date,t.departure_time,t.id LIMIT 101",[...$params,$from,$to]);
        $truncated = count($rows)>100;
        $rows = array_slice($rows,0,100);
        foreach ($rows as &$row) {
            $layout = BusLayout::decode($row['seat_layout'],(int)$row['total_seats']);
            $valid = array_column(array_filter($layout['seats'],static fn($seat)=>empty($seat['staff'])),'number');
            $open = array_diff($valid,explode(',',(string)$row['occupied']),explode(',',(string)$row['locked_seats']));
            $row['available_seats'] = $row['status']==='scheduled' ? count($open) : 0;
            $row['available_seat_numbers'] = $row['status']==='scheduled' ? implode(', ', $open) : '';
            $labels=BusLayout::labels($layout);
            $row['available_seat_labels']=$row['status']==='scheduled'?implode(', ',array_map(static fn($seat)=>$labels[$seat] ?? (string)$seat,$open)):'';
            $row['occupancy_percent'] = count($valid) ? round(100*count(array_intersect($valid,explode(',',(string)$row['occupied'])))/count($valid),1) : 0;
            unset($row['occupied'],$row['seat_layout'],$row['locked_seats']);
        }
        unset($row);
        return compact('from','to','rows','truncated') + ['passengers_in_list'=>array_sum(array_column($rows,'passengers')),'available_seats_in_list'=>array_sum(array_column($rows,'available_seats')),'scheduled_in_list'=>count(array_filter($rows,static fn($r)=>$r['status']==='scheduled'))];
    }

    private function manifest(array $args): array
    {
        $id = filter_var($args['trip_id'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if (!$id) throw new DomainException('Provide a valid trip ID.');
        [$scope,$params] = $this->user->tripScope();
        $trip = $this->rows("SELECT t.id,t.origin,t.destination,t.travel_date,t.status FROM trips t WHERE ($scope) AND t.id=?",[...$params,$id]);
        if (!$trip) throw new DomainException('Trip unavailable for your account.');
        [$passengerScope,$passengerParams] = $this->user->passengerScope();
        [$parcelScope,$parcelParams] = $this->user->parcelScope();
        return ['trip'=>$trip[0], 'passengers'=>$this->rows("SELECT p.receipt_number,p.passenger_name,p.seat_label,p.seat_number,p.payment_status,p.boarded FROM trip_passengers p JOIN trips t ON t.id=p.trip_id WHERE ($passengerScope) AND t.id=? AND p.payment_status!='failed' ORDER BY p.seat_number LIMIT 100",[...$passengerParams,$id]), 'parcels'=>$this->rows("SELECT p.parcel_code,p.status,p.origin,p.destination FROM parcels p LEFT JOIN trips t ON t.id=p.trip_id WHERE ($parcelScope) AND p.trip_id=? LIMIT 100",[...$parcelParams,$id])];
    }

    private function parcels(array $args): array
    {
        [$scope,$params] = $this->user->parcelScope();
        if (isset($args['reference'])) {
            $ref = $this->reference($args['reference']);
            return ['parcels'=>$this->rows("SELECT p.parcel_code,p.status,p.origin,p.destination,p.created_at,p.payment_status FROM parcels p LEFT JOIN trips t ON t.id=p.trip_id WHERE ($scope) AND (p.parcel_code=? OR p.receipt_number=?) LIMIT 10",[...$params,$ref,$ref])];
        }
        return ['status_counts'=>$this->rows("SELECT p.status,COUNT(*) count,SUM(CASE WHEN p.status='in_transit' AND p.created_at < NOW()-INTERVAL 2 DAY THEN 1 ELSE 0 END) in_transit_over_two_days FROM parcels p LEFT JOIN trips t ON t.id=p.trip_id WHERE ($scope) GROUP BY p.status",$params)];
    }

    private function recentActivity(array $args): array
    {
        [$from,$to]=$this->dates($args);
        return ['from'=>$from,'to'=>$to,'activity'=>$this->rows("SELECT DATE(created_at) activity_date,account_type,method,COUNT(*) requests FROM activity_logs WHERE created_at>=? AND created_at<DATE_ADD(?,INTERVAL 1 DAY) GROUP BY DATE(created_at),account_type,method ORDER BY activity_date DESC LIMIT 100",[$from,$to])];
    }

    private function staffDirectory(array $args): array
    {
        $query = trim((string) ($args['query'] ?? ''));
        if ($query !== '' && !preg_match('/^[\p{L}\p{N} .\'-]{1,100}$/u', $query)) throw new DomainException('Enter a valid name search.');
        $sql = "SELECT u.id,u.name,u.account_type,COALESCE(o.name,'Unassigned') office,u.phone
                FROM admin_users u LEFT JOIN offices o ON o.id=u.office_id
                WHERE u.status='active'".($query !== '' ? ' AND u.name LIKE ?' : '')."
                ORDER BY u.name LIMIT 100";
        $staff = $this->rows($sql, $query !== '' ? ['%'.$query.'%'] : []);
        return ['staff' => $staff, 'count' => count($staff)];
    }

    private function pendingBookings(array $args): array
    {
        [$scope,$params]=$this->user->passengerScope();
        if (isset($args['from']) || isset($args['to'])) {
            [$from,$to]=$this->dates($args);
            $scope.=" AND p.created_at>=? AND p.created_at<DATE_ADD(?,INTERVAL 1 DAY)";
            array_push($params,$from,$to);
        }
        $where="($scope) AND p.payment_status='pending'";
        return [
            'totals'=>$this->rows("SELECT COUNT(*) pending_count,COALESCE(SUM(GREATEST(p.amount-p.amount_paid,0)),0) outstanding_kes FROM trip_passengers p JOIN trips t ON t.id=p.trip_id WHERE $where",$params)[0],
            'bookings'=>$this->rows("SELECT p.receipt_number,p.seat_label,p.amount,p.amount_paid,t.origin,t.destination,t.travel_date FROM trip_passengers p JOIN trips t ON t.id=p.trip_id WHERE $where ORDER BY t.travel_date,p.id LIMIT 50",$params)
        ];
    }

    private function approvals(): array
    {
        [$scope,$params] = $this->user->tripScope();
        return [
            'pending'=>$this->rows("SELECT t.id trip_id,t.origin,t.destination,COUNT(*) passengers,COUNT(DISTINCT p.group_token) booking_groups,SUM(p.amount) expected_kes FROM trip_passengers p JOIN trips t ON t.id=p.trip_id WHERE ($scope) AND p.channel='online' AND p.payment_method='manual' AND p.payment_status='pending' GROUP BY t.id,t.origin,t.destination",$params),
            'other_pending'=>$this->rows("SELECT p.payment_method,COUNT(*) passengers,COUNT(DISTINCT p.group_token) booking_groups,SUM(p.amount) expected_kes FROM trip_passengers p JOIN trips t ON t.id=p.trip_id WHERE ($scope) AND p.channel='online' AND p.payment_method!='manual' AND p.payment_status='pending' GROUP BY p.payment_method",$params),
            'groups'=>$this->rows("SELECT MIN(p.receipt_number) receipt_reference,t.origin,t.destination,COUNT(*) passengers,SUM(p.amount) expected_kes FROM trip_passengers p JOIN trips t ON t.id=p.trip_id WHERE ($scope) AND p.channel='online' AND p.payment_method='manual' AND p.payment_status='pending' AND p.group_token IS NOT NULL GROUP BY t.id,t.origin,t.destination,p.group_token LIMIT 50",$params)
        ];
    }

    private function prepare(string $name,array $args): array
    {
        $form=null;
        if ($name === 'register_parcel') {
            $tripId=filter_var($args['trip_id'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if (!$tripId) throw new DomainException('Provide a valid trip ID.');
            [$scope,$params]=$this->user->tripScope();
            $trips=$this->rows("SELECT t.id,t.route_id,t.office_id,t.arrival_office_id,t.bus_id,t.travel_date,t.origin,t.destination FROM trips t JOIN routes r ON r.id=t.route_id AND r.is_active=1 WHERE ($scope) AND t.id=? AND t.status='scheduled' AND t.travel_date>=CURRENT_DATE AND t.office_id=r.office_id AND t.arrival_office_id=r.arrival_office_id",[...$params,$tripId]);
            if (count($trips)!==1) throw new DomainException('Scheduled parcel trip is unavailable.');
            $trip=$trips[0];
            $args=['expected'=>['trip_id'=>$tripId,'route_id'=>(int)$trip['route_id'],'office_id'=>(int)$trip['office_id'],
                'arrival_office_id'=>(int)$trip['arrival_office_id'],'bus_id'=>(int)$trip['bus_id'],'travel_date'=>$trip['travel_date'],'origin'=>$trip['origin'],'destination'=>$trip['destination']]];
            $summary='Register a parcel on '.$trip['origin'].' to '.$trip['destination'].' on '.$trip['travel_date'].'.';
            $form=[
                ['name'=>'sender_name','label'=>'Sender name','type'=>'text','max'=>150],
                ['name'=>'sender_phone','label'=>'Sender mobile','type'=>'tel','max'=>20],
                ['name'=>'recipient_name','label'=>'Recipient name','type'=>'text','max'=>150],
                ['name'=>'recipient_phone','label'=>'Recipient mobile','type'=>'tel','max'=>20],
                ['name'=>'item_name','label'=>'Item name','type'=>'text','max'=>191],
                ['name'=>'packaging_type','label'=>'Packaging type','type'=>'text','max'=>100],
                ['name'=>'cost','label'=>'Sending cost (KES)','type'=>'number','max'=>12],
                ['name'=>'amount_paid','label'=>'Cash received (KES)','type'=>'number','value'=>'0','max'=>12],
            ];
        } elseif ($name === 'create_booking') {
            $tripId=filter_var($args['trip_id'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            $seat=filter_var($args['seat'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>255]]);
            if (!$tripId || !$seat) throw new DomainException('Provide a valid trip ID and seat number.');
            [$scope,$params]=$this->user->tripScope();
            $trips=$this->rows("SELECT t.*,b.total_seats,b.seat_layout FROM trips t JOIN buses b ON b.id=t.bus_id WHERE ($scope) AND t.id=? AND t.status='scheduled' AND t.visibility!='online' AND t.travel_date>=CURRENT_DATE",[...$params,$tripId]);
            if (count($trips)!==1) throw new DomainException('Trip is unavailable for office booking.');
            $trip=$trips[0];
            $labels=BusLayout::labels(BusLayout::decode($trip['seat_layout'],(int)$trip['total_seats']));
            if (!isset($labels[$seat]) || in_array((string)$seat,explode(',',(string)$trip['locked_seats']),true) ||
                $this->rows("SELECT id FROM trip_passengers WHERE trip_id=? AND seat_number=? AND payment_status!='failed'",[$tripId,$seat])) throw new DomainException('That seat is unavailable.');
            $segment=RouteStops::segment($trip,RouteStops::list($this->db,(int)$trip['route_id']),'direct','direct');
            $args=['trip_id'=>$tripId,'seat'=>$seat,'expected'=>['office_id'=>(int)$trip['office_id'],'bus_id'=>(int)$trip['bus_id'],'travel_date'=>$trip['travel_date'],'fare'=>(float)$segment['price'],'route_id'=>(int)$trip['route_id'],'arrival_office_id'=>(int)$trip['arrival_office_id'],'origin'=>$trip['origin'],'destination'=>$trip['destination']]];
            $summary='Book seat '.$labels[$seat].' on '.$trip['origin'].' to '.$trip['destination'].' on '.$trip['travel_date'].', fare KES '.number_format($segment['price'],2).'.';
            $form=[
                ['name'=>'passenger_name','label'=>'Passenger name','type'=>'text','max'=>150],
                ['name'=>'phone','label'=>'Passenger mobile number','type'=>'tel','max'=>20],
                ['name'=>'id_number','label'=>'Passenger ID number','type'=>'text','max'=>30],
                ['name'=>'gender','label'=>'Gender','type'=>'select','options'=>[''=>'Not specified','male'=>'Male','female'=>'Female'],'optional'=>true],
                ['name'=>'payment','label'=>'Payment','type'=>'select','options'=>['cash'=>'Cash received','reserve'=>'Reserve without payment']],
                ['name'=>'amount_paid','label'=>'Cash received (KES)','type'=>'number','max'=>12],
            ];
        } elseif ($name === 'record_expense') {
            foreach (['category'=>100,'description'=>255] as $field=>$max) if (!is_string($args[$field] ?? null) || !trim($args[$field]) || mb_strlen($args[$field])>$max) throw new DomainException('Enter a valid expense category and description.');
            if (!is_string($args['amount'] ?? null) || !preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D',$args['amount']) || (float)$args['amount']<=0) throw new DomainException('Enter a positive KES amount.');
            $args['day']=ExpenseLedger::today();
            $summary = 'Record expense: '.trim($args['category']).' — '.trim($args['description']).', KES '.$args['amount'].' on '.$args['day'];
        } elseif ($name === 'send_notification') {
            $audience=$args['audience'] ?? '';
            $message=$args['message'] ?? '';
            if (!is_string($message) || !trim($message) || mb_strlen($message)>500) throw new DomainException('Enter a notification of up to 500 characters.');
            if (($audience==='all_staff' && !$this->user->superadmin) || ($audience==='own_office' && !$this->user->office) || !in_array($audience,['own_office','all_staff'],true)) throw new DomainException('Notification audience is unavailable.');
            $args=['audience'=>$audience,'message'=>trim($message)];
            $summary='Send internal notification to '.($audience==='all_staff'?'all active staff':'your assigned office').' — '.$args['message'];
        } elseif ($name === 'review_payment') {
            $reference=$this->reference($args['reference'] ?? null);
            $decision=$args['decision'] ?? '';
            if (!in_array($decision,['approved','rejected'],true)) throw new DomainException('Choose approval or rejection.');
            [$scope,$params]=$this->user->tripScope();
            $groups=$this->rows("SELECT p.group_token FROM trip_passengers p JOIN trips t ON t.id=p.trip_id WHERE ($scope) AND p.receipt_number=? AND p.channel='online' AND p.payment_method='manual' AND p.payment_status='pending'",[...$params,$reference]);
            if (count($groups)!==1 || !$groups[0]['group_token']) throw new DomainException('Pending payment is unavailable.');
            $token=$groups[0]['group_token'];
            $group=$this->rows("SELECT p.id,p.trip_id,p.amount,p.payment_method,t.office_id FROM trip_passengers p JOIN trips t ON t.id=p.trip_id WHERE p.group_token=? AND p.channel='online' AND p.payment_status='pending'",[$token]);
            foreach ($group as $passenger) {
                if ($passenger['payment_method']!=='manual' || (!$this->user->superadmin && (int)$passenger['office_id']!==$this->user->office)) throw new DomainException('Payment group is unavailable.');
            }
            $amount=array_sum(array_column($group,'amount'));
            $args=['token'=>$token,'decision'=>$decision,'snapshot'=>OnlineApproval::snapshot($group)];
            $summary=($decision==='approved'?'Approve':'Reject').' manual payment for receipt '.$reference.' ('.count($group).' passenger(s), KES '.number_format($amount,2).'). Confirm only after verifying the actual payment record.';
        } elseif ($name === 'review_expense') {
            $id = filter_var($args['expense_id'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            $decision = $args['decision'] ?? '';
            $note = $args['note'] ?? '';
            if (!$id || !in_array($decision,['approved','rejected'],true) || !is_string($note) || mb_strlen($note)>255 || ($decision==='rejected' && !trim($note))) throw new DomainException('Choose a valid expense and decision, including a reason for rejection.');
            $office = $this->user->superadmin ? 0 : $this->user->office;
            $rows = $this->rows("SELECT id,expense_date,category,amount FROM expenses WHERE id=? AND approval_status='pending' AND (?=0 OR office_id=?)",[$id,$office,$office]);
            if (!$rows) throw new DomainException('Expense unavailable for review.');
            $row = $rows[0];
            $args = ['expense_id'=>(int)$id,'day'=>$row['expense_date'],'decision'=>$decision,'note'=>$note];
            $summary = ($decision==='approved'?'Approve':'Reject').' expense #'.$id.' ('.$row['category'].', KES '.$row['amount'].', '.$row['expense_date'].')'.($note!==''?' — '.$note:'');
        } elseif ($name === 'collect_sales') {
            $seller=filter_var($args['seller_id'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            $day=$args['from'] ?? '';
            if (!$seller || !is_string($day) || !ExpenseLedger::validDay($day)) throw new DomainException('Provide the seller ID and valid sale date.');
            $office=$this->user->superadmin?0:$this->user->office;
            $rows=$this->rows("SELECT id,office_id FROM admin_users WHERE id=? AND account_type='frontdesk' AND status='active' AND office_id IS NOT NULL AND (?=0 OR office_id=?)",[$seller,$office,$office]);
            if (!$rows) throw new DomainException('Seller unavailable for collection.');
            $report=$this->salesCollection(['from'=>$day,'seller_id'=>$seller]);
            $sale=$report['rows'][0] ?? null;
            if (!$sale || !in_array($sale['status'],['confirmed','unconfirmed'],true)) {
                throw new DomainException(match($sale['status'] ?? 'no_sales') {
                    'collected'=>'Funds have already been collected for this day.',
                    'review_expenses'=>'Review pending expenses before collecting funds.',
                    'expenses_exceed_sales'=>'Approved expenses exceed sales. Review the ledger.',
                    default=>'There are no eligible sales for that seller and date.',
                });
            }
            $expected=(int)round($sale['net_kes']*100);
            if (isset($args['amount'])) {
                $amount=$args['amount'];
                if (!is_string($amount) || !preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D',$amount) || (int)round((float)$amount*100)!==$expected) {
                    throw new DomainException('The amount does not match the verified net balance of KES '.number_format($expected/100,2).'. Check the actual funds received.');
                }
            }
            $args=['seller_id'=>(int)$seller,'day'=>$day,'cents'=>$expected];
            $summary='Collect KES '.number_format($expected/100,2).' from '.$sale['staff_name'].' (#'.$seller.') at '.$sale['office'].' for '.$day.'. Gross KES '.number_format($sale['gross_kes'],2).', approved expenses KES '.number_format($sale['approved_expenses_kes'],2).'. Confirm only after verifying the actual funds received.';
        } elseif ($name === 'send_sms') {
            $audience = $args['audience'] ?? '';
            $message = trim((string) ($args['message'] ?? ''));
            if (!$message || mb_strlen($message) > 300) throw new DomainException('Enter an SMS message of up to 300 characters.');
            if (!in_array($audience, ['one', 'all_staff'], true)) throw new DomainException('Choose one or all_staff.');
            if ($audience === 'one') {
                $id = filter_var($args['recipient_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if (!$id) throw new DomainException('Choose a recipient from staff_directory.');
                $rows = $this->rows("SELECT id,name,phone FROM admin_users WHERE id=? AND status='active'", [$id]);
                if (!$rows || !$rows[0]['phone']) throw new DomainException('That staff member has no phone number on file.');
                $args = ['audience' => 'one', 'recipient_id' => $id, 'name' => $rows[0]['name'], 'phone' => $rows[0]['phone'], 'message' => $message];
                $summary = 'Send SMS to ' . $rows[0]['name'] . ' (' . $rows[0]['phone'] . '): ' . $message;
            } else {
                $count = $this->rows("SELECT COUNT(*) n FROM admin_users WHERE status='active' AND phone IS NOT NULL AND phone != ''")[0]['n'];
                $args = ['audience' => 'all_staff', 'message' => $message];
                $summary = 'Send SMS to all ' . $count . ' active staff with a phone on file: ' . $message;
            }
        } else {
            $booking = $this->booking($this->reference($args['reference'] ?? null),true);
            $seat = filter_var($args['seat'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>255]]);
            if (count($booking)!==1 || !$seat || (!$this->user->superadmin && (int)$booking[0]['office_id']!==$this->user->office) || !SeatTransfer::allowed(['admin_id'=>$this->user->id,'admin_account_type'=>$this->user->type],$booking[0],$booking[0])) throw new DomainException('Booking or seat transfer is unavailable.');
            $args = ['reference'=>$booking[0]['receipt_number'],'seat'=>$seat,'previous_seat'=>(int)$booking[0]['seat_number'],'passenger_id'=>(int)$booking[0]['id']];
            $summary = 'Transfer ticket '.$args['reference'].' from seat '.$args['previous_seat'].' to seat '.$seat;
        }
        return ['confirmation_required'=>true,'summary'=>$summary,'action'=>$name,'arguments'=>$args,'form'=>$form];
    }

    public function confirm(array $pending,array $form=[]): array
    {
        $name = $pending['action'];
        $args = $pending['arguments'];
        if (!isset($this->definitions()[$name])) throw new DomainException('Action is no longer available.');
        if ($name === 'register_parcel') {
            if (!$this->user->superadmin && $args['expected']['office_id']!==$this->user->office) throw new DomainException('Parcel office is unavailable.');
            $result=ParcelRegistration::fromTrip($this->db,$this->user->id,$args['expected'],$form);
            $item=$result['item'];
            ActivityLog::record($this->db,$this->user->id,null,$this->user->type,'POST','/admin/ai/confirm/'.$name,'Completed');
            return ['success'=>true,'message'=>'Parcel saved. Tracking code '.$item['code'].', receipt '.$item['receipt'].', payment '.$item['payment_status'].($result['notified']?'.':' (SMS delivery needs review).'),
                'link'=>'/admin/receipt/parcel/'.$item['id']];
        }
        if ($name === 'create_booking') {
            foreach (['passenger_name'=>150,'phone'=>20,'id_number'=>30] as $field=>$max) {
                if (!is_string($form[$field] ?? null) || !trim($form[$field]) || mb_strlen($form[$field])>$max) throw new DomainException('Complete the passenger details.');
            }
            $gender=$form['gender'] ?? '';
            $payment=$form['payment'] ?? '';
            $amount=$form['amount_paid'] ?? '';
            if (!preg_match('/^254[17][0-9]{8}$/D',Sms::normalizePhone($form['phone'])) || !in_array($gender,['','male','female'],true) ||
                !in_array($payment,['cash','reserve'],true) || !is_string($amount) || !preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D',$amount) ||
                ($payment==='cash' && ((float)$amount<=0 || (float)$amount>$args['expected']['fare']))) throw new DomainException('Check the phone, payment and passenger information.');
            if (!$this->user->superadmin && $args['expected']['office_id']!==$this->user->office) throw new DomainException('Booking office is unavailable.');
            $request=new Request();
            $request->query=[];
            $request->body=[
                'seat_number'=>[$args['seat']],'passenger_name'=>[trim($form['passenger_name'])],
                'phone'=>[$form['phone']],'id_number'=>[trim($form['id_number'])],'gender'=>[$gender],
                'pickup_key'=>'direct','dropoff_key'=>'direct','payment_method'=>'cash',
                'action'=>$payment==='reserve'?'reserve':'pay','amount_paid'=>$payment==='reserve'?'0':$amount,
            ];
            $result=OfficeBooking::create($this->db,$request,$args['trip_id'],['admin_id'=>$this->user->id,
                'admin_account_type'=>$this->user->type,'admin_office_id'=>$this->user->office],$args['expected']);
            if (!$result['saved']) throw new DomainException('The seat became unavailable. Review the trip and try again.');
            ActivityLog::record($this->db,$this->user->id,null,$this->user->type,'POST','/admin/ai/confirm/'.$name,'Completed');
            return ['success'=>true,'message'=>'Booking saved. Receipt '.$result['rows'][0]['receipt'].', seat '.$result['rows'][0]['seat'].', payment '.$result['payment_status'].($result['sms_failed']?' (SMS delivery needs review).':'.'),
                'link'=>'/admin/bookings/ticket/'.$result['rows'][0]['id']];
        }
        if ($name === 'record_expense') {
            if (($args['day'] ?? '')!==ExpenseLedger::today()) throw new DomainException('The expense date has changed. Request a new confirmation.');
            ExpenseLedger::record($this->db,$this->user->id,$args);
        }
        elseif ($name === 'send_notification') {
            if ($args['audience']==='all_staff') {
                $count=StaffBroadcast::notify($this->db,$this->user->id,$args['message']);
                ActivityLog::record($this->db,$this->user->id,null,$this->user->type,'POST','/admin/ai/confirm/'.$name,'Completed');
                return ['success'=>true,'message'=>'Notification delivered to '.$count.' active staff inboxes.'];
            }
            Inbox::post($this->db,$this->user->id,$this->user->office,'message',$args['message']);
        }
        elseif ($name === 'review_payment') {
            if (!OnlineApproval::decide($this->db,$this->user->id,$args['token'],$args['decision']==='approved',
                $this->user->superadmin ? null : $this->user->office,$args['snapshot'])) throw new DomainException('Payment is no longer pending.');
            ActivityLog::record($this->db,$this->user->id,null,$this->user->type,'POST','/admin/ai/confirm/'.$name,'Completed');
            return ['success'=>true,'message'=>'Manual online payment '.$args['decision'].' successfully.'];
        }
        elseif ($name === 'review_expense') ExpenseLedger::review($this->db,$this->user->id,$args['expense_id'],$args['day'],$args['decision'],$args['note']);
        elseif ($name === 'collect_sales') ExpenseLedger::collect($this->db,$this->user->id,$args['seller_id'],$args['day'],$args['cents']);
        elseif ($name === 'send_sms') {
            if (!Sms::isConfigured()) throw new DomainException('SMS gateway is not configured.');
            if ($args['audience'] === 'one') {
                $rows = $this->rows("SELECT phone FROM admin_users WHERE id=? AND status='active'", [$args['recipient_id']]);
                if (!$rows || !$rows[0]['phone']) throw new DomainException('Recipient is no longer available.');
                $sent = Sms::send($rows[0]['phone'], $args['message']);
                ActivityLog::record($this->db,$this->user->id,null,$this->user->type,'POST','/admin/ai/confirm/'.$name,'Completed');
                return ['success'=>true,'message'=>$sent ? 'SMS sent to '.$args['name'].'.' : 'SMS to '.$args['name'].' failed to send — check the gateway.'];
            }
            $recipients = $this->rows("SELECT phone FROM admin_users WHERE status='active' AND phone IS NOT NULL AND phone != ''");
            $sentCount = 0;
            foreach ($recipients as $recipient) if (Sms::send($recipient['phone'], $args['message'])) $sentCount++;
            ActivityLog::record($this->db,$this->user->id,null,$this->user->type,'POST','/admin/ai/confirm/'.$name,'Completed');
            return ['success'=>true,'message'=>'SMS sent to '.$sentCount.' of '.count($recipients).' active staff.'];
        }
        elseif ($name === 'transfer_seat') {
            $booking = $this->booking($this->reference($args['reference']),true);
            if (count($booking)!==1 || (int)$booking[0]['id']!==$args['passenger_id'] || (int)$booking[0]['seat_number']!==$args['previous_seat']) throw new DomainException('Booking changed. Request a new confirmation.');
            SeatTransfer::transfer($this->db,['admin_id'=>$this->user->id,'admin_account_type'=>$this->user->type],(int)$booking[0]['id'],$booking[0]['passenger_name'],$args['seat'],$args['previous_seat'],$this->user->superadmin ? null : $this->user->office);
        } else throw new DomainException('Unknown action.');
        ActivityLog::record($this->db,$this->user->id,null,$this->user->type,'POST','/admin/ai/confirm/'.$name,'Completed');
        return ['success'=>true,'message'=>'Completed: '.$pending['summary']];
    }
}
