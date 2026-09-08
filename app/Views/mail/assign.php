<?php
declare(strict_types=1);
        $contentLabel = $content === 'mail' ? 'Mail' : 'Anhang';
        $targetLabel = $target === 'customer' ? 'Unternehmen' : 'Lead';
        \page_start($contentLabel.' zuordnen', $contentLabel.' aus WeMail einem bestehenden '.$targetLabel.' zuordnen.');
        if (!empty($_GET['error'])) { echo '<div class="uk-alert-danger" uk-alert>'.\e((string)$_GET['error']).'</div>'; }
        echo '<div class="w-actionbar"><div><h2 class="w-card-title">'.$contentLabel.' zu bestehendem '.$targetLabel.'</h2><p class="w-card-subtitle">'.\e((string)($message['subject'] ?? '(ohne Betreff)')).'</p></div><div class="w-actions"><a class="wc-button wc-button--secondary" href="'.\e($backUrl).'">Zurück zu WeMail</a></div></div>';
        if ($content === 'attachments' && empty($message['hasAttachments'])) {
            echo '<div class="uk-alert-warning" uk-alert>Diese Nachricht enthält keine Anhänge.</div>';
        } else {
            echo '<form method="post" action="/mail/assign" class="uk-card uk-card-default uk-card-body w-card">'.\csrf_field().'<input type="hidden" name="message_id" value="'.\e($messageId).'"><input type="hidden" name="connection_id" value="'.(int)$context['selection']['connection_id'].'"><input type="hidden" name="mailbox_id" value="'.(int)$context['selection']['mailbox_id'].'"><input type="hidden" name="folder_id" value="'.\e((string)$context['selection']['folder_id']).'"><input type="hidden" name="assign_to" value="'.\e($target).'"><input type="hidden" name="content" value="'.\e($content).'">';
            echo '<label>'.$targetLabel.' auswählen</label><select class="uk-select" name="target_id" required><option value="">Bitte wählen</option>';
            foreach ($target === 'customer' ? $customers : $leads as $item) {
                $label = $target === 'customer' ? (string)$item['name'] : '#'.(int)$item['id'].' · '.(string)$item['customer_name'].' · '.(string)$item['subject'];
                echo '<option value="'.(int)$item['id'].'"'.\selected($selectedTargetId, (int)$item['id']).'>'.\e($label).'</option>';
            }
            echo '</select><div class="uk-margin-top"><button class="wc-button wc-button--primary'.($content === 'attachments' ? ' wemail-attachment-save' : '').'" type="submit">'.($content === 'mail' ? '<span uk-icon="mail"></span> Mail zuordnen' : 'Anhänge speichern').'</button></div></form>';
        }
        \page_end();
