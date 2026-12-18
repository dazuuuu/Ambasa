<select name="main_location" id="town" <?= ($required ?? true) ? 'required' : '' ?>>
  <option value="">Select main location</option>
  <?php foreach ($towns as $town): ?>
    <option value="<?= e($town) ?>" <?= ($selected ?? '') === $town ? 'selected' : '' ?>><?= e($town) ?></option>
  <?php endforeach; ?>
</select>
