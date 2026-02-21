<?php

namespace App\Enums;

enum CryptoCurrency: string
{
    case BTC = 'BTC';
    case ETH = 'ETH';
    case USDT = 'USDT';
    case USDC = 'USDC';

    public function decimals(): int
    {
        return match ($this) {
            self::BTC => 8,
            self::ETH => 18,
            self::USDT, self::USDC => 6,
        };
    }

    public function minWithdrawal(): string
    {
        return match ($this) {
            self::BTC => '0.0001',
            self::ETH => '0.001',
            self::USDT, self::USDC => '1.00',
        };
    }

    public function networkFee(): string
    {
        return match ($this) {
            self::BTC => '0.00005',
            self::ETH => '0.001',
            self::USDT => '1.00',
            self::USDC => '1.00',
        };
    }
}
