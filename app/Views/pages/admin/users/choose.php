<section class="admin-card">
  <div class="admin-card-title">Choose an account type</div>
  <p>Choose the access this person needs. For an employee without a login, <a href="/admin/staff/create">add a staff record</a>.</p>
  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,215px),1fr));gap:14px">
    <?php foreach (['superadmin'=>'Full system access and user management','admin'=>'Daily operations and trip management','manager'=>'Bookings, parcels and reporting','frontdesk'=>'Ticket and parcel sales by PIN'] as $key=>$description): ?>
      <a class="admin-card" style="display:block;text-decoration:none" href="/admin/users/create/<?= $key ?>">
        <strong><?= ucfirst($key) ?></strong><p style="color:var(--admin-text-soft);margin-bottom:0"><?= e($description) ?></p>
      </a>
    <?php endforeach; ?>
    <a class="admin-card" style="display:block;text-decoration:none" href="/admin/staff/create">
      <strong>Conductor</strong><p style="color:var(--admin-text-soft);margin-bottom:0">Add them as staff, then create their sign-in from the staff record.</p>
    </a>
  </div>
</section>
