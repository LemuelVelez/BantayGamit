<?php

namespace App\Infrastructure\Persistence;

use App\Domain\Repositories\EquipmentRepositoryInterface;
use CodeIgniter\Database\BaseConnection;

class MySqlEquipmentRepository implements EquipmentRepositoryInterface
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null) { $this->db = $db ?? db_connect(); }

    public function findUserByUsername(string $username): ?array
    {
        return $this->db->table('users')->where('username', $username)->get()->getRowArray() ?: null;
    }

    public function findUser(int $id): ?array
    {
        return $this->db->table('users')->where('id', $id)->get()->getRowArray() ?: null;
    }

    public function equipment(array $filters = []): array
    {
        $rows = $this->equipmentBuilder($filters)->orderBy('e.name')->get()->getResultArray();
        foreach ($rows as &$row) $row['available_quantity'] = $this->availableQuantity((int) $row['id']);
        unset($row);
        return $rows;
    }

    public function equipmentPage(array $filters, int $page, int $perPage = 20): array
    {
        $countBuilder = $this->equipmentBuilder($filters);
        $total = $countBuilder->countAllResults();
        $page = $this->normalizePage($page, $perPage, $total);
        $rows = $this->equipmentBuilder($filters)->orderBy('e.name')->limit($perPage, ($page - 1) * $perPage)->get()->getResultArray();
        foreach ($rows as &$row) $row['available_quantity'] = $this->availableQuantity((int) $row['id']);
        unset($row);
        return ['rows' => $rows, 'total' => $total, 'page' => $page];
    }

    public function findEquipment(int $id): ?array
    {
        $row = $this->db->table('equipment e')->select('e.*,c.name AS category_name,l.name AS location_name')
            ->join('equipment_categories c','c.id=e.category_id')->join('equipment_locations l','l.id=e.location_id')
            ->where('e.id',$id)->get()->getRowArray();
        if ($row) $row['available_quantity'] = $this->availableQuantity($id);
        return $row ?: null;
    }

    public function lockEquipment(int $id): ?array
    {
        return $this->db->query(
            'SELECT * FROM equipment WHERE id = ? FOR UPDATE',
            [$id],
        )->getRowArray() ?: null;
    }

    public function equipmentOptions(): array
    {
        $rows = $this->equipment(['status'=>'available']);
        return array_values(array_filter($rows, static fn(array $row): bool => (int) $row['available_quantity'] > 0));
    }

    public function categories(bool $activeOnly = false): array
    {
        $b=$this->db->table('equipment_categories'); if($activeOnly)$b->where('status','active'); return $b->orderBy('name')->get()->getResultArray();
    }

    public function locations(bool $activeOnly = false): array
    {
        $b=$this->db->table('equipment_locations'); if($activeOnly)$b->where('status','active'); return $b->orderBy('name')->get()->getResultArray();
    }

    public function availableQuantity(int $equipmentId, ?int $excludeRequestId = null): int
    {
        $equipment = $this->db->table('equipment')->select('total_quantity,status')->where('id',$equipmentId)->get()->getRowArray();
        if (! $equipment || in_array($equipment['status'], ['unavailable','maintenance','retired'], true)) return 0;

        $reserved = $this->db->table('borrow_request_items bri')
            ->select("COALESCE(SUM(CASE WHEN br.status = 'approved' THEN bri.quantity_requested ELSE GREATEST(bri.quantity_released - bri.quantity_returned,0) END),0) AS qty", false)
            ->join('borrow_requests br','br.id=bri.borrow_request_id')
            ->where('bri.equipment_id',$equipmentId)
            ->whereIn('br.status',['approved','released','overdue']);
        if ($excludeRequestId) $reserved->where('br.id !=', $excludeRequestId);
        $reservedQty = (int) ($reserved->get()->getRowArray()['qty'] ?? 0);

        $maintenanceQty = (int) ($this->db->table('maintenance_records')
            ->select('COALESCE(SUM(quantity),0) AS qty', false)->where('equipment_id',$equipmentId)
            ->whereIn('status',['reported','scheduled','in_progress'])->get()->getRowArray()['qty'] ?? 0);
        return max(0, (int) $equipment['total_quantity'] - $reservedQty - $maintenanceQty);
    }

    public function borrowRequests(string $role, int $userId, ?string $status = null): array
    {
        $b=$this->db->table('borrow_requests br')->select('br.*,u.display_name AS borrower_name, COUNT(bri.id) AS item_count, COALESCE(SUM(bri.quantity_requested),0) AS requested_units', false)
            ->join('users u','u.id=br.borrower_id')->join('borrow_request_items bri','bri.borrow_request_id=br.id','left')->groupBy('br.id');
        if($role==='borrower')$b->where('br.borrower_id',$userId); if($status)$b->where('br.status',$status);
        return $b->orderBy('br.created_at','DESC')->get()->getResultArray();
    }

    public function borrowRequestsPage(string $role, int $userId, array $filters, int $page, int $perPage = 20): array
    {
        $status = trim((string) ($filters['status'] ?? ''));
        $decision = trim((string)($filters['decision'] ?? ''));
        $q = trim((string) ($filters['q'] ?? ''));
        $count = $this->db->table('borrow_requests br')->join('users u', 'u.id=br.borrower_id');
        $this->applyBorrowRequestFilters($count, $role, $userId, $status, $q, $decision);
        $total = $count->countAllResults();
        $page = $this->normalizePage($page, $perPage, $total);

        $rows = $this->db->table('borrow_requests br')
            ->select('br.*,u.display_name AS borrower_name,COUNT(bri.id) AS item_count,COALESCE(SUM(bri.quantity_requested),0) AS requested_units', false)
            ->join('users u', 'u.id=br.borrower_id')
            ->join('borrow_request_items bri', 'bri.borrow_request_id=br.id', 'left')
            ->groupBy('br.id');
        $this->applyBorrowRequestFilters($rows, $role, $userId, $status, $q, $decision);
        $result = $rows->orderBy('br.created_at', 'DESC')->limit($perPage, ($page - 1) * $perPage)->get()->getResultArray();
        return ['rows' => $result, 'total' => $total, 'page' => $page];
    }

    public function borrowingsPage(string $role, int $userId, array $filters, int $page, int $perPage = 20): array
    {
        $statuses = match ($filters['return_status'] ?? '') {
            'not_returned' => ['released','overdue'],
            'overdue' => ['overdue'],
            'returned' => ['returned'],
            default => ['released','overdue','returned'],
        };
        $q = trim((string)($filters['q'] ?? ''));
        $base = function () use ($role,$userId,$statuses,$q) {
            $b = $this->db->table('borrow_requests br')->join('users u','u.id=br.borrower_id')->whereIn('br.status',$statuses);
            if ($role === 'borrower') $b->where('br.borrower_id',$userId);
            if ($q !== '') $b->groupStart()->like('br.request_number',$q)->orLike('u.display_name',$q)->groupEnd();
            return $b;
        };
        $total = $base()->countAllResults();
        $page = $this->normalizePage($page,$perPage,$total);
        $rows = $base()->join('borrow_request_items bri','bri.borrow_request_id=br.id')->join('equipment e','e.id=bri.equipment_id')
            ->select("br.id, br.request_number, br.status, br.borrower_id, br.released_at, br.expected_return_date, br.returned_at, u.display_name AS borrower_name, GROUP_CONCAT(CONCAT(bri.quantity_released,'× ',e.name) ORDER BY e.name SEPARATOR ', ') AS equipment_summary, COALESCE(SUM(bri.quantity_released),0) AS units_released",false)
            ->groupBy('br.id')->orderBy("FIELD(br.status,'overdue','released','returned')",'',false)->orderBy('br.expected_return_date','ASC')->orderBy('br.returned_at','DESC')->limit($perPage,($page-1)*$perPage)->get()->getResultArray();
        return ['rows'=>$rows,'total'=>$total,'page'=>$page];
    }

    public function userUnreturnedCounts(): array
    {
        $rows = $this->db->table('borrow_request_items bri')->join('borrow_requests br','br.id=bri.borrow_request_id')->whereIn('br.status',['released','overdue'])
            ->select("br.borrower_id, COALESCE(SUM(bri.quantity_released-bri.quantity_returned),0) AS units, COUNT(DISTINCT CASE WHEN br.status='overdue' THEN br.id END) AS overdue_requests",false)->groupBy('br.borrower_id')->get()->getResultArray();
        $counts = [];
        foreach ($rows as $r) $counts[(int)$r['borrower_id']] = ['units'=>(int)$r['units'],'overdue'=>(int)$r['overdue_requests']];
        return $counts;
    }

    public function userBorrowedItems(int $userId): array
    {
        return $this->db->table('borrow_request_items bri')->join('borrow_requests br','br.id=bri.borrow_request_id')->join('equipment e','e.id=bri.equipment_id')
            ->where('br.borrower_id',$userId)->whereIn('br.status',['released','overdue','returned'])
            ->select('br.id AS request_id, br.request_number, br.status, br.released_at, br.expected_return_date, br.returned_at, e.name AS equipment_name, e.asset_code, e.unit, bri.quantity_released, bri.quantity_returned, bri.condition_on_return')->orderBy('br.released_at','DESC')->get()->getResultArray();
    }

    public function userOpenRequests(int $userId): array
    {
        return array_values(array_filter($this->borrowRequests('borrower',$userId),static fn($r)=>in_array($r['status'],['pending','approved'],true)));
    }

    public function findBorrowRequest(int $id): ?array
    {
        return $this->db->table('borrow_requests br')->select('br.*,u.display_name AS borrower_name,u.email AS borrower_email,u.contact_number AS borrower_contact,u.address AS borrower_address')
            ->join('users u','u.id=br.borrower_id')->where('br.id',$id)->get()->getRowArray() ?: null;
    }

    public function borrowRequestItems(int $requestId): array
    {
        return $this->db->table('borrow_request_items bri')->select('bri.*,e.asset_code,e.name AS equipment_name,e.unit,e.total_quantity')
            ->join('equipment e','e.id=bri.equipment_id')->where('bri.borrow_request_id',$requestId)->orderBy('e.name')->get()->getResultArray();
    }

    public function notifications(int $userId, int $limit = 50): array
    {
        return $this->db->table('notifications')->where('user_id',$userId)->orderBy('created_at','DESC')->limit($limit)->get()->getResultArray();
    }

    public function notificationsPage(int $userId, array $filters, int $page, int $perPage = 25): array
    {
        $q = trim((string) ($filters['q'] ?? ''));
        $read = (string) ($filters['read'] ?? '');
        $count = $this->db->table('notifications')->where('user_id', $userId);
        $this->applyNotificationFilters($count, $q, $read);
        $total = $count->countAllResults();
        $page = $this->normalizePage($page, $perPage, $total);
        $rows = $this->db->table('notifications')->where('user_id', $userId);
        $this->applyNotificationFilters($rows, $q, $read);
        $result = $rows->orderBy('created_at', 'DESC')->limit($perPage, ($page - 1) * $perPage)->get()->getResultArray();
        return ['rows' => $result, 'total' => $total, 'page' => $page];
    }

    public function auditLogsPage(array $filters, int $page, int $perPage = 25): array
    {
        $q = trim((string) ($filters['q'] ?? ''));
        $count = $this->db->table('audit_logs a')->join('users u', 'u.id=a.actor_user_id', 'left');
        $this->applyAuditFilters($count, $q);
        $total = $count->countAllResults();
        $page = $this->normalizePage($page, $perPage, $total);
        $rows = $this->db->table('audit_logs a')->select('a.*,u.display_name actor_name')->join('users u', 'u.id=a.actor_user_id', 'left');
        $this->applyAuditFilters($rows, $q);
        $result = $rows->orderBy('a.created_at', 'DESC')->limit($perPage, ($page - 1) * $perPage)->get()->getResultArray();
        return ['rows' => $result, 'total' => $total, 'page' => $page];
    }

    public function dashboard(string $role, int $userId): array
    {
        if ($role === 'borrower') {
            $requests=$this->borrowRequests($role,$userId);
            $active=array_values(array_filter($requests,static fn($r)=>in_array($r['status'],['approved','released','overdue'],true)));
            $today=date('Y-m-d');
            $dueDates=array_values(array_filter(array_map(static fn($r)=>$r['status']==='released'&&$r['expected_return_date']>=$today?$r['expected_return_date']:null,$requests)));
            sort($dueDates);
            $borrowedUnits=(int)($this->db->table('borrow_request_items bri')->select('COALESCE(SUM(bri.quantity_released-bri.quantity_returned),0) AS qty',false)->join('borrow_requests br','br.id=bri.borrow_request_id')->where('br.borrower_id',$userId)->whereIn('br.status',['released','overdue'])->get()->getRowArray()['qty']??0);
            return [
                'activeRequests'=>count($active), 'approvedRequests'=>count(array_filter($requests,fn($r)=>$r['status']==='approved')),
                'borrowedCount'=>$borrowedUnits,
                'overdueCount'=>count(array_filter($requests,fn($r)=>$r['status']==='overdue')), 'nextDueDate'=>$dueDates[0]??null,
                'recentRequests'=>array_slice($requests,0,6), 'availableEquipment'=>array_slice($this->equipmentOptions(),0,6),
            ];
        }

        $stats=[];
        $stats['totalEquipment']=(int)$this->db->table('equipment')->selectSum('total_quantity','qty')->get()->getRowArray()['qty'];
        $equipment=$this->equipment(); $stats['availableEquipment']=array_sum(array_column($equipment,'available_quantity'));
        $stats['currentlyBorrowed']=(int)($this->db->table('borrow_request_items bri')->select('COALESCE(SUM(bri.quantity_released-bri.quantity_returned),0) AS qty',false)->join('borrow_requests br','br.id=bri.borrow_request_id')->whereIn('br.status',['released','overdue'])->get()->getRowArray()['qty']??0);
        $stats['pendingRequests']=$this->db->table('borrow_requests')->where('status','pending')->countAllResults();
        $stats['overdueBorrowings']=$this->db->table('borrow_requests')->where('status','overdue')->countAllResults();
        $stats['maintenanceItems']=(int)($this->db->table('maintenance_records')->select('COALESCE(SUM(quantity),0) AS qty',false)->whereIn('status',['reported','scheduled','in_progress'])->get()->getRowArray()['qty']??0);
        $stats['activeBorrowers']=$this->db->table('users')->where(['role'=>'borrower','status'=>'active'])->countAllResults();
        $stats['recentRequests']=$this->borrowRequests($role,$userId);
        $stats['recentRequests']=array_slice($stats['recentRequests'],0,6);
        $stats['overdue']=$this->borrowRequests($role,$userId,'overdue');
        $stats['recentActivity']=$this->db->table('audit_logs a')->select('a.*,u.display_name AS actor_name')->join('users u','u.id=a.actor_user_id','left')->orderBy('a.created_at','DESC')->limit(6)->get()->getResultArray();
        $stats['equipmentByCategory']=$this->db->table('equipment_categories c')->select('c.name,COALESCE(SUM(e.total_quantity),0) AS total',false)->join('equipment e','e.category_id=c.id','left')->where('c.status','active')->groupBy('c.id')->orderBy('total','DESC')->limit(7)->get()->getResultArray();
        $stats['mostBorrowed']=$this->db->table('equipment e')->select('e.name,COALESCE(SUM(bri.quantity_released),0) AS total',false)->join('borrow_request_items bri','bri.equipment_id=e.id','left')->groupBy('e.id')->orderBy('total','DESC')->limit(5)->get()->getResultArray();
        $stats['monthlyActivity']=$this->db->table('borrow_requests')->select("DATE_FORMAT(created_at, '%Y-%m') AS month, COUNT(*) AS total",false)->where('created_at >=',date('Y-m-01 00:00:00',strtotime('-5 months')))->groupBy("DATE_FORMAT(created_at, '%Y-%m')",false)->orderBy('month','ASC')->get()->getResultArray();
        if($role==='barangay_official'){
            $stats['approvedToRelease']=$this->db->table('borrow_requests')->where('status','approved')->countAllResults();
            $stats['dueToday']=$this->db->table('borrow_requests')->whereIn('status',['released','overdue'])->where('expected_return_date',date('Y-m-d'))->countAllResults();
            $stats['returnsToInspect']=$this->db->table('borrow_requests')->whereIn('status',['released','overdue'])->countAllResults();
        }
        return $stats;
    }
    private function equipmentBuilder(array $filters)
    {
        $builder = $this->db->table('equipment e')
            ->select('e.*,c.name AS category_name,l.name AS location_name')
            ->join('equipment_categories c', 'c.id=e.category_id')
            ->join('equipment_locations l', 'l.id=e.location_id');
        if (! empty($filters['q'])) {
            $q = trim((string) $filters['q']);
            $builder->groupStart()->like('e.name', $q)->orLike('e.asset_code', $q)->orLike('e.description', $q)->orLike('c.name',$q)->orLike('l.name',$q)->groupEnd();
        }
        if (! empty($filters['status'])) $builder->where('e.status', (string) $filters['status']);
        if (! empty($filters['category_id'])) $builder->where('e.category_id', (int) $filters['category_id']);
        if (!empty($filters['location_id'])) $builder->where('e.location_id',(int)$filters['location_id']);
        return $builder;
    }

    private function applyBorrowRequestFilters($builder, string $role, int $userId, string $status, string $q, string $decision = ''): void
    {
        if ($role === 'borrower') $builder->where('br.borrower_id', $userId);
        if ($decision === 'approved') $builder->whereIn('br.status',['approved','released','overdue','returned']);
        elseif ($decision === 'disapproved') $builder->where('br.status','rejected');
        elseif (in_array($decision,['pending','cancelled'],true)) $builder->where('br.status',$decision);
        if ($status !== '' && array_key_exists($status, config('BantayGamit')->requestStatuses)) $builder->where('br.status', $status);
        if ($q !== '') {
            $builder->groupStart()->like('br.request_number', $q)->orLike('br.purpose', $q)->orLike('u.display_name', $q)->groupEnd();
        }
    }

    private function applyNotificationFilters($builder, string $q, string $read): void
    {
        if ($read === 'unread') $builder->where('is_read', 0);
        if ($read === 'read') $builder->where('is_read', 1);
        if ($q !== '') $builder->groupStart()->like('message', $q)->orLike('type', $q)->groupEnd();
    }

    private function applyAuditFilters($builder, string $q): void
    {
        if ($q !== '') {
            $builder->groupStart()->like('a.action', $q)->orLike('a.entity_type', $q)->orLike('a.message', $q)->orLike('u.display_name', $q)->groupEnd();
        }
    }

    private function normalizePage(int $page, int $perPage, int $total): int
    {
        $last = max(1, (int) ceil($total / max(1, $perPage)));
        return max(1, min($page, $last));
    }

}
