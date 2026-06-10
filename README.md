# eWAY Payment for Hyvä Checkout

eWAY payment integration for Magento 2 with full **Hyvä Checkout** support, built CSP-compliant for Hyvä Checkout 1.3+ (strict Content Security Policy / PCI-DSS 4.0).

This is a self-contained payment module — it does **not** depend on a separate base eWAY Magento module. It integrates eWAY's Rapid API (Responsive Shared Page / Transparent Redirect) directly.

## Requirements

- Magento 2.4.x, PHP 8.2 / 8.3 / 8.4
- [Hyvä Checkout](https://www.hyva.io/hyva-checkout.html) 1.3 or newer
- An [eWAY](https://www.eway.com.au/) merchant account (API key + password, sandbox or live)

## Installation

```bash
composer require magebitcom/magento2-hyva-checkout-eway
bin/magento module:enable Magebit_EwayPayment
bin/magento setup:upgrade
bin/magento setup:di:compile
```

## Configuration

**Stores → Configuration → Sales → Payment Methods → eWAY**

Set your API Key, API Password, and environment (Sandbox / Live). Then enable the method.

## Hyvä Checkout / CSP notes

The in-checkout card form uses the Alpine.js CSP build (registered via `Alpine.data()`), all inline scripts are registered with `$hyvaCsp->registerInlineScript()`, and the eWAY redirect hosts are declared in `etc/csp_whitelist.xml` (`form-action`). No `unsafe-inline` / `unsafe-eval` is required.

---

![magebit](https://github.com/user-attachments/assets/cdc904ce-e839-40a0-a86f-792f7ab7961f)

*Developed by Magebit. Have questions or need help? Contact us at info@magebit.com or on our [website](https://magebit.com/contact).*
