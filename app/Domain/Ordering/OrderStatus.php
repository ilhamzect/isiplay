<?php

namespace App\Domain\Ordering;

/**
 * Order lifecycle:
 *
 *   pending ──► paid ──► processing ──► success
 *      │          │          │  ▲
 *      │          │          ▼  │ (retry, possibly another distributor)
 *      │          └──────► failed ──► refunded
 *      ├──► expired
 *      └──► cancelled
 *
 * success → refunded is allowed too (manual refund after a complaint).
 */
enum OrderStatus: string
{
    case Pending = 'pending';
    case Paid = 'paid';
    case Processing = 'processing';
    case Success = 'success';
    case Failed = 'failed';
    case Refunded = 'refunded';
    case Expired = 'expired';
    case Cancelled = 'cancelled';

    /** @return list<self> */
    public function allowedNext(): array
    {
        return match ($this) {
            self::Pending => [self::Paid, self::Expired, self::Cancelled],
            self::Paid => [self::Processing, self::Failed, self::Refunded],
            self::Processing => [self::Success, self::Failed],
            self::Failed => [self::Processing, self::Refunded],
            self::Success => [self::Refunded],
            self::Refunded, self::Expired, self::Cancelled => [],
        };
    }

    public function canTransitionTo(self $to): bool
    {
        return in_array($to, $this->allowedNext(), true);
    }

    public function isFinal(): bool
    {
        return $this->allowedNext() === [];
    }

    public function isPaid(): bool
    {
        return in_array($this, [self::Paid, self::Processing, self::Success, self::Failed, self::Refunded], true);
    }

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Menunggu Pembayaran',
            self::Paid => 'Dibayar',
            self::Processing => 'Diproses',
            self::Success => 'Berhasil',
            self::Failed => 'Gagal',
            self::Refunded => 'Dikembalikan',
            self::Expired => 'Kedaluwarsa',
            self::Cancelled => 'Dibatalkan',
        };
    }
}
