<?php
namespace App\Application\Services;
use App\Domain\Repositories\EquipmentRepositoryInterface;
use App\Models\EquipmentModel;
use App\Models\EquipmentCategoryModel;
use App\Models\EquipmentLocationModel;
use RuntimeException;
class EquipmentService {
    public function __construct(private EquipmentRepositoryInterface $repository, private ?AuditService $audit=null){$this->audit??=new AuditService();}
    public function availableQuantity(int $equipmentId,?int $excludeRequestId=null): int { return $this->repository->availableQuantity($equipmentId,$excludeRequestId); }
    public function create(array $data,int $actorId): int {
        $this->validateInventory($data); $model=new EquipmentModel();
        if($model->where('asset_code',$data['asset_code'])->first()) throw new RuntimeException('Asset code is already in use.');
        $db=db_connect();$db->transBegin();
        try {
            $data=$this->resolveReferences($data,$actorId);
            if (!$model->insert($data)) throw new RuntimeException('Equipment could not be created.');
            $id=(int)$model->getInsertID();
            $this->audit->log($actorId,'equipment_created','equipment',$id,'Created equipment '.$data['asset_code']);
            if ($db->transStatus()===false) throw new RuntimeException('Equipment could not be created.');
            $db->transCommit();return $id;
        } catch (\Throwable $e) {$db->transRollback();throw $e;}
    }
    public function update(int $id,array $data,int $actorId): void {
        $this->validateInventory($data); $model=new EquipmentModel();
        $db=db_connect();$db->transBegin();
        try{
            $existing=$this->repository->lockEquipment($id);if(!$existing) throw new RuntimeException('Equipment not found.');if($existing['status']==='retired')throw new RuntimeException('Restore retired equipment before editing it.');
            $data=$this->resolveReferences($data,$actorId);
            $dup=$model->where('asset_code',$data['asset_code'])->where('id !=',$id)->first(); if($dup)throw new RuntimeException('Asset code is already in use.');
            $active=$this->activeAllocatedQuantity($id); if((int)$data['total_quantity']<$active) throw new RuntimeException('Total quantity cannot be lower than quantities currently reserved, borrowed, or under maintenance.');
            try{$model->update($id,$data);}catch(\Throwable $e){throw new RuntimeException('Equipment could not be updated because the asset code or related record is invalid.',0,$e);}
            $this->audit->log($actorId,'equipment_updated','equipment',$id,'Updated equipment '.$data['asset_code']);
            if($db->transStatus()===false)throw new RuntimeException('Equipment could not be updated.');$db->transCommit();
        }catch(\Throwable $e){$db->transRollback();throw $e;}
    }
    public function retire(int $id,int $actorId): void {
        $model=new EquipmentModel();$db=db_connect();$db->transBegin();
        try{
            $equipment=$this->repository->lockEquipment($id);if(!$equipment)throw new RuntimeException('Equipment not found.');if($equipment['status']==='retired'){$db->transCommit();return;}
            if($this->hasOpenDependents($id))throw new RuntimeException('Equipment cannot be retired while it has a pending or active borrowing request or active maintenance record.');
            $model->update($id,['status'=>'retired']);$this->audit->log($actorId,'equipment_retired','equipment',$id,'Retired equipment '.$equipment['asset_code']);
            if($db->transStatus()===false)throw new RuntimeException('Equipment could not be retired.');$db->transCommit();
        }catch(\Throwable $e){$db->transRollback();throw $e;}
    }
    public function restore(int $id,int $actorId): void {
        $model=new EquipmentModel();$db=db_connect();$db->transBegin();
        try{
            $equipment=$this->repository->lockEquipment($id);if(!$equipment)throw new RuntimeException('Equipment not found.');if($equipment['status']!=='retired')throw new RuntimeException('Only retired equipment can be restored.');
            $model->update($id,['status'=>'unavailable']);$this->audit->log($actorId,'equipment_restored','equipment',$id,'Restored equipment '.$equipment['asset_code'].' as unavailable');
            if($db->transStatus()===false)throw new RuntimeException('Equipment could not be restored.');$db->transCommit();
        }catch(\Throwable $e){$db->transRollback();throw $e;}
    }
    private function validateInventory(array $data): void {
        if(trim((string)($data['asset_code']??''))===''||trim((string)($data['name']??''))==='')throw new RuntimeException('Asset code and equipment name are required.');
        if (!empty($data['acquired_date'])) {
            $d = (string)$data['acquired_date'];
            $parsed = \DateTime::createFromFormat('!Y-m-d', $d);
            if (!$parsed || $parsed->format('Y-m-d') !== $d || $d < '1990-01-01' || $d > date('Y-m-d')) throw new RuntimeException('Acquired date must be a real date between Jan 1, 1990 and today.');
        }
        if((int)($data['total_quantity']??-1)<0)throw new RuntimeException('Total quantity cannot be negative.');
        if(!in_array((string)($data['status']??''),['available','unavailable','maintenance'],true))throw new RuntimeException('Invalid equipment status.');
        if(!array_key_exists((string)($data['condition']??''),config('BantayGamit')->conditions))throw new RuntimeException('Invalid equipment condition.');
    }
    private function resolveReferences(array $data, int $actorId): array {
        $category = trim(preg_replace('/\s+/', ' ', (string)($data['category_name'] ?? '')));
        $location = trim(preg_replace('/\s+/', ' ', (string)($data['location_name'] ?? '')));
        if ($category === '') throw new RuntimeException('Category is required.');
        if ($location === '') throw new RuntimeException('Storage location is required.');
        foreach (['category' => [$category, new EquipmentCategoryModel()], 'location' => [$location, new EquipmentLocationModel()]] as $kind => [$name, $model]) {
            $row = $model->where('name', $name)->first();
            if ($row) {
                $id = (int)$row['id'];
                if ($row['status'] === 'inactive') $model->update($id, ['status'=>'active']);
            } else {
                $id = (int)$model->insert(['name'=>$name,'status'=>'active']);
                if (!$id) throw new RuntimeException('Could not save equipment '.$kind.'.');
                $this->audit->log($actorId,$kind.'_created','equipment_'.$kind,$id,'Created equipment '.$kind.' '.$name);
            }
            $data[$kind.'_id'] = $id;
        }
        unset($data['category_name'], $data['location_name']);
        return $data;
    }
    private function activeAllocatedQuantity(int $equipmentId): int {
        $db=db_connect();
        $borrowed=(int)($db->table('borrow_request_items bri')->select("COALESCE(SUM(CASE WHEN br.status='approved' THEN bri.quantity_requested ELSE GREATEST(bri.quantity_released-bri.quantity_returned,0) END),0) qty",false)->join('borrow_requests br','br.id=bri.borrow_request_id')->where('bri.equipment_id',$equipmentId)->whereIn('br.status',['approved','released','overdue'])->get()->getRowArray()['qty']??0);
        $maint=(int)($db->table('maintenance_records')->select('COALESCE(SUM(quantity),0) qty',false)->where('equipment_id',$equipmentId)->whereIn('status',['reported','scheduled','in_progress'])->get()->getRowArray()['qty']??0);
        return $borrowed+$maint;
    }
    private function hasOpenDependents(int $equipmentId): bool {
        $db=db_connect();
        $requests=$db->table('borrow_request_items bri')->join('borrow_requests br','br.id=bri.borrow_request_id')->where('bri.equipment_id',$equipmentId)->whereIn('br.status',['pending','approved','released','overdue'])->countAllResults();
        if($requests>0)return true;
        return $db->table('maintenance_records')->where('equipment_id',$equipmentId)->whereIn('status',['reported','scheduled','in_progress'])->countAllResults()>0;
    }
}
