<?php

declare(strict_types=1);

namespace App\Services;

use PDO;

/**
 * Liest die Translogica-Adressen und -Ansprechpartner für den Adresspool (Systemadressen/Systemansprechpartner), nur lesend.
 *
 * Umfang (Konzept _docs/adresspool-konzept.md, Entscheidungen 6 und 15 vom 21.11.2026):
 * - alle Kundenadressen jener TL-Kundennummern je Firma, unter denen seit 01.01.2022 eine Kundenrechnung
 *   (Belegtyp 1/2/3, kein Entwurf) gebucht wurde (wie der bisherige Abgleich), und
 * - zusätzlich alle Auftraggeber (Order.CustomerAddressID) mit Aufträgen ab 01.01.2022, auch ohne eigene Rechnung,
 *   weil der Umsatz am Auftraggeber hängt.
 */
class TranslogicaPoolSource
{
    public const SINCE = '2022-01-01';

    private const SCOPE = "WITH billed AS (
            SELECT d.CfgCompanyID, d.AddressID, COUNT(*) AS invoices, MAX(d.DocumentDate) AS last_invoice
            FROM dbo.Document d
            WHERE d.CfgDocumentTypeID IN (1,2,3) AND d.IsDraft = 0 AND d.DocumentDate >= '2022-01-01'
            GROUP BY d.CfgCompanyID, d.AddressID
        ), ordered AS (
            SELECT o.CfgCompanyID, o.CustomerAddressID AS AddressID, COUNT(*) AS orders
            FROM dbo.[Order] o
            WHERE o.FirstLoadingDateTime >= '2022-01-01' AND o.CustomerAddressID IS NOT NULL
            GROUP BY o.CfgCompanyID, o.CustomerAddressID
        ), nums AS (
            SELECT DISTINCT cca.CfgCompanyID, cca.CustomerNo
            FROM dbo.CfgCompanyAddress cca
            JOIN billed b ON b.CfgCompanyID = cca.CfgCompanyID AND b.AddressID = cca.AddressID
            WHERE cca.IsCustomer = 1 AND cca.CustomerNo IS NOT NULL AND cca.CustomerNo <> ''
        ), pool AS (
            SELECT cca.CfgCompanyID, cca.AddressID
            FROM dbo.CfgCompanyAddress cca
            JOIN nums n ON n.CfgCompanyID = cca.CfgCompanyID AND n.CustomerNo = cca.CustomerNo
            WHERE cca.IsCustomer = 1
            UNION
            SELECT o.CfgCompanyID, o.AddressID FROM ordered o
        )";

    public function __construct(private readonly PDO $tl) {}

    /** @return list<array<string,mixed>> eine Zeile je TL-Firma und Adresse */
    public function addresses(): array
    {
        $sql = self::SCOPE." SELECT
                UPPER(CAST(p.CfgCompanyID AS varchar(36))) AS cfg_company_id,
                UPPER(CAST(a.AddressID AS varchar(36))) AS address_id,
                LTRIM(RTRIM(cca.CustomerNo)) AS tl_no,
                a.MatchCode AS match_code, a.Name1 AS name1, a.Name2 AS name2, a.Street AS street,
                pl.ZIP AS zip, pl.Title AS city, c.ISOCode AS country,
                a.VATRegNo AS uid, a.AccountAllocationType AS allocation_type, a.IsLockedForFIBUExport AS fibu_locked,
                ISNULL(b.invoices, 0) AS invoices, CONVERT(varchar(10), b.last_invoice, 23) AS last_invoice,
                ISNULL(o.orders, 0) AS orders,
                pc.Title AS pay_title, pc.NetDays AS pay_net_days, pc.NetMonths AS pay_net_months,
                pc.IsEndOfMonth AS pay_end_of_month, pc.DaysAddedToEndOfMonth AS pay_days_after_month,
                pc.Discount1Days AS pay_d1_days, pc.Discount1Rate AS pay_d1_rate,
                pc.Discount2Days AS pay_d2_days, pc.Discount2Rate AS pay_d2_rate,
                pc.IsPayingImmediately AS pay_immediately
            FROM pool p
            JOIN dbo.Address a ON a.AddressID = p.AddressID
            LEFT JOIN dbo.CfgCompanyAddress cca ON cca.CfgCompanyID = p.CfgCompanyID AND cca.AddressID = p.AddressID
            LEFT JOIN dbo.Place pl ON pl.PlaceID = a.PlaceID
            LEFT JOIN dbo.Country c ON c.CountryID = pl.CountryID
            LEFT JOIN billed b ON b.CfgCompanyID = p.CfgCompanyID AND b.AddressID = p.AddressID
            LEFT JOIN ordered o ON o.CfgCompanyID = p.CfgCompanyID AND o.AddressID = p.AddressID
            LEFT JOIN dbo.PayingCondition pc ON pc.PayingConditionID = cca.CustomerPayingConditionID";
        return $this->tl->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return list<array<string,mixed>> aktive Ansprechpartner aller Adressen im Umfang (firmenübergreifend) */
    public function contacts(): array
    {
        $sql = self::SCOPE." SELECT
                UPPER(CAST(ac.AddressContactID AS varchar(36))) AS contact_id,
                UPPER(CAST(ac.AddressID AS varchar(36))) AS address_id,
                ac.FirstName AS first_name, ac.LastName AS last_name, ac.EMail AS email,
                ac.Phone AS phone, ac.PhoneMobile AS mobile, ac.PhonePrivate AS phone_private, ac.ResponsibleFor AS responsible_for,
                sal.Title AS salutation, at.AcademicTitle AS title, lang.CultureName AS language_culture,
                ac.IsMainContact AS is_primary, ac.IsDefaultForFIBU AS is_invoice_contact, ac.IsDefaultForDunning AS is_dunning_contact,
                ac.IsForCMRRequest AS is_cmr_contact, ac.IsDefaultForPaymentAdvice AS is_payment_advice_contact
            FROM dbo.AddressContact ac
            LEFT JOIN dbo.Salutation sal ON sal.SalutationID = ac.SalutationID
            LEFT JOIN dbo.AcademicTitle at ON at.AcademicTitleID = ac.AcademicTitleID
            LEFT JOIN dbo.CfgLanguage lang ON lang.CfgLanguageID = ac.DefaultCfgLanguageID
            WHERE ac.IsActive = 1 AND ac.AddressID IN (SELECT DISTINCT AddressID FROM pool)";
        return $this->tl->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }
}
