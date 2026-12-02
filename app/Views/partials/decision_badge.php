<?php
$decision = request_decision($status);
[$class,$label] = match ($decision) {
    'approved' => ['success','APPROVED'],
    'disapproved' => ['danger','DISAPPROVED'],
    'cancelled' => ['neutral','Cancelled'],
    default => ['warning','Pending'],
};
?>
<span class="chip decision <?= esc($class) ?>"><?= esc($label) ?></span>
