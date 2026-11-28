<?php

namespace App\Services\Ecommerce;

use App\Services\BusinessDataContext;
use stdClass;

/** A provider's statements become financial records only through the tenant-locked payment workflow. */
interface RetailPaymentProvider
{
    public function initiate(stdClass $store, string $method): array;

    /** Return operator or provider evidence for the specific order and submitted transaction. */
    public function verifyPayment(BusinessDataContext $context, stdClass $order, stdClass $submission, array $verification): array;

    public function initiateRefund(stdClass $order, string $method, int $amount): array;

    /** Return the verified reference and idempotency identity for an actual refund. */
    public function verifyRefund(BusinessDataContext $context, stdClass $order, string $method, int $amount, array $verification): array;
}
