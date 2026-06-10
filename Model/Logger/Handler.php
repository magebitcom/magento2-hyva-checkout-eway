<?php
/**
 * @author Magebit <info@magebit.com>
 * @copyright Copyright (c) Magebit, Ltd. (https://magebit.com)
 * @license   MIT
 */

declare(strict_types=1);

namespace Magebit\EwayPayment\Model\Logger;

use Magento\Framework\Logger\Handler\Base;
use Monolog\Level;

class Handler extends Base
{
    /**
     * @var int
     */
    protected $loggerType = Level::Debug->value;

    /**
     * @var string
     */
    protected $fileName = '/var/log/magebit_eway.log';
}
