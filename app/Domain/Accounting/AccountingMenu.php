<?php

namespace App\Domain\Accounting;

use Illuminate\Support\Facades\Gate;

final class AccountingMenu
{
    public static function tabs(): array
    {
        $tabs = [];

        if (Gate::allows('accounting.account.view')) {
            $tabs[] = ['slug' => 'accounts', 'title' => 'Daftar Akun', 'href' => route('accounting.accounts.index')];
        }

        if (Gate::allows('accounting.account_setting.view')) {
            $tabs[] = ['slug' => 'account-settings', 'title' => 'Setting Perkiraan', 'href' => route('accounting.account-settings.index')];
        }

        return $tabs;
    }
}