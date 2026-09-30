<?php
declare(strict_types=1);
function selected(string $value, string $expected): string { return $value === $expected ? ' selected' : ''; }
function checked(bool $value): string { return $value ? ' checked' : ''; }
ob_start();
require __DIR__.'/customer_contact_list_page.php';
ob_end_clean();
$customerId = 15732;
$customer = ['id' => $customerId, 'name' => 'Testunternehmen', 'main_customer_number' => 'TEST15732'];
$contactId = ($argv[1] ?? '') === 'existing' ? 42 : 0;
$contact = array_fill_keys(['salutation', 'title', 'first_name', 'last_name', 'position', 'department', 'email', 'phone', 'mobile', 'birthday', 'note', 'cas_notes'], '');
$contact += ['is_primary' => 0, 'is_offer_contact' => 0, 'is_invoice_contact' => 0, 'is_operations_contact' => 0, 'status' => 'active'];
if ($contactId > 0) {
    $contact['last_name'] = 'Bestandskontakt';
    $contact['note'] = 'Interne Notiz erhalten';
    $contact['is_primary'] = 1;
}
$errors = [];
$saveErrorReference = '';
$addressBook = [];
require __DIR__.'/../../app/Views/customer-contacts/edit.php';
