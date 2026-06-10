<?php
/**
 * @author Magebit <info@magebit.com>
 * @copyright Copyright (c) Magebit, Ltd. (https://magebit.com)
 * @license   MIT
 */

declare(strict_types=1);

namespace Magebit\EwayPayment\Api;

use Psr\Log\LoggerInterface;

/**
 * eWAY-specific logger that gates debug/info output behind admin config toggle
 */
interface EwayLoggerInterface extends LoggerInterface
{
}
