<?php /** @var array $comments @var string $action @var bool $canInternal @var bool $canComment */ ?>
<section class="card">
  <h2>Comments</h2>
  <div class="stack">
    <?php if (!$comments): ?><p class="muted">No comments yet.</p><?php endif; ?>
    <?php foreach ($comments as $c): ?>
      <article class="comment<?= $c['is_internal'] ? ' internal' : '' ?>">
        <div class="who"><strong><?= e($c['full_name']) ?></strong> · <?= e(fmt_dt($c['created_at'])) ?><?= $c['is_internal'] ? ' · <span class="badge tone-warn">Internal note</span>' : '' ?></div>
        <div class="pre"><?= e($c['body']) ?></div>
      </article>
    <?php endforeach; ?>
    <?php if ($canComment ?? true): ?>
    <form method="post" action="<?= e(url($action)) ?>" class="stack">
      <?= csrf_field() ?>
      <label class="field"><span>Add a comment</span><textarea name="body" rows="3" required maxlength="5000"></textarea></label>
      <div class="actions">
        <button class="btn" type="submit">Post comment</button>
        <?php if ($canInternal): ?><label class="checkbox"><input type="checkbox" name="is_internal" value="1"> Internal note (ICT only)</label><?php endif; ?>
      </div>
    </form>
    <?php endif; ?>
  </div>
</section>
