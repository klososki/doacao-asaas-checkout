<?php

namespace App\Support;

final class StoreMode
{
    public const STORE = 'loja';
    public const DONATIONS = 'doacoes';

    public static function current(): string
    {
        $override = app()->isProduction() ? null : session('store_mode');
        $mode = $override ?? config('store.mode', self::DONATIONS);

        return in_array($mode, [self::STORE, self::DONATIONS], true) ? $mode : self::DONATIONS;
    }

    public static function isDonations(): bool
    {
        return self::current() === self::DONATIONS;
    }
}
