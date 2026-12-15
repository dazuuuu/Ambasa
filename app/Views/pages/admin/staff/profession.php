<?php /** @var array $profession, array $people */ ?>
<div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:16px; flex-wrap:wrap; gap:10px;">
  <div class="admin-card-title" style="margin:0;"><?= e($profession['name']) ?></div>
  <div style="display:flex; gap:8px; flex-wrap:wrap;">
    <a href="/admin/staff/profession/<?= (int) $profession['id'] ?>/export.xlsx" class="admin-logout" style="width:auto; display:inline-flex; align-items:center; padding:10px 16px; text-decoration:none;">Download Report</a>
    <a href="/admin/staff/create?profession_id=<?= (int) $profession['id'] ?>" class="admin-btn" style="text-decoration:none; display:inline-block;">+ Add Person</a>
  </div>
</div>

<div class="admin-card">
  <?php if (empty($people)): ?>
    <p style="color:var(--admin-text-soft); font-size:0.88rem;">No one in this profession yet.</p>
  <?php else: ?>
    <div style="overflow-x:auto;">
    <table class="admin-table">
      <thead>
        <tr>
          <th>Photo</th><th>Name</th><th>Phone / Email</th><th>ID No.</th><th>Office</th>
          <th>Experience</th><th>Status</th><th>Documents</th><th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($people as $s): ?>
          <tr>
            <td>
              <?php if ($s['photo_path']): ?>
                <img src="/admin/staff/<?= (int) $s['id'] ?>/photo" alt="" style="width:36px; height:36px; border-radius:50%; object-fit:cover;">
              <?php else: ?>
                <div style="width:36px; height:36px; border-radius:50%; background:var(--admin-bg-muted, rgba(127,127,127,0.1));"></div>
              <?php endif; ?>
            </td>
            <td><?= e(trim($s['first_name'] . ' ' . ($s['middle_name'] ?? '') . ' ' . ($s['last_name'] ?? ''))) ?></td>
            <td><?= e($s['phone'] ?: ($s['email'] ?: '—')) ?></td>
            <td><?= e($s['id_number'] ?: '—') ?></td>
            <td><?= e($s['office_name'] ?? '—') ?></td>
            <td><?= $s['years_experience'] !== null ? (int) $s['years_experience'] . ' yrs' : '—' ?></td>
            <td><span style="color:<?= $s['status'] === 'suspended' ? 'var(--admin-red, #d33)' : 'var(--admin-green)' ?>; font-weight:600;"><?= e(ucfirst($s['status'])) ?></span></td>
            <td>
              <?php if ($s['id_document_path']): ?><a href="/admin/staff/<?= (int) $s['id'] ?>/document/id" target="_blank">ID</a><?php endif; ?>
              <?php if ($s['license_document_path']): ?> &middot; <a href="/admin/staff/<?= (int) $s['id'] ?>/document/license" target="_blank">License</a><?php endif; ?>
              <?php if (!$s['id_document_path'] && !$s['license_document_path']): ?>—<?php endif; ?>
            </td>
            <td style="white-space:nowrap;">
              <a href="/admin/staff/<?= (int) $s['id'] ?>/edit">Edit</a>
              &middot;
              <form method="post" action="/admin/staff/<?= (int) $s['id'] ?>/suspend" style="display:inline;">
                <?= csrf_field() ?>
                <button type="submit" style="background:none; border:none; padding:0; color:inherit; text-decoration:underline; cursor:pointer; font-size:inherit;"><?= $s['status'] === 'suspended' ? 'Activate' : 'Suspend' ?></button>
              </form>
              &middot;
              <form method="post" action="/admin/staff/<?= (int) $s['id'] ?>/delete" style="display:inline;" onsubmit="return confirm('Delete this person?');">
                <?= csrf_field() ?>
                <button type="submit" style="background:none; border:none; padding:0; color:var(--admin-red, #d33); text-decoration:underline; cursor:pointer; font-size:inherit;">Delete</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    </div>
  <?php endif; ?>
</div>
