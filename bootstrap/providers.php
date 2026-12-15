<?php

use App\Modules\ERP\Providers\ErpServiceProvider;
use App\Modules\HRMS\Providers\HrmsServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    HrmsServiceProvider::class,
    ErpServiceProvider::class,
];
