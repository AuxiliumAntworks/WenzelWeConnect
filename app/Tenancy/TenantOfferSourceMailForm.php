<?php
declare(strict_types=1);
namespace App\Tenancy;

use DomainException;

/** Session/actor/workspace/source binding. Live authorization and CSRF remain mandatory. */
final class TenantOfferSourceMailForm
{
    public static function sign(array $context, array $source, string $message, string $folder, string $secret): array
    {
        if (strlen($secret) < 32 || ($source['identity']['actor'] ?? 0) !== $context['actor']
            || ($source['identity']['tenant'] ?? 0) !== $context['tenant'] || empty($context['workspace'])) {
            throw new DomainException('Ungültiger Originalmail-Formularbezug.');
        }
        return PermissionFormContext::sign(['type'=>'offer_source_mail', 'actor'=>$context['actor'],
            'tenant'=>$context['tenant'], 'offer'=>$source['identity']['offer'], 'workspace'=>$context['workspace'],
            'source'=>TenantOfferSourceMailImport::fingerprint($source, $message),
            'connection'=>$source['identity']['connection'], 'mailbox'=>$source['identity']['mailbox'],
            'message'=>hash('sha256', $message), 'folder'=>hash('sha256', $folder), 'request'=>bin2hex(random_bytes(16))], $secret);
    }

    public static function verify(int $actor, array $input, string $secret): array
    {
        if (strlen($secret) < 32) throw new DomainException('Originalmail-Formular ist abgelaufen.');
        foreach (['context','signature','offer_id','connection_id','mailbox_id','mail_message_id','folder_id'] as $key) {
            if (!is_string($input[$key] ?? null)) throw new DomainException('Ungültiges Originalmail-Formular.');
        }
        $form = PermissionFormContext::verify($input['context'], $input['signature'], $secret, $actor);
        if (($form['type'] ?? null) !== 'offer_source_mail' || !is_int($form['tenant'] ?? null) || $form['tenant'] < 1
            || !is_string($form['workspace'] ?? null) || $form['workspace'] === '') throw new DomainException('Ungültiger Originalmail-Bezug.');
        foreach (['offer'=>'offer_id','connection'=>'connection_id','mailbox'=>'mailbox_id'] as $key=>$field) {
            if (!is_int($form[$key] ?? null) || $form[$key] < 1 || $input[$field] !== (string)$form[$key]) {
                throw new DomainException('Originalmail-Auswahl wurde geändert.');
            }
        }
        if (($form['message'] ?? null) !== hash('sha256', $input['mail_message_id'])
            || ($form['folder'] ?? null) !== hash('sha256', $input['folder_id'])
            || !is_string($form['source'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $form['source'])
            || !is_string($form['request'] ?? null) || !preg_match('/^[a-f0-9]{32}$/D', $form['request'])) {
            throw new DomainException('Originalmail-Auswahl wurde geändert.');
        }
        return $form;
    }
}
