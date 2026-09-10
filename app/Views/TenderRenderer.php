<?php

declare(strict_types=1);

namespace App\Views;

use App\Admin\Ui;
use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use App\Core\Env;
use DateInterval;
use DateTimeImmutable;
use PDO;
use RuntimeException;
use Throwable;

final class TenderRenderer
{
    public static function datetimeLabel(?DateTimeImmutable $dt): string {
        return $dt ? $dt->format('d.m.Y H:i') : '—';
    }

    public static function datetimeBreakHtml(?DateTimeImmutable $dt): string {
        if (!$dt) { return '—'; }
        return '<span style="display:inline-block"><span style="display:block">'.e($dt->format('d.m.Y')).'</span><span class="w-small w-muted" style="display:block">'.e($dt->format('H:i')).'</span></span>';
    }

    public static function deadlineBreakHtml($value): string {
        $raw = trim((string)$value);
        if ($raw === '' || $raw === '0000-00-00 00:00:00') { return '—'; }
        try { return \App\Views\TenderRenderer::datetimeBreakHtml(new DateTimeImmutable($raw)); }
        catch (Throwable) { return e($raw); }
    }

    public static function renderGeneralReminders(PDO $pdo, array $tender): void {
        $tenderId = (int)($tender['id'] ?? 0);
        $st = $pdo->prepare('SELECT * FROM tender_general_reminders WHERE tender_id=:id ORDER BY status_code ASC, reminder_kind ASC, offset_unit ASC, offset_value ASC, id ASC');
        $st->execute([':id'=>$tenderId]);
        $rules = $st->fetchAll() ?: [];
        $deadline = \App\Services\TenderReminderService::submissionDeadlineAt($tender);
        $created = null;
        $createdRaw = trim((string)($tender['created_at'] ?? ''));
        if ($createdRaw !== '' && $createdRaw !== '0000-00-00 00:00:00') { try { $created = new DateTimeImmutable($createdRaw); } catch (Throwable) { $created = null; } }
        $today = (new DateTimeImmutable('today'))->setTime(0, 0, 0);
        $timeline = [];
        $sortIndex = 0;
        $timeline[] = [
            'kind' => 'start',
            'ts' => $created ? $created->getTimestamp() : 0,
            'sort' => $sortIndex++,
            'date' => $created ? $created->format('d.m.Y H:i') : '—',
            'title' => 'Ausschreibung erstellt',
            'meta' => 'Start des Projekts im System',
            'state' => $created ? 'seit '.max(0, (int)$created->setTime(0,0,0)->diff($today)->format('%r%a')).' Tagen im System' : 'Erstelldatum nicht verfügbar',
            'distance' => 'Projektstart',
            'status' => 'done',
            'rule' => null,
        ];
        $deadlineDistanceForToday = 'Aktueller Stand';
        if ($deadline) {
            $daysToDeadlineNow = (int)$today->diff($deadline->setTime(0, 0, 0))->format('%r%a');
            if ($daysToDeadlineNow > 0) { $deadlineDistanceForToday = 'noch '.$daysToDeadlineNow.' '.($daysToDeadlineNow === 1 ? 'Tag' : 'Tage').' bis zur Abgabefrist'; }
            elseif ($daysToDeadlineNow < 0) { $abs = abs($daysToDeadlineNow); $deadlineDistanceForToday = $abs.' '.($abs === 1 ? 'Tag' : 'Tage').' nach Abgabefrist'; }
            else { $deadlineDistanceForToday = 'heute ist Abgabefrist'; }
        }
        $timeline[] = [
            'kind' => 'current',
            'ts' => (new DateTimeImmutable('now'))->getTimestamp(),
            'sort' => $sortIndex++,
            'date' => (new DateTimeImmutable('today'))->format('d.m.Y'),
            'title' => 'Heute',
            'meta' => 'Aktueller Stand im Projekt',
            'state' => 'aktuelles Datum',
            'distance' => $deadlineDistanceForToday,
            'status' => 'current',
            'rule' => null,
        ];
        foreach ($rules as $rule) {
            $due = \App\Services\TenderReminderService::generalReminderDueAt($tender, $rule);
            $active = (string)($rule['status_code'] ?? 'active') === 'active';
            $title = trim((string)($rule['title'] ?? '')) ?: \App\Services\TenderReminderService::generalReminderKindLabel((string)$rule['reminder_kind']);
            $stateLabel = \App\Services\TenderReminderService::generalReminderDueStateLabel($tender, $rule);
            $timeline[] = [
                'kind' => 'reminder',
                'ts' => $due ? $due->getTimestamp() : PHP_INT_MAX - 1000 + $sortIndex,
                'sort' => $sortIndex++,
                'date' => \App\Views\TenderRenderer::datetimeLabel($due),
                'title' => $title,
                'meta' => \App\Services\TenderReminderService::generalReminderKindLabel((string)$rule['reminder_kind']).' · '.\App\Services\TenderReminderService::generalReminderRecipientLabel((string)$rule['recipient_mode']),
                'state' => $stateLabel,
                'distance' => \App\Services\TenderReminderService::generalReminderDeadlineDistanceLabel($tender, $rule),
                'status' => $active ? ($due ? ((int)$today->diff($due->setTime(0,0,0))->format('%r%a') < 0 ? 'past' : ((int)$today->diff($due->setTime(0,0,0))->format('%r%a') === 0 ? 'today' : 'future')) : 'open') : 'inactive',
                'rule' => $rule,
            ];
        }
        if ($deadline) {
            $deadlineDay = $deadline->setTime(0, 0, 0);
            $daysToDeadline = (int)$today->diff($deadlineDay)->format('%r%a');
            if ($daysToDeadline > 0) { $deadlineState = 'noch '.$daysToDeadline.' '.($daysToDeadline === 1 ? 'Tag' : 'Tage').' bis zur Abgabefrist'; }
            elseif ($daysToDeadline < 0) { $abs = abs($daysToDeadline); $deadlineState = 'seit '.$abs.' '.($abs === 1 ? 'Tag' : 'Tagen').' abgelaufen'; }
            else { $deadlineState = 'heute ist Abgabefrist'; }
            $timeline[] = [
                'kind' => 'deadline',
                'ts' => $deadline->getTimestamp(),
                'sort' => $sortIndex++,
                'date' => $deadline->format('d.m.Y H:i'),
                'title' => 'Abgabefrist',
                'meta' => 'Stichtag für die Angebotsabgabe',
                'state' => $deadlineState,
                'distance' => 'Frist',
                'status' => $daysToDeadline < 0 ? 'past' : ($daysToDeadline === 0 ? 'today' : 'deadline'),
                'rule' => null,
            ];
        }
        usort($timeline, static function(array $a, array $b): int {
            $cmp = ((int)$a['ts']) <=> ((int)$b['ts']);
            return $cmp !== 0 ? $cmp : (((int)$a['sort']) <=> ((int)$b['sort']));
        });
        echo '<div id="tender-general-reminders" class="uk-card uk-card-default uk-card-body w-card uk-margin-top"><div class="w-actionbar uk-margin-remove"><div><h2 class="w-card-title">Reminder</h2><p class="w-card-subtitle">Vertikale Projekt-Timeline von der Erstellung bis zur Abgabe und Folgejahr-Erinnerung.</p></div><div><span class="uk-label">'.count($rules).' Reminder</span></div></div>';
        if (!$deadline) { echo '<div class="uk-alert-warning uk-margin-small-top" uk-alert>Für berechnete Reminder muss eine Abgabefrist gesetzt sein.</div>'; }
        echo '<div class="w-tender-timeline uk-margin-top">';
        foreach ($timeline as $event) {
            $statusClass = preg_replace('/[^a-z0-9_-]/i', '', (string)$event['status']);
            $kindClass = preg_replace('/[^a-z0-9_-]/i', '', (string)$event['kind']);
            $rule = $event['rule'];
            if (is_array($rule)) {
                $rid = (int)($rule['id'] ?? 0);
                $active = (string)($rule['status_code'] ?? 'active') === 'active';
                $due = \App\Services\TenderReminderService::generalReminderDueAt($tender, $rule);
                $dueLabel = \App\Views\TenderRenderer::datetimeLabel($due);
                $distanceLabel = \App\Services\TenderReminderService::generalReminderDeadlineDistanceLabel($tender, $rule);
                $stateLabel = \App\Services\TenderReminderService::generalReminderDueStateLabel($tender, $rule);
                $sentLabel = !empty($rule['last_sent_at']) ? date('d.m.Y H:i', strtotime((string)$rule['last_sent_at'])) : 'noch nicht gesendet';
                echo '<details id="tender-reminder-'.$rid.'" class="w-tender-timeline-item w-tender-timeline-reminder is-'.$statusClass.'" data-reminder-closed="1">';
                echo '<summary class="w-tender-timeline-summary"><div class="w-tender-timeline-marker"><span uk-icon="bell"></span></div><div class="w-tender-timeline-date"><strong>'.e((string)$event['date']).'</strong><span>'.e($stateLabel).'</span></div><div class="w-tender-timeline-content"><div class="w-tender-timeline-title">'.e((string)$event['title']).'</div><div class="w-tender-timeline-meta">'.e((string)$event['meta']).'</div></div><div class="w-tender-timeline-tags"><span class="w-tender-pill primary">'.e($distanceLabel).'</span><span class="w-tender-pill">'.($active?'Aktiv':'Inaktiv').'</span><span class="w-tender-pill">'.(int)($rule['sent_count'] ?? 0).'x</span></div></summary>';
                echo '<div class="w-tender-timeline-edit">';
                echo '<div class="w-tender-reminder-real-grid uk-margin-small-bottom">';
                echo '<div><span>Reminder-Datum</span><strong>'.e($dueLabel).'</strong><small>'.e($stateLabel).'</small></div>';
                echo '<div><span>Abgabefrist</span><strong>'.\App\Views\TenderRenderer::datetimeBreakHtml($deadline).'</strong><small>'.e($distanceLabel).'</small></div>';
                echo '<div><span>Empfänger</span><strong>'.e(\App\Services\TenderReminderService::generalReminderRecipientLabel((string)$rule['recipient_mode'])).'</strong><small>'.($active?'aktiv':'inaktiv').'</small></div>';
                echo '<div><span>Versand</span><strong>'.e($sentLabel).'</strong><small>'.(int)($rule['sent_count'] ?? 0).' Versand(e)</small></div>';
                echo '</div>';
                echo '<form method="post" action="/admin/tenders/reminder-save" class="uk-margin-small-top">'.csrf_field().'<input type="hidden" name="tender_id" value="'.$tenderId.'"><input type="hidden" name="reminder_id" value="'.$rid.'"><div class="uk-grid-small" uk-grid>';
                echo '<div class="uk-width-1-3@m"><label>Titel</label><input class="uk-input" name="title" value="'.e((string)$rule['title']).'" placeholder="z. B. finale Abgabe prüfen"></div>';
                echo '<div class="uk-width-1-3@m"><label>Typ</label><select class="uk-select" name="reminder_kind">'.\App\Views\TenderRenderer::optionsHtml(\App\Services\TenderReminderService::generalReminderKinds(), (string)$rule['reminder_kind']).'</select></div>';
                echo '<div class="uk-width-1-6@m"><label>x</label><input class="uk-input" type="number" min="0" max="365" name="offset_value" value="'.(int)($rule['offset_value'] ?? 0).'"></div>';
                echo '<div class="uk-width-1-6@m"><label>Einheit</label><select class="uk-select" name="offset_unit">'.\App\Views\TenderRenderer::optionsHtml(\App\Services\TenderReminderService::generalReminderUnits(), (string)$rule['offset_unit']).'</select></div>';
                echo '<div class="uk-width-1-3@m"><label>Empfänger</label><select class="uk-select" name="recipient_mode">'.\App\Views\TenderRenderer::optionsHtml(\App\Services\TenderReminderService::generalReminderRecipients(), (string)$rule['recipient_mode']).'</select></div>';
                echo '<div class="uk-width-1-3@m"><label>Status</label><select class="uk-select" name="status_code"><option value="active"'.selected((string)$rule['status_code'],'active').'>Aktiv</option><option value="inactive"'.selected((string)$rule['status_code'],'inactive').'>Inaktiv</option></select></div>';
                echo '<div class="uk-width-1-3@m"><label>Berechnung</label><div class="w-soft uk-padding-small">'.e($dueLabel).' · '.e($distanceLabel).'</div></div>';
                echo '</div><div class="uk-margin-small-top uk-flex uk-flex-between uk-flex-middle"><button class="uk-button w-primary uk-button-small"><span uk-icon="check"></span> Reminder speichern</button><button class="uk-button uk-button-danger uk-button-small" type="submit" formaction="/admin/tenders/reminder-delete" onclick="return confirm(&quot;Reminder löschen?&quot;);"><span uk-icon="trash"></span> Löschen</button></div></form>';
                echo '</div></details>';
            } else {
                $icon = $event['kind'] === 'deadline' ? 'future' : ($event['kind'] === 'current' ? 'clock' : 'check');
                echo '<div class="w-tender-timeline-item w-tender-timeline-fixed is-'.$statusClass.' kind-'.$kindClass.'"><div class="w-tender-timeline-summary"><div class="w-tender-timeline-marker"><span uk-icon="'.$icon.'"></span></div><div class="w-tender-timeline-date"><strong>'.e((string)$event['date']).'</strong><span>'.e((string)$event['state']).'</span></div><div class="w-tender-timeline-content"><div class="w-tender-timeline-title">'.e((string)$event['title']).'</div><div class="w-tender-timeline-meta">'.e((string)$event['meta']).'</div></div><div class="w-tender-timeline-tags"><span class="w-tender-pill">'.e((string)$event['distance']).'</span></div></div></div>';
            }
        }
        echo '</div>';
        if (!$rules) { echo '<div class="w-empty uk-margin-small-top">Noch keine allgemeinen Reminder angelegt.</div>'; }
        echo '<hr><details id="tender-reminder-new" class="uk-margin-small-top"><summary style="list-style:none;cursor:pointer;display:inline-flex;align-items:center;gap:8px"><span class="uk-button w-primary uk-button-small"><span uk-icon="plus"></span> Neuen Reminder hinzufügen</span></summary>';
        echo '<div class="w-soft uk-padding-small uk-margin-small-top"><form method="post" action="/admin/tenders/reminder-save">'.csrf_field().'<input type="hidden" name="tender_id" value="'.$tenderId.'"><div class="uk-grid-small" uk-grid>';
        echo '<div class="uk-width-1-3@m"><label>Titel</label><input class="uk-input" name="title" placeholder="z. B. Abgabe vorbereiten"></div><div class="uk-width-1-3@m"><label>Typ</label><select class="uk-select" name="reminder_kind"><option value="deadline_before">x Tage vor Abgabe</option><option value="deadline_followup">Folgereminder für rechtzeitige Abgabe</option><option value="annual_followup">Folgejahr-Reminder</option></select></div><div class="uk-width-1-6@m"><label>x</label><input class="uk-input" type="number" min="0" max="365" name="offset_value" value="3"></div><div class="uk-width-1-6@m"><label>Einheit</label><select class="uk-select" name="offset_unit"><option value="days">Tage</option><option value="months">Monate</option></select></div><div class="uk-width-1-3@m"><label>Empfänger</label><select class="uk-select" name="recipient_mode">'.\App\Views\TenderRenderer::optionsHtml(\App\Services\TenderReminderService::generalReminderRecipients(), 'processor').'</select></div><div class="uk-width-1-3@m"><label>Status</label><select class="uk-select" name="status_code"><option value="active">Aktiv</option><option value="inactive">Inaktiv</option></select></div><div class="uk-width-1-3@m uk-flex uk-flex-bottom"><button class="uk-button w-primary uk-width-1-1"><span uk-icon="check"></span> Reminder speichern</button></div>';
        echo '</div><div class="w-small w-muted uk-margin-small-top">Hinweis: Folgejahr-Reminder werden nach der Abgabefrist berechnet, z. B. 10 Monate nach Abgabe.</div></form></div></details></div>';
    }

    public static function richHtml(?string $value, string $emptyHtml = '<span class="w-muted">—</span>'): string {
        $value = trim((string)$value);
        if ($value === '') { return $emptyHtml; }
        $decoded = json_decode($value, true);
        if (is_array($decoded) && isset($decoded['blocks']) && is_array($decoded['blocks'])) {
            if (function_exists('editorjs_has_visible_content') && !editorjs_has_visible_content($value)) { return $emptyHtml; }
            $html = function_exists('editorjs_html') ? trim((string)editorjs_html($value)) : '';
            if ($html !== '') { return '<div class="w-editor-content">'.$html.'</div>'; }
            $plain = function_exists('editorjs_plain_text') ? trim((string)editorjs_plain_text($value)) : '';
            if ($plain === '' && is_callable([\App\Services\MailEditorService::class, 'plain'])) { $plain = trim((string)\App\Services\MailEditorService::plain($value)); }
            return $plain !== '' ? '<div class="w-editor-content">'.nl2br(e($plain)).'</div>' : $emptyHtml;
        }
        return '<div class="w-editor-content">'.nl2br(e($value)).'</div>';
    }

    public static function richText(?string $value): string {
        $value = trim((string)$value);
        if ($value === '') { return ''; }
        $decoded = json_decode($value, true);
        if (is_array($decoded) && isset($decoded['blocks']) && is_array($decoded['blocks'])) {
            if (function_exists('editorjs_plain_text')) { return trim((string)editorjs_plain_text($value)); }
            if (is_callable([\App\Services\MailEditorService::class, 'plain'])) { return trim((string)\App\Services\MailEditorService::plain($value)); }
        }
        return trim(html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $value)), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
    }

    public static function optionsHtml(array $items, string $selected=''): string { $html=''; foreach($items as $k=>$v){ $html.='<option value="'.e((string)$k).'"'.selected($selected,(string)$k).'>'.e((string)$v).'</option>'; } return $html; }

    public static function renderApprovalForm(PDO $pdo, int $id): void {
        $t = \App\Services\TenderRepository::full($pdo, $id);
        $recipients = \App\Services\TenderMailService::approvalRecipients($pdo, $t);
        page_start('Freigabe senden', e((string)$t['title']));
        echo '<style>.w-tender-approval-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}.w-tender-approval-option{display:flex;gap:10px;align-items:flex-start;border:1px solid rgba(17,20,41,.10);border-radius:12px;background:#fff;padding:11px 12px}.w-tender-approval-option input{margin-top:4px}.w-tender-approval-option strong{display:block;color:#111429;line-height:1.2}.w-tender-approval-option span{display:block;color:#667085;font-size:.82rem;overflow-wrap:anywhere}.w-tender-approval-option em{display:block;color:#667085;font-size:.76rem;font-style:normal;margin-top:2px}@media(max-width:760px){.w-tender-approval-grid{grid-template-columns:1fr}}</style>';
        echo '<div class="w-actionbar"><div><h2 class="w-card-title uk-margin-remove">Zur Freigabe senden</h2><p class="w-card-subtitle uk-margin-small-top">'.e((string)$t['customer_name']).' · '.e((string)$t['title']).'</p></div><div class="w-actions"><a class="uk-button uk-button-default" href="/admin/tenders/show?id='.$id.'"><span uk-icon="arrow-left"></span> Zur Ausschreibung</a></div></div>';
        if(isset($_GET['approval_failed'])){ echo '<div class="uk-alert-warning" uk-alert>Freigabe konnte nicht gesendet werden. Bitte mindestens einen Empfänger mit gültiger E-Mail auswählen.</div>'; }
        echo '<form method="post" action="/admin/tenders/send-approval" class="uk-card uk-card-default uk-card-body w-card">'.csrf_field().'<input type="hidden" name="tender_id" value="'.$id.'">';
        echo '<h3 class="w-card-title">Interne Ansprechpartner</h3><p class="w-card-subtitle">Wählen Sie die Empfänger aus, die den Freigabelink zur Ausschreibung erhalten sollen.</p>';
        if(!$recipients){
            echo '<div class="w-empty">Keine internen Ansprechpartner oder Benutzer mit gültiger E-Mail vorhanden.</div>';
        } else {
            echo '<div class="w-tender-approval-grid uk-margin-top">';
            foreach($recipients as $recipient){
                echo '<label class="w-tender-approval-option"><input class="uk-checkbox" type="checkbox" name="approval_recipients[]" value="'.e((string)$recipient['email']).'"'.(!empty($recipient['default'])?' checked':'').'><span><strong>'.e((string)$recipient['label']).'</strong><span>'.e((string)$recipient['email']).'</span><em>'.e((string)$recipient['source']).(!empty($recipient['default'])?' · Standardempfänger':'').'</em></span></label>';
            }
            echo '</div>';
        }
        echo '<div class="uk-margin-top uk-flex uk-flex-right uk-grid-small" uk-grid><div><a class="uk-button uk-button-default" href="/admin/tenders/show?id='.$id.'">Abbrechen</a></div><div><button class="uk-button w-primary" type="submit"><span uk-icon="check"></span> Zur Freigabe senden</button></div></div></form>';
        page_end();
        exit;
    }

    public static function renderForm(PDO $pdo, array $tender=[]): void {
        if ((int)($tender['id'] ?? 0) <= 0) {
            if ((int)($tender['processor_contact_id'] ?? 0) <= 0) {
                $tender['processor_contact_id'] = \App\Services\OfferContactDefaultService::userProcessorId($pdo, \current_user_id());
            }
            if ((int)($tender['sales_contact_id'] ?? 0) <= 0) {
                $tender['sales_contact_id'] = \App\Services\OfferContactDefaultService::userSalesId($pdo, \current_user_id());
            }
        }
        [$customers,$customerContacts,$wenzelContacts,$users]=\App\Services\TenderRepository::formSelects($pdo);
        $statusContext=\App\Services\TenderCatalogService::formStatusContext($tender);
        $id=(int)($tender['id'] ?? 0); $isEdit=$id>0;
        $hasPortalPassword=trim((string)($tender['portal_password_encrypted'] ?? ''))!=='';
        $selectedCustomerId=(int)($tender['customer_id'] ?? 0);
        $selectedContactId=(int)($tender['customer_contact_id'] ?? 0);
        $selectedCustomerLabel=trim((string)($tender['customer_name'] ?? '').(((string)($tender['main_customer_number'] ?? ''))!==''?' · '.(string)$tender['main_customer_number']:''));
        foreach($customers as $c){
            if($selectedCustomerLabel!==''){ break; }
            if((int)$c['id']===$selectedCustomerId){
                $selectedCustomerLabel=trim((string)$c['name'].(((string)($c['main_customer_number']??''))!==''?' · '.(string)$c['main_customer_number']:''));
                break;
            }
        }
        $selectedContactLabel=trim((string)($tender['customer_contact_name'] ?? '').(((string)($tender['customer_contact_email'] ?? ''))!==''?' · '.(string)$tender['customer_contact_email']:''));
        foreach(\App\Services\PersonNameService::forList($customerContacts) as $cc){
            if($selectedContactLabel!==''){ break; }
            if((int)$cc['id']===$selectedContactId){
                $selectedContactLabel=trim((trim((string)$cc['name']) ?: 'Kontakt #'.(int)$cc['id']).(((string)($cc['email']??''))!==''?' · '.(string)$cc['email']:''));
                break;
            }
        }
        echo '<form method="post" action="'.($isEdit?'/admin/tenders/edit':'/admin/tenders/create').'" class="uk-card uk-card-default uk-card-body w-card" id="tenderForm">'.csrf_field().($isEdit?'<input type="hidden" name="id" value="'.$id.'">':'');
        echo '<div class="uk-grid-small" uk-grid>';
        echo '<div class="uk-width-1-2@m"><label for="tenderCustomerSearch">Kunde *</label><div class="w-outlook-live-field" id="tenderCustomerPicker"><div class="uk-inline uk-width-1-1"><span class="uk-form-icon" uk-icon="search"></span><input class="uk-input" type="search" id="tenderCustomerSearch" autocomplete="off" placeholder="Firmenname, Kundennummer oder Ort ..." value="'.e($selectedCustomerLabel).'" aria-autocomplete="list" aria-controls="tenderCustomerResults"></div><input type="hidden" name="customer_id" id="tenderCustomerId" value="'.($selectedCustomerId>0?(int)$selectedCustomerId:'').'"><div class="w-lead-live-results" id="tenderCustomerResults" role="listbox"></div><div class="w-lead-selected-value" id="tenderCustomerSelected" aria-live="polite">'.($selectedCustomerLabel!==''?'<strong>'.e($selectedCustomerLabel).'</strong>':'').'</div></div></div>';
        echo '<div class="uk-width-1-2@m"><label for="tenderContactSearch">Ansprechpartner Kunde</label><div class="w-outlook-live-field" id="tenderContactPicker"><div class="uk-inline uk-width-1-1"><span class="uk-form-icon" uk-icon="user"></span><input class="uk-input" type="search" id="tenderContactSearch" autocomplete="off" placeholder="Name, Funktion, E-Mail oder Telefon ..." value="'.e($selectedContactLabel).'" aria-autocomplete="list" aria-controls="tenderContactResults"></div><input type="hidden" name="customer_contact_id" id="tenderContactId" value="'.($selectedContactId>0?(int)$selectedContactId:0).'"><div class="w-lead-live-results" id="tenderContactResults" role="listbox"></div><div class="w-lead-selected-value" id="tenderContactSelected" aria-live="polite">'.($selectedContactLabel!==''?'<strong>'.e($selectedContactLabel).'</strong>':'').'</div></div></div>';
        echo '<div class="uk-width-1-1"><label>Titel *</label><input class="uk-input" name="title" value="'.e((string)($tender['title']??'')).'" required placeholder="z. B. Jahresausschreibung Stückgut AT 2027"></div>';
        echo '<div class="uk-width-1-2@m"><label>Link zur Ausschreibung</label><input class="uk-input" name="tender_link" value="'.e((string)($tender['tender_link']??'')).'" placeholder="https://..."></div>';
        echo '<div class="uk-width-1-4@m"><label>Benutzername Portal</label><input class="uk-input" name="portal_username" value="'.e((string)($tender['portal_username']??'')).'" autocomplete="off" spellcheck="false" placeholder="Benutzername"></div>';
        echo '<div class="uk-width-1-4@m"><label>Passwort Portal</label><input class="uk-input" type="password" name="portal_password" value="" autocomplete="new-password" spellcheck="false" placeholder="'.($hasPortalPassword?'Gespeichertes Passwort beibehalten':'Passwort eingeben').'">'.($hasPortalPassword?'<div class="w-small w-muted uk-margin-small-top">Passwort ist verschlüsselt gespeichert. Leer lassen, um es beizubehalten.</div><label class="w-small uk-display-block uk-margin-small-top"><input class="uk-checkbox" type="checkbox" name="clear_portal_password" value="1"> Gespeichertes Passwort entfernen</label>':'<div class="w-small w-muted uk-margin-small-top">Das Passwort wird verschlüsselt gespeichert und später nicht automatisch angezeigt.</div>').'</div>';
        echo '<div class="uk-width-1-1"><label>Mailtext für Preisabfragen</label><textarea class="uk-textarea w-mail-editor-textarea js-mail-rich-editor" name="price_request_mail_text" rows="5" data-editorjs="on" data-editor-type="mail" placeholder="Guten Tag {name},\n\nbitte prüfen Sie die folgende Ausschreibung und geben Sie uns bis {frist} eine Rückmeldung.">'.e((string)($tender['price_request_mail_text']??'')).'</textarea><div class="w-small w-muted uk-margin-small-top">Verfügbare Variablen: <code>{name}</code>, <code>{ausschreibung}</code>, <code>{kunde}</code>, <code>{frist}</code>. Der Anfrage-Link wird nur bei echten Anfrage-Empfängern automatisch ergänzt.</div></div>';
        echo '<div class="uk-width-1-4@m"><label>Status</label><select class="uk-select" name="status_code">'.\App\Views\TenderRenderer::optionsHtml($statusContext['options'],$statusContext['selected']).'</select><div class="w-small w-muted uk-margin-small-top">Enthält alle Werte der Statusliste; deaktivierte Stati sind gekennzeichnet.</div></div>';
        echo '<div class="uk-width-1-4@m"><label>Priorität</label><select class="uk-select" name="priority_code">'.\App\Views\TenderRenderer::optionsHtml(\App\Services\TenderCatalogService::priorities(),(string)($tender['priority_code']??'normal')).'</select></div>';
        $deadline=!empty($tender['submission_deadline'])?date('Y-m-d\TH:i',strtotime((string)$tender['submission_deadline'])):'';
        echo '<div class="uk-width-1-4@m"><label>Frist der Abgabe</label><input class="uk-input" type="datetime-local" name="submission_deadline" value="'.e($deadline).'"></div>';
        echo '<div class="uk-width-1-4@m"><label>Reminder Tage vorher</label><input class="uk-input" type="number" min="0" max="60" name="reminder_days_before" value="'.(int)($tender['reminder_days_before']??3).'"></div>';
        echo '<div class="uk-width-1-2@m"><label>Innendienst / Verantwortlich</label><select class="uk-select" name="processor_contact_id"><option value="0">Nicht gewählt</option>'; foreach(\App\Services\PersonNameService::forList($wenzelContacts) as $wc){ echo '<option value="'.(int)$wc['id'].'"'.selected((string)($tender['processor_contact_id']??''),(string)$wc['id']).'>'.e($wc['name']).(($wc['email']??'')!==''?' · '.e((string)$wc['email']):'').'</option>'; } echo '</select></div>';
        echo '<div class="uk-width-1-2@m"><label>Außendienst</label><select class="uk-select" name="sales_contact_id"><option value="0">Nicht gewählt</option>'; foreach(\App\Services\PersonNameService::forList($wenzelContacts) as $wc){ echo '<option value="'.(int)$wc['id'].'"'.selected((string)($tender['sales_contact_id']??''),(string)$wc['id']).'>'.e($wc['name']).(($wc['email']??'')!==''?' · '.e((string)$wc['email']):'').'</option>'; } echo '</select></div>';
        echo '<div class="uk-width-1-1"><label>Beschreibung / interne Notiz</label><textarea class="uk-textarea" name="description" rows="5" data-editorjs="off" data-plain-text="1">'.e(\App\Views\TenderRenderer::richText((string)($tender['description']??''))).'</textarea></div>';
        echo '</div><div class="uk-margin-top uk-flex uk-flex-between"><a class="uk-button uk-button-default" href="'.($isEdit?'/admin/tenders/show?id='.$id:'/admin/tenders').'">Zurück</a><button class="uk-button w-primary"><span uk-icon="check"></span> Ausschreibung speichern</button></div></form>';
        echo <<<'HTML'
    <style>
    .w-outlook-live-field{position:relative}
    #tenderCustomerResults,#tenderContactResults{position:absolute;z-index:45;left:0;right:0;margin-top:4px}
    #tenderCustomerSelected,#tenderContactSelected{margin-top:6px}
    </style>
    <script>
    (function(){
      const form=document.getElementById("tenderForm");
      const customerSearch=document.getElementById("tenderCustomerSearch");
      const customerId=document.getElementById("tenderCustomerId");
      const customerResults=document.getElementById("tenderCustomerResults");
      const customerSelected=document.getElementById("tenderCustomerSelected");
      const contactSearch=document.getElementById("tenderContactSearch");
      const contactId=document.getElementById("tenderContactId");
      const contactResults=document.getElementById("tenderContactResults");
      const contactSelected=document.getElementById("tenderContactSelected");
      let customerTimer=null, contactTimer=null, customerController=null, contactController=null;
      function esc(v){return String(v||"").replace(/[&<>"]/g,function(c){return {"&":"&amp;","<":"&lt;",">":"&gt;","\"":"&quot;"}[c]||c;});}
      function close(box){if(box){box.innerHTML="";box.classList.remove("is-open");}}
      function state(box,text){if(!box)return;box.innerHTML='<div class="w-live-result-empty">'+esc(text)+'</div>';box.classList.add("is-open");}
      function resetContact(){
        contactId.value="0";
        contactSearch.value="";
        contactSelected.innerHTML="";
        close(contactResults);
      }
      function chooseCustomer(item){
        customerId.value=String(item.id||"");
        customerSearch.value=String(item.name||item.display||"");
        customerSelected.innerHTML='<strong>'+esc(item.name||item.display||"Kunde")+'</strong>'+(item.subline?'<div class="w-small w-muted">'+esc(item.subline)+'</div>':'');
        close(customerResults);
        resetContact();
      }
      function chooseContact(item){
        contactId.value=String(item.id||"0");
        contactSearch.value=String(item.name||"");
        contactSelected.innerHTML=item.id?'<strong>'+esc(item.name||"Ansprechpartner")+'</strong>'+(item.subline?'<div class="w-small w-muted">'+esc(item.subline)+'</div>':''):"";
        close(contactResults);
      }
      function render(box,items,empty,choose){
        box.innerHTML="";
        box.classList.add("is-open");
        if(!items||!items.length){state(box,empty);return;}
        items.forEach(function(item){
          const btn=document.createElement("button");
          btn.type="button";
          btn.className="w-lead-live-result";
          btn.innerHTML='<strong>'+esc(item.name||item.display||"Eintrag")+'</strong>'+(item.subline?'<br><span class="w-small w-muted">'+esc(item.subline)+'</span>':'');
          btn.addEventListener("click",function(){choose(item);});
          box.appendChild(btn);
        });
      }
      function searchCustomers(){
        const q=customerSearch.value.trim();
        customerId.value="";
        resetContact();
        if(q.length<2){state(customerResults,"Mindestens zwei Zeichen eingeben.");return;}
        if(customerController){customerController.abort();}
        customerController=new AbortController();
        state(customerResults,"Unternehmen werden gesucht ...");
        fetch("/admin/leads/customer-search?q="+encodeURIComponent(q),{credentials:"same-origin",headers:{"Accept":"application/json"},signal:customerController.signal})
          .then(function(response){return response.json();})
          .then(function(data){render(customerResults,data&&data.items?data.items:[],"Kein passender Kunde gefunden.",chooseCustomer);})
          .catch(function(error){if(error&&error.name==="AbortError"){return;}state(customerResults,"Unternehmenssuche derzeit nicht verfügbar.");});
      }
      function searchContacts(){
        const cid=customerId.value;
        const q=contactSearch.value.trim();
        contactId.value="0";
        contactSelected.innerHTML="";
        if(!cid&&q.length<2){state(contactResults,"Zuerst Kunde wählen oder mindestens zwei Zeichen eingeben.");return;}
        if(contactController){contactController.abort();}
        contactController=new AbortController();
        state(contactResults,"Ansprechpartner werden gesucht ...");
        fetch("/admin/leads/contact-search?customer_id="+encodeURIComponent(cid||"")+"&q="+encodeURIComponent(q),{credentials:"same-origin",headers:{"Accept":"application/json"},signal:contactController.signal})
          .then(function(response){return response.json();})
          .then(function(data){render(contactResults,data&&data.items?data.items:[],cid?"Kein passender Ansprechpartner bei diesem Kunden gefunden.":"Kein passender Ansprechpartner gefunden.",chooseContact);})
          .catch(function(error){if(error&&error.name==="AbortError"){return;}state(contactResults,"Kontaktsuche derzeit nicht verfügbar.");});
      }
      if(customerSearch){customerSearch.addEventListener("input",function(){clearTimeout(customerTimer);customerTimer=setTimeout(searchCustomers,220);});customerSearch.addEventListener("focus",function(){if(customerSearch.value.trim().length>=2&&!customerId.value){searchCustomers();}});}
      if(contactSearch){contactSearch.addEventListener("input",function(){clearTimeout(contactTimer);contactTimer=setTimeout(searchContacts,220);});contactSearch.addEventListener("focus",function(){searchContacts();});}
      document.addEventListener("click",function(event){
        const customerBox=document.getElementById("tenderCustomerPicker"), contactBox=document.getElementById("tenderContactPicker");
        if(customerBox&&!customerBox.contains(event.target)){close(customerResults);}
        if(contactBox&&!contactBox.contains(event.target)){close(contactResults);}
      });
      if(form){form.addEventListener("submit",function(event){
        if(!customerId.value){
          event.preventDefault();
          customerSearch.focus();
          state(customerResults,"Bitte einen Kunden aus der Livesuche auswählen.");
        }
      });}
    })();
    </script>
    HTML;
    }

    public static function renderNoteEdit(PDO $pdo, int $noteId): void {
        \App\Services\TenderSchemaService::schemaEnsure($pdo);
        $stmt=$pdo->prepare('SELECT n.*,t.title AS tender_title,c.name AS customer_name
            FROM tender_notes n
            JOIN tenders t ON t.id=n.tender_id
            JOIN customers c ON c.id=t.customer_id
            WHERE n.id=:id LIMIT 1');
        $stmt->execute([':id'=>$noteId]);
        $note=$stmt->fetch();
        if(!$note){ throw new RuntimeException('Notiz nicht gefunden.'); }
        $tenderId=(int)$note['tender_id'];

        $documentStmt=$pdo->prepare('SELECT id,original_name,document_group FROM tender_documents WHERE tender_id=:id ORDER BY document_group,created_at DESC,id DESC');
        $documentStmt->execute([':id'=>$tenderId]);
        $documents=$documentStmt->fetchAll() ?: [];

        $imageStmt=$pdo->prepare('SELECT id FROM tender_note_images WHERE note_id=:note_id AND tender_id=:tender_id ORDER BY id');
        $imageStmt->execute([':note_id'=>$noteId,':tender_id'=>$tenderId]);
        $imageIds=array_map('intval',$imageStmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
        $bodyHtml=\App\Services\TenderNoteService::noteSanitizeHtml((string)$note['body_html'],$imageIds);

        page_start('Notiz bearbeiten', e((string)$note['customer_name']).' · '.e((string)$note['tender_title']));
        echo '<link rel="stylesheet" href="/vendor/jodit/jodit.min.css"><link rel="stylesheet" href="/assets/admin/tender-notes.css?v=1">';
        if(!empty($_GET['error'])){ echo '<div class="uk-alert-danger" uk-alert>'.e((string)$_GET['error']).'</div>'; }
        echo '<div class="w-actionbar"><div><h2 class="w-card-title uk-margin-remove">Notiz bearbeiten</h2><p class="w-card-subtitle uk-margin-small-top">Status, Inhalt, Screenshots und Dokumentbezug anpassen.</p></div><a class="uk-button uk-button-default" href="/admin/tenders/show?id='.$tenderId.'&tab=notes#tender-notes"><span uk-icon="arrow-left"></span> Zum Notizverlauf</a></div>';
        echo '<form method="post" action="/admin/tenders/note-update" class="uk-card uk-card-default uk-card-body w-card" data-tender-note-editor>'.csrf_field().'<input type="hidden" name="note_id" value="'.$noteId.'"><input type="hidden" name="tender_id" value="'.$tenderId.'"><div data-note-image-ids></div>';
        echo '<div class="uk-grid-small" uk-grid><div class="uk-width-1-2@m"><label class="wc-field__label" for="tenderNoteEditStatus">Status</label><select class="wc-select" id="tenderNoteEditStatus" name="status_code">';
        foreach(\App\Services\TenderNoteService::noteStatuses() as $statusCode=>$statusMeta){ echo '<option value="'.e($statusCode).'"'.selected((string)$note['status_code'],$statusCode).'>'.e((string)$statusMeta[0]).'</option>'; }
        echo '</select></div><div class="uk-width-1-2@m"><label class="wc-field__label" for="tenderNoteEditDocument">Bezug auf Dokument</label><select class="wc-select" id="tenderNoteEditDocument" name="document_id"><option value="">Kein Dokumentbezug</option>';
        foreach($documents as $document){ echo '<option value="'.(int)$document['id'].'"'.selected((string)($note['document_id'] ?? ''),(string)$document['id']).'>'.e((string)$document['original_name']).' · '.e(\App\Services\TenderDocumentService::documentGroupLabel((string)$document['document_group'])).'</option>'; }
        echo '</select></div><div class="uk-width-1-1"><label class="wc-field__label" for="tenderNoteEditBody">Notiz</label><textarea class="uk-textarea" id="tenderNoteEditBody" name="body_html" rows="14" data-note-body data-editorjs="off">'.e($bodyHtml).'</textarea></div>';
        echo '<div class="uk-width-1-1"><label class="wc-field__label" for="tenderNoteEditImages">Weitere Bilder oder Screenshots</label>'.Ui::filePicker('note_image_picker[]','tenderNoteEditImages',true,'.jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp').'<div class="wc-field__help">Screenshot mit Cmd+V beziehungsweise Strg+V direkt im Editor einfügen. Aus dem Text entfernte Bilder werden beim Speichern gelöscht.</div><div class="w-small w-muted w-tender-note-image-status" data-note-image-status role="status"></div></div></div>';
        echo '<div class="uk-margin-top uk-flex uk-flex-between"><a class="uk-button uk-button-default" href="/admin/tenders/show?id='.$tenderId.'&tab=notes#tender-notes">Abbrechen</a><button class="uk-button w-primary" type="submit"><span uk-icon="check"></span> Änderungen speichern</button></div></form>';
        echo '<script src="/vendor/jodit/jodit.min.js"></script><script src="/assets/admin/tender-note-editor.js?v=5"></script>';
        page_end();
    }

    public static function renderDetail(PDO $pdo, int $id): void {
        $t=\App\Services\TenderRepository::full($pdo,$id); $counts=\App\Services\TenderRepository::counts($pdo,$id); [$ampel,$ampelText]=\App\Services\TenderRepository::ampel($t,$counts);
        \App\Services\TenderDocumentService::syncResponseDocuments($pdo,$id);
        $requestContactFirst=db_column_exists('wenzel_contacts','first_name')?'wc.first_name':'NULL';
        $requestContactLast=db_column_exists('wenzel_contacts','last_name')?'wc.last_name':'NULL';
        $docs=$pdo->prepare('SELECT d.*, u.name AS user_name, ta.request_id AS response_request_id, wc.name AS response_contact_name, '.$requestContactFirst.' AS response_contact_first_name, '.$requestContactLast.' AS response_contact_last_name FROM tender_documents d LEFT JOIN users u ON u.id=d.uploaded_by LEFT JOIN tender_price_request_message_attachments ta ON ta.id=COALESCE(d.source_message_attachment_id,(SELECT MAX(ta_recent.id) FROM tender_price_request_message_attachments ta_recent WHERE ta_recent.tender_document_id=d.id)) LEFT JOIN tender_price_requests tr ON tr.id=ta.request_id LEFT JOIN wenzel_contacts wc ON wc.id=tr.assigned_contact_id WHERE d.tender_id=:id ORDER BY (ta.request_id IS NOT NULL) DESC,d.created_at DESC,d.id DESC'); $docs->execute([':id'=>$id]); $documents=$docs->fetchAll() ?: [];
        $seenRequestDocuments=[];
        $documents=array_values(array_filter($documents,static function(array $document) use (&$seenRequestDocuments): bool {
            if((string)($document['document_group'] ?? '')!=='request'){ return true; }
            $key=mb_strtolower(trim((string)($document['original_name'] ?? ''))).'|'.(int)($document['size_bytes'] ?? 0).'|'.(string)($document['created_at'] ?? '');
            if(isset($seenRequestDocuments[$key])){ return false; }
            $seenRequestDocuments[$key]=true;
            return true;
        }));
        $counts['docs']=count($documents);
        $progress=\App\Services\TenderRepository::progress($t,$counts);
        $documentsByGroup=\App\Services\TenderDocumentService::documentsByGroup($documents);
        $req=$pdo->prepare('SELECT r.*, wc.name AS contact_name, '.$requestContactFirst.' AS contact_first_name, '.$requestContactLast.' AS contact_last_name, wc.email AS contact_email, u.name AS creator_name, (SELECT COUNT(*) FROM tender_price_request_messages m WHERE m.request_id=r.id) AS message_count FROM tender_price_requests r LEFT JOIN wenzel_contacts wc ON wc.id=r.assigned_contact_id LEFT JOIN users u ON u.id=r.created_by WHERE r.tender_id=:id ORDER BY r.created_at DESC,r.id DESC'); $req->execute([':id'=>$id]); $requests=$req->fetchAll() ?: [];
        $requestIds=array_map(static fn($r)=>(int)$r['id'],$requests); $messages=[]; $requestDocuments=[]; $messageAttachments=[]; $requestAttachments=[];
        if($requestIds){
            $in=implode(',',array_fill(0,count($requestIds),'?'));
            $messageIds=[];
            $ms=$pdo->prepare('SELECT * FROM tender_price_request_messages WHERE request_id IN ('.$in.') ORDER BY created_at ASC,id ASC'); $ms->execute($requestIds);
            foreach($ms->fetchAll() ?: [] as $m){ $messages[(int)$m['request_id']][]=$m; $messageIds[]=(int)$m['id']; }
            if($messageIds){ $min=implode(',',array_fill(0,count($messageIds),'?')); $as=$pdo->prepare('SELECT a.*,m.sender_name AS message_sender_name,m.created_at AS message_created_at FROM tender_price_request_message_attachments a LEFT JOIN tender_price_request_messages m ON m.id=a.message_id WHERE a.message_id IN ('.$min.') ORDER BY a.created_at ASC,a.id ASC'); $as->execute($messageIds); foreach($as->fetchAll() ?: [] as $a){ $messageAttachments[(int)$a['message_id']][]=$a; $requestAttachments[(int)$a['request_id']][]=$a; } }
            $ds=$pdo->prepare('SELECT rd.request_id, d.* FROM tender_price_request_documents rd JOIN tender_documents d ON d.id=rd.document_id WHERE rd.request_id IN ('.$in.') ORDER BY rd.request_id ASC, d.document_group ASC, d.created_at DESC, d.id DESC'); $ds->execute($requestIds);
            foreach($ds->fetchAll() ?: [] as $d){ $requestDocuments[(int)$d['request_id']][]=$d; }
        }
        [$customers,$ccs,$wcs,$users]=\App\Services\TenderRepository::formSelects($pdo);
        $act=$pdo->prepare('SELECT a.*,u.name AS user_name FROM tender_activity_log a LEFT JOIN users u ON u.id=a.actor_user_id WHERE a.tender_id=:id ORDER BY a.created_at DESC,a.id DESC LIMIT 30'); $act->execute([':id'=>$id]); $activity=$act->fetchAll() ?: [];
        $noteStmt=$pdo->prepare('SELECT n.*,u.name AS user_name,d.original_name AS document_name,
            (SELECT GROUP_CONCAT(ni.id ORDER BY ni.id SEPARATOR ",") FROM tender_note_images ni WHERE ni.note_id=n.id) AS image_ids
            FROM tender_notes n
            LEFT JOIN users u ON u.id=n.created_by
            LEFT JOIN tender_documents d ON d.id=n.document_id AND d.tender_id=n.tender_id
            WHERE n.tender_id=:id
            ORDER BY n.created_at DESC,n.id DESC');
        $noteStmt->execute([':id'=>$id]);
        $tenderNotes=$noteStmt->fetchAll() ?: [];

        page_start('Ausschreibung: '.$t['title'], e($t['customer_name']).' · '.\App\Services\TenderCatalogService::statusLabel((string)$t['status_code']));
        echo '<link rel="stylesheet" href="/vendor/jodit/jodit.min.css"><link rel="stylesheet" href="/assets/admin/tender-notes.css?v=1">';
        echo '<style>.w-tender-ampel{display:inline-flex;align-items:center;gap:7px}.w-tender-dot{width:12px;height:12px;border-radius:50%;display:inline-block}.w-tender-dot.green{background:#46b450}.w-tender-dot.yellow{background:#f0b429}.w-tender-dot.red{background:#d63638}.w-tender-dot.grey{background:#98a2b3}.w-tender-detail-tabs{margin-top:22px;border-bottom:1px solid rgba(17,20,41,.10)}.w-tender-detail-tabs>li>a{font-weight:800;text-transform:none;letter-spacing:0;border-radius:12px 12px 0 0}.w-tender-detail-tabs .w-tender-tab-count{display:inline-flex;margin-left:6px;border-radius:999px;padding:1px 7px;background:#f3f4f6;color:#344054;font-size:.75rem}.w-tender-tab-panel{padding-top:4px}.w-tender-chat{border-left:3px solid rgba(130,188,33,.35);padding-left:12px}.w-tender-msg{display:grid;grid-template-columns:170px minmax(0,1fr);gap:12px;align-items:start;margin-top:10px}.w-tender-msg-meta{background:#f7f8fa;border:1px solid rgba(17,20,41,.08);border-radius:12px;padding:10px;color:#667085;font-size:.78rem;line-height:1.35}.w-tender-msg-meta strong{display:block;color:#111429;font-size:.84rem;margin-top:3px}.w-tender-msg-meta .w-tender-result-flag{display:inline-flex;margin-top:7px;border-radius:999px;background:#f3faeb;border:1px solid rgba(130,188,33,.35);padding:2px 7px;color:#111429;font-weight:900;font-size:1rem;line-height:1}.w-tender-msg-body{background:#f7f8fa;border-radius:12px;padding:10px 12px;min-height:48px}.w-tender-msg.result .w-tender-msg-body{border:2px solid #82BC21;background:#f3faeb}.w-tender-msg-actions{margin-top:8px;text-align:right}.w-tender-msg-attachments{margin-top:8px;display:grid;gap:6px}.w-tender-msg-attachment{display:flex;justify-content:space-between;gap:8px;align-items:center;border:1px solid rgba(17,20,41,.10);border-radius:10px;background:#fff;padding:7px 8px}.w-tender-chat-upload{margin-top:8px;background:#fbfcfd;border:1px dashed rgba(17,20,41,.18);border-radius:12px;padding:8px}.w-tender-doc-grid{display:grid;gap:8px}.w-tender-kpi-grid{align-items:stretch}.w-tender-kpi-grid>div{display:flex}.w-tender-kpi-card{width:100%;height:100%;min-height:116px;display:flex;flex-direction:column;justify-content:space-between}.w-tender-kpi-card .w-kpi-label{min-height:18px}.w-tender-kpi-card .w-card-title{min-height:38px;display:flex;align-items:center;line-height:1.15;margin-top:4px}.w-tender-kpi-card .w-tender-progress{margin-top:8px}.w-tender-progress{height:10px;background:#edf0f4;border-radius:99px;overflow:hidden}.w-tender-progress span{display:block;height:100%;background:#82BC21}.w-tender-request-meta{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:8px;margin-top:12px}.w-tender-request-meta-item{background:#f7f8fa;border:1px solid rgba(17,20,41,.07);border-radius:12px;padding:10px}.w-tender-request-meta-item span{display:block;font-size:.75rem;color:#667085;text-transform:uppercase;letter-spacing:.03em}.w-tender-request-docs{display:grid;gap:8px;margin-top:10px}.w-tender-request-doc{display:flex;justify-content:space-between;gap:10px;align-items:center;border:1px solid rgba(17,20,41,.08);border-radius:12px;background:#fff;padding:9px 10px}.w-tender-request-section-title{font-size:.82rem;font-weight:800;color:#111429;text-transform:uppercase;letter-spacing:.035em;margin-top:12px}.w-tender-document-edit{background:#fbfcfd;border:1px dashed rgba(17,20,41,.18);border-radius:14px;padding:10px;margin-top:10px}.w-tender-document-edit-list{display:grid;gap:6px;margin-top:6px}.w-tender-request-accordion{border:1px solid rgba(17,20,41,.10);border-radius:16px;background:#fff;overflow:hidden}.w-tender-request-accordion>summary{list-style:none;cursor:pointer;padding:14px 16px;background:#f7f8fa;display:flex;justify-content:space-between;gap:14px;align-items:center;flex-wrap:wrap}.w-tender-request-accordion>summary::-webkit-details-marker{display:none}.w-tender-request-summary-title{display:flex;align-items:center;gap:10px;flex-wrap:wrap}.w-tender-request-summary-title strong{font-size:1.05rem}.w-tender-request-summary-meta{display:flex;align-items:center;gap:7px;flex-wrap:wrap}.w-tender-pill{display:inline-flex;align-items:center;gap:5px;border:1px solid rgba(17,20,41,.10);background:#fff;border-radius:999px;padding:4px 9px;font-size:.78rem;font-weight:700;color:#344054}.w-tender-pill.primary{background:#f3faeb;border-color:rgba(130,188,33,.35);color:#111429}.w-tender-request-body{padding:14px 16px}.w-tender-request-edit-panel{margin-top:16px;border:1px solid rgba(17,20,41,.10);border-radius:16px;background:#fff;overflow:hidden}.w-tender-request-edit-panel>summary{cursor:pointer;font-weight:900;display:flex;align-items:center;justify-content:space-between;gap:10px;padding:13px 16px;background:#f7f8fa;list-style:none}.w-tender-request-edit-panel>summary::-webkit-details-marker{display:none}.w-tender-request-edit-form{padding:16px}.w-tender-request-edit-grid{margin-top:0}.w-tender-edit-block{border:1px solid rgba(17,20,41,.08);background:#fbfcfd;border-radius:14px;padding:12px}.w-tender-edit-block-title{font-size:.78rem;font-weight:900;letter-spacing:.04em;text-transform:uppercase;color:#667085;margin-bottom:8px}.w-tender-edit-doc-list{max-height:240px;overflow:auto;display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}.w-tender-edit-doc-option{border:1px solid rgba(17,20,41,.10);border-radius:12px;background:#fff;padding:9px 10px;display:flex;gap:8px;align-items:flex-start}.w-tender-edit-doc-option input{margin-top:3px}.w-tender-edit-actions{display:flex;justify-content:flex-end;gap:8px;margin-top:12px}.w-tender-reminder-list{display:grid;gap:10px}.w-tender-general-reminder{border:1px solid rgba(17,20,41,.10);border-radius:14px;background:#fff;overflow:hidden}.w-tender-general-reminder>summary{cursor:pointer;list-style:none;padding:12px 14px;background:#f7f8fa;display:flex;justify-content:space-between;gap:12px;align-items:center;flex-wrap:wrap}.w-tender-general-reminder>summary::-webkit-details-marker{display:none}.w-tender-general-reminder>form{padding:12px 14px}@media(max-width:960px){.w-tender-request-meta{grid-template-columns:repeat(2,minmax(0,1fr))}.w-tender-edit-doc-list{grid-template-columns:1fr}}@media(max-width:640px){.w-tender-request-meta{grid-template-columns:1fr}.w-tender-request-doc{align-items:flex-start;flex-direction:column}.w-tender-request-accordion>summary{align-items:flex-start;flex-direction:column}.w-tender-msg{grid-template-columns:1fr}.w-tender-msg-actions{text-align:left}.w-tender-detail-tabs{overflow-x:auto;white-space:nowrap;flex-wrap:nowrap}}.w-tender-chat-workspace{display:grid;grid-template-columns:330px minmax(0,1fr);gap:18px;align-items:start;margin-top:14px}.w-tender-chat-sidebar{display:grid;gap:12px}.w-tender-side-card{background:#fbfcfd;border:1px solid rgba(17,20,41,.08);border-radius:16px;padding:14px}.w-tender-side-title{font-size:.78rem;font-weight:900;text-transform:uppercase;letter-spacing:.055em;color:#667085;margin-bottom:9px}.w-tender-fact-list{display:grid;gap:8px;margin:0}.w-tender-fact-list div{display:grid;grid-template-columns:112px minmax(0,1fr);gap:8px;align-items:start}.w-tender-fact-list dt{font-size:.74rem;color:#667085;font-weight:800;text-transform:uppercase;letter-spacing:.025em}.w-tender-fact-list dd{margin:0;font-weight:700;color:#111429;min-width:0;overflow-wrap:anywhere}.w-tender-side-text{font-size:.88rem;line-height:1.55;color:#273044}.w-tender-side-text .w-editor-content p{margin:.35rem 0}.w-tender-doc-quiet{display:grid;gap:7px}.w-tender-doc-quiet-item{display:flex;justify-content:space-between;gap:10px;align-items:center;background:#fff;border:1px solid rgba(17,20,41,.08);border-radius:12px;padding:9px 10px}.w-tender-doc-quiet-item strong{font-size:.86rem}.w-tender-doc-quiet-item .uk-button{flex:0 0 auto}.w-tender-chat-panel{background:#f6f8fb;border:1px solid rgba(17,20,41,.08);border-radius:18px;padding:14px;min-width:0}.w-tender-chat-panel-head{display:flex;justify-content:space-between;gap:12px;align-items:flex-start;border-bottom:1px solid rgba(17,20,41,.08);padding-bottom:12px;margin-bottom:12px}.w-tender-chat-panel-head h4{margin:0;font-size:1.05rem;font-weight:900;color:#111429}.w-tender-section-eyebrow{font-size:.73rem;font-weight:900;text-transform:uppercase;letter-spacing:.055em;color:#667085}.w-tender-message-list{display:grid;gap:12px}.w-tender-chat-panel .w-tender-msg{grid-template-columns:128px minmax(0,1fr);gap:14px;margin-top:0}.w-tender-chat-panel .w-tender-msg-meta{background:transparent;border:0;border-radius:0;padding:3px 0 0;color:#667085;text-align:left}.w-tender-chat-panel .w-tender-msg-meta strong{font-size:.82rem;color:#111429;margin-top:4px;line-height:1.25}.w-tender-chat-panel .w-tender-msg-body{background:#fff;border:1px solid rgba(17,20,41,.09);border-radius:16px;padding:14px 16px;box-shadow:0 8px 22px rgba(17,20,41,.045);min-height:44px}.w-tender-chat-panel .w-tender-msg.result .w-tender-msg-body{border-color:rgba(130,188,33,.45);background:#f8fcf3;box-shadow:inset 4px 0 0 #82BC21,0 8px 22px rgba(17,20,41,.045)}.w-tender-chat-panel .w-tender-msg-attachments{margin-top:10px}.w-tender-chat-panel .w-tender-msg-attachment{background:#f9fafb;border-radius:12px;padding:8px 10px}.w-tender-chat-panel .w-tender-msg-actions{text-align:left;margin:7px 0 0 0}.w-tender-chat-reply{margin-top:14px;border-top:1px solid rgba(17,20,41,.08);padding-top:14px}.w-tender-chat-reply textarea{background:#fff!important;border-radius:14px!important}.w-tender-chat-reply .w-tender-chat-upload{background:#fff;border-color:rgba(17,20,41,.14)}.w-tender-request-edit-panel{background:#fff}.w-tender-request-edit-panel>summary{outline:none}.w-tender-request-body{background:#fff}@media(max-width:1100px){.w-tender-chat-workspace{grid-template-columns:1fr}.w-tender-chat-sidebar{grid-template-columns:repeat(2,minmax(0,1fr))}.w-tender-side-card:nth-child(2),.w-tender-side-card:nth-child(3),.w-tender-request-edit-panel{grid-column:1/-1}}@media(max-width:700px){.w-tender-chat-sidebar{grid-template-columns:1fr}.w-tender-chat-panel .w-tender-msg{grid-template-columns:1fr}.w-tender-chat-panel .w-tender-msg-actions{margin-left:0}.w-tender-chat-panel-head{flex-direction:column}.w-tender-fact-list div{grid-template-columns:1fr;gap:2px}.w-tender-doc-quiet-item{align-items:flex-start;flex-direction:column}}</style>';
        if(isset($_GET['request_contact_email_missing'])) echo '<div class="uk-alert-warning" uk-alert>Die Preisabfrage wurde nicht erstellt. Bitte mindestens einen Anfrage-Empfänger mit gültiger E-Mail-Adresse auswählen.</div>';
        if(isset($_GET['saved'])) echo '<div class="uk-alert-success" uk-alert>Ausschreibung wurde gespeichert.</div>';
        if(isset($_GET['approval_sent'])) echo '<div class="uk-alert-success" uk-alert>Ausschreibung wurde zur Freigabe gesendet.</div>';
        if(isset($_GET['approval_failed'])) echo '<div class="uk-alert-warning" uk-alert>Freigabe konnte nicht gesendet werden. Bitte interne Empfänger prüfen.</div>';
        if(isset($_GET['final_documents_sent'])) echo '<div class="uk-alert-success" uk-alert>Ergebnisdokumente wurden an den Kunden gesendet: '.(int)($_GET['documents']??0).' Dokument(e).</div>';
        if(isset($_GET['portal_upload_documented'])) echo '<div class="uk-alert-success" uk-alert>Portal-Upload der Ergebnisdokumente wurde dokumentiert: '.(int)($_GET['documents']??0).' Dokument(e).</div>';
        if(isset($_GET['final_documents_failed'])) echo '<div class="uk-alert-warning" uk-alert>Ergebnisdokumente konnten nicht gesendet werden. Grund: '.e((string)($_GET['reason']??'bitte prüfen')).'.</div>';
        if(isset($_GET['request_sent'])) {
            $requestCount=max(1,(int)($_GET['request_count'] ?? 1));
            $requestMailSent=(int)($_GET['mail_sent'] ?? 0);
            $requestMailFailed=(int)($_GET['mail_failed'] ?? ($requestMailSent<$requestCount?1:0));
            $infoMailSent=(int)($_GET['info_sent'] ?? 0);
            $infoMailFailed=(int)($_GET['info_failed'] ?? 0);
            $requestMailError = trim((string)($_GET['mail_error'] ?? ''));
            $allSent=$requestMailFailed===0 && $infoMailFailed===0;
            echo '<div class="'.($allSent?'uk-alert-success':'uk-alert-warning').'" uk-alert>';
            echo $requestCount.' Preisanfrage(n) erstellt. Anfrage-Mails: '.$requestMailSent.' gesendet'.($requestMailFailed>0?', '.$requestMailFailed.' fehlgeschlagen':'').'.';
            if($infoMailSent>0 || $infoMailFailed>0)echo ' Info-Mails: '.$infoMailSent.' gesendet'.($infoMailFailed>0?', '.$infoMailFailed.' fehlgeschlagen':'').'.';
            if($requestMailError!=='')echo ' Grund: '.e($requestMailError).(str_contains($requestMailError,'Microsoft-Postfach')?' <a href="/admin/leads/mail-accounts">Microsoft-Postfach prüfen</a>.':'');
            echo ' Dokumentfreigabe je Anfrage: '.(int)($_GET['docs_shared'] ?? 0).' Dokument(e).</div>';
        }
        if(isset($_GET['request_resent'])) {
            $requestMailSent = (int)($_GET['mail_sent'] ?? 0) === 1;
            $requestMailError = trim((string)($_GET['mail_error'] ?? ''));
            echo '<div class="'.($requestMailSent ? 'uk-alert-success' : 'uk-alert-warning').'" uk-alert>';
            echo $requestMailSent
                ? 'Die Preisanfrage wurde erneut an den Ansprechpartner gesendet.'
                : 'Die Preisanfrage konnte nicht erneut gesendet werden.'.($requestMailError !== '' ? ' Grund: '.e($requestMailError) : '').(!$requestMailSent && str_contains($requestMailError, 'Microsoft-Postfach') ? ' <a href="/admin/leads/mail-accounts">Microsoft-Postfach prüfen</a>.' : '');
            echo '</div>';
        }
        if(isset($_GET['request_deleted'])) echo '<div class="uk-alert-success" uk-alert>Die Preisanfrage wurde gelöscht.</div>';
        if(isset($_GET['request_due_required'])) echo '<div class="uk-alert-warning" uk-alert>Bitte eine interne Antwortfrist für die Preisanfrage angeben.</div>';
        if(isset($_GET['request_updated'])) echo '<div class="uk-alert-success" uk-alert>Preisanfrage wurde aktualisiert. Dokumentfreigabe: '.(int)($_GET['docs_shared']??0).' Dokument(e). Mailstatus: '.(((int)($_GET['mail_sent']??0)===1)?'gesendet':'nicht gesendet/keine Benachrichtigung').'.</div>';
        if(isset($_GET['request_docs_updated'])) echo '<div class="uk-alert-success" uk-alert>Dokumentfreigabe wurde aktualisiert: '.(int)($_GET['docs_shared']??0).' Dokument(e).</div>';
        if(isset($_GET['message_saved'])) echo '<div class="uk-alert-success" uk-alert>Nachricht wurde gespeichert'.(((int)($_GET['attachments']??0)>0)?' · '.(int)$_GET['attachments'].' Anhang/Anhänge':'').'.</div>';
        if(isset($_GET['message_empty'])) echo '<div class="uk-alert-warning" uk-alert>Bitte Text eingeben oder mindestens ein Dokument hochladen.</div>';
        if(isset($_GET['result_marked'])) echo '<div class="uk-alert-success" uk-alert>Antwort wurde als Ergebnis markiert und der Ansprechpartner informiert.</div>';
        if(isset($_GET['documents_uploaded'])) echo '<div class="uk-alert-success" uk-alert>'.(int)$_GET['documents_uploaded'].' Dokument(e) hochgeladen.</div>';
        if(isset($_GET['document_deleted'])) echo '<div class="uk-alert-success" uk-alert>Dokument wurde gelöscht.</div>';
        if(isset($_GET['note_saved'])) Ui::toast('Die Notiz wurde zum Verlauf hinzugefügt.','success','Notiz gespeichert');
        if(isset($_GET['note_updated'])) Ui::toast('Die Änderungen an der Notiz wurden gespeichert.','success','Notiz aktualisiert');
        if(isset($_GET['note_deleted'])) Ui::toast('Die Notiz und ihre eingebetteten Bilder wurden gelöscht.','success','Notiz gelöscht');
        if(!empty($_GET['note_error'])) Ui::toast((string)$_GET['note_error'],'danger','Notizaktion fehlgeschlagen');
        if(isset($_GET['reminder_saved'])) echo '<div class="uk-alert-success" uk-alert>Allgemeiner Reminder wurde gespeichert.</div>';
        if(isset($_GET['reminder_deleted'])) echo '<div class="uk-alert-success" uk-alert>Allgemeiner Reminder wurde gelöscht.</div>';
        echo '<div class="w-actionbar"><div><h2 class="w-card-title uk-margin-remove">'.e($t['title']).'</h2><p class="w-card-subtitle uk-margin-small-top">'.e($t['customer_name']).' · '.e(\App\Services\TenderCatalogService::statusLabel((string)$t['status_code'])).'</p></div><div class="w-actions"><a class="uk-button uk-button-default" href="/admin/tenders/approval?id='.$id.'"><span uk-icon="check"></span> Zur Freigabe senden</a><a class="uk-button w-primary" href="/admin/tenders/final-documents-mail?id='.$id.'"><span uk-icon="mail"></span> Ergebnisdokumente dem Kunden senden</a><form method="post" action="/admin/tenders/document-portal-upload" style="display:inline" onsubmit="return confirm(&quot;Portal-Upload der Ergebnisdokumente jetzt dokumentieren?&quot;);">'.csrf_field().'<input type="hidden" name="tender_id" value="'.$id.'"><button class="uk-button uk-button-default" type="submit"><span uk-icon="upload"></span> Portal-Upload dokumentieren</button></form><a class="uk-button uk-button-default" href="/admin/tenders/edit?id='.$id.'"><span uk-icon="pencil"></span> Bearbeiten</a><a class="uk-button uk-button-default" href="/admin/tenders"><span uk-icon="list"></span> Übersicht</a>'; if(current_user_is_superadmin()){ echo '<form method="post" action="/admin/tenders/delete" style="display:inline" onsubmit="return confirm(&quot;Ausschreibung endgültig löschen? Dokumente, Preisanfragen, Chat, Reminder und Aktivitäten werden entfernt. Diese Aktion kann nicht rückgängig gemacht werden.&quot;);">'.csrf_field().'<input type="hidden" name="tender_id" value="'.$id.'"><button class="uk-button uk-button-danger" type="submit"><span uk-icon="trash"></span> Löschen</button></form>'; } echo '</div></div>';
        echo '<div class="uk-grid-small uk-child-width-1-4@m w-tender-kpi-grid" uk-grid>';
        echo '<div><div class="uk-card uk-card-default uk-card-body w-card w-tender-kpi-card"><div><div class="w-kpi-label">Ampel</div><div class="w-card-title w-tender-ampel"><span class="w-tender-dot '.$ampel.'"></span>'.e($ampelText).'</div></div></div></div>';
        echo '<div><div class="uk-card uk-card-default uk-card-body w-card w-tender-kpi-card"><div><div class="w-kpi-label">Abgabefrist</div><div class="w-card-title">'.\App\Views\TenderRenderer::deadlineBreakHtml($t['submission_deadline'] ?? '').'</div></div></div></div>';
        echo '<div><div class="uk-card uk-card-default uk-card-body w-card w-tender-kpi-card"><div><div class="w-kpi-label">Offene Preisanfragen</div><div class="w-card-title">'.(int)$counts['open_requests'].' / '.(int)$counts['requests'].'</div></div></div></div>';
        echo '<div><div class="uk-card uk-card-default uk-card-body w-card w-tender-kpi-card"><div><div class="w-kpi-label">Fortschritt</div><div class="w-card-title">'.$progress.' %</div></div><div class="w-tender-progress"><span style="width:'.$progress.'%"></span></div></div></div>';
        echo '</div>';

        $activeTenderTab = (string)($_GET['tab'] ?? 'basis');
        if(!in_array($activeTenderTab, ['basis','notes','reminder','documents','chats','activity'], true)){ $activeTenderTab = 'basis'; }
        echo '<ul id="tender-detail-tabs" class="uk-tab w-tender-detail-tabs" uk-tab>';
        echo '<li'.($activeTenderTab==='basis'?' class="uk-active"':'').'><a href="#" data-tender-tab="basis"><span uk-icon="info"></span> Basisdaten</a></li>';
        echo '<li'.($activeTenderTab==='notes'?' class="uk-active"':'').'><a href="#" data-tender-tab="notes"><span uk-icon="comments"></span> Notizen <span class="w-tender-tab-count">'.count($tenderNotes).'</span></a></li>';
        echo '<li'.($activeTenderTab==='reminder'?' class="uk-active"':'').'><a href="#" data-tender-tab="reminder"><span uk-icon="bell"></span> Reminder</a></li>';
        echo '<li'.($activeTenderTab==='documents'?' class="uk-active"':'').'><a href="#" data-tender-tab="documents"><span uk-icon="folder"></span> Dokumente <span class="w-tender-tab-count">'.count($documents).'</span></a></li>';
        echo '<li'.($activeTenderTab==='chats'?' class="uk-active"':'').'><a href="#" data-tender-tab="chats"><span uk-icon="comment"></span> Preisanfragen <span class="w-tender-tab-count">'.count($requests).'</span></a></li>';
        echo '<li'.($activeTenderTab==='activity'?' class="uk-active"':'').'><a href="#" data-tender-tab="activity"><span uk-icon="history"></span> Aktivitätsprotokoll</a></li>';
        echo '</ul><ul class="uk-switcher uk-margin w-tender-tab-switcher">';

        echo '<li class="w-tender-tab-panel'.($activeTenderTab==='basis'?' uk-active':'').'" data-tender-tab-panel="basis">';
        $hasPortalPassword=trim((string)($t['portal_password_encrypted'] ?? ''))!=='';
        echo '<div class="uk-card uk-card-default uk-card-body w-card"><h2 class="w-card-title">Basisdaten</h2><table class="uk-table uk-table-small uk-table-divider"><tbody>';
        echo '<tr><th>Kunde</th><td><a href="/admin/customers/show?id='.(int)$t['customer_id'].'">'.e($t['customer_name']).'</a></td></tr><tr><th>Ansprechpartner Kunde</th><td>'.e(trim((string)$t['customer_contact_name']) ?: '—').'</td></tr><tr><th>Status</th><td>'.e(\App\Services\TenderCatalogService::statusLabel((string)$t['status_code'])).'</td></tr><tr><th>Priorität</th><td>'.e(\App\Services\TenderCatalogService::priorityLabel((string)$t['priority_code'])).'</td></tr><tr><th>Verantwortlich / Innendienst</th><td>'.e((string)($t['processor_name'] ?: '—')).'</td></tr><tr><th>Außendienst</th><td>'.e((string)($t['sales_name'] ?: '—')).'</td></tr><tr><th>Link</th><td>'.($t['tender_link']?'<a href="'.e((string)$t['tender_link']).'" target="_blank" rel="noopener">Ausschreibungslink öffnen</a>':'—').'</td></tr><tr><th>Benutzername Portal</th><td>'.e(trim((string)($t['portal_username'] ?? '')) ?: '—').'</td></tr><tr><th>Passwort Portal</th><td>'.($hasPortalPassword?'<div class="w-tender-credential"><code id="tenderPortalPassword" aria-live="polite">••••••••</code><div class="w-actions"><button class="uk-button uk-button-default uk-button-small" type="button" data-tender-credential="reveal"><span uk-icon="eye"></span> Einblenden</button><button class="uk-button uk-button-default uk-button-small" type="button" data-tender-credential="copy"><span uk-icon="copy"></span> Kopieren</button></div></div><div id="tenderCredentialStatus" class="w-small w-muted uk-margin-small-top" role="status"></div>':'—').'</td></tr>';
        echo '</tbody></table>'.(!empty($t['price_request_mail_text'])?'<div class="w-soft uk-padding-small uk-margin-small-bottom"><strong>Mailtext für Preisabfragen</strong><div class="uk-margin-small-top">'.\App\Views\TenderRenderer::richHtml((string)$t['price_request_mail_text'], '').'</div></div>':'').($t['description']?'<div class="w-soft uk-padding-small">'.\App\Views\TenderRenderer::richHtml((string)$t['description'], '').'</div>':'').'</div>';
        if($hasPortalPassword){
            echo '<style>.w-tender-credential{display:flex;align-items:center;gap:10px;flex-wrap:wrap}.w-tender-credential code{min-width:110px;padding:7px 9px;border:1px solid var(--wc-color-border,#dfe4ea);border-radius:8px;background:var(--wc-color-surface-muted,#f7f8fa);color:var(--wc-color-dark,#111429);font-size:.9rem;letter-spacing:.04em}</style>';
            echo '<script>(function(){const output=document.getElementById("tenderPortalPassword"),status=document.getElementById("tenderCredentialStatus"),buttons=document.querySelectorAll("[data-tender-credential]");if(!output||!buttons.length)return;let hideTimer=null;function hide(button,message){output.textContent="••••••••";button.innerHTML="<span uk-icon=\"eye\"></span> Einblenden";button.setAttribute("data-tender-credential","reveal");status.textContent=message||"Passwort wurde ausgeblendet.";clearTimeout(hideTimer);}async function load(action){buttons.forEach(function(item){item.disabled=true;});status.textContent="Passwort wird sicher geladen …";try{const body=new URLSearchParams({_csrf:"'.e(csrf_token()).'",id:"'.(int)$id.'",action:action});const response=await fetch("/admin/tenders/credentials",{method:"POST",credentials:"same-origin",cache:"no-store",headers:{"Accept":"application/json","Content-Type":"application/x-www-form-urlencoded;charset=UTF-8"},body:body.toString()});const data=await response.json();if(!response.ok||!data.ok||!data.password)throw new Error(data.error||"Passwort konnte nicht geladen werden.");return String(data.password);}finally{buttons.forEach(function(item){item.disabled=false;});}}buttons.forEach(function(button){button.addEventListener("click",async function(){const action=button.getAttribute("data-tender-credential");if(action==="hide"){hide(button);return;}try{const password=await load(action);if(action==="copy"){await navigator.clipboard.writeText(password);status.textContent="Passwort wurde in die Zwischenablage kopiert.";return;}output.textContent=password;button.innerHTML="<span uk-icon=\"eye-slash\"></span> Ausblenden";button.setAttribute("data-tender-credential","hide");status.textContent="Passwort wird nach 30 Sekunden wieder ausgeblendet.";clearTimeout(hideTimer);hideTimer=setTimeout(function(){hide(button);},30000);}catch(error){status.textContent=error&&error.message?error.message:"Passwort konnte nicht geladen werden.";}});});})();</script>';
        }
        echo '</li>';

        echo '<li id="tender-notes" class="w-tender-tab-panel'.($activeTenderTab==='notes'?' uk-active':'').'" data-tender-tab-panel="notes">';
        echo '<div class="w-tender-note-layout"><section class="uk-card uk-card-default uk-card-body w-card"><div class="w-actionbar uk-margin-remove"><div><h2 class="w-card-title">Notizverlauf</h2><p class="w-card-subtitle">Interne Notizen mit Status, Autor, Zeitstempel und Dokumentbezug.</p></div><div class="w-actions"><span class="uk-label">'.count($tenderNotes).' Einträge</span>'.(Auth::can('tenders.edit')?'<a class="uk-button w-primary uk-button-small" href="#tender-note-compose" data-tender-note-compose-link><span uk-icon="arrow-down"></span> Notiz hinzufügen</a>':'').'</div></div>';
        if($tenderNotes){
            echo '<div class="w-tender-note-list uk-margin-top">';
            foreach($tenderNotes as $noteRow){
                $noteStatus=(string)($noteRow['status_code'] ?? 'note');
                [$noteStatusLabel,$noteStatusTone]=\App\Services\TenderNoteService::noteStatuses()[$noteStatus] ?? \App\Services\TenderNoteService::noteStatuses()['note'];
                $noteImageIds=array_values(array_filter(array_map('intval',explode(',',(string)($noteRow['image_ids'] ?? '')))));
                $noteBody=\App\Services\TenderNoteService::noteSanitizeHtml((string)$noteRow['body_html'],$noteImageIds);
                $noteEdited=!empty($noteRow['updated_at']) ? '<span class="w-tender-note__edited">Bearbeitet '.e(date('d.m.Y H:i',strtotime((string)$noteRow['updated_at']))).'</span>' : '';
                echo '<article class="w-tender-note"><div class="w-tender-note__meta">'.e(date('d.m.Y H:i',strtotime((string)$noteRow['created_at']))).'<strong>'.e((string)($noteRow['user_name'] ?: 'System')).'</strong>'.Ui::badge($noteStatusLabel,$noteStatusTone).$noteEdited.'</div><div class="w-tender-note__body">'.$noteBody;
                if(!empty($noteRow['document_id']) && !empty($noteRow['document_name'])){
                    echo '<a class="w-tender-note__document" href="/admin/tenders/document-download?tender_id='.$id.'&document_id='.(int)$noteRow['document_id'].'" target="_blank" rel="noopener"><span uk-icon="file-text"></span>'.e((string)$noteRow['document_name']).'</a>';
                }
                if(Auth::can('tenders.edit')){
                    echo '<div class="w-tender-note__actions"><a class="uk-button uk-button-default uk-button-small" href="/admin/tenders/note-edit?id='.(int)$noteRow['id'].'"><span uk-icon="pencil"></span> Bearbeiten</a><form method="post" action="/admin/tenders/note-delete" class="uk-display-inline" onsubmit="return confirm(&quot;Notiz und eingebettete Screenshots endgültig löschen?&quot;);">'.csrf_field().'<input type="hidden" name="tender_id" value="'.$id.'"><input type="hidden" name="note_id" value="'.(int)$noteRow['id'].'"><button class="uk-button uk-button-danger uk-button-small" type="submit"><span uk-icon="trash"></span> Löschen</button></form></div>';
                }
                echo '</div></article>';
            }
            echo '</div>';
        }else{
            echo '<div class="w-empty uk-margin-top">Noch keine Notizen vorhanden.</div>';
        }
        echo '</section>';
        if(Auth::can('tenders.edit')){
            echo '<section id="tender-note-compose" class="uk-card uk-card-default uk-card-body w-card w-tender-note-editor-card"><div class="w-tender-note-compose-head"><div><h3 class="w-card-title">Notiz hinzufügen</h3><p class="w-card-subtitle">Status, Dokumentbezug, Text und Screenshots in einem Schritt erfassen.</p></div><span class="w-tender-note-shortcut">⌘/Strg + Enter</span></div><form method="post" action="/admin/tenders/note-create" data-tender-note-editor>'.csrf_field().'<input type="hidden" name="tender_id" value="'.$id.'"><div data-note-image-ids></div><div class="w-tender-note-compose-meta">';
            echo '<div class="wc-field"><label class="wc-field__label" for="tenderNoteStatus">Status</label><select class="wc-select" id="tenderNoteStatus" name="status_code">'; foreach(\App\Services\TenderNoteService::noteStatuses() as $statusCode=>$statusMeta){ echo '<option value="'.e($statusCode).'">'.e((string)$statusMeta[0]).'</option>'; } echo '</select></div>';
            echo '<div class="wc-field"><label class="wc-field__label" for="tenderNoteDocument">Bezug auf Dokument</label><select class="wc-select" id="tenderNoteDocument" name="document_id"><option value="">Kein Dokumentbezug</option>'; foreach($documents as $documentOption){ echo '<option value="'.(int)$documentOption['id'].'">'.e((string)$documentOption['original_name']).' · '.e(\App\Services\TenderDocumentService::documentGroupLabel((string)$documentOption['document_group'])).'</option>'; } echo '</select></div></div>';
            echo '<div class="wc-field uk-margin-small-top"><label class="wc-field__label" for="tenderNoteBody">Notiz</label><textarea class="uk-textarea" id="tenderNoteBody" name="body_html" rows="10" data-note-body data-editorjs="off"></textarea></div>';
            echo '<div class="wc-field uk-margin-small-top"><label class="wc-field__label" for="tenderNoteImagePicker">Bilder oder Screenshots einfügen</label>'.Ui::filePicker('note_image_picker[]','tenderNoteImagePicker',true,'.jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp').'<div class="wc-field__help">Screenshot kopieren, in den Editor klicken und mit Cmd+V (Mac) beziehungsweise Strg+V einfügen. Alternativ Bilder hier ablegen · je Bild maximal 8 MB.</div><div class="w-small w-muted w-tender-note-image-status" data-note-image-status role="status"></div></div>';
            echo '<div class="w-tender-note-compose-actions"><button class="uk-button w-primary uk-margin-small-top" type="submit"><span uk-icon="comment"></span> Notiz speichern</button></div></form></section>';
        }
        echo '</div>';
        if(Auth::can('tenders.edit')){
            echo '<script src="/vendor/jodit/jodit.min.js"></script><script src="/assets/admin/tender-note-editor.js?v=5"></script>';
        }
        echo '</li>';

        echo '<li class="w-tender-tab-panel'.($activeTenderTab==='reminder'?' uk-active':'').'" data-tender-tab-panel="reminder">';
        \App\Views\TenderRenderer::renderGeneralReminders($pdo, $t);
        echo '</li>';

        echo '<li class="w-tender-tab-panel'.($activeTenderTab==='documents'?' uk-active':'').'" data-tender-tab-panel="documents">';
        echo '<style>.w-tender-doc-groups{display:grid;grid-template-columns:1fr;gap:12px;margin-top:14px}.w-tender-doc-area{border:1px solid rgba(17,20,41,.09);border-radius:16px;background:#fbfcfd;overflow:hidden;min-width:0}.w-tender-doc-area-head{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;padding:11px 13px;background:#f5f7f9;cursor:pointer;list-style:none}.w-tender-doc-area-head::-webkit-details-marker{display:none}.w-tender-doc-area[open]>.w-tender-doc-area-head{border-bottom:1px solid rgba(17,20,41,.08)}.w-tender-doc-area-title{display:flex;align-items:center;gap:7px}.w-tender-doc-area-toggle{display:inline-flex;transition:transform .18s ease}.w-tender-doc-area:not([open]) .w-tender-doc-area-toggle{transform:rotate(-90deg)}.w-tender-doc-area-head h3{margin:0;font-size:.92rem;font-weight:900;color:#111429}.w-tender-doc-area-actions{display:flex;align-items:center;justify-content:flex-end;gap:8px;flex-wrap:wrap}.w-tender-doc-area-count{display:inline-flex;min-width:24px;height:24px;padding:0 7px;align-items:center;justify-content:center;border-radius:999px;background:#fff;border:1px solid rgba(17,20,41,.10);font-size:.76rem;font-weight:900;color:#344054}.w-tender-doc-area-list{display:grid;gap:8px;padding:10px}.w-tender-doc-area-list .w-dashboard-list-item{background:#fff}.w-tender-doc-area-empty{padding:18px 10px;text-align:center;color:#667085;font-size:.84rem}.w-tender-doc-area--final{border-color:#b7dfaa;background:var(--wc-color-success-surface,#eaf5e8);color:#255c28}.w-tender-doc-area--final .w-tender-doc-area-head{background:var(--wc-color-success-surface,#eaf5e8)}.w-tender-doc-area--final[open]>.w-tender-doc-area-head{border-bottom-color:#b7dfaa}.w-tender-doc-area--final .w-tender-doc-area-head h3{color:#255c28}.w-tender-doc-area--final .w-tender-doc-area-count{border-color:#b7dfaa;color:#255c28}</style>';
        echo '<div class="uk-grid-small" uk-grid><div class="uk-width-2-3@m"><div id="tender-documents" class="uk-card uk-card-default uk-card-body w-card"><div class="w-actionbar uk-margin-remove"><div><h2 class="w-card-title">Dokumente</h2><p class="w-card-subtitle">Nach Bereichen gegliederte Dokumente der Ausschreibung.</p></div><div><span class="uk-label">'.count($documents).' Dokument(e)</span></div></div><div class="w-tender-doc-groups">';
        foreach($documentsByGroup as $groupCode=>$groupDocuments){
            $documentAreaClass='w-tender-doc-area'.((string)$groupCode==='final'?' w-tender-doc-area--final':'');
            $groupDownloadButton='';
            if(in_array((string)$groupCode,['original','request','final'],true)){
                $groupDownloadButton=$groupDocuments
                    ? '<a class="uk-button uk-button-default uk-button-small" href="/admin/tenders/document-group-download?tender_id='.$id.'&group='.rawurlencode((string)$groupCode).'" onclick="event.stopPropagation()"><span uk-icon="download"></span> Alle Dokumente herunterladen</a>'
                    : '<button class="uk-button uk-button-default uk-button-small" type="button" disabled onclick="event.stopPropagation()"><span uk-icon="download"></span> Alle Dokumente herunterladen</button>';
            }
            echo '<details class="'.$documentAreaClass.'" open><summary class="w-tender-doc-area-head"><div class="w-tender-doc-area-title"><span class="w-tender-doc-area-toggle" uk-icon="chevron-down"></span><h3>'.e(\App\Services\TenderDocumentService::documentGroupLabel((string)$groupCode)).'</h3></div><div class="w-tender-doc-area-actions"><span class="w-tender-doc-area-count">'.count($groupDocuments).'</span>'.$groupDownloadButton.'</div></summary><div class="w-tender-doc-area-list">';
            if(!$groupDocuments){ echo '<div class="w-tender-doc-area-empty">Keine Dokumente in diesem Bereich.</div>'; }
            foreach($groupDocuments as $d){
                $documentContact='';
                if((string)$groupCode==='request' && (int)($d['response_request_id'] ?? 0)>0){
                    $documentContact=\App\Services\PersonNameService::admin(['first_name'=>$d['response_contact_first_name']??'', 'last_name'=>$d['response_contact_last_name']??'', 'name'=>$d['response_contact_name']??'']);
                }
                $documentNote=trim((string)($d['note'] ?? ''));
                if(str_starts_with($documentNote,'Antwortdokument aus')){ $documentNote=''; }
                echo '<div class="w-dashboard-list-item"><div class="w-dashboard-list-main"><strong>'.e($d['original_name']).'</strong><div class="w-small w-muted">'.e(date('d.m.Y H:i',strtotime((string)$d['created_at']))).' · '.number_format(((int)$d['size_bytes'])/1024,1,',','.').' KB</div>'.($documentContact!==''?'<div class="w-small"><strong>Ansprechpartner:</strong> '.e($documentContact).'</div>':'').($documentNote!==''?'<div class="w-small">'.e($documentNote).'</div>':'').'</div><div class="w-dashboard-list-actions"><a class="uk-button uk-button-default uk-button-small" href="/admin/tenders/document-download?tender_id='.$id.'&document_id='.(int)$d['id'].'"><span uk-icon="download"></span> Download</a><form method="post" action="/admin/tenders/document-delete" class="uk-display-inline" onsubmit="return confirm(&quot;Dokument wirklich löschen?&quot;);">'.csrf_field().'<input type="hidden" name="tender_id" value="'.$id.'"><input type="hidden" name="document_id" value="'.(int)$d['id'].'"><button class="uk-button uk-button-danger uk-button-small w-icon-button" type="submit" title="Dokument löschen" aria-label="Dokument löschen"><span uk-icon="trash"></span></button></form></div></div>';
            }
            echo '</div></details>';
        }
        echo '</div></div></div><div class="uk-width-1-3@m"><div class="uk-card uk-card-default uk-card-body w-card"><h2 class="w-card-title">Dokument hochladen</h2><form method="post" action="/admin/tenders/document-upload" enctype="multipart/form-data">'.csrf_field().'<input type="hidden" name="tender_id" value="'.$id.'"><label for="tenderDocumentGroup">Bereich</label>'.Ui::dropdown('document_group', \App\Services\TenderDocumentService::documentGroups(), 'original', 'tenderDocumentGroup').'<label class="uk-margin-small-top uk-display-block" for="tenderDocumentFiles">Dokumente</label>'.Ui::filePicker('tender_files[]', 'tenderDocumentFiles', true).'<label class="uk-margin-small-top">Notiz</label><input class="uk-input" name="note"><button class="uk-button w-primary uk-width-1-1 uk-margin-small-top"><span uk-icon="upload"></span> Hochladen</button></form></div></div></div>';
        echo '</li>';

        echo '<li id="tender-chats" class="w-tender-tab-panel'.($activeTenderTab==='chats'?' uk-active':'').'" data-tender-tab-panel="chats">';
        echo '<div class="uk-card uk-card-default uk-card-body w-card"><details><summary style="list-style:none;cursor:pointer;display:inline-flex;align-items:center;gap:8px"><span class="uk-button w-primary uk-button-small"><span uk-icon="mail"></span> Neue Preisanfrage erstellen</span></summary><div class="w-soft uk-padding-small uk-margin-small-top"><form method="post" action="/admin/tenders/request-create" id="tenderRequestCreateForm">'.csrf_field().'<input type="hidden" name="tender_id" value="'.$id.'"><div class="uk-grid-small" uk-grid><div class="uk-width-1-2@m"><label>Art</label><select class="uk-select" name="request_type" form="tenderRequestCreateForm">'.\App\Views\TenderRenderer::optionsHtml(\App\Services\TenderCatalogService::requestTypes(),'price_request').'</select></div><div class="uk-width-1-2@m"><label>Interne Antwortfrist *</label><input class="uk-input" type="datetime-local" name="internal_due_at" form="tenderRequestCreateForm" required></div><div class="uk-width-1-1"><label>Beschreibung</label><textarea class="uk-textarea" name="description" rows="4" form="tenderRequestCreateForm" data-editorjs="off" data-plain-text="1" placeholder="Welche Preise/Informationen werden benötigt?"></textarea></div>';
        echo '<div class="uk-width-1-2@m"><div class="w-tender-recipient-picker"><strong>Anfrage-Empfänger *</strong><div class="w-small w-muted uk-margin-small-bottom">Jeder Empfänger erhält eine eigene Preisanfrage mit eigenem Antwort-Link.</div>'; foreach(\App\Services\PersonNameService::forList($wcs) as $wc){ $email=trim((string)($wc['email']??'')); $valid=filter_var($email,FILTER_VALIDATE_EMAIL); echo '<label class="w-tender-recipient-option'.(!$valid?' is-disabled':'').'"><input class="uk-checkbox" type="checkbox" name="assigned_contact_ids[]" value="'.(int)$wc['id'].'"'.(!$valid?' disabled':'').'> <span><strong>'.e(\App\Services\PersonNameService::admin($wc)).'</strong><small>'.e($valid?$email:'Keine gültige E-Mail-Adresse').'</small></span></label>'; } echo '</div></div>';
        echo '<div class="uk-width-1-2@m"><div class="w-tender-recipient-picker"><strong>Info-Empfänger</strong><div class="w-small w-muted uk-margin-small-bottom">Erhalten nur eine Information zur Ausschreibung – ohne Anfrage-Link und ohne Preisantwort. Bei einer Doppelwahl gilt die Person als Anfrage-Empfänger.</div>'; foreach(\App\Services\PersonNameService::forList($wcs) as $wc){ $email=trim((string)($wc['email']??'')); $valid=filter_var($email,FILTER_VALIDATE_EMAIL); echo '<label class="w-tender-recipient-option'.(!$valid?' is-disabled':'').'"><input class="uk-checkbox" type="checkbox" name="info_contact_ids[]" value="'.(int)$wc['id'].'"'.(!$valid?' disabled':'').'> <span><strong>'.e(\App\Services\PersonNameService::admin($wc)).'</strong><small>'.e($valid?$email:'Keine gültige E-Mail-Adresse').'</small></span></label>'; } echo '</div></div>';
        echo '<div class="uk-width-1-1"><label>Dokumente für diese Anfrage freigeben</label><div class="uk-grid-small uk-child-width-1-3@m" uk-grid>'; foreach($documents as $d){ echo '<label><input class="uk-checkbox" type="checkbox" name="document_ids[]" form="tenderRequestCreateForm" value="'.(int)$d['id'].'"> '.e($d['original_name']).' <span class="w-small w-muted">('.e(\App\Services\TenderDocumentService::documentGroupLabel((string)$d['document_group'])).')</span></label>'; } if(!$documents) echo '<div class="w-small w-muted">Keine Dokumente vorhanden.</div>'; echo '</div></div>';
        echo '</div><button class="uk-button w-primary uk-margin-top" type="submit" form="tenderRequestCreateForm"><span uk-icon="mail"></span> Preisabfragen und Informationen senden</button></form></div></details></div><style>.w-tender-recipient-picker{height:100%;box-sizing:border-box;padding:12px;border:1px solid var(--wc-color-border,#dfe4ea);border-radius:14px;background:var(--wc-color-surface,#fff)}.w-tender-recipient-option{display:flex;gap:8px;align-items:flex-start;padding:7px 0;border-top:1px solid rgba(17,20,41,.07)}.w-tender-recipient-option:first-of-type{border-top:0}.w-tender-recipient-option input{margin-top:3px}.w-tender-recipient-option span,.w-tender-recipient-option small{display:block}.w-tender-recipient-option small{color:var(--wc-color-text-muted,#667085)}.w-tender-recipient-option.is-disabled{opacity:.55}</style><script>(function(){const form=document.getElementById("tenderRequestCreateForm");if(!form)return;form.addEventListener("submit",function(event){if(form.querySelector("input[name=\"assigned_contact_ids[]\"]:checked"))return;event.preventDefault();const first=form.querySelector("input[name=\"assigned_contact_ids[]\"]:not(:disabled)");if(first)first.focus();if(window.UIkit&&UIkit.notification)UIkit.notification({message:"Bitte mindestens einen Anfrage-Empfänger auswählen.",status:"warning"});});})();</script>';
        echo '<div class="uk-card uk-card-default uk-card-body w-card uk-margin-top"><h2 class="w-card-title">Preisanfragen & Chat</h2>';
        if(!$requests) echo '<div class="w-empty">Noch keine Preisanfragen erstellt.</div>';
        foreach($requests as $r){
            $rid=(int)$r['id'];
            $requestRecipientName=\App\Services\PersonNameService::admin(['first_name'=>$r['contact_first_name']??'', 'last_name'=>$r['contact_last_name']??'', 'name'=>$r['contact_name']??'']);
            $sharedDocs=$requestDocuments[$rid] ?? [];
            $responseDocs=$requestAttachments[$rid] ?? [];
            $requestDocumentCount=count($sharedDocs)+count($responseDocs);
            $sharedIds=array_map(static fn($x)=>(int)$x['id'],$sharedDocs);
            $createdLabel=!empty($r['created_at'])?date('d.m.Y H:i',strtotime((string)$r['created_at'])):'—';
            $dueLabel=!empty($r['internal_due_at'])?date('d.m.Y H:i',strtotime((string)$r['internal_due_at'])):'—';
            $dueInput=!empty($r['internal_due_at'])?date('Y-m-d\TH:i',strtotime((string)$r['internal_due_at'])):'';
            $openAttr = '';
            echo '<details'.$openAttr.' id="request-'.$rid.'" class="w-tender-request-accordion uk-margin-small-top"><summary><div class="w-tender-request-summary-title"><strong>Preisanfrage</strong><span class="w-tender-pill primary">'.e(\App\Services\TenderCatalogService::requestTypeLabel((string)$r['request_type'])).'</span><span class="w-tender-pill">'.e(\App\Services\TenderCatalogService::requestStatusLabel((string)$r['status_code'])).'</span></div><div class="w-tender-request-summary-meta"><span class="w-tender-pill"><span uk-icon="user"></span> '.e($requestRecipientName ?: '—').'</span><span class="w-tender-pill"><span uk-icon="clock"></span> '.e($dueLabel).'</span><span class="w-tender-pill"><span uk-icon="folder"></span> '.$requestDocumentCount.' Dok.</span><span class="w-tender-pill"><span uk-icon="comment"></span> '.(int)($r['message_count'] ?? 0).'</span></div></summary><div class="w-tender-request-body">';
            echo '<div class="uk-flex uk-flex-between uk-flex-wrap" style="gap:8px"><div class="w-small w-muted">Erstellt: '.e($createdLabel).' · Erstellt von: '.e((string)($r['creator_name'] ?: '—')).'</div><div class="w-actions"><a class="uk-button uk-button-default uk-button-small" href="/tender/request?token='.e((string)$r['access_token']).'" target="_blank"><span uk-icon="link"></span> Anfrage-Link</a><form method="post" action="/admin/tenders/request-resend" style="display:inline" onsubmit="return confirm(&quot;Preisanfrage jetzt erneut an den Ansprechpartner senden?&quot;);">'.csrf_field().'<input type="hidden" name="request_id" value="'.$rid.'"><button class="uk-button uk-button-default uk-button-small" type="submit"><span uk-icon="refresh"></span> Anfrage erneut senden</button></form>'; if(current_user_is_superadmin()){ echo '<form method="post" action="/admin/tenders/request-delete" style="display:inline" onsubmit="return confirm(&quot;Preisanfrage wirklich löschen? Nachrichten, Anhänge, Dokumentfreigaben und Mailprotokolle dieser Anfrage werden endgültig entfernt.&quot;);">'.csrf_field().'<input type="hidden" name="request_id" value="'.$rid.'"><button class="uk-button uk-button-danger uk-button-small" type="submit"><span uk-icon="trash"></span> Preisanfrage löschen</button></form>'; } echo '</div></div>';
            echo '<div class="w-tender-chat-workspace"><aside class="w-tender-chat-sidebar">';
            echo '<div class="w-tender-side-card"><div class="w-tender-side-title">Anfrage</div><dl class="w-tender-fact-list"><div><dt>Art</dt><dd>'.e(\App\Services\TenderCatalogService::requestTypeLabel((string)$r['request_type'])).'</dd></div><div><dt>Status</dt><dd>'.e(\App\Services\TenderCatalogService::requestStatusLabel((string)$r['status_code'])).'</dd></div><div><dt>Ansprechpartner</dt><dd>'.e($requestRecipientName ?: '—').'</dd></div><div><dt>Antwortfrist</dt><dd>'.e($dueLabel).'</dd></div><div><dt>Erstellt</dt><dd>'.e($createdLabel).'</dd></div><div><dt>Erstellt von</dt><dd>'.e((string)($r['creator_name'] ?: '—')).'</dd></div></dl></div>';
            echo '<div class="w-tender-side-card"><div class="w-tender-side-title">Anfragebeschreibung</div><div class="w-tender-side-text">'.\App\Views\TenderRenderer::richHtml((string)$r['description'], '').'</div></div>';
            echo '<div class="w-tender-side-card"><div class="w-tender-side-title">Freigegebene Dokumente</div><div class="w-tender-doc-quiet">';
            if(!$sharedDocs){ echo '<div class="w-empty">Keine Dokumente freigegeben.</div>'; }
            foreach($sharedDocs as $sd){
                $size=(int)($sd['size_bytes'] ?? 0);
                echo '<div class="w-tender-doc-quiet-item"><div><strong>'.e((string)$sd['original_name']).'</strong><div class="w-small w-muted">'.e(\App\Services\TenderDocumentService::documentGroupLabel((string)$sd['document_group'])).' · '.($size>0?number_format($size/1024,1,',','.').' KB':'Größe unbekannt').'</div>'.(!empty($sd['note'])?'<div class="w-small">'.e((string)$sd['note']).'</div>':'').'</div><a class="uk-button uk-button-default uk-button-small" href="/admin/tenders/document-download?tender_id='.$id.'&document_id='.(int)$sd['id'].'"><span uk-icon="download"></span></a></div>';
            }
            echo '</div></div>';
            echo '</aside><section class="w-tender-chat-panel"><div class="w-tender-chat-panel-head"><div><div class="w-tender-section-eyebrow">Kommunikation</div><h4>Chatverlauf</h4></div><div class="w-tender-request-summary-meta"><span class="w-tender-pill"><span uk-icon="comment"></span> '.(int)($r['message_count'] ?? 0).' Nachricht(en)</span><span class="w-tender-pill"><span uk-icon="folder"></span> '.$requestDocumentCount.' Dokument(e)</span></div></div><div class="w-tender-message-list">';
            foreach($messages[$rid] ?? [] as $m){
                $isResult=!empty($m['is_result']);
                $senderLabel=(string)($m['sender_name'] ?: ($m['sender_user_id']?'Interner User':'Ansprechpartner'));
                $timeLabel=!empty($m['created_at'])?date('d.m.Y H:i',strtotime((string)$m['created_at'])):'—';
                $resultBadge=$isResult?'<span class="w-tender-result-flag">👍</span>':'';
                $resultAction=!$isResult?'<div class="w-tender-msg-actions"><form method="post" action="/admin/tenders/request-result">'.csrf_field().'<input type="hidden" name="request_id" value="'.$rid.'"><input type="hidden" name="message_id" value="'.(int)$m['id'].'"><button class="uk-button uk-button-default uk-button-small"><span uk-icon="thumbs-up"></span> Als Ergebnis markieren</button></form></div>':'';
                $attachmentHtml='';
                foreach($messageAttachments[(int)$m['id']] ?? [] as $att){ $size=(int)($att['size_bytes'] ?? 0); $attachmentHtml.='<div class="w-tender-msg-attachment"><div><strong>'.e((string)$att['original_name']).'</strong><div class="w-small w-muted">'.($size>0?number_format($size/1024,1,',','.').' KB':'Größe unbekannt').(!empty($att['created_at'])?' · '.e(date('d.m.Y H:i',strtotime((string)$att['created_at']))):'').'</div></div><a class="uk-button uk-button-default uk-button-small" href="/admin/tenders/message-attachment-download?attachment_id='.(int)$att['id'].'"><span uk-icon="download"></span> Download</a></div>'; }
                if($attachmentHtml!==''){ $attachmentHtml='<div class="w-tender-msg-attachments"><div class="w-small w-muted"><strong>Anhänge</strong></div>'.$attachmentHtml.'</div>'; }
                echo '<div class="w-tender-msg'.($isResult?' result':'').'"><div class="w-tender-msg-meta"><div>'.e($timeLabel).'</div><strong>'.e($senderLabel).'</strong>'.$resultBadge.'</div><div><div class="w-tender-msg-body">'.\App\Views\TenderRenderer::richHtml((string)$m['message_text'], '').$attachmentHtml.'</div>'.$resultAction.'</div></div>';
            }
            if(empty($messages[$rid] ?? [])){ echo '<div class="w-empty">Noch keine Chatnachrichten vorhanden.</div>'; }
            echo '</div><div class="w-tender-chat-reply"><form method="post" action="/admin/tenders/request-message" enctype="multipart/form-data">'.csrf_field().'<input type="hidden" name="request_id" value="'.$rid.'"><label>Neue Chatantwort</label><textarea class="uk-textarea" name="message_text" rows="4" data-editorjs="off" data-plain-text="1" placeholder="Interne Nachricht oder Rückfrage schreiben …"></textarea><div class="w-tender-chat-upload"><label class="w-small"><strong>Dokumente zur Antwort hochladen</strong></label><input class="uk-input uk-margin-small-top" type="file" name="message_files[]" multiple accept=".pdf,.jpg,.jpeg,.png,.webp,.txt,.csv,.zip,.doc,.docx,.xls,.xlsx"><div class="w-small w-muted uk-margin-small-top">Text oder Dokument ist ausreichend. Max. 25 MB je Datei.</div></div><button class="uk-button w-primary uk-button-small uk-margin-small-top"><span uk-icon="comment"></span> Nachricht speichern</button></form></div></section></div>';
            echo '<details class="w-tender-request-edit-panel"><summary><span><span uk-icon="pencil"></span> Preisanfrage bearbeiten</span><span class="w-small w-muted">Details, Frist, Status und Dokumentfreigaben ändern</span></summary><form method="post" action="/admin/tenders/request-update" class="w-tender-request-edit-form">'.csrf_field().'<input type="hidden" name="request_id" value="'.$rid.'">';
            echo '<div class="uk-grid-small w-tender-request-edit-grid" uk-grid>';
            echo '<div class="uk-width-1-1"><div class="w-tender-edit-block"><div class="w-tender-edit-block-title">Kerninformationen</div><div class="uk-grid-small" uk-grid>';
            echo '<div class="uk-width-1-2@m"><label>Art</label><select class="uk-select" name="request_type">'.\App\Views\TenderRenderer::optionsHtml(\App\Services\TenderCatalogService::requestTypes(),(string)$r['request_type']).'</select></div>';
            echo '<div class="uk-width-1-2@m"><label>Status</label><select class="uk-select" name="status_code">'.\App\Views\TenderRenderer::optionsHtml(\App\Services\TenderCatalogService::requestStatuses(),(string)$r['status_code']).'</select></div>';
            echo '<div class="uk-width-2-3@m"><label>Ansprechpartner *</label><select class="uk-select" name="assigned_contact_id" required><option value="">Bitte wählen</option>'; foreach(\App\Services\PersonNameService::forList($wcs) as $wc){ echo '<option value="'.(int)$wc['id'].'"'.selected((string)($r['assigned_contact_id']??''),(string)$wc['id']).'>'.e($wc['name']).'</option>'; } echo '</select></div>';
            echo '<div class="uk-width-1-3@m"><label>Interne Antwortfrist *</label><input class="uk-input" type="datetime-local" name="internal_due_at" value="'.e($dueInput).'" required></div>';
            echo '<div class="uk-width-1-1"><label class="uk-display-block"><input class="uk-checkbox" type="checkbox" name="notify_contact" value="1" checked> Ansprechpartner über Änderung per Mail informieren</label></div>';
            echo '</div></div></div>';
            echo '<div class="uk-width-1-1"><div class="w-tender-edit-block"><div class="w-tender-edit-block-title">Beschreibung der Anfrage</div><textarea class="uk-textarea" name="description" rows="7" data-editorjs="off" data-plain-text="1" placeholder="Welche Preise oder Informationen werden benötigt?">'.e(\App\Views\TenderRenderer::richText((string)$r['description'])).'</textarea></div></div>';
            echo '<div class="uk-width-1-1"><div class="w-tender-edit-block"><div class="w-tender-edit-block-title">Freigegebene Dokumente</div><div class="w-tender-edit-doc-list">'; foreach($documents as $docOption){ $checked=in_array((int)$docOption['id'],$sharedIds,true)?' checked':''; $docSize=(int)($docOption['size_bytes'] ?? 0); echo '<label class="w-tender-edit-doc-option"><input class="uk-checkbox" type="checkbox" name="document_ids[]" value="'.(int)$docOption['id'].'"'.$checked.'><span><strong>'.e((string)$docOption['original_name']).'</strong><span class="w-small w-muted uk-display-block">'.e(\App\Services\TenderDocumentService::documentGroupLabel((string)$docOption['document_group'])).($docSize>0?' · '.number_format($docSize/1024,1,',','.').' KB':'').'</span></span></label>'; } if(!$documents){ echo '<div class="w-small w-muted">Keine Dokumente vorhanden.</div>'; } echo '</div></div></div>';
            echo '</div><div class="w-tender-edit-actions"><button class="uk-button w-primary" type="submit"><span uk-icon="check"></span> Preisanfrage speichern</button></div></form></details>';
            echo '</div></details>';
        }
        echo '</div></li>';

        echo '<li class="w-tender-tab-panel'.($activeTenderTab==='activity'?' uk-active':'').'" data-tender-tab-panel="activity">';
        echo '<div id="tender-activity-log" class="uk-card uk-card-default uk-card-body w-card"><h2 class="w-card-title">Aktivitätsprotokoll</h2>';
        if(!$activity) echo '<div class="w-empty">Noch keine Aktivitäten.</div>';
        else { echo '<table class="uk-table uk-table-small uk-table-divider"><tbody>'; foreach($activity as $a){ echo '<tr><td>'.e(date('d.m.Y H:i',strtotime((string)$a['created_at']))).'</td><td><strong>'.e((string)$a['event_type']).'</strong><div class="w-small w-muted">'.e((string)($a['user_name'] ?: 'System')).'</div></td><td>'.e((string)$a['message']).'</td></tr>'; } echo '</tbody></table>'; }
        echo '</div></li></ul>';
        echo '<script>(function(){var tabs=document.getElementById("tender-detail-tabs");if(!tabs)return;function params(){return new URLSearchParams(window.location.search)}function q(n){return params().has(n)}function target(){var explicit=params().get("tab");if(["basis","reminder","documents","chats","activity"].indexOf(explicit)!==-1)return explicit;var h=(window.location.hash||"").replace("#","");if(h.indexOf("request-")===0||h==="tender-chats"||q("request_sent")||q("request_resent")||q("request_deleted")||q("request_updated")||q("request_docs_updated")||q("request_contact_email_missing")||q("message_saved")||q("result_marked")||q("message_empty"))return "chats";if(h==="tender-documents"||q("documents_uploaded")||q("document_deleted"))return "documents";if(h==="tender-general-reminders"||q("reminder_saved")||q("reminder_deleted"))return "reminder";if(h==="tender-activity-log")return "activity";return "basis";}function openTab(name){var links=tabs.querySelectorAll("[data-tender-tab]");var idx=0;links.forEach(function(a,i){if(a.getAttribute("data-tender-tab")===name)idx=i;});if(window.UIkit&&UIkit.tab){UIkit.tab(tabs).show(idx);setTimeout(function(){if(window.location.hash){var el=document.querySelector(window.location.hash);if(el&&name!=="basis")el.scrollIntoView({block:"start",behavior:"smooth"});}},120);}}openTab(target());})();</script>';
        page_end(); exit;
    }

    public static function renderPublicRequest(PDO $pdo, string $token): void {
        \App\Services\TenderSchemaService::schemaEnsure($pdo);
        $st=$pdo->prepare('SELECT r.*, t.title AS tender_title, t.submission_deadline, c.name AS customer_name, wc.name AS contact_name, wc.email AS contact_email FROM tender_price_requests r JOIN tenders t ON t.id=r.tender_id JOIN customers c ON c.id=t.customer_id LEFT JOIN wenzel_contacts wc ON wc.id=r.assigned_contact_id WHERE r.access_token=:token LIMIT 1');
        $st->execute([':token'=>$token]); $r=$st->fetch(); if(!$r){ http_response_code(404); view_header('Anfrage nicht gefunden'); echo '<main class="uk-container uk-margin-large-top"><div class="uk-alert-warning" uk-alert>Anfrage nicht gefunden oder Link ungültig.</div></main>'; view_footer(); exit; }
        $rid=(int)$r['id']; $tid=(int)$r['tender_id'];
        if(($_SERVER['REQUEST_METHOD'] ?? 'GET')==='POST'){
            csrf_check(); $action=trim((string)($_POST['action'] ?? 'answer')); $name=trim((string)($_POST['sender_name'] ?? ($r['contact_name'] ?? ''))); $email=trim((string)($_POST['sender_email'] ?? ($r['contact_email'] ?? '')));
            if($action==='decline'){
                if((string)$r['status_code']==='declined'){ redirect('/tender/request?token='.rawurlencode($token).'&declined=1'); }
                $reason=trim((string)($_POST['decline_reason'] ?? ''));
                if(mb_strlen($reason)<3 || mb_strlen($reason)>1000){ redirect('/tender/request?token='.rawurlencode($token).'&error=decline_reason'); }
                $messageText='Preisanfrage abgelehnt: '.$reason;
                $pdo->beginTransaction();
                try{
                    $ins=$pdo->prepare('INSERT INTO tender_price_request_messages (request_id,sender_contact_id,sender_name,sender_email,message_text,is_result,created_at) VALUES (:rid,:cid,:name,:email,:text,0,NOW())');
                    $ins->execute([':rid'=>$rid,':cid'=>(int)($r['assigned_contact_id']??0) ?: null,':name'=>$name,':email'=>$email,':text'=>$messageText]);
                    $mid=(int)$pdo->lastInsertId();
                    $pdo->prepare('UPDATE tender_price_requests SET status_code="declined",updated_at=NOW() WHERE id=:id')->execute([':id'=>$rid]);
                    \App\Services\TenderRepository::activity($pdo,$tid,'price_request.declined','Preisanfrage vom Empfänger abgelehnt',['request_id'=>$rid,'message_id'=>$mid,'reason'=>$reason]);
                    $pdo->commit();
                }catch(Throwable $e){ if($pdo->inTransaction())$pdo->rollBack(); throw $e; }
                redirect('/tender/request?token='.rawurlencode($token).'&declined=1');
            }
            if((string)$r['status_code']==='declined'){ redirect('/tender/request?token='.rawurlencode($token).'&error=closed'); }
            $text=trim((string)($_POST['message_text'] ?? '')); $hasFiles=\App\Services\TenderDocumentService::fileUploadHasFiles($_FILES['message_files'] ?? null);
            if($text!=='' || $hasFiles){ $messageText=$text!==''?$text:'Dokument(e) hochgeladen.'; $ins=$pdo->prepare('INSERT INTO tender_price_request_messages (request_id,sender_contact_id,sender_name,sender_email,message_text,is_result,created_at) VALUES (:rid,:cid,:name,:email,:text,0,NOW())'); $ins->execute([':rid'=>$rid,':cid'=>(int)($r['assigned_contact_id']??0) ?: null,':name'=>$name,':email'=>$email,':text'=>$messageText]); $mid=(int)$pdo->lastInsertId(); $upload=\App\Services\TenderDocumentService::storeMessageAttachments($pdo,$tid,$rid,$mid,$_FILES['message_files'] ?? null); $pdo->prepare('UPDATE tender_price_requests SET status_code="answered",updated_at=NOW() WHERE id=:id AND status_code<>"accepted"')->execute([':id'=>$rid]); \App\Services\TenderRepository::activity($pdo,$tid,'price_request.answered','Antwort zur Preisanfrage erhalten',['request_id'=>$rid,'message_id'=>$mid,'attachments'=>(int)$upload['count']]); redirect('/tender/request?token='.rawurlencode($token).'&saved=1&attachments='.(int)$upload['count']); }
            redirect('/tender/request?token='.rawurlencode($token).'&error=empty');
        }
        $docs=$pdo->prepare('SELECT d.* FROM tender_documents d JOIN tender_price_request_documents rd ON rd.document_id=d.id WHERE rd.request_id=:rid ORDER BY d.created_at DESC,d.id DESC'); $docs->execute([':rid'=>$rid]); $documents=$docs->fetchAll() ?: [];
        $ms=$pdo->prepare('SELECT * FROM tender_price_request_messages WHERE request_id=:rid ORDER BY created_at ASC,id ASC'); $ms->execute([':rid'=>$rid]); $messages=$ms->fetchAll() ?: [];
        $messageAttachments=[]; $messageIds=array_map(static fn($m)=>(int)$m['id'],$messages); if($messageIds){ $in=implode(',',array_fill(0,count($messageIds),'?')); $as=$pdo->prepare('SELECT * FROM tender_price_request_message_attachments WHERE message_id IN ('.$in.') ORDER BY created_at ASC,id ASC'); $as->execute($messageIds); foreach($as->fetchAll() ?: [] as $a){ $messageAttachments[(int)$a['message_id']][]=$a; } }
        view_header('Preisanfrage · '.(string)$r['tender_title']);
        echo '<style>.w-tender-public-layout{display:grid!important;grid-template-columns:minmax(0,2fr) minmax(280px,1fr);gap:15px;align-items:start!important;margin-left:0!important}.w-tender-public-layout>*{width:auto!important;padding-left:0!important;margin-top:0!important;align-self:start!important}.w-tender-public-layout>*>.w-card,.w-tender-public-layout>*>.uk-card{height:auto!important;min-height:0!important;align-self:start!important}.w-tender-public-chat-msg{display:grid;grid-template-columns:170px minmax(0,1fr);gap:12px;align-items:start;margin-top:10px}.w-tender-public-chat-meta{background:#f7f8fa;border:1px solid rgba(17,20,41,.08);border-radius:12px;padding:10px;color:#667085;font-size:.78rem;line-height:1.35}.w-tender-public-chat-meta strong{display:block;color:#111429;font-size:.84rem;margin-top:3px}.w-tender-public-chat-meta .w-tender-result-flag{display:inline-flex;margin-top:7px;border-radius:999px;background:#f3faeb;border:1px solid rgba(130,188,33,.35);padding:2px 7px;color:#111429;font-weight:900;font-size:1rem;line-height:1}.w-tender-public-chat-body{background:#f7f8fa;border-radius:12px;padding:10px 12px;min-height:48px}.w-tender-public-chat-attachments{margin-top:8px;display:grid;gap:6px}.w-tender-public-chat-attachment{display:flex;justify-content:space-between;gap:8px;align-items:center;border:1px solid rgba(17,20,41,.10);border-radius:10px;background:#fff;padding:7px 8px}.w-tender-public-upload{margin-top:8px;background:#fbfcfd;border:1px dashed rgba(17,20,41,.18);border-radius:12px;padding:8px}.w-tender-public-decline{margin-top:18px;padding:16px;border:1px solid var(--wc-color-border,#dfe4ea);border-radius:var(--wc-radius-lg,16px);background:var(--wc-color-surface-muted,#f7f8fa)}.w-tender-public-decline h3{margin:0 0 6px;color:var(--wc-color-dark,#111429);font-size:1rem;font-weight:800}.w-tender-public-decline p{margin:0 0 12px}.w-tender-public-chat-msg.result .w-tender-public-chat-body{border:2px solid #82BC21;background:#f3faeb}@media(max-width:959px){.w-tender-public-layout{grid-template-columns:1fr}}@media(max-width:640px){.w-tender-public-chat-msg{grid-template-columns:1fr}}</style>';
        echo '<main class="uk-container w-container uk-margin-large-top uk-margin-large-bottom"><section class="w-page-hero"><div class="w-page-kicker">Wenzel Ausschreibung</div><h1 class="w-page-title">Preisanfrage</h1><p class="w-page-subtitle">'.e((string)$r['customer_name']).' · '.e((string)$r['tender_title']).'</p></section>';
        if(isset($_GET['saved'])) echo Ui::alert('Antwort wurde gespeichert'.(((int)($_GET['attachments']??0)>0)?' · '.(int)$_GET['attachments'].' Anhang/Anhänge':'').'. Vielen Dank.','success','Gespeichert');
        if(isset($_GET['declined'])) echo Ui::alert('Die Preisanfrage wurde abgelehnt und der angegebene Grund übermittelt.','success','Rückmeldung gespeichert');
        if(isset($_GET['error'])){ $publicError=(string)$_GET['error']; echo Ui::alert($publicError==='decline_reason'?'Bitte geben Sie einen kurzen Grund mit maximal 1.000 Zeichen an.':($publicError==='closed'?'Diese Preisanfrage wurde bereits abgelehnt und ist geschlossen.':'Bitte eine Nachricht eingeben.'),'warning','Eingabe prüfen'); }
        echo '<div class="uk-grid-small w-tender-public-layout" uk-grid><div class="uk-width-2-3@m"><div class="uk-card uk-card-default uk-card-body w-card"><h2 class="w-card-title">Anfrage</h2><p><strong>Art:</strong> '.e(\App\Services\TenderCatalogService::requestTypeLabel((string)$r['request_type'])).'<br><strong>Status:</strong> '.e(\App\Services\TenderCatalogService::requestStatusLabel((string)$r['status_code'])).(!empty($r['internal_due_at'])?'<br><strong>Antwortfrist intern:</strong> '.e(date('d.m.Y H:i',strtotime((string)$r['internal_due_at']))):'').(!empty($r['submission_deadline'])?'<br><strong>Abgabefrist Ausschreibung:</strong><br>'.\App\Views\TenderRenderer::deadlineBreakHtml($r['submission_deadline']):'').'</p><div class="w-soft uk-padding-small">'.\App\Views\TenderRenderer::richHtml((string)$r['description'], '').'</div></div>';
        echo '<div class="uk-card uk-card-default uk-card-body w-card uk-margin-top"><h2 class="w-card-title">Chat</h2>'; foreach($messages as $m){ $publicSender=(string)($m['sender_name'] ?: 'Nachricht'); $publicTime=!empty($m['created_at'])?date('d.m.Y H:i',strtotime((string)$m['created_at'])):'—'; $publicResult=!empty($m['is_result']); $attachmentHtml=''; foreach($messageAttachments[(int)$m['id']] ?? [] as $att){ $size=(int)($att['size_bytes'] ?? 0); $attachmentHtml.='<div class="w-tender-public-chat-attachment"><div><strong>'.e((string)$att['original_name']).'</strong><div class="w-small w-muted">'.($size>0?number_format($size/1024,1,',','.').' KB':'Größe unbekannt').'</div></div><a class="uk-button uk-button-default uk-button-small" href="/tender/request-attachment?token='.e($token).'&attachment_id='.(int)$att['id'].'"><span uk-icon="download"></span> Download</a></div>'; } if($attachmentHtml!==''){ $attachmentHtml='<div class="w-tender-public-chat-attachments"><div class="w-small w-muted"><strong>Anhänge</strong></div>'.$attachmentHtml.'</div>'; } echo '<div class="w-tender-public-chat-msg'.($publicResult?' result':'').'"><div class="w-tender-public-chat-meta"><div>'.e($publicTime).'</div><strong>'.e($publicSender).'</strong>'.($publicResult?'<span class="w-tender-result-flag">👍</span>':'').'</div><div class="w-tender-public-chat-body">'.\App\Views\TenderRenderer::richHtml((string)$m['message_text'], '').$attachmentHtml.'</div></div>'; } if(!$messages) echo '<div class="w-empty">Noch keine Nachrichten vorhanden.</div>';
        if((string)$r['status_code']!=='declined'){
            echo '<form method="post" enctype="multipart/form-data" class="uk-margin-top">'.csrf_field().'<input type="hidden" name="action" value="answer"><div class="uk-grid-small" uk-grid><div class="uk-width-1-2@m"><label>Name</label><input class="uk-input" name="sender_name" value="'.e((string)($r['contact_name'] ?? '')).'"></div><div class="uk-width-1-2@m"><label>E-Mail</label><input class="uk-input" name="sender_email" value="'.e((string)($r['contact_email'] ?? '')).'"></div><div class="uk-width-1-1"><label>Antwort</label><textarea class="uk-textarea" name="message_text" rows="6" data-editorjs="off" data-plain-text="1" placeholder="Antwort schreiben …"></textarea></div><div class="uk-width-1-1"><div class="w-tender-public-upload"><label><strong>Dokumente zur Antwort hochladen</strong></label><input class="uk-input uk-margin-small-top" type="file" name="message_files[]" multiple accept=".pdf,.jpg,.jpeg,.png,.webp,.txt,.csv,.zip,.doc,.docx,.xls,.xlsx"><div class="w-small w-muted uk-margin-small-top">Text oder Dokument ist ausreichend. Max. 25 MB je Datei.</div></div></div></div><button class="uk-button w-primary uk-margin-top"><span uk-icon="comment"></span> Antwort senden</button></form>';
            echo '<div class="w-tender-public-decline"><h3>Keine Preisabgabe möglich?</h3><p class="w-small">Wenn Sie für diese Anfrage keinen Preis abgeben können, können Sie die Preisanfrage mit einer kurzen Begründung ablehnen.</p><form method="post" onsubmit="return confirm(&quot;Preisanfrage wirklich ablehnen?&quot;);">'.csrf_field().'<input type="hidden" name="action" value="decline"><input type="hidden" name="sender_name" value="'.e((string)($r['contact_name'] ?? '')).'"><input type="hidden" name="sender_email" value="'.e((string)($r['contact_email'] ?? '')).'"><label for="tenderDeclineReason">Grund *</label><textarea id="tenderDeclineReason" class="uk-textarea" name="decline_reason" rows="3" minlength="3" maxlength="1000" required placeholder="Kurze Begründung …"></textarea><button class="uk-button uk-button-default uk-margin-small-top" type="submit"><span uk-icon="ban"></span> Preisanfrage ablehnen</button></form></div>';
        }else{
            echo Ui::alert('Für diese Preisanfrage ist keine weitere Preisabgabe möglich. Der Ablehnungsgrund ist im Chat dokumentiert.','success','Preisanfrage abgelehnt');
        }
        echo '</div></div>';
        echo '<div class="uk-width-1-3@m"><div class="uk-card uk-card-default uk-card-body w-card"><h2 class="w-card-title">Freigegebene Dokumente</h2>'; if(!$documents) echo '<div class="w-empty">Keine Dokumente freigegeben.</div>'; foreach($documents as $d){ echo '<div class="uk-margin-small-bottom"><strong>'.e($d['original_name']).'</strong><div class="w-small w-muted">'.e(\App\Services\TenderDocumentService::documentGroupLabel((string)$d['document_group'])).'</div><a class="uk-button uk-button-default uk-button-small uk-margin-small-top" href="/tender/request-document?token='.e($token).'&document_id='.(int)$d['id'].'"><span uk-icon="download"></span> Download</a></div>'; } echo '</div></div></div></main>'; view_footer(); exit;
    }

    public static function renderPublicFinalDocuments(PDO $pdo, int $tenderId, int $expiresAt, string $token): void {
        if ($tenderId < 1 || $expiresAt < 1 || \App\Services\TenderPublicService::publicTokenIsExpired($expiresAt) || !hash_equals(\App\Services\TenderPublicService::publicFinalDocumentsToken($tenderId, $expiresAt), $token)) {
            http_response_code(404);
            view_header('Download nicht gefunden');
            echo '<main class="uk-container uk-margin-large-top"><div class="uk-alert-warning" uk-alert>Downloadseite nicht gefunden, Link ungültig oder abgelaufen.</div></main>';
            view_footer();
            exit;
        }
        $t = \App\Services\TenderRepository::full($pdo, $tenderId);
        $documents = \App\Services\TenderDocumentService::finalDocuments($pdo, $tenderId);
        view_header('Ergebnisdokumente');
        echo '<main class="uk-container w-container uk-margin-large-top uk-margin-large-bottom"><section class="w-page-hero"><div class="w-page-kicker">Wenzel Ausschreibung</div><h1 class="w-page-title">Ergebnisdokumente</h1><p class="w-page-subtitle">'.e((string)$t['customer_name']).' · '.e((string)$t['title']).'</p></section>';
        echo '<div class="uk-card uk-card-default uk-card-body w-card"><h2 class="w-card-title">Downloads</h2><p class="w-card-subtitle">Dieser Downloadlink ist gültig bis '.e(date('d.m.Y H:i', $expiresAt)).'.</p>';
        if(!$documents){
            echo '<div class="w-empty">Derzeit sind keine Ergebnisdokumente verfügbar.</div>';
        } else {
            echo '<div class="w-tender-doc-grid">';
            foreach($documents as $doc){
                $size=(int)($doc['size_bytes'] ?? 0);
                echo '<div class="w-dashboard-list-item"><div class="w-dashboard-list-main"><strong>'.e((string)$doc['original_name']).'</strong><div class="w-small w-muted">'.($size>0?number_format($size/1024,1,',','.').' KB':'Größe unbekannt').(!empty($doc['created_at'])?' · '.e(date('d.m.Y H:i',strtotime((string)$doc['created_at']))):'').'</div>'.(!empty($doc['note'])?'<div class="w-small">'.e((string)$doc['note']).'</div>':'').'</div><div class="w-dashboard-list-actions"><a class="uk-button w-primary uk-button-small" href="'.e(\App\Services\TenderPublicService::publicDocumentDownloadLink($doc, $expiresAt)).'"><span uk-icon="download"></span> Download</a></div></div>';
            }
            echo '</div>';
        }
        echo '</div></main>';
        view_footer();
        exit;
    }
}
