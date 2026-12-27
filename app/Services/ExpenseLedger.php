<?php
namespace App\Services;

use DomainException;
use PDO;

final class ExpenseLedger
{
    public static function today(): string
    {
        return (new \DateTimeImmutable('now',new \DateTimeZone('Africa/Nairobi')))->format('Y-m-d');
    }

    public static function validDay(string $day): bool
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/D',$day) && $day<=self::today()
            && checkdate((int)substr($day,5,2),(int)substr($day,8),(int)substr($day,0,4));
    }

    // True once ANY frontdesk's cash has been collected for this calendar
    // day, anywhere — at that point the whole day's till is considered
    // closed, so no frontdesk account should take new money for a trip
    // travelling that same day. Future-dated (overnight/advance) bookings
    // are unaffected; this only ever looks at $day itself.
    public static function dayLocked(PDO $db, string $day): bool
    {
        $q = $db->prepare("SELECT 1 FROM frontdesk_sales_confirmations WHERE sale_date = :day AND status = 'collected' LIMIT 1");
        $q->execute(['day' => $day]);
        return (bool) $q->fetchColumn();
    }

    public static function office(PDO $db,int $user): ?array
    {
        $query = $db->prepare("SELECT o.id,o.name,o.main_location,u.account_type FROM admin_users u
            JOIN offices o ON o.id=u.office_id WHERE u.id=? AND u.status='active'");
        $query->execute([$user]);
        return $query->fetch() ?: null;
    }

    public static function record(PDO $db, int $user, array $data): void
    {
        $category = trim((string)($data['category'] ?? ''));
        $description = trim((string)($data['description'] ?? ''));
        $amount = trim((string)($data['amount'] ?? ''));
        if (!$category || mb_strlen($category)>100) throw new DomainException('Enter a category of up to 100 characters.');
        if (!$description || mb_strlen($description)>255) throw new DomainException('Describe the expense in up to 255 characters.');
        if (!preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D',$amount) || (float)$amount<=0) {
            throw new DomainException('Enter a positive KES amount with up to two decimal places.');
        }
        $day = self::today();
        $db->beginTransaction();
        try {
            $office = self::lockDesk($db,$user,$day);
            $insert = $db->prepare("INSERT INTO expenses(office_id,category,description,amount,expense_date,recorded_by,desk_expense)
                VALUES(?,?,?,?,?,?,1)");
            $insert->execute([$office,$category,$description,$amount,$day,$user]);
            $db->commit();
        } catch (\Throwable $error) {
            $db->rollBack();
            throw $error;
        }
    }

    // Serialize new entries and final collection for a seller.
    private static function lockDesk(PDO $db,int $seller,string $day): int
    {
        $desk = $db->prepare("SELECT office_id FROM admin_users WHERE id=? AND account_type='frontdesk' AND status='active' FOR UPDATE");
        $desk->execute([$seller]);
        $office = (int)$desk->fetchColumn();
        if (!$office) throw new DomainException('An active front desk account with an assigned office is required.');
        $check = $db->prepare("SELECT status FROM frontdesk_sales_confirmations WHERE staff_id=? AND sale_date=? FOR UPDATE");
        $check->execute([$seller,$day]);
        if ($check->fetchColumn()==='collected') throw new DomainException('Funds have already been collected for this day.');
        return $office;
    }

    public static function reviewerScope(PDO $db,int $actor): int
    {
        $q = $db->prepare("SELECT role,account_type,office_id FROM admin_users WHERE id=? AND status='active'");
        $q->execute([$actor]);
        $user = $q->fetch();
        if ($user && $user['role']==='superadmin') return 0;
        if (!$user || !in_array($user['account_type'],['admin','manager'],true) || !$user['office_id']) {
            throw new DomainException('An office manager or administrator is required.');
        }
        return (int)$user['office_id'];
    }

    public static function review(PDO $db,int $actor,int $id,string $day,string $decision,string $note): void
    {
        $scope = self::reviewerScope($db,$actor);
        $note = trim($note);
        if (!in_array($decision,['approved','rejected'],true) || mb_strlen($note)>255 || ($decision==='rejected' && !$note)) {
            throw new DomainException('Choose a decision and include a reason for rejection.');
        }
        $q = $db->prepare("UPDATE expenses SET approval_status=?,reviewed_by=?,reviewed_at=NOW(),review_note=?
            WHERE id=? AND expense_date=? AND approval_status='pending' AND (?=0 OR office_id=?)");
        $q->execute([$decision,$actor,$note ?: null,$id,$day,$scope,$scope]);
        if (!$q->rowCount()) throw new DomainException('This expense is unavailable or has already been reviewed.');
    }

    public static function collect(PDO $db,int $actor,int $seller,string $day,int $expectedCents): void
    {
        $db->beginTransaction();
        try {
            $office = self::lockDesk($db,$seller,$day);
            $scope = self::reviewerScope($db,$actor);
            if ($scope && $scope!==$office) throw new DomainException('This seller is outside your office.');
            $q = $db->prepare("SELECT amount,approval_status FROM expenses WHERE recorded_by=? AND office_id=?
                AND expense_date=? AND desk_expense=1 FOR UPDATE");
            $q->execute([$seller,$office,$day]);
            $cost = 0;
            foreach ($q as $row) {
                if ($row['approval_status']==='pending') throw new DomainException('Review all pending expenses before collecting funds.');
                if ($row['approval_status']==='approved') $cost += (int)round($row['amount']*100);
            }
            $sales = UserSales::report($db,$day,$day,$seller,$office)['totals'];
            $net = (int)round($sales['sales']*100)-$cost;
            if ($sales['sales']<=0 || $net<0 || $net!==$expectedCents) {
                throw new DomainException('Check the sales and approved expenses before collecting this amount.');
            }
            $save = $db->prepare("INSERT INTO frontdesk_sales_confirmations
                (staff_id,office_id,sale_date,ticket_sales,parcel_sales,grand_total,approved_expenses,net_collected,confirmed_at,collected_by,collected_at,status)
                VALUES(?,?,?,?,?,?,?,?,NOW(),?,NOW(),'collected')
                ON DUPLICATE KEY UPDATE office_id=VALUES(office_id),ticket_sales=VALUES(ticket_sales),parcel_sales=VALUES(parcel_sales),
                grand_total=VALUES(grand_total),approved_expenses=VALUES(approved_expenses),net_collected=VALUES(net_collected),
                collected_by=VALUES(collected_by),collected_at=NOW(),status='collected'");
            $save->execute([$seller,$office,$day,$sales['tickets'],$sales['parcels'],$sales['sales'],$cost/100,$net/100,$actor]);
            Inbox::sales($db,$actor,$seller,$office,$day,$net/100,true);
            $db->commit();
        } catch (\Throwable $error) {
            $db->rollBack();
            throw $error;
        }
    }

    // Zero denotes all offices. A missing assignment must never grant all-office access.
    public static function collectionData(PDO $db,int $office,int $seller,string $day): array
    {
        if (!self::validDay($day)) throw new DomainException('Choose a valid collection date.');
        $ledger=self::records($db,$office,$seller,$day,$day);
        $report=UserSales::report($db,$day,$day,$seller,$office);
        $dailyStaffSales=[];
        foreach ($report['groups'] as $users) foreach ($users as $user) {
            if (($user['account_type'] ?? '')!=='frontdesk') continue;
            $dailyStaffSales[]=[
                'main_location'=>$user['main_location'],'office_id'=>$user['office_id'],
                'staff_id'=>$user['id'],'name'=>$user['name'],'office_name'=>$user['office'] ?: 'Not assigned',
                'ticket_sales'=>$user['tickets'],'parcel_sales'=>$user['parcels'],
                'extra_sales'=>$user['extras'] ?? 0,'grand_total'=>$user['sales'],
            ];
        }
        $query=$db->prepare("SELECT c.*,collector.name collected_by_name
            FROM frontdesk_sales_confirmations c LEFT JOIN admin_users collector ON collector.id=c.collected_by
            WHERE c.sale_date=? AND (?=0 OR c.office_id=?) AND (?=0 OR c.staff_id=?)");
        $query->execute([$day,$office,$office,$seller,$seller]);
        return compact('dailyStaffSales','ledger')+['salesConfirmations'=>$query->fetchAll()];
    }

    public static function collectionAmounts(array $sale,?array $confirmation,array $costs): array
    {
        $closed=($confirmation['status'] ?? '')==='collected';
        $gross=$closed?(float)$confirmation['grand_total']:(float)$sale['grand_total'];
        $deduction=$closed?(float)$confirmation['approved_expenses']:($costs['approved'] ?? 0)/100;
        $net=$closed?(float)($confirmation['net_collected'] ?? $gross):round($gross-$deduction,2);
        $tickets=$closed?(float)$confirmation['ticket_sales']:(float)$sale['ticket_sales'];
        $parcels=$closed?(float)$confirmation['parcel_sales']:(float)$sale['parcel_sales'];
        $status=match(true) {
            $closed=>'collected',
            !empty($costs['pending'])=>'review_expenses',
            $net<0=>'expenses_exceed_sales',
            $gross<=0=>'no_sales',
            (bool)$confirmation=>'confirmed',
            default=>'unconfirmed',
        };
        return compact('closed','gross','deduction','net','tickets','parcels','status');
    }

    public static function records(PDO $db, int $office, int $seller, string $from, string $to): array
    {
        $where = ['e.expense_date BETWEEN ? AND ?'];
        $args = [$from,$to];
        if ($office !== 0) {
            $where[] = 'e.office_id=?';
            $args[] = $office;
        }
        if ($seller) {
            $where[] = 'e.recorded_by=?';
            $args[] = $seller;
        }
        $query = $db->prepare("SELECT e.*,o.name office_name,o.main_location,u.name staff_name
            FROM expenses e LEFT JOIN offices o ON o.id=e.office_id LEFT JOIN admin_users u ON u.id=e.recorded_by
            WHERE ".implode(' AND ',$where)." ORDER BY o.main_location,o.name,e.office_id,e.expense_date DESC,e.id DESC");
        $query->execute($args);
        $groups = [];
        $total = 0;
        $status = ['approved'=>0,'pending'=>0,'rejected'=>0];
        $desk = $reviewers = [];
        foreach ($query as $row) {
            $id = (int)$row['office_id'];
            $groups[$id] ??= ['name'=>$row['office_name'] ?? 'General','town'=>$row['main_location'],'rows'=>[],'cents'=>0];
            if ($row['reviewed_by']) $reviewers[$row['reviewed_by']] = 'User #'.$row['reviewed_by'];
            $groups[$id]['rows'][] = $row;
            $cents = (int)round((float)$row['amount']*100);
            $groups[$id]['cents'] += $cents;
            $total += $cents;
            $state = $row['approval_status'];
            $status[$state] += $cents;
            if ($row['desk_expense']) {
                $desk[$id][$row['recorded_by']] ??= ['approved'=>0,'pending'=>0,'rejected'=>0];
                $desk[$id][$row['recorded_by']][$state] += $cents;
            }
        }
        if ($reviewers) {
            $ids = implode(',',array_map('intval',array_keys($reviewers)));
            foreach ($db->query("SELECT id,name FROM admin_users WHERE id IN ($ids)") as $u) $reviewers[$u['id']] = $u['name'];
        }
        return compact('groups','status','desk','reviewers') + ['total'=>$total/100];
    }
}
