<?php
namespace App\AI;

use DomainException;
use PDO;

final class Context
{
    public const STAFF_TYPES = ['frontdesk', 'manager', 'admin', 'superadmin', 'conductor'];

    public function __construct(public readonly int $id, public readonly string $type,
        public readonly int $office, public readonly array $permissions, public readonly bool $superadmin, public readonly array $assignedBuses = [], public readonly string $reportPermissions = '') {}

    public static function fromSession(PDO $db, array $session): self
    {
        if (empty($session['admin_id']) || !empty($session['admin_otp_pending']) ||
            !empty($session['admin_must_change_password'])) {
            throw new DomainException('Sign in to your own staff account to use Ambasa AI.');
        }
        $query = $db->prepare("SELECT id,role,account_type,office_id,permissions,report_permissions,must_change_password FROM admin_users WHERE id=? AND status='active'");
        $query->execute([(int)$session['admin_id']]);
        $user = $query->fetch(PDO::FETCH_ASSOC);
        if (!$user || $user['must_change_password']) throw new DomainException('Your account is unavailable.');
        $type = $user['account_type'] ?: ($user['role'] === 'superadmin' ? 'superadmin' : 'admin');
        if (!in_array($type,self::STAFF_TYPES,true)) throw new DomainException('This account cannot use the staff assistant.');
        $buses=[];
        if ($type==='conductor') {
            $assigned=$db->prepare("SELECT b.id FROM buses b JOIN staff_members s ON s.id=b.crew_staff_id WHERE s.admin_user_id=? ORDER BY b.id");
            $assigned->execute([(int)$user['id']]);
            $buses=$assigned->fetchAll(PDO::FETCH_COLUMN);
        }
        return new self((int)$user['id'], $type, (int)$user['office_id'],
            array_filter(explode(',', (string)$user['permissions'])), $user['role'] === 'superadmin' && $type === 'superadmin', $buses, (string)($user['report_permissions'] ?? ''));
    }

    public function canReport(): bool
    {
        return $this->superadmin || (in_array($this->type, ['manager','admin'], true) && $this->office > 0 && in_array('reports', $this->permissions,true));
    }

    public function canCollect(): bool
    {
        return $this->superadmin || ($this->office > 0 && in_array($this->type,['manager','admin'],true));
    }

    public function canUseFrontdeskReport(string $slug): bool
    {
        return $this->type==='frontdesk' && \App\Services\FrontdeskReport::allowed($this->reportPermissions,$slug);
    }

    public function canSell(): bool
    {
        return $this->superadmin || ($this->office > 0 && in_array($this->type,['frontdesk','manager','admin'],true));
    }

    public function key(): string
    {
        return hash('sha256', json_encode([2,$this->id,$this->type,$this->office,$this->permissions,$this->superadmin,$this->assignedBuses,$this->reportPermissions]));
    }

    // Every scope fails closed for missing assignments. Aliases are fixed by callers.
    public function tripScope(string $alias = 't'): array
    {
        if ($this->superadmin) return ['1=1', []];
        if ($this->type === 'conductor') return ["EXISTS (SELECT 1 FROM buses ab JOIN staff_members sm ON sm.id=ab.crew_staff_id WHERE ab.id={$alias}.bus_id AND sm.admin_user_id=?)", [$this->id]];
        if ($this->office) return ["{$alias}.office_id=?", [$this->office]];
        return ['1=0', []];
    }

    public function passengerScope(): array
    {
        if ($this->type === 'frontdesk') return ["p.created_by=? AND p.channel='office'", [$this->id]];
        return $this->tripScope();
    }

    public function parcelScope(): array
    {
        if ($this->superadmin) return ['1=1', []];
        if ($this->type === 'conductor') return $this->tripScope();
        if ($this->type === 'frontdesk') return ['(p.recorded_by=? OR p.received_by=?)', [$this->id,$this->id]];
        if ($this->office) return ['(p.origin_office_id=? OR p.destination_office_id=?)', [$this->office,$this->office]];
        return ['1=0', []];
    }
}
