<?php if(!empty($legacyHistory)): ?>
<div class="table-wrap" role="region" aria-label="Borrowing requests table" tabindex="0"><table><thead><tr><th>Request</th><?php if((string)session()->get('role')!=='borrower'): ?><th>Borrower</th><?php endif; ?><th>Purpose</th><th>Dates</th><th class="number">Items</th><th>Status</th><th class="actions-head">Actions</th></tr></thead><tbody><?php foreach($requests as $r): ?><tr><td><b><?= esc($r['request_number']) ?></b><small><?= esc(fmt_date($r['created_at'],true)) ?></small></td><?php if((string)session()->get('role')!=='borrower'): ?><td><?= esc($r['borrower_name']) ?></td><?php endif; ?><td class="truncate-cell"><?= esc($r['purpose']) ?></td><td><?= esc(fmt_date($r['requested_date'])) ?><small>Return: <?= esc(fmt_date($r['expected_return_date'])) ?></small></td><td class="number"><?= (int)$r['item_count'] ?> item(s)<small><?= (int)$r['requested_units'] ?> units</small></td><td><?= view('partials/status_badge',['status'=>$r['status']]) ?></td><td class="actions"><a class="btn small" href="<?= site_url('borrow-requests/'.$r['id']) ?>">View</a></td></tr><?php endforeach; ?><?php if(empty($requests)): ?><tr><td colspan="7"><div class="empty">No borrowing requests found.</div></td></tr><?php endif; ?></tbody></table></div>
<?php else: ?>
<?php $staff = current_role() !== 'borrower'; $actions = $staff && ($showActions ?? true); $rejectId = (int)session()->getFlashdata('reject_request_id'); ?>
<div class="table-wrap" role="region" aria-label="Borrowing requests table" tabindex="0">
<table><thead><tr><th>Request</th><?php if($staff): ?><th>Borrower</th><?php endif; ?><th>Purpose</th><th>Dates</th><th class="number">Items</th><th>Decision</th><th class="actions-head">Actions</th></tr></thead><tbody>
<?php foreach($requests as $r): ?>
<tr><td><b><?= esc($r['request_number']) ?></b><small><?= esc(fmt_date($r['created_at'],true)) ?></small></td>
<?php if($staff): ?><td><?= esc($r['borrower_name']) ?></td><?php endif; ?>
<td class="truncate-cell"><?= esc($r['purpose']) ?></td><td><?= esc(fmt_date($r['requested_date'])) ?><small>Return: <?= esc(fmt_date($r['expected_return_date'])) ?></small></td>
<td class="number"><?= (int)$r['item_count'] ?> item(s)<small><?= (int)$r['requested_units'] ?> units</small></td>
<td><?= view('partials/decision_badge',['status'=>$r['status']]) ?>
<?php if($r['status']==='released'): ?><small>Released – not yet returned</small>
<?php elseif($r['status']==='overdue'): ?><small>Overdue – not yet returned</small>
<?php elseif($r['status']==='returned'): ?><small>Returned <?= esc(fmt_date($r['returned_at'])) ?></small>
<?php elseif($r['status']==='rejected' && !empty($r['rejection_reason'])): ?><small class="truncate-cell">Reason: <?= esc($r['rejection_reason']) ?></small><?php endif; ?></td>
<td class="actions"><a class="btn small" href="<?= site_url('borrow-requests/'.$r['id']) ?>">View</a>
<?php if($actions && $r['status']==='pending'): ?>
<form method="post" class="inline-form" action="<?= site_url('borrow-requests/'.$r['id'].'/approve') ?>" data-confirm="Approve borrowing request <?= esc($r['request_number'],'attr') ?>? The requested quantities will be reserved."><?= csrf_field() ?><button class="btn small primary" type="submit">Approve</button></form>
<button class="btn small danger" type="button" data-dialog-open="disapprove-request-<?= (int)$r['id'] ?>">Disapprove</button>
<?php endif; ?></td></tr>
<?php endforeach; ?>
<?php if(empty($requests)): ?><tr><td colspan="<?= $staff?7:6 ?>"><div class="empty">No borrowing requests found.</div></td></tr><?php endif; ?>
</tbody></table></div>
<?php if($actions): foreach($requests as $r): if($r['status']!=='pending') continue; ?>
<dialog class="form-dialog" id="disapprove-request-<?= (int)$r['id'] ?>" <?= $rejectId===(int)$r['id']?'data-dialog-auto-open':'' ?>>
<div class="dialog-head"><h2>Disapprove <?= esc($r['request_number']) ?></h2><button type="button" data-dialog-close aria-label="Close dialog"><?= ui_icon('x') ?></button></div>
<form method="post" action="<?= site_url('borrow-requests/'.$r['id'].'/reject') ?>" class="stack-form" data-confirm="Disapprove borrowing request <?= esc($r['request_number'],'attr') ?>? The borrower will be notified with the reason you entered."><?= csrf_field() ?>
<label>Reason for disapproval <span>*</span><textarea name="rejection_reason" rows="5" placeholder="Explain why so the borrower can adjust and resubmit" required<?= $rejectId===(int)$r['id']?form_invalid('rejection_reason'):'' ?>><?= $rejectId===(int)$r['id']?esc(old('rejection_reason')):'' ?></textarea><?= $rejectId===(int)$r['id']?form_error('rejection_reason'):'' ?></label>
<div class="form-actions"><button class="btn" type="button" data-dialog-close>Cancel</button><button class="btn danger" type="submit">Disapprove Request</button></div></form></dialog>
<?php endforeach; endif; ?>
<?php endif; ?>
