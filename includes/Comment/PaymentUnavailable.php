<?php

namespace WPBitcoinPayPerComment\Comment;

defined( 'ABSPATH' ) || exit();

/**
 * The invoice for a comment could not be created. Its message is written for the visitor;
 * the reason the payment server gave is kept for administrators (Admin\InvoiceNotice).
 */
class PaymentUnavailable extends \RuntimeException {
}
