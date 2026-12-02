<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

\Illuminate\Support\Facades\Schedule::command('shipping:sync-ghn-staging')->everyTwoMinutes()->withoutOverlapping(5);

Artisan::command('after-sales:retry-mail', function () {
    $keys=\Illuminate\Support\Facades\DB::table('after_sales_notifications')->whereIn('status',['PENDING','FAILED'])->orderBy('id')->limit(20)->pluck('event_key');
    foreach ($keys as $key) app(\App\Services\AfterSalesMailService::class)->send($key);
    $this->info('Đã kiểm tra các thông báo hậu mãi đang chờ.');
});
\Illuminate\Support\Facades\Schedule::command('after-sales:retry-mail')->everyFiveMinutes()->withoutOverlapping(5);
