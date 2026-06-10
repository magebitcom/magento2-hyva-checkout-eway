<?php
/**
 * @author Magebit <info@magebit.com>
 * @copyright Copyright (c) Magebit, Ltd. (https://magebit.com)
 * @license   MIT
 */

declare(strict_types=1);

namespace Magebit\EwayPayment\Model\Logger;

use Magebit\EwayPayment\Api\ConfigInterface;
use Magebit\EwayPayment\Api\EwayLoggerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Stringable;

class EwayLogger implements EwayLoggerInterface
{
    private const string LOG_PREFIX = '[Magebit_EwayPayment] ';

    /**
     * @param LoggerInterface $logger
     * @param ConfigInterface $config
     */
    public function __construct(
        private readonly LoggerInterface $logger,
        private readonly ConfigInterface $config
    ) {
    }

    /**
     * Log emergency message
     *
     * @param Stringable|string $message
     * @param array<mixed> $context
     * @return void
     */
    public function emergency(Stringable|string $message, array $context = []): void
    {
        $this->logger->emergency(self::LOG_PREFIX . $message, $context);
    }

    /**
     * Log alert message
     *
     * @param Stringable|string $message
     * @param array<mixed> $context
     * @return void
     */
    public function alert(Stringable|string $message, array $context = []): void
    {
        $this->logger->alert(self::LOG_PREFIX . $message, $context);
    }

    /**
     * Log critical message
     *
     * @param Stringable|string $message
     * @param array<mixed> $context
     * @return void
     */
    public function critical(Stringable|string $message, array $context = []): void
    {
        $this->logger->critical(self::LOG_PREFIX . $message, $context);
    }

    /**
     * Log error message
     *
     * @param Stringable|string $message
     * @param array<mixed> $context
     * @return void
     */
    public function error(Stringable|string $message, array $context = []): void
    {
        $this->logger->error(self::LOG_PREFIX . $message, $context);
    }

    /**
     * Log warning message
     *
     * @param Stringable|string $message
     * @param array<mixed> $context
     * @return void
     */
    public function warning(Stringable|string $message, array $context = []): void
    {
        $this->logger->warning(self::LOG_PREFIX . $message, $context);
    }

    /**
     * Log notice message (only if debug logging enabled)
     *
     * @param Stringable|string $message
     * @param array<mixed> $context
     * @return void
     */
    public function notice(Stringable|string $message, array $context = []): void
    {
        if ($this->config->isDebugLoggingEnabled()) {
            $this->logger->notice(self::LOG_PREFIX . $message, $context);
        }
    }

    /**
     * Log info message (only if debug logging enabled)
     *
     * @param Stringable|string $message
     * @param array<mixed> $context
     * @return void
     */
    public function info(Stringable|string $message, array $context = []): void
    {
        if ($this->config->isDebugLoggingEnabled()) {
            $this->logger->info(self::LOG_PREFIX . $message, $context);
        }
    }

    /**
     * Log debug message (only if debug logging enabled)
     *
     * @param Stringable|string $message
     * @param array<mixed> $context
     * @return void
     */
    public function debug(Stringable|string $message, array $context = []): void
    {
        if ($this->config->isDebugLoggingEnabled()) {
            $this->logger->debug(self::LOG_PREFIX . $message, $context);
        }
    }

    /**
     * Log message at specified level
     *
     * @param mixed $level
     * @param Stringable|string $message
     * @param array<mixed> $context
     * @return void
     */
    public function log($level, Stringable|string $message, array $context = []): void
    {
        $alwaysLogLevels = [
            LogLevel::ERROR,
            LogLevel::WARNING,
            LogLevel::CRITICAL,
            LogLevel::ALERT,
            LogLevel::EMERGENCY,
        ];

        if (in_array($level, $alwaysLogLevels, true) || $this->config->isDebugLoggingEnabled()) {
            $this->logger->log($level, self::LOG_PREFIX . $message, $context);
        }
    }
}
