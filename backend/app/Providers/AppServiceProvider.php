<?php

namespace App\Providers;

use App\Contracts\Repositories\CampaignRepositoryInterface;
use App\Contracts\Repositories\FinanceRepositoryInterface;
use App\Contracts\Services\PaymentGatewayInterface;
use App\Repositories\EloquentCampaignRepository;
use App\Repositories\EloquentFinanceRepository;
use App\Services\RazorpayPaymentGatewayService;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(FinanceRepositoryInterface::class, EloquentFinanceRepository::class);
        $this->app->bind(CampaignRepositoryInterface::class, EloquentCampaignRepository::class);
        $this->app->bind(PaymentGatewayInterface::class, RazorpayPaymentGatewayService::class);
    }

    public function boot(): void
    {
        //
    }
}
