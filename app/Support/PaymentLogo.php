<?php

namespace App\Support;

use App\Domain\Payment\PaymentOption;

/**
 * Logo for a payment channel on the storefront. Channels come from whatever
 * gateway the store connected, so the match is by keyword in the channel code
 * and name; no match = the card shows the channel name instead.
 */
class PaymentLogo
{
    /** keyword => file in public/assets/store/legacy/img/pay (first match wins) */
    private const KEYWORDS = [
        'qris' => 'qris',
        'shopee' => 'spay',
        'ovo' => 'ovo',
        'danamon' => null, // would otherwise match "dana"
        'dana' => 'dana',
        'indomaret' => 'indomaret',
        'alfa' => 'alfamart',
        'paypal' => 'paypal',
        'bca' => 'bca',
        'bni' => 'bni',
        'bri' => 'bri',
        'mandiri' => 'mandiri',
        'permata' => 'permata',
        'cimb' => 'cimb',
        'bsi' => 'bsi',
        'muamalat' => 'muamalat',
        'ocbc' => 'ocbc',
        'sinarmas' => 'sinarmas',
        'neo' => 'bnc',
        'bnc' => 'bnc',
        'dbs' => 'dbs',
        'hana' => 'hana',
    ];

    public static function url(PaymentOption $option): ?string
    {
        if ($option->gateway === 'wallet') {
            return asset('assets/store/legacy/img/coin.png');
        }

        $haystack = strtolower($option->channel->code.' '.$option->channel->name);

        foreach (self::KEYWORDS as $keyword => $file) {
            if (str_contains($haystack, $keyword)) {
                return $file ? asset('assets/store/legacy/img/pay/'.$file.'.png') : null;
            }
        }

        return null;
    }
}
