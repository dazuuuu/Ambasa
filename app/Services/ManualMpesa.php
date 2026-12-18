<?php
namespace App\Services;

final class ManualMpesa
{
    public static function reference(array $data): string
    {
        $value = $data['mpesa_reference'] ?? null;
        $ref = is_string($value) ? trim($value) : '';
        if (mb_strlen($ref)>60 || !preg_match('/[\pL\pN]/u',$ref) || preg_match('/[[:cntrl:]]/',$ref)) {
            throw new \DomainException('Enter the M-Pesa payer name or transaction code.');
        }
        if (($data['mpesa_confirmed'] ?? '')!=='1') {
            throw new \DomainException('Confirm that you received the full M-Pesa payment.');
        }
        return $ref;
    }
}
