<?php

namespace App\Domain\Settings;

use Illuminate\Support\Facades\Gate;

final class SettingsMenu
{
    public static function tabs(): array
    {
        $tabs = [];

        if (Gate::allows('settings.company.view')) {
            $tabs[] = ['slug' => 'company', 'title' => 'Data Perusahaan', 'href' => route('settings.company.edit')];
        }

        if (Gate::allows('settings.general.view')) {
            $tabs[] = ['slug' => 'general', 'title' => 'Pengaturan Umum', 'href' => route('settings.general.edit')];
        }

        if (Gate::allows('settings.numbering.view')) {
            $tabs[] = ['slug' => 'numbering', 'title' => 'Penomoran', 'href' => route('settings.numbering.index')];
        }

        if (Gate::allows('settings.user.view')) {
            $tabs[] = ['slug' => 'users', 'title' => 'User', 'href' => route('settings.users.index')];
        }

        if (Gate::allows('settings.role.view')) {
            $tabs[] = ['slug' => 'roles', 'title' => 'Hak Akses', 'href' => route('settings.roles.index')];
        }

        if (Gate::allows('settings.backup.view')) {
            $tabs[] = ['slug' => 'backup', 'title' => 'Backup/Restore', 'href' => route('settings.backup.index')];
        }

        return $tabs;
    }
}