<?php
declare(strict_types=1);

namespace App\Views;


final class M365MailboxRenderer
{
    public static function selection(array $selection,array $folders,string $q,bool $onlyAttachments,string $action,string $extraHidden=''): string {
        $connectionId=(int)$selection['connection_id'];$mailboxId=(int)$selection['mailbox_id'];$folderId=(string)$selection['folder_id'];
        $html='<form method="get" action="'.e($action).'" class="uk-card uk-card-default uk-card-body w-card uk-margin"><div class="uk-grid-small uk-flex-bottom" uk-grid>'.$extraHidden;
        $html.='<div class="uk-width-1-3@m"><label>Microsoft-Konto</label><select class="uk-select" name="connection_id" id="m365MailConnection">';
        foreach($selection['connections'] as $c){$label=trim((string)($c['display_name']??''));if($label==='')$label=(string)$c['microsoft_email'];$html.='<option value="'.(int)$c['id'].'"'.selected($connectionId,(int)$c['id']).'>'.e($label.' · '.$c['microsoft_email']).'</option>';}
        $html.='</select></div><div class="uk-width-1-3@m"><label>Postfach</label><select class="uk-select" name="mailbox_id" id="m365MailMailbox">';
        foreach($selection['mailboxes'] as $m){$label=trim((string)($m['display_name']??''));if($label==='')$label=(string)$m['mailbox_address'];$kind=(string)$m['mailbox_type']==='shared'?'Shared Mailbox':'Persönlich';$html.='<option value="'.(int)$m['id'].'" data-connection="'.(int)$m['connection_id'].'"'.selected($mailboxId,(int)$m['id']).'>'.e($label.' · '.$kind).'</option>';}
        $html.='</select></div><div class="uk-width-1-3@m"><label>Ordner</label><select class="uk-select" name="folder_id">';
        if(!$folders)$html.='<option value="inbox">Posteingang</option>';else foreach($folders as $f){$fid=(string)$f['id'];$name=(string)($f['displayName']??$fid);$html.='<option value="'.e($fid).'"'.selected($folderId,$fid).'>'.e($name).'</option>';}
        $html.='</select></div><div class="uk-width-expand@m"><label>Outlook durchsuchen</label><input class="uk-input" name="q" value="'.e($q).'" placeholder="Betreff, Absender oder Inhalt …"></div><div class="uk-width-auto@m"><label class="uk-display-block"><input class="uk-checkbox" type="checkbox" name="has_attachments" value="1"'.($onlyAttachments?' checked':'').'> nur mit Anhängen</label></div><div class="uk-width-auto@m"><button class="uk-button w-primary"><span uk-icon="search"></span> E-Mails laden</button></div></div></form>';
        $html.='<script>(function(){var c=document.getElementById("m365MailConnection"),m=document.getElementById("m365MailMailbox");if(!c||!m)return;function filter(){var first=null;Array.from(m.options).forEach(function(o){var show=o.dataset.connection===c.value;o.hidden=!show;o.disabled=!show;if(show&&!first)first=o;});if(!m.selectedOptions.length||m.selectedOptions[0].disabled){if(first)first.selected=true;}}c.addEventListener("change",function(){filter();this.form.submit();});m.addEventListener("change",function(){this.form.submit();});filter();})();</script>';
        return $html;
    }

    public static function senderSelect(array $options,?array $selected,string $name='sender_mailbox_id'): string {
        if(!$options)return '<div class="uk-alert-warning" uk-alert>Kein Microsoft-Absender verfügbar. <a href="/system/leads/mail-accounts">Microsoft-Mailkonten verwalten</a>.</div>';
        $selectedId=(int)($selected['id']??0);$html='<label>Absender / Microsoft-Postfach</label><select class="uk-select" name="'.e($name).'" required>';
        foreach($options as $option){$label=trim((string)($option['display_name']??''))?:((string)$option['mailbox_address']);$kind=(string)$option['mailbox_type']==='shared'?'Shared Mailbox':'Persönliches Postfach';$account=(string)($option['connection_email']??'');$html.='<option value="'.(int)$option['id'].'"'.selected($selectedId,(int)$option['id']).'>'.e($label.' <'.$option['mailbox_address'].'> · '.$kind.' · Konto '.$account).'</option>';}
        return $html.'</select><div class="w-small w-muted uk-margin-small-top">Das gelesene Postfach und der Versandabsender sind unabhängig voneinander.</div>';
    }
}
