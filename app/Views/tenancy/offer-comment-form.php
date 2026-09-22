<?php use App\Admin\Ui; ?>
<?php if(isset($_GET['comment_saved'])): Ui::alertSaved(); endif; ?>
<form method="post" action="/system/offers/comment-create" class="wc-stack wc-stack--vertical">
<?= csrf_field() ?><?php foreach($commentFields as $key=>$value): ?><input type="hidden" name="<?= e($key) ?>" value="<?= e($value) ?>"><?php endforeach; ?>
<label class="wc-field" for="tenant-offer-comment"><span class="wc-field__label">Neuer Kommentar</span><textarea class="wc-textarea" id="tenant-offer-comment" name="comment_text" rows="4" maxlength="10000" required></textarea></label>
<p class="wc-field__help">Der Kommentar wird intern am Angebot gespeichert. In dieser lokalen Ausbaustufe werden kein Lead und keine Benachrichtigung erzeugt.</p>
<div class="wc-stack"><?= Ui::button('Kommentar speichern','','secondary','comment',['type'=>'submit']) ?></div>
</form>
