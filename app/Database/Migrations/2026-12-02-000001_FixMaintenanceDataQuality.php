<?php
namespace App\Database\Migrations;

use App\Application\Services\MaintenanceService;
use CodeIgniter\Database\Migration;

class FixMaintenanceDataQuality extends Migration
{
    public function up()
    {
        $this->db->query("UPDATE maintenance_records SET start_date = DATE(created_at) WHERE start_date IS NOT NULL AND (start_date < '2000-01-01' OR start_date > DATE_ADD(CURDATE(), INTERVAL 1 YEAR))");
        $this->db->query("UPDATE maintenance_records SET completion_date = CASE WHEN status='completed' THEN DATE(updated_at) ELSE NULL END WHERE completion_date IS NOT NULL AND completion_date < '2000-01-01'");
        foreach ($this->db->table('maintenance_records')->get()->getResultArray() as $row) {
            $type = MaintenanceService::normalizeType($row['maintenance_type']);
            $description = MaintenanceService::normalizeText($row['description']);
            if ($type !== $row['maintenance_type'] || $description !== $row['description']) $this->db->table('maintenance_records')->where('id',$row['id'])->update(['maintenance_type'=>$type,'description'=>$description]);
        }
    }

    public function down() {}
}
