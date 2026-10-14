<?php
use App\Admin\Ui;
page_back_action('/system/news/manage','Zurück zur News-Verwaltung');
page_start($news['id']?'News bearbeiten':'News erstellen','',kicker:'System-News');
if($error!=='')echo Ui::alert($error,'danger');
if(isset($_GET['saved']))echo Ui::alert('News gespeichert.','success');
$asset=static fn(string $path):string=>$path.'?v='.substr(hash_file('sha256',dirname(__DIR__,3).'/public'.$path),0,16);
$date=(string)($news['news_date']??substr($news['news_at']??'',0,10));$time=(string)($news['news_time']??substr($news['news_at']??'',11,5));
?>
<link rel="stylesheet" href="<?= e($asset('/vendor/jodit-news/jodit.min.css')) ?>">
<form method="post" action="/system/news/save" data-news-editor>
<?= csrf_field() ?>
<?php foreach($fields as $name=>$value): ?><input type="hidden" name="<?= e($name) ?>" value="<?= e($value) ?>"><?php endforeach; ?>
<section class="wc-section">
 <div class="wc-section__header"><h2 class="wc-section__heading">Meldung</h2></div>
 <div class="wc-section__body wc-form-grid">
  <div class="wc-field"><label for="news-title">Titel</label><input class="uk-input" id="news-title" name="title" maxlength="200" required value="<?= e($news['title']) ?>"></div>
  <div class="wc-field"><label for="news-tenant">Geltungsbereich</label><select class="uk-select" id="news-tenant" name="tenant_id"><option value="0">Global · alle Mandanten</option><?php foreach($tenants as $tenant): ?><option value="<?= (int)$tenant['id'] ?>"<?= (int)($news['tenant_id']??0)===(int)$tenant['id']?' selected':'' ?>><?= e($tenant['name']) ?></option><?php endforeach; ?></select></div>
  <div class="wc-field"><label for="news-date">Datum</label><input class="uk-input" id="news-date" name="news_date" type="date" value="<?= e($date) ?>" required></div>
  <div class="wc-field"><label for="news-time">Uhrzeit · Wien</label><input class="uk-input" id="news-time" name="news_time" type="time" value="<?= e($time) ?>" required></div>
  <div class="wc-field"><label for="news-status">Status</label><select class="uk-select" id="news-status" name="status"><?php foreach(['draft'=>'Entwurf','published'=>'Veröffentlicht','archived'=>'Archiviert'] as $value=>$label): ?><option value="<?= $value ?>"<?= $news['status']===$value?' selected':'' ?>><?= $label ?></option><?php endforeach; ?></select></div>
  <div class="wc-field"><span class="wc-field__label">Autor</span><div class="wc-field__value uk-text-break"><?= e($news['author_name']) ?></div></div>
  <div class="wc-field"><label for="news-link">Link (optional)</label><input class="uk-input" id="news-link" name="link_url" type="url" maxlength="2048" placeholder="https://" value="<?= e($news['link_url']??'') ?>"></div>
 </div>
</section>
<section class="wc-section uk-margin-top">
 <div class="wc-section__header"><h2 class="wc-section__heading">Text und Bilder</h2></div>
 <div class="wc-section__body">
  <label class="uk-hidden-visually" for="news-body">News-Text</label>
  <textarea id="news-body" name="body_html" data-editorjs="off" data-news-body data-editor-variables="<?= e(json_encode($variables,JSON_THROW_ON_ERROR)) ?>"><?= e($news['body_html']) ?></textarea>
  <div hidden><input type="file" accept="image/png,image/jpeg,image/webp" data-news-file multiple></div>
  <div data-news-upload-status role="status" aria-live="polite"></div>
 </div>
</section>
<div class="wc-actions uk-margin-top"><button class="wc-button wc-button--primary" type="submit">Speichern</button><?php if($news['id']): ?><?= Ui::button('News ansehen','/system/news/show?id='.(int)$news['id'],'secondary','file-text') ?><?php endif; ?></div>
</form>
<script src="<?= e($asset('/vendor/jodit-news/jodit.min.js')) ?>"></script>
<script src="<?= e($asset('/assets/admin/news-editor.js')) ?>"></script>
<?php page_end(); ?>
