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

        if (Gate::allows('accounting.opening_balance.view')) {
            $tabs[] = ['slug' => 'opening-balances', 'title' => 'Saldo Awal Akun', 'href' => route('accounting.opening-balances.edit')];
        }

        if (Gate::allows('accounting.opening_payable.view')) {
            $tabs[] = ['slug' => 'opening-payable', 'title' => 'Hutang Awal', 'href' => route('accounting.opening-debts.index', 'payable')];
        }

        if (Gate::allows('accounting.opening_receivable.view')) {
            $tabs[] = ['slug' => 'opening-receivable', 'title' => 'Piutang Awal', 'href' => route('accounting.opening-debts.index', 'receivable')];
        }

        if (Gate::allows('accounting.journal.view')) {
            $tabs[] = ['slug' => 'journals', 'title' => 'Jurnal', 'href' => route('accounting.journals.index')];
        }

        if (Gate::allows('process.period.view')) {
            $tabs[] = ['slug' => 'periods', 'title' => 'Tutup Periode', 'href' => route('accounting.periods.index')];
        }

        return $tabs;
    }
}
