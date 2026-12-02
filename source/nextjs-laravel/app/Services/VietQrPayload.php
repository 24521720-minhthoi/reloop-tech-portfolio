<?php
namespace App\Services;

/** NAPAS QRIBFTTA transfer payload; the QR bitmap is generated locally by the client. */
class VietQrPayload
{
    private static function field(string $id, string $value): string { return $id.str_pad((string) strlen($value), 2, '0', STR_PAD_LEFT).$value; }
    public static function make(string $bin, string $account, int $amount, string $memo): string
    {
        $beneficiary = self::field('00', $bin).self::field('01', $account);
        $merchant = self::field('00', 'A000000727').self::field('01', $beneficiary).self::field('02', 'QRIBFTTA');
        $data = '000201010212'.self::field('38', $merchant).'5303704'.self::field('54', (string) $amount).'5802VN'.self::field('62', self::field('08', $memo)).'6304';
        $crc = 0xffff;
        for ($i = 0; $i < strlen($data); $i++) {
            $crc ^= ord($data[$i]) << 8;
            for ($bit = 0; $bit < 8; $bit++) $crc = (($crc & 0x8000) ? ($crc << 1) ^ 0x1021 : $crc << 1) & 0xffff;
        }
        return $data.strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
    }
}
