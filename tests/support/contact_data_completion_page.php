<?php
declare(strict_types=1);
function checked(bool $value): string { return $value ? ' checked' : ''; }
function alert_saved(): void {}
ob_start(); require __DIR__.'/customer_contact_list_page.php'; ob_end_clean();
use App\Services\ContactDataCompletionService as Completion;
$ready=true; $enabled=true; $day=1; $recipientOptions=[]; $selectedRecipients=[]; $runs=[];
$userSubject=Completion::defaultUserSubject(); $superSubject=Completion::defaultSuperadminSubject();
$userBody=Completion::normalizeFirstNameRequirement("Eigener Hinweis.\nAnrede, Vorname, Nachname und E-Mail sind Pflicht.\n{contact.list}");
$superBody=Completion::normalizeFirstNameRequirement("Eigener Bericht.\nFehlender Vorname: {missing.first_name}\nFehlender Nachname: {missing.last_name}\n{contact.list}");
require __DIR__.'/../../app/Views/settings/contact-data-completion.php';
