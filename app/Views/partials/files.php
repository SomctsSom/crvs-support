<?php /** @var array $files @var string|null $attachAction */ ?>
<section class="card">
  <h2>Files</h2>
  <?php if (!$files): ?><p class="muted">No files attached.</p><?php else: ?>
    <ul class="files">
      <?php foreach ($files as $f): ?>
        <li><a href="<?= e(url('/attachments/' . $f['id'])) ?>"><?= e($f['original_name']) ?></a>
          <span class="muted small">· <?= e(number_format($f['size_bytes'] / 1024, 0)) ?> KB · <?= e($f['uploader']) ?> · <?= e(fmt_dt($f['created_at'])) ?></span></li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
  <?php if (!empty($attachAction)): ?>
    <form method="post" action="<?= e(url($attachAction)) ?>" enctype="multipart/form-data" class="actions">
      <?= csrf_field() ?>
      <input type="file" name="attachment" required accept=".pdf,.png,.jpg,.jpeg,.txt,.log,.csv,.docx,.xlsx,.pptx">
      <button class="btn small" type="submit">Attach</button>
    </form>
  <?php endif; ?>
</section>
