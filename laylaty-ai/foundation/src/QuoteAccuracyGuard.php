<?php
declare(strict_types=1);
namespace LaylatyAI\Security;
use DomainException;

/** Enforces consistency of a synthetic quote; never derives a live price. */
final class QuoteAccuracyGuard
{
    /**
     * @param array<string,mixed> $package
     * @param array<string,mixed> $request
     * @param array<string,mixed> $quote
     */
    public static function assertConsistent(array $package, array $request, array $quote): void
    {
        $guests = $request['guests'] ?? null;
        $capacity = $package['max_guests'] ?? null;
        $packagePrice = $package['total_sar'] ?? null;
        $extraPrice = $quote['extra_sar'] ?? null;
        $total = $quote['total_sar'] ?? null;
        $quotedGuests = $quote['guests'] ?? null;
        if (!is_int($guests) || $guests < 1 || !is_int($capacity) || $capacity < $guests ||
            !is_int($quotedGuests) || $quotedGuests !== $guests ||
            !is_int($packagePrice) || $packagePrice < 0 ||
            !is_int($extraPrice) || $extraPrice < 0 ||
            !is_int($total) || $total !== $packagePrice + $extraPrice) {
            throw new DomainException('Inconsistent quote data');
        }
        if (($quote['package_id'] ?? null) !== ($package['id'] ?? null)) {
            throw new DomainException('Quote package mismatch');
        }
        if (($quote['source'] ?? null) !== 'APPROVED_TEST_FIXTURE') {
            throw new DomainException('Unverified quote source');
        }
        if (($quote['availability'] ?? null) !== 'SIMULATED_ONLY') {
            throw new DomainException('Availability must not be claimed as verified');
        }
    }
}
