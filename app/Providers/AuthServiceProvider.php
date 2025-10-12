<?php

namespace App\Providers;

use App\Models\Branch;
use App\Models\Engineer;
use App\Models\ProductSerial;
use App\Models\ReceivedByOption;
use App\Models\Slider;
use App\Models\Ticket;
use App\Models\TicketVisit;
use App\Policies\BranchPolicy;
use App\Policies\EngineerPolicy;
use App\Policies\ProductSerialPolicy;
use App\Policies\ReceivedByOptionPolicy;
use App\Policies\SliderPolicy;
use App\Policies\TicketPolicy;
use App\Policies\TicketVisitPolicy;
use Illuminate\Support\ServiceProvider;
use App\Models\SalesOrder;
use App\Policies\SalesOrderPolicy;
use Illuminate\Support\Facades\Gate;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * Register any authentication / authorization services.
     */
    public function boot(): void
    {
        Gate::policy(Branch::class, BranchPolicy::class);
        Gate::policy(Engineer::class, EngineerPolicy::class);
        Gate::policy(Ticket::class, TicketPolicy::class);
        Gate::policy(TicketVisit::class, TicketVisitPolicy::class);
        Gate::policy(ReceivedByOption::class, ReceivedByOptionPolicy::class);
        Gate::policy(ProductSerial::class, ProductSerialPolicy::class);
        Gate::policy(Slider::class, SliderPolicy::class);
        Gate::policy(SalesOrder::class, SalesOrderPolicy::class);
    }
}