<?php

// v1359: Kommentare und Angebotsnotizen werden als klar getrennte, kompakte Chronik dargestellt.
// Die Textausgabe verwendet bewusst kein white-space:pre-wrap, da nl2br()/Editor.js
// sonst doppelte Zeilenabstände erzeugen kann.
$offerCommentsHtml = '<div class="wc-card wc-offer-comments">';
$offerCommentsHtml .= '<div class="wc-offer-comments__header"><div><div class="wc-offer-comments__eyebrow">Kommunikation</div><h2 class="wc-offer-comments__title">Kommentare und Notizen</h2><p class="wc-offer-comments__subtitle">Eine Angebotsnotiz bleibt nur im Angebot. Ein Lead-Kommentar wird zusätzlich in der Kunden- und Lead-Historie geführt.</p></div><a class="wc-button wc-button--secondary" href="/system/leads?offer_id='.$offerId.'"><span uk-icon="history"></span> Leads zum Angebot</a></div>';
$offerLeadAction = '/system/offers/comment-create/';
$offerNoteAction = '/system/offers/note-create/';
$offerCommentSubmitJs = '(function(btn,action,label){var f=btn.form||document.getElementById("offerCommentCreateForm");var t=document.getElementById("offerCommentText");var s=document.getElementById("offerCommentSubmitState");var v=(t&&t.value?t.value:"").trim();if(!v){if(s){s.textContent="Bitte zuerst einen Kommentar oder eine Notiz eingeben.";}if(window.UIkit&&UIkit.notification){UIkit.notification({message:"Bitte zuerst einen Kommentar oder eine Notiz eingeben.",status:"warning",pos:"bottom-right"});}else{alert("Bitte zuerst einen Kommentar oder eine Notiz eingeben.");}if(t){t.focus();}return false;}if(f){f.action=action;}if(s){s.textContent=label;}btn.disabled=true;btn.innerHTML=label;if(f){HTMLFormElement.prototype.submit.call(f);}return false;})(this,';
$offerNoteButtonOnclick = $offerCommentSubmitJs.json_encode($offerNoteAction, JSON_UNESCAPED_SLASHES).',"Notiz wird gespeichert …")';
$offerLeadButtonOnclick = $offerCommentSubmitJs.json_encode($offerLeadAction, JSON_UNESCAPED_SLASHES).',"Kommentar wird als Lead gespeichert …")';
if ($canNote || $canLead) $offerCommentsHtml .= '<form method="post" action="/system/offers/comment-create/" class="wc-offer-comments__composer" id="offerCommentCreateForm" data-offer-comment-form="1">'.$csrfField.'<input type="hidden" name="offer_id" value="'.$offerId.'"><label class="wc-label" for="offerCommentText">Neuer Kommentar oder neue Notiz</label><textarea class="uk-textarea wc-textarea wc-offer-comments__textarea" id="offerCommentText" name="comment_text" placeholder="Kommentar, Rückmeldung oder interne Abstimmung zum Angebot erfassen …" rows="4" data-editorjs="off" data-plain-text="1"></textarea><div class="wc-offer-comments__composer-footer"><div class="wc-offer-comments__composer-help"><span uk-icon="info"></span><span><strong>Notiz:</strong> nur im Angebot sichtbar. <strong>Lead-Kommentar:</strong> zusätzlich mit Kunde und Angebot verknüpft.</span></div><div class="wc-offer-comments__buttons">'.($canNote?'<button class="wc-button wc-button--secondary" id="offerNoteSubmitButton" type="submit" formaction="/system/offers/note-create/" onclick="'.e($offerNoteButtonOnclick).'"><span uk-icon="file-edit"></span> Als Notiz speichern</button>':'').($canLead?'<button class="wc-button wc-button--primary" id="offerCommentSubmitButton" type="submit" formaction="/system/offers/comment-create/" onclick="'.e($offerLeadButtonOnclick).'"><span uk-icon="plus-circle"></span> Als Lead-Kommentar speichern</button>':'').'</div></div><div class="wc-form-message" id="offerCommentSubmitState" aria-live="polite"></div></form><script>(function(){var f=document.getElementById("offerCommentCreateForm");if(!f)return;var t=document.getElementById("offerCommentText"),s=document.getElementById("offerCommentSubmitState");function warn(){if(s){s.textContent="Bitte zuerst einen Kommentar oder eine Notiz eingeben.";}if(window.UIkit&&UIkit.notification){UIkit.notification({message:"Bitte zuerst einen Kommentar oder eine Notiz eingeben.",status:"warning",pos:"bottom-right"});}else{alert("Bitte zuerst einen Kommentar oder eine Notiz eingeben.");}if(t)t.focus();}f.addEventListener("submit",function(ev){var val=(t&&t.value?t.value:"").trim();if(!val){ev.preventDefault();warn();return false;}var btn=ev.submitter||null;if(btn&&!btn.disabled){btn.disabled=true;btn.innerHTML=(btn.id==="offerNoteSubmitButton"?"Notiz wird gespeichert …":"Kommentar wird als Lead gespeichert …");}if(s){s.textContent=(btn&&btn.id==="offerNoteSubmitButton"?"Notiz wird gespeichert …":"Kommentar wird als Lead gespeichert …");}});})();</script>';
if ($offerNotes || $offerCommentLeads) {
    $offerCommentsHtml .= '<div class="wc-offer-comments__history" aria-label="Kommentar- und Notizverlauf">';
    if ($offerNotes) {
        $offerCommentsHtml .= '<div class="wc-offer-comments__section"><div class="wc-offer-comments__section-title"><span>Angebotsnotizen</span><span class="wc-badge wc-badge--neutral">'.count($offerNotes).'</span></div><div class="wc-offer-comments__feed">';
        foreach ($offerNotes as $offerNote) {
            $noteUser = trim((string)($offerNote['user_name'] ?? ''));
            $noteCreated = $offerNote['created_label'];
            $offerCommentsHtml .= '<article class="wc-offer-comment wc-offer-comment--note"><div class="wc-offer-comment__icon" aria-hidden="true"><span uk-icon="file-edit"></span></div><div class="wc-offer-comment__body"><header class="wc-offer-comment__header"><div><div class="wc-offer-comment__type">Angebotsnotiz</div><div class="wc-offer-comment__scope">Nur in diesem Angebot sichtbar</div></div><div class="wc-offer-comment__meta"><span><span uk-icon="user"></span> '.e($noteUser !== '' ? $noteUser : 'Benutzer unbekannt').'</span><time><span uk-icon="clock"></span> '.e($noteCreated).'</time></div></header><div class="wc-offer-comment__content">'.$offerNote['content_html'].'</div></div></article>';
        }
        $offerCommentsHtml .= '</div></div>';
    }
    if ($offerCommentLeads) {
        $offerCommentsHtml .= '<div class="wc-offer-comments__section"><div class="wc-offer-comments__section-title"><span>Lead-Kommentare</span><span class="wc-badge wc-badge--neutral">'.count($offerCommentLeads).'</span></div><div class="wc-offer-comments__feed">';
        foreach ($offerCommentLeads as $commentLead) {
            $commentLeadId = (int)($commentLead['id'] ?? 0);
            $commentUser = trim((string)($commentLead['user_name'] ?? ''));
            $commentCreated = $commentLead['created_label'];
            $commentStatus = $commentLead['status_label'];
            $offerCommentsHtml .= '<article class="wc-offer-comment wc-offer-comment--lead"><div class="wc-offer-comment__icon" aria-hidden="true"><span uk-icon="comment"></span></div><div class="wc-offer-comment__body"><header class="wc-offer-comment__header"><div><div class="wc-offer-comment__type">Lead-Kommentar <span class="wc-offer-comment__reference">#'.(int)$commentLeadId.'</span></div><div class="wc-offer-comment__scope">Mit Kunde und Angebot verknüpft</div></div><div class="wc-offer-comment__meta"><span><span uk-icon="user"></span> '.e($commentUser !== '' ? $commentUser : 'Benutzer unbekannt').'</span><time><span uk-icon="clock"></span> '.e($commentCreated).'</time><span class="wc-badge wc-badge--info">'.e($commentStatus).'</span></div></header><div class="wc-offer-comment__content">'.$commentLead['content_html'].'</div><footer class="wc-offer-comment__actions"><a class="wc-button wc-button--secondary wc-button--small" href="/system/leads/show?id='.(int)$commentLeadId.'"><span uk-icon="arrow-right"></span> Lead öffnen</a></footer></div></article>';
        }
        $offerCommentsHtml .= '</div></div>';
    }
    $offerCommentsHtml .= '</div>';
} else {
    $offerCommentsHtml .= '<div class="wc-empty wc-offer-comments__empty"><span uk-icon="comment"></span><strong class="wc-empty__title">Noch keine Kommentare oder Notizen</strong>'.(($canNote || $canLead)?'<span>Der erste Eintrag kann oben erfasst und wahlweise nur im Angebot oder zusätzlich als Lead gespeichert werden.</span>':'').'</div>';
}
$offerCommentsHtml .= '</div>';
echo $offerCommentsHtml;
