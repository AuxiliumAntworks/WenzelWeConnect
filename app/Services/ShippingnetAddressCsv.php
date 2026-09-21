<?php
declare(strict_types=1);
namespace App\Services;

use RuntimeException;

/** Physical-line CSV reader: a broken quote must never consume the next address. */
final class ShippingnetAddressCsv
{
    public const HEADERS = ['ID','BusinessPartnerNumber','InternalName','AddressName1','AddressName2','AddressName3','AddressName4','AddressLine1','AddressCountryID','AddressPostalCode','AddressCity','AddressTel1','AddressTel2','AddressFax','AddressEmail','DebitorAccountNumber','CreditorAccountNumber','IsCustomer','IsSubCarrier','DebitorPaymentTerms','CreditorPaymentTerms','DebitorBillingType','CreditorBillingType','DebitorInvoiceDispatchType','CreditorInvoiceDispatchType','DebitorInvoiceDispatchEmail','CreditorInvoiceDispatchEmail'];

    public static function cleanCsvValue(string $value): string
    {
        // Preserve the previous importer's NULL and Windows-1252 normalization.
        $value = trim($value);
        if (strcasecmp($value, 'NULL') === 0) return '';
        if (!mb_check_encoding($value, 'UTF-8')) $value = mb_convert_encoding($value, 'UTF-8', 'Windows-1252');
        // Repair reversible mojibake only; never guess missing bytes (e.g. StraÃe).
        for ($i = 0; $i < 2 && preg_match('/[ÃÂ]|â€|ðŸ/u', $value); $i++) {
            $bytes = @iconv('UTF-8', 'Windows-1252', $value);
            if ($bytes === false || !mb_check_encoding($bytes, 'UTF-8') || $bytes === $value) break;
            $value = $bytes;
        }
        return $value;
    }

    public static function rows(string $file): \Generator
    {
        $stream = fopen($file, 'rb');
        if (!$stream) throw new RuntimeException('Adressdatei kann nicht gelesen werden.');
        try {
            $first = fgets($stream);
            if ($first === false) throw new RuntimeException('Adressdatei ist leer.');
            $first = preg_replace('/^\xEF\xBB\xBF/', '', rtrim($first, "\r\n"));
            if (!self::validQuotes($first)) throw new RuntimeException('Fehlerhafte Kopfzeile.');
            $headers = array_map('trim', str_getcsv($first, ';', '"', ''));
            if (count(array_unique($headers)) !== count($headers) || array_diff(self::HEADERS, $headers)) {
                throw new RuntimeException('Die Kopfzeile entspricht nicht dem Shipping.net-Adressenformat.');
            }
            $line = 1;
            while (($raw = fgets($stream)) !== false) {
                $line++;
                $raw = rtrim($raw, "\r\n");
                if (trim($raw) === '') continue;
                $values = str_getcsv($raw, ';', '"', '');
                $valid = self::validQuotes($raw) && count($values) === count($headers);
                // Keep original field values for comparison; only decode their character encoding.
                $csvData = $valid ? array_combine($headers, array_map(static function ($value): string {
                    $value = (string)$value;
                    return mb_check_encoding($value, 'UTF-8') ? $value : mb_convert_encoding($value, 'UTF-8', 'Windows-1252');
                }, $values)) : null;
                $record = $valid ? array_combine($headers, array_map(static fn($v) => self::cleanCsvValue((string)$v), $values)) : [];
                $addressError='';
                if ($valid) {
                    $address=ShippingnetAddressFormatService::fields(['street'=>$record['AddressLine1'],'zip'=>$record['AddressPostalCode'],'city'=>$record['AddressCity'],'country_code'=>$record['AddressCountryID']]);
                    $addressError=$address['error'];
                    if ($addressError==='') foreach (['zip'=>'AddressPostalCode','city'=>'AddressCity','country_code'=>'AddressCountryID'] as $key=>$column) $record[$column]=$address[$key];
                }
                $uidValues=[];
                if ($valid) foreach ($record as $column=>$value) {
                    if (in_array(strtoupper(str_replace('_','',$column)),['UID','VATID','UIDNUMBER','UIDNUMMER'],true) && $value !== '') $uidValues[]=self::normalizeUid($value);
                }
                if ($valid) $record['_uid']=$uidValues[0] ?? '';
                $uidConflict=count(array_unique($uidValues)) > 1;
                $keyHint = '';
                if (!$valid && preg_match('/^[^;"\r\n]*;([^;"\r\n]+);/', $raw, $keyParts)) $keyHint = self::cleanCsvValue($keyParts[1]);
                yield ['line'=>$line, 'raw'=>self::cleanCsvValue($raw), 'raw_base64'=>base64_encode($raw), 'csv_data'=>$csvData, 'data'=>$record, 'key_hint'=>$keyHint,
                    'error'=>!$valid ? 'Zeile fehlerhaft: Anführungszeichen oder Spaltenzahl. Bei Shipping.net melden.' : ($uidConflict ? 'Widersprüchliche UID-Spalten.' : $addressError)];
            }
            if (!feof($stream)) throw new RuntimeException('Adressdatei konnte nicht vollständig gelesen werden.');
        } finally { fclose($stream); }
    }

    private static function normalizeUid(string $value): string
    {
        $uid=strtoupper(preg_replace('/\s+/u','',$value));
        // Recognize the Swiss display format without stripping arbitrary damaged source values.
        if (preg_match('/^CHE-\d{3}\.\d{3}\.\d{3}(?:MWST|TVA|IVA)?$/D',$uid)) {
            return VatNumberService::normalize($uid)['display'];
        }
        return $uid;
    }

    private static function validQuotes(string $line): bool
    {
        $state = 'start';
        for ($i = 0, $length = strlen($line); $i < $length; $i++) {
            $c = $line[$i];
            if ($state === 'quoted') {
                if ($c !== '"') continue;
                if ($i + 1 < $length && $line[$i + 1] === '"') { $i++; continue; }
                $state = 'closed';
            } elseif ($c === ';') { $state = 'start'; }
            elseif ($state === 'closed') { return false; }
            elseif ($c === '"') {
                if ($state !== 'start') return false;
                $state = 'quoted';
            } else { $state = 'plain'; }
        }
        return $state !== 'quoted';
    }
}
