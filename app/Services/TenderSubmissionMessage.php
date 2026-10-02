<?php
declare(strict_types=1);

namespace App\Services;

/** Resolves submission templates; links are provided by the send transaction. */
final class TenderSubmissionMessage
{
    public static function values(array $tender, array $customer, array $contact, array $user, array $documents, array $download = []): array
    {
        $deadline = strtotime((string)($tender['submission_deadline'] ?? ''));
        $name = trim((string)($contact['first_name'] ?? '').' '.(string)($contact['last_name'] ?? ''));
        $salutation = CustomerContactNameService::formalSalutation($contact);
        $values = [
            'tender.id'=>(string)($tender['id'] ?? ''),
            'tender.title'=>(string)($tender['title'] ?? ''),
            'tender.name'=>(string)($tender['title'] ?? ''),
            'tender.deadline'=>$deadline === false ? '' : date('d.m.Y H:i', $deadline),
            'customer.name'=>(string)($customer['name'] ?? ''),
            'customer.number'=>(string)($customer['main_customer_number'] ?? ''),
            'customer.email'=>(string)($contact['email'] ?? ''),
            'customer.contact_name'=>$name,
            'customer.salutation'=>$salutation,
            'customer.salutation_formal'=>$salutation,
            'contact.salutation_formal'=>$salutation,
            'contact.name'=>$name,
            'documents.count'=>(string)count($documents),
            'documents.list'=>implode("\n", array_map(static fn(array $document): string => '- '.(string)$document['original_name'], $documents)),
            'download.url'=>(string)($download['url'] ?? ''),
            'download.expires_at'=>(string)($download['expires_at'] ?? ''),
            'user.name'=>(string)($user['name'] ?? ''),
            'user.email'=>(string)($user['email'] ?? ''),
            'user.signature'=>OfferSignatureService::userPlain($user),
        ];
        foreach (['salutation','title','first_name','last_name','email'] as $field) {
            $values['contact.'.$field] = (string)($contact[$field] ?? '');
        }
        $map = [];
        foreach ($values as $key=>$value) {
            $map['{'.$key.'}'] = $value;
            $map['{{'.$key.'}}'] = $value;
        }
        return $map;
    }

    public static function needsDownload(string $subject, string $body): bool
    {
        if (\editorjs_is_json($body)) $body = json_encode(json_decode($body,true,512,JSON_THROW_ON_ERROR),JSON_THROW_ON_ERROR);
        return (bool)preg_match('/\{\{?download\.(?:url|expires_at)\}\}?/', $subject.' '.$body);
    }

    public static function render(string $subject, string $body, array $values): array
    {
        if(preg_match('/\{\{?download\.url\}\}?/',$subject))throw new \InvalidArgumentException('Der Kundenlink gehört in den Nachrichtentext, nicht in den Betreff.');
        $subject = strtr($subject, $values);
        if ($subject === '' || mb_strlen($subject) > 255 || preg_match('/[\x00-\x1f\x7f]/u', $subject)) {
            throw new \InvalidArgumentException('Betreff nach Variablenauflösung ungültig.');
        }
        $rich = \editorjs_is_json($body);
        $body = MailEditorService::applyMap($body, $values);
        // The shared renderer sanitizes editor markup; legacy text stays plain text.
        if ($rich) {
            $body = \editorjs_html($body, ['unordered_list_icon_src'=>'']);
            $body = \App\Views\SystemMailRenderer::withLinkButton($body, (string)($values['{download.url}'] ?? ''), 'Ergebnisdokumente öffnen', SystemMailTemplateService::primary());
        }
        return ['subject'=>$subject, 'body'=>$body, 'html'=>$rich];
    }
}
