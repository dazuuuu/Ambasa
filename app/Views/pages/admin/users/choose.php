<section class="admin-card">
  <div class="admin-card-title">Choose an account type</div>
  <p>Choose the access this person needs. For an employee without a login, <a href="/admin/staff/create">add a staff record</a>.</p>
  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,215px),1fr));gap:14px">
    <?php foreach (['superadmin'=>'Full system access and user management','admin'=>'Daily operations and trip management','manager'=>'Bookings, parcels and reporting','frontdesk'=>'Ticket and parcel sales by PIN','conductor'=>'Assigned trips and manifests by PIN'] as $key=>$description): ?>
      <a class="admin-card" style="display:block;text-decoration:none" href="/admin/users/create?type=<?= $key ?>">
        <strong><?= ucfirst($key) ?></strong><p style="color:var(--admin-text-soft);margin-bottom:0"><?= e($description) ?></p>
      </a>
    <?php endforeach; ?>
  </div>
</section>
