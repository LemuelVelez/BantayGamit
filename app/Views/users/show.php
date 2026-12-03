<?= $this->extend('layouts/app') ?><?= $this->section('content') ?>
<?php
$overdueIds = array_unique(array_column(array_filter($outstanding,static fn($r)=>$r['status']==='overdue'),'request_id'));
$returnedIds = array_unique(array_column($history,'request_id'));
?>
<?= view('partials/breadcrumbs',['title'=>$title,'subtitle'=>'@'.$user['username'].' · '.role_label($user['role'])]) ?>
<div><a class="btn ghost" href="<?= esc(site_url('users'),'attr') ?>">Back to Users</a></div>
<div class="stats-grid">
<article class="metric <?= $overdueIds?'danger':'warning' ?>"><span>Not Yet Returned</span><strong><?= (int)array_sum(array_column($outstanding,'outstanding_qty')) ?></strong></article>
<article class="metric <?= $overdueIds?'danger':'' ?>"><span>Overdue Borrowings</span><strong><?= count($overdueIds) ?></strong></article>
<article class="metric"><span>Returned Borrowings</span><strong><?= count($returnedIds) ?></strong></article>
<article class="metric"><span>Pending / Approved Requests</span><strong><?= count($openRequests) ?></strong></article>
</div>
<section class="panel"><div class="panel-head"><h2>Contact Details</h2></div><dl class="detail-list"><div><dt>Email</dt><dd><?= esc($user['email']?:'—') ?></dd></div><div><dt>Contact Number</dt><dd><?= esc($user['contact_number']?:'—') ?></dd></div><div><dt>Address</dt><dd><?= esc($user['address']?:'—') ?></dd></div><div><dt>Account Status</dt><dd><?= view('partials/status_badge',['status'=>$user['status']]) ?></dd></div></dl></section>
<section class="panel"><div class="panel-head"><h2>Currently Borrowed – Not Yet Returned</h2></div><div class="table-wrap" role="region" aria-label="Unreturned equipment" tabindex="0"><table><thead><tr><th>Equipment</th><th class="number">Qty Not Returned</th><th>Date Borrowed</th><th>Due Date</th><th>Request</th></tr></thead><tbody>
<?php foreach($outstanding as $r): ?><tr class="<?= $r['status']==='overdue'?'row-overdue':'' ?>"><td><b><?= esc($r['equipment_name']) ?></b><small><?= esc($r['asset_code']) ?></small></td><td class="number"><?= (int)$r['outstanding_qty'] ?> <?= esc($r['unit']) ?></td><td><?= esc(fmt_date($r['released_at'])) ?></td><td><?= esc(fmt_date($r['expected_return_date'])) ?><?php if($r['status']==='overdue'): ?><small class="text-danger">Overdue by <?= (int)(new DateTime($r['expected_return_date']))->diff(new DateTime('today'))->days ?> day(s)</small><?php endif; ?></td><td><a href="<?= esc(site_url('borrow-requests/'.$r['request_id']),'attr') ?>"><?= esc($r['request_number']) ?></a></td></tr><?php endforeach; ?>
<?php if(empty($outstanding)): ?><tr><td colspan="5"><div class="empty">This user has no unreturned equipment.</div></td></tr><?php endif; ?></tbody></table></div></section>
<?php if($openRequests): ?><section class="panel"><div class="panel-head"><h2>Pending / Approved Requests</h2></div><?= view('borrow_requests/_table',['requests'=>$openRequests,'showActions'=>true,'itemsByRequest'=>$itemsByRequest]) ?></section><?php endif; ?>
<section class="panel"><div class="panel-head"><h2>Borrowing History</h2></div><div class="table-wrap" role="region" aria-label="Borrowing history" tabindex="0"><table><thead><tr><th>Equipment</th><th class="number">Qty Returned</th><th>Date Borrowed</th><th>Due Date</th><th>Date Returned</th><th>Return Condition</th></tr></thead><tbody>
<?php foreach($history as $r): ?><tr><td><b><?= esc($r['equipment_name']) ?></b><small><?= esc($r['asset_code']) ?></small></td><td class="number"><?= (int)$r['quantity_returned'] ?> <?= esc($r['unit']) ?></td><td><?= esc(fmt_date($r['released_at'])) ?></td><td><?= esc(fmt_date($r['expected_return_date'])) ?></td><td><?= esc(fmt_date($r['returned_at'],true)) ?></td><td><?= $r['condition_on_return']?view('partials/status_badge',['status'=>$r['condition_on_return']]):'—' ?></td></tr><?php endforeach; ?>
<?php if(empty($history)): ?><tr><td colspan="6"><div class="empty">No returned borrowings yet.</div></td></tr><?php endif; ?></tbody></table></div></section>
<?= $this->endSection() ?>
