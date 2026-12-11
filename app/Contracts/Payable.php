<?php

namespace App\Contracts;

/**
 * Domain-agnostic billable contract for the Core System payment engine.
 *
 * Any domain model in a cloned application (e.g. Order, Booking, Subscription,
 * TuitionBill, or ClientPaymentTerm) can implement this contract to initiate
 * checkouts across Midtrans, Xendit, Duitku, TriPay, and Manual Bank Transfer.
 */
interface Payable
{
    public function getPayableKey(): string;

    public function getPayableReference(): string;

    public function getPayableTitle(): string;

    public function getPayableAmount(): int;

    public function getPayableCurrency(): string;

    public function getPayableCustomerName(): string;

    public function getPayableCustomerEmail(): ?string;

    public function getPayableCustomerPhone(): ?string;
}
