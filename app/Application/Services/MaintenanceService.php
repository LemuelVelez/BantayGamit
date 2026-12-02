<?php
namespace App\Application\Services;
use App\Domain\Repositories\EquipmentRepositoryInterface;
use App\Models\MaintenanceRecordModel;
use RuntimeException;
class MaintenanceService {
    private const TRANSITIONS=['reported'=>['scheduled','in_progress','completed','cancelled'],'scheduled'=>['reported','in_progress','completed','cancelled'],'in_progress'=>['scheduled','completed','cancelled'],'completed'=>[],'cancelled'=>[]];
    public function __construct(private EquipmentRepositoryInterface $repository,private ?AuditService $audit=null,private ?NotificationService $notifications=null){$this->audit??=new AuditService();$this->notifications??=new NotificationService();}
    public static function isTransitionAllowed(string $from,string $to): bool { return $from===$to||in_array($to,self::TRANSITIONS[$from]??[],true); }
    public static function allowedNext(string $from): array { return self::TRANSITIONS[$from] ?? []; }
    public static function normalizeType(string $type): string { return ucwords(strtolower(trim(preg_replace('/\s+/', ' ', $type)))); }
    public static function normalizeText(string $text): string { $t = trim(preg_replace('/\s+/', ' ', $text)); return $t === '' ? '' : ucfirst($t); }
    public function create(array $data,int $actorId): int {
        $eid=(int)($data['equipment_id']??0);$qty=(int)($data['quantity']??0);if($qty<1)throw new RuntimeException('Maintenance quantity must be at least 1.');
        if(!in_array((string)($data['status']??''),['reported','scheduled','in_progress'],true))throw new RuntimeException('New maintenance records must start as Reported, Scheduled, or In Progress.');
        if(($data['completion_date']??null)!==null)throw new RuntimeException('Completion date is recorded when maintenance is completed.');
        if(isset($data['cost'])&&$data['cost']!==null&&(float)$data['cost']<0)throw new RuntimeException('Maintenance cost cannot be negative.');
        $data['maintenance_type'] = self::normalizeType((string)$data['maintenance_type']);
        $data['description'] = self::normalizeText((string)$data['description']);
        if (($data['start_date'] ?? null) !== null) {
            $d = (string)$data['start_date'];
            $parsed = \DateTime::createFromFormat('!Y-m-d',$d);
            if (!$parsed || $parsed->format('Y-m-d') !== $d || $d < '2000-01-01' || $d > date('Y-m-d',strtotime('+1 year'))) throw new RuntimeException('Start date must be a real date between Jan 1, 2000 and one year from today.');
        }
        $db=db_connect();$db->transBegin();
        try{
            if(!$this->repository->lockEquipment($eid))throw new RuntimeException('Equipment not found.');if($qty>$this->repository->availableQuantity($eid))throw new RuntimeException('Maintenance quantity exceeds currently available equipment.');
            $data['reported_by']=$actorId;$model=new MaintenanceRecordModel();$model->insert($data);$id=(int)$model->getInsertID();$this->audit->log($actorId,'maintenance_created','maintenance_record',$id,'Created maintenance record');
            if($db->transStatus()===false)throw new RuntimeException('Maintenance record could not be created.');$db->transCommit();return $id;
        }catch(\Throwable $e){$db->transRollback();throw $e;}
    }
    public function updateStatus(int $id,string $status,int $actorId): void { if(!array_key_exists($status,config('BantayGamit')->maintenanceStatuses))throw new RuntimeException('Invalid maintenance status.');$m=new MaintenanceRecordModel();$row=$m->find($id);if(!$row)throw new RuntimeException('Maintenance record not found.');$from=(string)$row['status'];if(!self::isTransitionAllowed($from,$status))throw new RuntimeException('Invalid maintenance status transition from '.str_replace('_',' ',$from).' to '.str_replace('_',' ',$status).'.');if($from===$status)return;$data=['status'=>$status];if($status==='completed')$data['completion_date']=date('Y-m-d');$m->update($id,$data);$this->audit->log($actorId,'maintenance_'.$status,'maintenance_record',$id,'Maintenance record marked '.ucwords(str_replace('_',' ',$status)));if($status==='completed')$this->notifications->notifyRoles(['admin','barangay_official'],'maintenance_completed','A maintenance record has been completed.'); }
}
