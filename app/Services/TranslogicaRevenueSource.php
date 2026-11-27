<?php

declare(strict_types=1);

namespace App\Services;

use PDO;

/**
 * Liest die Rohdaten des Translogica-Umsatzimports (TL_WEU) nur lesend.
 *
 * Konzept _docs/translogica-umsatz-konzept.md (Nutzerfreigabe 20.11.2026): Aufträge mit erstem Ladedatum ab
 * 01.01.2022, je Auftrag Sendungen, Touren, Preiskategorien (Verkaufsseite über Sales) und Belege
 * (Sales → PricePositionDocumentPosition → DocumentPosition → Document, ohne Entwürfe).
 * Beträge werden unverändert geliefert; Vorzeichen und Kennzahlen setzt TranslogicaRevenueRules.
 */
class TranslogicaRevenueSource
{
    public const SINCE = '2022-01-01';
    private const GUID = '/^[0-9A-F]{8}-[0-9A-F]{4}-[0-9A-F]{4}-[0-9A-F]{4}-[0-9A-F]{12}$/';

    public function __construct(private readonly PDO $tl) {}

    /**
     * Nächste Seite der Aufträge im Umfang (nach Auftragsnummer), für Erstbefüllung und Vollabgleich.
     * @return array<string,string> Auftragsnummer => OrderID, aufsteigend
     */
    public function orderPage(string $afterOrderNo, int $limit): array
    {
        $stmt = $this->tl->prepare('SELECT TOP ('.max(1, min(5000, $limit)).') UPPER(CAST(o.OrderID AS varchar(36))) AS order_id, o.OrderNo AS order_no
            FROM dbo.[Order] o WHERE o.FirstLoadingDateTime >= \''.self::SINCE.'\' AND o.OrderNo > ? ORDER BY o.OrderNo');
        $stmt->execute([$afterOrderNo]);
        $ids = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $ids[(string)$row['order_no']] = (string)$row['order_id'];
        }
        return $ids;
    }

    /**
     * Aufträge im Umfang, die seit $since an Auftrag, Sendung, Tour, Preisposition oder Beleg geändert wurden.
     * @return list<string> OrderIDs
     */
    public function changedOrderIds(string $since): array
    {
        $stmt = $this->tl->prepare("WITH ch AS (
                SELECT o.OrderID FROM dbo.[Order] o WHERE o.UpdateDateTime >= ? OR o.InsertDateTime >= ?
                UNION SELECT s.OrderID FROM dbo.Sending s WHERE s.UpdateDateTime >= ?
                UNION SELECT s.OrderID FROM dbo.Sending s JOIN dbo.Tour t ON t.TourID = s.TourID WHERE t.UpdateDateTime >= ?
                UNION SELECT sa.OrderID FROM dbo.Sales sa JOIN dbo.PricePosition pp ON pp.PricePositionID = sa.SalesID WHERE pp.UpdateDateTime >= ?
                UNION SELECT sa.OrderID FROM dbo.Document d
                    JOIN dbo.DocumentPosition dp ON dp.DocumentID = d.DocumentID
                    JOIN dbo.PricePositionDocumentPosition x ON x.DocumentPositionID = dp.DocumentPositionID
                    JOIN dbo.Sales sa ON sa.SalesID = x.PricePositionID
                    WHERE d.UpdateDateTime >= ? OR d.InsertDateTime >= ?
            )
            SELECT DISTINCT UPPER(CAST(o.OrderID AS varchar(36))) AS order_id
            FROM ch JOIN dbo.[Order] o ON o.OrderID = ch.OrderID
            WHERE o.FirstLoadingDateTime >= '".self::SINCE."'");
        $stmt->execute(array_fill(0, 7, $since));
        return array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * Aufträge im Umfang mit einem der angegebenen Auftraggeber (TL-AddressIDs), für „Umsätze einlesen“ je Unternehmen.
     * @param list<string> $addressIds
     * @return list<string> OrderIDs
     */
    public function orderIdsForCustomers(array $addressIds): array
    {
        $in = self::inList($addressIds);
        if ($in === '') {
            return [];
        }
        return array_map('strval', $this->tl->query("SELECT UPPER(CAST(o.OrderID AS varchar(36))) AS order_id FROM dbo.[Order] o
            WHERE o.CustomerAddressID IN ($in) AND o.FirstLoadingDateTime >= '".self::SINCE."' ORDER BY o.OrderNo")->fetchAll(PDO::FETCH_COLUMN));
    }

    /** Aktuelle Serverzeit von Translogica (Wasserstand für den nächsten Änderungsabgleich). */
    public function now(): string
    {
        return (string)$this->tl->query('SELECT CONVERT(varchar(19), GETDATE(), 120)')->fetchColumn();
    }

    /**
     * Vollständige Rohdaten zu den angegebenen Aufträgen.
     * @param list<string> $orderIds
     * @return array{orders:list<array<string,mixed>>,sendings:list<array<string,mixed>>,tours:list<array<string,mixed>>,prices:list<array<string,mixed>>,documents:list<array<string,mixed>>}
     */
    public function load(array $orderIds): array
    {
        $in = self::inList($orderIds);
        if ($in === '') {
            return ['orders' => [], 'sendings' => [], 'tours' => [], 'prices' => [], 'documents' => []];
        }
        $orders = $this->tl->query("SELECT UPPER(CAST(o.OrderID AS varchar(36))) AS order_id, o.OrderNo AS order_no,
                UPPER(CAST(o.CfgCompanyID AS varchar(36))) AS cfg_company_id,
                UPPER(CAST(o.CustomerAddressID AS varchar(36))) AS customer_address_id, LTRIM(RTRIM(cca.CustomerNo)) AS customer_no, a.Name1 AS customer_name,
                UPPER(CAST(o.BillingToAddressID AS varchar(36))) AS billing_address_id, LTRIM(RTRIM(bca.CustomerNo)) AS billing_customer_no,
                CONVERT(varchar(19), o.OrderDate, 120) AS order_date, CONVERT(varchar(19), o.FirstLoadingDateTime, 120) AS first_loading_at,
                CAST(o.IsCanceled AS int) AS is_canceled, CAST(o.IsCleared AS int) AS is_cleared, o.PriceOrderTotalEUR AS order_value_eur,
                tm.Title AS team, LTRIM(RTRIM(ISNULL(u.FirstName, '') + ' ' + ISNULL(u.LastName, ''))) AS dispatcher,
                CONVERT(varchar(19), o.UpdateDateTime, 120) AS tl_updated_at
            FROM dbo.[Order] o
            LEFT JOIN dbo.CfgCompanyAddress cca ON cca.AddressID = o.CustomerAddressID AND cca.CfgCompanyID = o.CfgCompanyID
            LEFT JOIN dbo.Address a ON a.AddressID = o.CustomerAddressID
            LEFT JOIN dbo.CfgCompanyAddress bca ON bca.AddressID = o.BillingToAddressID AND bca.CfgCompanyID = o.CfgCompanyID
            LEFT JOIN dbo.CfgTeam tm ON tm.CfgTeamID = o.CfgTeamID
            LEFT JOIN dbo.CfgUser u ON u.CfgUserID = o.DispatcherCfgUserID
            WHERE o.OrderID IN ($in)")->fetchAll(PDO::FETCH_ASSOC);
        $sendings = $this->tl->query("SELECT UPPER(CAST(s.SendingID AS varchar(36))) AS sending_id, UPPER(CAST(s.OrderID AS varchar(36))) AS order_id,
                s.SendingType AS sending_type, UPPER(CAST(s.ParentSendingID AS varchar(36))) AS parent_sending_id, UPPER(CAST(s.TourID AS varchar(36))) AS tour_id,
                ISNULL(s.CostTotalEUR, 0) AS cost_eur, ISNULL(s.PriceEUR, 0) AS price_eur,
                ISNULL(s.KmBillingWithToll, 0) AS km_toll, ISNULL(s.KmBillingWithoutToll, 0) AS km_free,
                ISNULL(s.Weight, 0) AS weight_kg, ISNULL(s.Quantity, 0) AS quantity, un.Title AS unit, ISNULL(s.LoadingMeter, 0) AS loading_meter,
                lc.ISOCode AS loading_country, lp.ZIP AS loading_zip, lp.Title AS loading_city,
                uc.ISOCode AS unloading_country, up.ZIP AS unloading_zip, up.Title AS unloading_city,
                s.SequenceNoOrder AS seq_order, s.SequenceNoLoading AS seq_loading, s.SequenceNoUnloading AS seq_unloading
            FROM dbo.Sending s
            LEFT JOIN dbo.Unit un ON un.UnitID = s.UnitID
            LEFT JOIN dbo.Place lp ON lp.PlaceID = s.LoadingPlaceID LEFT JOIN dbo.Country lc ON lc.CountryID = lp.CountryID
            LEFT JOIN dbo.Place up ON up.PlaceID = s.UnloadingPlaceID LEFT JOIN dbo.Country uc ON uc.CountryID = up.CountryID
            WHERE s.OrderID IN ($in)")->fetchAll(PDO::FETCH_ASSOC);
        $tours = $this->tl->query("SELECT UPPER(CAST(t.TourID AS varchar(36))) AS tour_id, t.TourNo AS tour_no, UPPER(CAST(t.CfgCompanyID AS varchar(36))) AS cfg_company_id,
                ISNULL(t.KmFull, 0) AS km_full, ISNULL(t.KmEmpty, 0) AS km_empty, ISNULL(t.KmTotal, 0) AS km_total,
                (SELECT COUNT(*) FROM dbo.Sending x WHERE x.TourID = t.TourID) AS sending_count,
                (SELECT ISNULL(SUM(ISNULL(x.KmBillingWithToll, 0) + ISNULL(x.KmBillingWithoutToll, 0)), 0) FROM dbo.Sending x WHERE x.TourID = t.TourID) AS sending_km
            FROM dbo.Tour t
            WHERE t.TourID IN (SELECT s.TourID FROM dbo.Sending s WHERE s.OrderID IN ($in) AND s.TourID IS NOT NULL)")->fetchAll(PDO::FETCH_ASSOC);
        $prices = $this->tl->query("SELECT UPPER(CAST(sa.OrderID AS varchar(36))) AS order_id,
                UPPER(CAST(ISNULL(pp.CategoryID, '00000000-0000-0000-0000-000000000000') AS varchar(36))) AS category_id, MAX(c.Title) AS category_title,
                SUM(ISNULL(pp.PricePositionTotalEUR, 0)) AS amount_eur, COUNT(*) AS position_count
            FROM dbo.Sales sa
            JOIN dbo.PricePosition pp ON pp.PricePositionID = sa.SalesID
            LEFT JOIN dbo.Category c ON c.CategoryID = pp.CategoryID
            WHERE sa.OrderID IN ($in) AND pp.IsCanceled = 0
            GROUP BY sa.OrderID, ISNULL(pp.CategoryID, '00000000-0000-0000-0000-000000000000')")->fetchAll(PDO::FETCH_ASSOC);
        $documents = $this->tl->query("SELECT UPPER(CAST(sa.OrderID AS varchar(36))) AS order_id, UPPER(CAST(d.DocumentID AS varchar(36))) AS document_id,
                d.DocumentNo AS document_no, d.CfgDocumentTypeID AS document_type, CONVERT(varchar(10), d.DocumentDate, 23) AS document_date,
                SUM(ISNULL(pp.PricePositionTotalEUR, 0)) AS amount_eur
            FROM dbo.Sales sa
            JOIN dbo.PricePosition pp ON pp.PricePositionID = sa.SalesID
            JOIN dbo.PricePositionDocumentPosition x ON x.PricePositionID = pp.PricePositionID
            JOIN dbo.DocumentPosition dp ON dp.DocumentPositionID = x.DocumentPositionID
            JOIN dbo.Document d ON d.DocumentID = dp.DocumentID
            WHERE sa.OrderID IN ($in) AND d.IsDraft = 0
            GROUP BY sa.OrderID, d.DocumentID, d.DocumentNo, d.CfgDocumentTypeID, d.DocumentDate")->fetchAll(PDO::FETCH_ASSOC);
        return ['orders' => $orders, 'sendings' => $sendings, 'tours' => $tours, 'prices' => $prices, 'documents' => $documents];
    }

    /** @param list<string> $ids */
    private static function inList(array $ids): string
    {
        $clean = [];
        foreach ($ids as $id) {
            $id = strtoupper(trim((string)$id));
            if (preg_match(self::GUID, $id) === 1) {
                $clean[$id] = "'".$id."'";
            }
        }
        return implode(',', $clean);
    }
}
