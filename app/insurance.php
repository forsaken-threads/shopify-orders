<?php
declare(strict_types=1);

/**
 * The shipping-insurance app sells its cover as a Shopify product, so it
 * arrives as an order line that is not a bottle.  Its vendor is the marker:
 * it covers every plan and, unlike the title, is not something staff rename.
 */
const INSURANCE_VENDOR = 'pt-insurance';
