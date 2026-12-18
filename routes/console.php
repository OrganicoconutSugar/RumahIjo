<?php

use App\Services\PortalSettings;
use Illuminate\Support\Facades\Schedule;

$reminderConfig = PortalSettings::reminderConfig();

Schedule::call(fn () => PortalSettings::recordHeartbeat())
    ->everyMinute()
    ->name('scheduler-heartbeat')
    ->timezone('Asia/Jakarta');

Schedule::timezone('Asia/Jakarta')
    ->withoutOverlapping(15)
    ->onOneServer()
    ->group(function () use ($reminderConfig): void {
        Schedule::command('invoices:mark-overdue')->dailyAt('00:10');
        Schedule::command('invoices:generate')->dailyAt('06:00');

        if ($reminderConfig['reminder_enabled']) {
            Schedule::command('invoices:remind')->dailyAt($reminderConfig['reminder_time']);
        }

        if ($reminderConfig['owner_digest_enabled']) {
            Schedule::command('invoices:owner-digest')->dailyAt(PortalSettings::ownerDigestTime($reminderConfig['reminder_time']));
        }
    });
