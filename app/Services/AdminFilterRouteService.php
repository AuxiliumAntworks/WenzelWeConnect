<?php
declare(strict_types=1);
namespace App\Services;

final class AdminFilterRouteService
{
    public static function routes(): array
{
    $common = ['q','search','status','type','scope','page','per_page','sort','direction','initial','month','year','from','to'];
    $routes = [
        '/system/customers' => ['q','status','initial','sort','direction','revenue_only','page','per_page','tag_ids','tag_id','sales_contact_id','created_since','zip','city','country_code','region_id'],
        '/system/customer-contacts' => ['q','status','customer_id','page','per_page','sort','direction'],
        '/system/customer-addresses' => ['q','type','customer_id','page','per_page','sort','direction'],
        '/system/leads' => ['q','type','status','completion','responsible_user_id','scope','customer_id','offer_id','page','per_page'],
        '/system/leads/calendar' => ['month','type','status','responsible_user_id','scope'],
        '/system/leads/mail-inbox' => ['connection_id','mailbox_id','folder_id','q','has_attachments','page'],
        '/system/leads/outlook-inbox' => ['connection_id','mailbox_id','folder_id','q','has_attachments','status','page'],
        '/system/offers' => ['q','status','scope','offer_company_id','processor_id','sales_id','dispatcher_id','page','per_page','sort','direction'],
        '/system/offers/cooperations' => ['q','customer_id','page','per_page'],
        '/system/offers/trash' => ['q','status','page','per_page','sort','direction'],
        '/system/offers/price-requests' => ['q','status','type','scope','customer_id','offer_id','page','per_page'],
        '/system/tenders' => ['q','status','signal','category_code','priority','owner_user_id','customer_id','page','per_page','sort','direction'],
        '/system/users' => ['q','status','role','page','per_page','sort','direction'],
        '/system/roles' => ['q','status','page','per_page'],
        '/system/revenue' => ['period','from','to','source','customer_id','group_customer_id'],
        '/system/revenue/overview' => ['period','from','to','source','customer_id','group_customer_id'],
        '/system/revenue/bookings' => ['period','from','to','source','customer_id','group_customer_id','external_address_id','team','dispatcher','q','unmatched','warnings','import_file_id','page','per_page'],
        '/system/revenue/mappings' => ['source','q','page','per_page'],
        '/system/revenue/customer-mappings' => ['customer_id','source','q','page','per_page'],
        '/system/offers/blocks' => ['q','status','group_code','category_id','block_type','page','per_page'],
        '/system/settings/blocks' => ['q','status','group_code','category_id','block_type','page','per_page'],
        '/system/offers/block-templates' => ['q','status','freight_type','page','per_page'],
        '/system/settings/block-templates' => ['q','status','freight_type','page','per_page'],
        '/system/offers/services' => ['q','status','type','country','page','per_page'],
        '/system/settings/services' => ['q','status','type','country','page','per_page'],
        '/system/settings/service-categories' => ['edit','error','saved'],
        '/system/settings/freight-costs' => ['country','q','status','page','per_page'],
        '/system/offers/tariff-countries' => ['country','q','status','page','per_page'],
        '/system/settings/tariff-countries' => ['country','q','status','page','per_page'],
        '/system/offers/tariff-matrix' => ['tariff_set_id','set_id','country','zone_model_id','q','page','per_page'],
        '/system/settings/tariff-matrix' => ['tariff_set_id','set_id','country','zone_model_id','q','page','per_page'],
        '/system/offers/matrix-admin' => ['tariff_set_id','set_id','country','zone_model_id','q','page','per_page'],
        '/system/settings/matrix-admin' => ['tariff_set_id','set_id','country','zone_model_id','q','page','per_page'],
        '/system/settings/zone-models' => ['country','q','status','page','per_page'],
        '/system/settings/contacts' => ['q','status','department','role','page','per_page'],
        '/system/offers/contacts' => ['q','status','department','role','page','per_page'],
        '/system/settings/logging' => ['q','action','entity','date_from','date_to','before_id','per_page'],
    ];

    foreach ($routes as $route => $params) {
        $routes[$route] = array_values(array_unique(array_merge($common, $params)));
    }
    return $routes;
}
}
