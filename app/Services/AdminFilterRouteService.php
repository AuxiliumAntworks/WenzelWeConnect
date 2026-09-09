<?php
declare(strict_types=1);
namespace App\Services;

final class AdminFilterRouteService
{
    public static function routes(): array
{
    $common = ['q','search','status','type','scope','page','per_page','sort','direction','initial','month','year','from','to'];
    $routes = [
        '/admin/customers' => ['q','status','initial','sort','direction','revenue_only','page','per_page','tag_ids','tag_id','sales_contact_id','created_since'],
        '/admin/customer-contacts' => ['q','status','customer_id','page','per_page','sort','direction'],
        '/admin/customer-addresses' => ['q','type','customer_id','page','per_page','sort','direction'],
        '/admin/leads' => ['q','type','status','completion','responsible_user_id','scope','customer_id','offer_id','page','per_page'],
        '/admin/leads/calendar' => ['month','type','status','responsible_user_id','scope'],
        '/admin/leads/mail-inbox' => ['connection_id','mailbox_id','folder_id','q','has_attachments','page'],
        '/admin/leads/outlook-inbox' => ['connection_id','mailbox_id','folder_id','q','has_attachments','status','page'],
        '/admin/offers' => ['q','status','scope','offer_company_id','page','per_page','sort','direction'],
        '/admin/offers/cooperations' => ['q','customer_id','page','per_page'],
        '/admin/offers/trash' => ['q','status','page','per_page','sort','direction'],
        '/admin/offers/price-requests' => ['q','status','type','scope','customer_id','offer_id','page','per_page'],
        '/admin/tenders' => ['q','status','priority','owner_user_id','customer_id','page','per_page','sort','direction'],
        '/admin/users' => ['q','status','role','page','per_page','sort','direction'],
        '/admin/roles' => ['q','status','page','per_page'],
        '/admin/revenue' => ['period','from','to','source','customer_id','group_customer_id'],
        '/admin/revenue/overview' => ['period','from','to','source','customer_id','group_customer_id'],
        '/admin/revenue/bookings' => ['period','from','to','source','customer_id','group_customer_id','external_address_id','team','dispatcher','q','unmatched','warnings','import_file_id','page','per_page'],
        '/admin/revenue/mappings' => ['source','q','page','per_page'],
        '/admin/revenue/customer-mappings' => ['customer_id','source','q','page','per_page'],
        '/admin/revenue/imports' => ['status','source','q','page','per_page'],
        '/admin/revenue/profiles' => ['source','status','q','page','per_page'],
        '/admin/offers/blocks' => ['q','status','group_code','category_id','block_type','page','per_page'],
        '/admin/settings/blocks' => ['q','status','group_code','category_id','block_type','page','per_page'],
        '/admin/offers/block-templates' => ['q','status','freight_type','page','per_page'],
        '/admin/settings/block-templates' => ['q','status','freight_type','page','per_page'],
        '/admin/offers/services' => ['q','status','type','country','page','per_page'],
        '/admin/settings/services' => ['q','status','type','country','page','per_page'],
        '/admin/settings/service-categories' => ['edit','error','saved'],
        '/admin/settings/freight-costs' => ['country','q','status','page','per_page'],
        '/admin/offers/tariff-countries' => ['country','q','status','page','per_page'],
        '/admin/settings/tariff-countries' => ['country','q','status','page','per_page'],
        '/admin/offers/tariff-matrix' => ['tariff_set_id','set_id','country','zone_model_id','q','page','per_page'],
        '/admin/settings/tariff-matrix' => ['tariff_set_id','set_id','country','zone_model_id','q','page','per_page'],
        '/admin/offers/matrix-admin' => ['tariff_set_id','set_id','country','zone_model_id','q','page','per_page'],
        '/admin/settings/matrix-admin' => ['tariff_set_id','set_id','country','zone_model_id','q','page','per_page'],
        '/admin/settings/zone-models' => ['country','q','status','page','per_page'],
        '/admin/settings/contacts' => ['q','status','department','role','page','per_page'],
        '/admin/offers/contacts' => ['q','status','department','role','page','per_page'],
        '/admin/settings/logging' => ['q','action','entity','date_from','date_to','before_id','per_page'],
    ];

    foreach ($routes as $route => $params) {
        $routes[$route] = array_values(array_unique(array_merge($common, $params)));
    }
    return $routes;
}
}
