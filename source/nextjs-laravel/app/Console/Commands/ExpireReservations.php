<?php

namespace App\Console\Commands;

use App\Repositories\Contracts\OrderRepositoryInterface;
use Illuminate\Console\Command;

class ExpireReservations extends Command
{
    protected $signature = 'reservations:expire';

    protected $description = 'Release device reservations whose ten-minute hold has expired';

    public function handle(OrderRepositoryInterface $orderRepository): int
    {
        $orderRepository->releaseExpiredReservations();

        $this->info('Expired reservations released.');

        return self::SUCCESS;
    }
}
