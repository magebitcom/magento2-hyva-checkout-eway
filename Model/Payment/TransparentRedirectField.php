<?php
/**
 * @author    Magebit <info@magebit.com>
 * @copyright Copyright (c) Magebit, Ltd. (https://magebit.com)
 * @license   MIT
 */

declare(strict_types=1);

namespace Magebit\EwayPayment\Model\Payment;

/**
 * eWAY Transparent Redirect form field names
 *
 * @link https://eway.io/api-v3/#transparent-redirect
 */
class TransparentRedirectField
{
    public const string ACCESS_CODE = 'EWAY_ACCESSCODE';
    public const string CARD_NAME = 'EWAY_CARDNAME';
    public const string CARD_NUMBER = 'EWAY_CARDNUMBER';
    public const string CARD_EXPIRY_MONTH = 'EWAY_CARDEXPIRYMONTH';
    public const string CARD_EXPIRY_YEAR = 'EWAY_CARDEXPIRYYEAR';
    public const string CARD_CVN = 'EWAY_CARDCVN';
}
