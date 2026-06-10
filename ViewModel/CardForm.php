<?php
/**
 * @author    Magebit <info@magebit.com>
 * @copyright Copyright (c) Magebit, Ltd. (https://magebit.com)
 * @license   MIT
 */

declare(strict_types=1);

namespace Magebit\EwayPayment\ViewModel;

use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;

class CardForm implements ArgumentInterface
{
    /**
     * @param UrlInterface $urlBuilder
     * @param FormKey $formKey
     */
    public function __construct(
        private readonly UrlInterface $urlBuilder,
        private readonly FormKey $formKey
    ) {
    }

    /**
     * Get URL for the AccessCode AJAX endpoint
     *
     * @return string
     */
    public function getAccessCodeUrl(): string
    {
        return $this->urlBuilder->getUrl('ewaypayment/payment/accessCode', ['_secure' => true]);
    }

    /**
     * Get form key for CSRF protection on the AccessCode request
     *
     * @return string
     * @throws LocalizedException
     */
    public function getFormKey(): string
    {
        return $this->formKey->getFormKey();
    }
}
