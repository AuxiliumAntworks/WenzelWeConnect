<?php
declare(strict_types=1);

namespace App\Services;


final class MailAddressService
{
    public static function validOrEmpty(string $email): string {
        $email = trim($email);
        return ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) ? $email : '';
    }

    public static function parse(string $csv): array {
        $out = [];
        foreach (preg_split('/[,;]+/', $csv) ?: [] as $mail) {
            $mail = trim($mail);
            if ($mail !== '' && filter_var($mail, FILTER_VALIDATE_EMAIL)) {
                $out[strtolower($mail)] = $mail;
            }
        }
        return array_values($out);
    }

    public static function graphRecipients(string $csv): array {
        $out = [];
        foreach (\App\Services\MailAddressService::parse($csv) as $email) {
            $out[] = ['emailAddress' => ['address' => $email]];
        }
        return $out;
    }

    public static function merge(string ...$parts): string {
        $all = [];
        foreach ($parts as $part) {
            foreach (preg_split('/[,;]+/', (string)$part) ?: [] as $mail) {
                $mail = trim($mail);
                if ($mail !== '' && filter_var($mail, FILTER_VALIDATE_EMAIL)) {
                    $all[strtolower($mail)] = $mail;
                }
            }
        }
        return implode(', ', array_values($all));
    }
}
