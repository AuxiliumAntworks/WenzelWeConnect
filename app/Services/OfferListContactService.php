<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;

final class OfferListContactService
{
    /** @param array<int,array<string,mixed>> $offers
     *  @return array<int,array<string,mixed>>
     */
    public function enrich(PDO $pdo, array $offers): array
    {
        $offerIds = array_values(array_unique(array_filter(array_map(
            static fn(array $offer): int => (int)($offer['id'] ?? 0),
            $offers
        ), static fn(int $id): bool => $id > 0)));
        if (!$offerIds) { return $offers; }

        $contactsByOffer = [];
        foreach ($offerIds as $offerId) {
            $contactsByOffer[$offerId] = ['sales'=>[], 'dispatcher'=>[]];
        }

        if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_contact_assignments') && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contacts')) {
            try {
                $placeholders = implode(',', array_fill(0, count($offerIds), '?'));
                $stmt = $pdo->prepare('SELECT oca.offer_id,oca.assignment_role,wc.id,wc.name,'.PersonNameQueryService::columns($pdo,'wenzel_contacts','wc').'
                    FROM offer_contact_assignments oca
                    JOIN wenzel_contacts wc ON wc.id=oca.contact_id
                    WHERE oca.offer_id IN ('.$placeholders.')
                      AND oca.assignment_role IN ("sales","dispatcher")
                      AND wc.is_active=1
                    ORDER BY oca.offer_id,oca.assignment_role,wc.sort_order,wc.name,wc.id');
                $stmt->execute($offerIds);
                foreach ($stmt->fetchAll() ?: [] as $contact) {
                    $offerId = (int)($contact['offer_id'] ?? 0);
                    $role = (string)($contact['assignment_role'] ?? '');
                    $contactId = (int)($contact['id'] ?? 0);
                    $name = PersonNameService::listLabel($contact);
                    if ($offerId > 0 && $contactId > 0 && $name !== '' && isset($contactsByOffer[$offerId][$role])) {
                        $contactsByOffer[$offerId][$role][$contactId] = $name;
                    }
                }
            } catch (Throwable $e) {
                error_log('Offer list contacts could not be loaded: '.$e->getMessage());
            }
        }

        $spotUserIds = [];
        foreach ($offers as $offer) {
            $offerId = (int)($offer['id'] ?? 0);
            $spotUserId = (int)($offer['spot_dispatcher_user_id'] ?? 0);
            if ($spotUserId > 0 && empty($contactsByOffer[$offerId]['dispatcher'])) {
                $spotUserIds[$spotUserId] = true;
            }
        }
        $spotUsers = [];
        if ($spotUserIds && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'users')) {
            try {
                $ids = array_map('intval', array_keys($spotUserIds));
                $placeholders = implode(',', array_fill(0, count($ids), '?'));
                $stmt = $pdo->prepare('SELECT id,name,email,'.PersonNameQueryService::columns($pdo,'users').' FROM users WHERE id IN ('.$placeholders.')');
                $stmt->execute($ids);
                foreach ($stmt->fetchAll() ?: [] as $user) {
                    $userId = (int)($user['id'] ?? 0);
                    $name = PersonNameService::listLabel($user);
                    if ($userId > 0 && $name !== '') { $spotUsers[$userId] = $name; }
                }
            } catch (Throwable $e) {
                error_log('Offer list daily-price dispatchers could not be loaded: '.$e->getMessage());
            }
        }

        foreach ($offers as &$offer) {
            $offerId = (int)($offer['id'] ?? 0);
            $sales = array_values($contactsByOffer[$offerId]['sales'] ?? []);
            $dispatchers = array_values($contactsByOffer[$offerId]['dispatcher'] ?? []);
            if (!$dispatchers) {
                $spotUserId = (int)($offer['spot_dispatcher_user_id'] ?? 0);
                if ($spotUserId > 0 && isset($spotUsers[$spotUserId])) { $dispatchers[] = $spotUsers[$spotUserId]; }
            }
            usort($sales, [PersonNameService::class, 'compareLabels']);
            usort($dispatchers, [PersonNameService::class, 'compareLabels']);
            $offer['sales_contact_names'] = $sales;
            $offer['dispatcher_contact_names'] = $dispatchers;
        }
        unset($offer);

        return $offers;
    }
}
