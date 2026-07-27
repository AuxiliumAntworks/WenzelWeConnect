<?php

use App\Admin\Ui;
use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use App\Core\Env;
use App\External\MssqlContacts;
use App\Help\HelpService;
use App\Services\Address0ImportAnalysisService;
use App\Services\BrowserTestAccessService;
use App\Services\MonthlyVatCheckService;
use App\Services\MssqlAddressJobService;
use App\Services\TrustedNetworkService;

page_start('Microsoft Login', 'Zentrale Microsoft-365-Konfiguration für Anmeldung und persönliche Outlook-Kalender-Synchronisierung.');
    if (!empty($_GET['saved'])) { echo '<div class="uk-alert-success" uk-alert>Einstellungen gespeichert.</div>'; }
    wenzel_lead_calendar_schema_ensure(Database::pdo());
    $calendarConnection = wenzel_lead_m365_connection(Database::pdo(), current_user_id());
    if (isset($_GET['calendar_connected'])) { echo '<div class="uk-alert-success" uk-alert>Microsoft-Kalender wurde verbunden. Die Kalender <strong>Wenzel WeConnect</strong> und <strong>Wenzel WeLead</strong> wurden bereitgestellt.</div>'; }
    if (isset($_GET['calendar_pull_all'])) { echo '<div class="uk-alert-success" uk-alert>Outlook-Abgleich abgeschlossen: <strong>'.(int)($_GET['calendar_updated']??0).'</strong> aktualisiert, <strong>'.(int)($_GET['calendar_unchanged']??0).'</strong> unverändert, <strong>'.(int)($_GET['calendar_conflicts']??0).'</strong> Konflikte, <strong>'.(int)($_GET['calendar_deleted']??0).'</strong> in Outlook gelöscht, <strong>'.(int)($_GET['calendar_failed']??0).'</strong> Fehler.</div>'; }
    if (isset($_GET['calendar_disconnected'])) { echo '<div class="uk-alert-primary" uk-alert>Microsoft-Kalenderverbindung wurde getrennt.</div>'; }
    if (isset($_GET['calendar_sync_all'])) { echo '<div class="uk-alert-success" uk-alert><strong>Kalendersynchronisierung abgeschlossen.</strong><br>'.(int)($_GET['calendar_synced']??0).' Leads synchronisiert'.((int)($_GET['calendar_failed']??0)>0?' · '.(int)$_GET['calendar_failed'].' Fehler':'').'.</div>'; }
    if (isset($_GET['calendar_resync_appointments'])) { echo '<div class="uk-alert-success" uk-alert><strong>Termin-Resync abgeschlossen.</strong><br>'.(int)($_GET['calendar_resync_processed']??0).' Termine geprüft · '.(int)($_GET['calendar_resync_moved']??0).' nach Wenzel WeConnect verschoben · '.(int)($_GET['calendar_resync_resynced']??0).' aktualisiert · '.(int)($_GET['calendar_resync_recreated']??0).' neu angelegt'.((int)($_GET['calendar_resync_old_deleted']??0)>0?' · '.(int)$_GET['calendar_resync_old_deleted'].' alte Outlook-Einträge entfernt':'').((int)($_GET['calendar_resync_failed']??0)>0?' · '.(int)$_GET['calendar_resync_failed'].' Fehler':'').'.</div>'; }
    if (!empty($_GET['calendar_error'])) { echo '<div class="uk-alert-danger" uk-alert>'.e((string)$_GET['calendar_error']).'</div>'; }
    $m365RedirectUri = wenzel_auth_m365_redirect_uri();
    $m365CurrentBase = ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
    echo '<div class="uk-card uk-card-default uk-card-body w-card uk-margin-bottom">';
    echo '<h3 class="w-section-title">Microsoft Redirect URI / Request URI</h3>';
    echo '<p class="w-card-subtitle">Diese URI muss in Microsoft Entra exakt als Web Redirect URI eingetragen werden.</p>';
    echo '<div class="uk-grid-small uk-flex-middle" uk-grid>';
    echo '<div class="uk-width-expand@m"><label>Redirect URI</label><input id="m365RedirectUri" class="uk-input" readonly value="'.e($m365RedirectUri).'"></div>';
    echo '<div class="uk-width-auto@m"><button class="uk-button uk-button-default" type="button" onclick="navigator.clipboard&&navigator.clipboard.writeText(document.getElementById(&amp;quot;m365RedirectUri&amp;quot;).value);this.textContent=&amp;quot;Kopiert&amp;quot;;"><span uk-icon="copy"></span> URI kopieren</button></div>';
    echo '</div>';
    echo '<div class="w-small w-muted uk-margin-small-top">Aktuelle Domain: <code>'.e($m365CurrentBase).'</code> · Berechtigungen: <code>openid</code>, <code>email</code>, <code>profile</code>, <code>User.Read</code>. Kein Slash am Ende.</div>';
    echo '</div>';
    $leadCalendarRedirectUri = wenzel_lead_m365_redirect_uri();
    echo '<div class="uk-card uk-card-default uk-card-body w-card uk-margin-bottom">';
    echo '<div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap"><div><h3 class="w-section-title uk-margin-remove-bottom">Kalender-Synchronisierung</h3><p class="w-card-subtitle uk-margin-small-top">Persönliche Microsoft-365-Verbindung für zwei Lead-Kalender: <strong>Wenzel WeConnect</strong> für Termine und <strong>Wenzel WeLead</strong> für alle anderen Leads.</p></div><div>';
    echo $calendarConnection
        ? '<form method="post" action="/admin/leads/microsoft/disconnect">'.csrf_field().'<button class="uk-button uk-button-default" type="submit"><span uk-icon="ban"></span> Kalenderverbindung trennen</button></form>'
        : '<a class="uk-button w-primary" href="/admin/leads/microsoft/connect"><span uk-icon="calendar"></span> Microsoft Kalender verbinden</a>';
    echo '</div></div>';
    echo '<div class="uk-grid-small uk-margin-top" uk-grid>';
    echo '<div class="uk-width-1-2@m"><div class="w-soft uk-padding-small"><div class="w-kpi-label">Verbindungsstatus</div><strong>'.($calendarConnection ? 'Verbunden' : 'Nicht verbunden').'</strong><div class="w-small w-muted">'.($calendarConnection ? e((string)($calendarConnection['microsoft_email'] ?? 'Microsoft 365')).' · Termine: '.e((string)($calendarConnection['appointment_calendar_name'] ?: 'Wenzel WeConnect')).' · Leads: '.e((string)($calendarConnection['lead_calendar_name'] ?: 'Wenzel WeLead')) : 'Jeder Benutzer verbindet sein eigenes Microsoft-365-Konto.').'</div></div></div>';
    echo '<div class="uk-width-1-2@m"><div class="w-soft uk-padding-small"><div class="w-kpi-label">Benötigte Graph-Berechtigungen</div><strong>Calendars.ReadWrite</strong><div class="w-small w-muted"><code>openid profile email offline_access User.Read Calendars.ReadWrite</code></div></div></div>';
    echo '<div class="uk-width-1-1"><label>Kalender Redirect URI</label><div class="uk-grid-small uk-flex-middle" uk-grid><div class="uk-width-expand@m"><input id="leadCalendarRedirectUri" class="uk-input" readonly value="'.e($leadCalendarRedirectUri).'"></div><div class="uk-width-auto@m"><button class="uk-button uk-button-default" type="button" onclick="navigator.clipboard&&navigator.clipboard.writeText(document.getElementById(&amp;quot;leadCalendarRedirectUri&amp;quot;).value);this.textContent=&amp;quot;Kopiert&amp;quot;;"><span uk-icon="copy"></span> URI kopieren</button></div></div><div class="w-small w-muted uk-margin-small-top">Diese zusätzliche URI muss in derselben Microsoft-Entra-App als Web Redirect URI eingetragen sein.</div></div>';
    if ($calendarConnection && !empty($calendarConnection['last_error'])) { echo '<div class="uk-width-1-1"><div class="uk-alert-warning" uk-alert><strong>Letzter Synchronisationsfehler:</strong> '.e((string)$calendarConnection['last_error']).'</div></div>'; }
    if($calendarConnection){ echo '<div class="uk-width-1-1"><div class="uk-flex uk-flex-wrap uk-flex-middle uk-grid-small" uk-grid><div><form method="post" action="/admin/leads/calendar/sync-all" onsubmit="return confirm(&quot;Alle bestehenden Leads mit Wenzel WeConnect und Wenzel WeLead synchronisieren?&quot;);">'.csrf_field().'<button class="uk-button uk-button-default" type="submit"><span uk-icon="upload"></span> Wenzel → Outlook synchronisieren</button></form></div><div><form method="post" action="/admin/leads/calendar/resync-appointments" onsubmit="return confirm(&quot;Bestehende Termin-Leads nach Wenzel WeConnect resynchronisieren und alte Einträge aus Wenzel Offer/WeLead entfernen?&quot;);">'.csrf_field().'<button class="uk-button uk-button-default" type="submit"><span uk-icon="refresh"></span> Termine nach WeConnect resyncen</button></form></div><div><form method="post" action="/admin/leads/calendar/pull-all" onsubmit="return confirm(&quot;Änderungen aus Outlook in die Leads übernehmen?&quot;);">'.csrf_field().'<button class="uk-button uk-button-default" type="submit"><span uk-icon="download"></span> Outlook → Wenzel abgleichen</button></form></div></div><div class="w-small w-muted uk-margin-small-top">Der Termin-Resync betrifft nur Leadtyp Termin. Alle anderen Leadarten bleiben in Wenzel WeLead.</div></div>'; }
    echo '</div></div>';
    echo '<form method="post" enctype="multipart/form-data" class="w-form-panel">'.csrf_field();
    echo '<div class="w-form-section"><h3 class="w-section-title">Lead-Kalender</h3><p class="w-card-subtitle">Termine werden im persönlichen Microsoft-Kalender <strong>Wenzel WeConnect</strong> geführt. Alle anderen aktivierten Leadarten werden in <strong>Wenzel WeLead</strong> geführt.</p><div class="uk-grid-small" uk-grid>';
    echo '<div class="uk-width-1-1"><label><input class="uk-checkbox" type="checkbox" name="lead_calendar_sync_enabled"'.checked(offer_setting_value('lead_calendar_sync_enabled','1')==='1').'> Kalendersynchronisierung aktiv</label></div>';
    $leadCalendarTypes=array_filter(array_map('trim',explode(',',offer_setting_value('lead_calendar_sync_types','phone,appointment,mail,request,comment,introduction'))));
    foreach(wenzel_lead_type_options() as $typeKey=>$typeLabel){ echo '<div class="uk-width-1-3@m"><label><input class="uk-checkbox" type="checkbox" name="lead_calendar_sync_types['.e($typeKey).']" value="1"'.checked(in_array($typeKey,$leadCalendarTypes,true)).'> '.e($typeLabel).' synchronisieren</label></div>'; }
    echo '<div class="uk-width-1-3@m"><label>Dauer Telefonat (Min.)</label><input class="uk-input" type="number" min="5" max="480" name="lead_calendar_duration_phone" value="'.e(offer_setting_value('lead_calendar_duration_phone','30')).'"></div>';
    echo '<div class="uk-width-1-3@m"><label>Dauer Termin (Min.)</label><input class="uk-input" type="number" min="5" max="480" name="lead_calendar_duration_appointment" value="'.e(offer_setting_value('lead_calendar_duration_appointment','60')).'"></div>';
    echo '<div class="uk-width-1-3@m"><label>Dauer Mail (Min.)</label><input class="uk-input" type="number" min="5" max="480" name="lead_calendar_duration_mail" value="'.e(offer_setting_value('lead_calendar_duration_mail','30')).'"></div>';
    echo '<div class="uk-width-1-3@m"><label>Erinnerung vorher (Min.)</label><input class="uk-input" type="number" min="0" max="10080" name="lead_calendar_reminder_minutes" value="'.e(offer_setting_value('lead_calendar_reminder_minutes','15')).'"><div class="w-small w-muted">Gilt nur für interne Nicht-Termin-Einträge. Kundentermine erhalten keine Outlook-Erinnerung; 0 deaktiviert die Erinnerung vollständig.</div></div>';
    echo '<div class="uk-width-1-3@m"><label><input class="uk-checkbox" type="checkbox" name="lead_calendar_follow_up_sync_enabled"'.checked(offer_setting_value('lead_calendar_follow_up_sync_enabled','1')==='1').'> Wiedervorlagen in Wenzel WeLead eintragen</label><div class="w-small w-muted">Gilt für die Wiedervorlage am Lead und für Wiedervorlagen aus Verlaufseinträgen.</div></div>';
    echo '<div class="uk-width-1-3@m"><label>Dauer Wiedervorlage (Min.)</label><input class="uk-input" type="number" min="5" max="480" name="lead_calendar_duration_follow_up" value="'.e(offer_setting_value('lead_calendar_duration_follow_up','30')).'"></div>';
    echo '<div class="uk-width-1-1"><hr><h4>Outlook-Kategorien und Farben</h4><p class="w-small w-muted">Die Farben werden als persönliche Outlook-Kategorien je verbundenem Benutzer angelegt. Bereits verbundene Benutzer müssen Microsoft einmal neu verbinden, damit die zusätzliche Berechtigung für Kategorien erteilt wird.</p></div>';
    $categoryRows=[
        'appointment'=>['Termin','Wenzel – Termin','preset0'],
        'phone'=>['Telefonat','Wenzel – Telefonat','preset7'],
        'mail'=>['Mail','Wenzel – Mail','preset3'],
        'offer_sent'=>['Angebot gesendet','Wenzel – Angebot gesendet','preset4'],
        'request'=>['Anfrage','Wenzel – Anfrage','preset5'],
        'comment'=>['Kommentar','Wenzel – Kommentar','preset8'],
        'introduction'=>['Vorstellung','Wenzel – Vorstellung','preset3'],
        'follow_up'=>['Wiedervorlage','Wenzel – Wiedervorlage','preset1'],
    ];
    $categoryColorLabels=[
        'none'=>'Keine Farbe','preset0'=>'Rot','preset1'=>'Orange','preset2'=>'Braun','preset3'=>'Gelb','preset4'=>'Grün','preset5'=>'Türkis','preset6'=>'Oliv','preset7'=>'Blau','preset8'=>'Violett','preset9'=>'Grau','preset10'=>'Dunkelrot','preset11'=>'Dunkelorange','preset12'=>'Dunkelbraun','preset13'=>'Dunkelgelb','preset14'=>'Dunkelgrün','preset15'=>'Dunkeltürkis','preset16'=>'Dunkeloliv','preset17'=>'Dunkelblau','preset18'=>'Dunkelviolett','preset19'=>'Dunkelgrau','preset20'=>'Schwarz','preset21'=>'Hellrot','preset22'=>'Hellorange','preset23'=>'Hellgrün','preset24'=>'Hellblau'
    ];
    foreach($categoryRows as $categoryKey=>$categoryRow){
        $categoryName=offer_setting_value('lead_calendar_category_'.$categoryKey.'_name',$categoryRow[1]);
        $categoryColor=offer_setting_value('lead_calendar_category_'.$categoryKey.'_color',$categoryRow[2]);
        echo '<div class="uk-width-1-2@m"><div class="w-soft uk-padding-small"><strong>'.e($categoryRow[0]).'</strong><div class="uk-grid-small uk-margin-small-top" uk-grid><div class="uk-width-2-3@s"><label>Kategoriename</label><input class="uk-input" name="lead_calendar_category_'.e($categoryKey).'_name" value="'.e($categoryName).'"></div><div class="uk-width-1-3@s"><label>Farbe</label><select class="uk-select" name="lead_calendar_category_'.e($categoryKey).'_color">';
        foreach($categoryColorLabels as $preset=>$label){echo '<option value="'.e($preset).'"'.selected($categoryColor,$preset).'>'.e($label).'</option>';}
        echo '</select></div></div></div></div>';
    }
    echo '<div class="uk-width-1-1"><hr><h4>Rücksynchronisierung aus Outlook</h4></div>';
    echo '<div class="uk-width-1-2@m"><label><input class="uk-checkbox" type="checkbox" name="lead_calendar_reverse_sync_enabled"'.checked(offer_setting_value('lead_calendar_reverse_sync_enabled','1')==='1').'> Änderungen an Datum und Uhrzeit aus Outlook übernehmen</label><div class="w-small w-muted">Gelöschte Outlook-Termine löschen den Lead nicht, sondern werden als Hinweis markiert.</div></div>';
    echo '<div class="uk-width-1-2@m"><label><input class="uk-checkbox" type="checkbox" name="lead_calendar_reverse_sync_title"'.checked(offer_setting_value('lead_calendar_reverse_sync_title','0')==='1').'> Outlook-Betreff auch als Leadtitel übernehmen</label><div class="w-small w-muted">Standardmäßig werden ausschließlich Beginn und Ende rücksynchronisiert.</div></div>';
    echo '<div class="uk-width-1-1"><hr><h4>Automatischer Abgleich</h4></div>';
    echo '<div class="uk-width-1-2@m"><label><input class="uk-checkbox" type="checkbox" name="lead_calendar_auto_sync_enabled"'.checked(offer_setting_value('lead_calendar_auto_sync_enabled','1')==='1').'> Automatische Synchronisierung aktiv</label><div class="w-small w-muted">Webhooks verarbeiten Änderungen sofort; Delta-Abgleich dient als Sicherheitsnetz.</div></div>';
    echo '<div class="uk-width-1-4@m"><label>Delta-Intervall (Min.)</label><input class="uk-input" type="number" min="5" max="1440" name="lead_calendar_delta_interval_minutes" value="'.e(offer_setting_value('lead_calendar_delta_interval_minutes','10')).'"></div>';
    echo '<div class="uk-width-1-4@m"><label>Konfliktfenster (Min.)</label><input class="uk-input" type="number" min="0" max="1440" name="lead_calendar_conflict_minutes" value="'.e(offer_setting_value('lead_calendar_conflict_minutes','5')).'"></div>';
    $leadCronKey=trim((string)offer_setting_value('lead_calendar_cron_key',''));
    if($leadCronKey===''){
        $leadCronKey=bin2hex(random_bytes(16));
        // Den beim ersten Öffnen angezeigten Schlüssel sofort dauerhaft speichern.
        // Sonst zeigt die Oberfläche einen gültig aussehenden, aber vom Cron-Endpunkt nicht akzeptierten Schlüssel.
        wenzel_offer_setting_save('lead_calendar_cron_key',$leadCronKey,'text','Outlook Kalender Cron-Schlüssel','Schützt den automatischen Delta- und Subscription-Abgleich.');
    }
    echo '<div class="uk-width-1-1"><label>Cron-Schlüssel</label><input class="uk-input" name="lead_calendar_cron_key" value="'.e($leadCronKey).'"><div class="w-small w-muted">Kalender alle 5 Minuten: <code>/cron/lead-calendar-sync?key='.e($leadCronKey).'</code><br>Adressbuch-Queue jede Minute: <code>/cron/customer-contact-address-book-sync?key='.e($leadCronKey).'</code></div></div>';
    echo '<div class="uk-width-1-1"><div class="w-soft uk-padding-small"><strong>Webhook-URL</strong><div><code>'.e(wenzel_lead_calendar_webhook_url()).'</code></div><div class="w-small w-muted">Subscriptions werden automatisch angelegt und vor Ablauf erneuert. Täglicher Vollabgleich erfolgt automatisch über denselben Cron-Endpunkt.</div></div></div>';

    echo '<div class="uk-width-2-3@m"><div class="w-soft uk-padding-small"><strong>Datumslogik</strong><div class="w-small w-muted">Beginn des Leads → Wiedervorlage → Erstellungszeitpunkt. Ende des Leads oder definierte Standarddauer.</div></div></div>';
    echo '</div></div>';
    echo '<div class="w-form-section"><h3 class="w-section-title">Login-Konfiguration</h3><div class="uk-grid-small" uk-grid>';
    echo '<div class="uk-width-1-1"><label><input class="uk-checkbox" type="checkbox" name="auth_m365_enabled"'.checked(offer_setting_value('auth_m365_enabled','0')==='1').'> Microsoft 365 Login aktivieren</label></div>';
    echo '<div class="uk-width-1-3@m"><label>Client ID</label><input class="uk-input" name="auth_m365_client_id" value="'.e(offer_setting_value('auth_m365_client_id','')).'"></div>';
    echo '<div class="uk-width-1-3@m"><label>Client Secret Value</label><input class="uk-input" type="password" name="auth_m365_client_secret" value="" autocomplete="new-password" placeholder="Leer lassen = bestehendes Secret behalten"><div class="w-small w-muted">Nicht die Secret-ID eintragen.</div></div>';
    echo '<div class="uk-width-1-3@m"><label>Tenant ID</label><input class="uk-input" name="auth_m365_tenant_id" value="'.e(offer_setting_value('auth_m365_tenant_id','common')).'"></div>';
    echo '<div class="uk-width-1-1"><label>Erlaubte Domains</label><input class="uk-input" name="auth_m365_allowed_domains" value="'.e(offer_setting_value('auth_m365_allowed_domains','')).'" placeholder="z. B. wenzel-logistics.com"><div class="w-small w-muted">Leer = keine Domain-Einschränkung. Login ist trotzdem nur für aktive Benutzer im System möglich.</div></div>';
    echo '</div></div><div class="uk-margin-top"><button class="uk-button w-primary"><span uk-icon="check"></span> Microsoft- und Kalendereinstellungen speichern</button><a class="uk-button uk-button-default" href="/admin/settings/offers">Zurück zu Einstellungen</a>'.(current_user_is_sysadmin()?'<a class="uk-button uk-button-default" href="/admin/system">Systemstatus</a>':'').'</div></form>';
    page_end();
