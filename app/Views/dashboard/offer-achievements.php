<section class="uk-margin" aria-label="Deine Angebotserfolge">
  <div class="uk-grid-small uk-child-width-1-2@m" uk-grid>
    <?php foreach ($offerAchievements as $achievement): ?>
    <div><div class="uk-card uk-card-default uk-card-body w-card">
      <div class="w-small w-muted"><?= e($achievement['date']) ?> · <?= $achievement['metric'] === 'sent' ? 'Versendete Angebote' : 'Angenommene Angebote' ?></div>
      <h2 class="w-card-title uk-margin-small-top"><span uk-icon="<?= $achievement['record'] ? 'star' : 'check' ?>" aria-hidden="true"></span> <?= e($achievement['title']) ?></h2>
      <p class="uk-margin-small"><?= e($achievement['message']) ?></p>
      <p class="w-small w-muted uk-margin-remove"><?= e($achievement['comparison']) ?></p>
      <div class="w-small w-muted uk-margin-small-top">Deine angelegten oder dir nach Funktion zugeordneten Angebote.</div>
    </div></div>
    <?php endforeach; ?>
  </div>
</section>
