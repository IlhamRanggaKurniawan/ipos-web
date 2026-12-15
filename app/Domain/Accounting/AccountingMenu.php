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

        if (Gate::allows('accounting.cash_transaction.view')) {
            $tabs[] = ['slug' => 'cash-in', 'title' => 'Kas Masuk', 'href' => route('accounting.cash.index', 'in')];
            $tabs[] = ['slug' => 'cash-out', 'title' => 'Kas Keluar', 'href' => route('accounting.cash.index', 'out')];
            $tabs[] = ['slug' => 'cash-transfer', 'title' => 'Transfer Kas', 'href' => route('accounting.cash.index', 'transfer')];
        }

        if (Gate::allows('accounting.journal.view')) {
            $tabs[] = ['slug' => 'journals', 'title' => 'Jurnal', 'href' => route('accounting.journals.index')];
        }

        return $tabs;
    }
}
