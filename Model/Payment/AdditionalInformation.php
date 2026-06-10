<?php
/**
 * @author Magebit <info@magebit.com>
 * @copyright Copyright (c) Magebit, Ltd. (https://magebit.com)
 * @license   MIT
 */

declare(strict_types=1);

namespace Magebit\EwayPayment\Model\Payment;

/**
 * Keys for payment additional_information (quote/order payment)
 */
class AdditionalInformation
{
    public const string ACCESS_CODE = 'eway_access_code';
    public const string FORM_ACTION_URL = 'eway_form_action_url';
    public const string TRANSACTION_ID = 'eway_transaction_id';
}
