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

    // Which M-Pesa channel the payment came through — Paybill or an
    // Mpesa Agent — recorded alongside the reference for reporting.
    public static function mode(array $data): string
    {
        $mode = $data['mpesa_mode'] ?? '';
        if (!in_array($mode, ['paybill', 'agent'], true)) {
            throw new \DomainException('Choose whether this was Mpesa Paybill or Mpesa Agent.');
        }
        return $mode;
    }
}
