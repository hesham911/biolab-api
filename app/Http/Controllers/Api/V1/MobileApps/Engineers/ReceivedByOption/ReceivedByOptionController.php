<?php

namespace App\Http\Controllers\Api\V1\MobileApps\Engineers\ReceivedByOption;

use App\Http\Controllers\Controller;
use App\Models\ReceivedByOption;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

class ReceivedByOptionController extends Controller
{
    use AuthorizesRequests;

    public function index(): JsonResponse
    {
        $options = ReceivedByOption::query()
            ->orderBy('options_en')
            ->orderBy('options_ar')
            ->get(['id','options_en','options_ar','is_active']);

        return $this->apiResponse('success', null, null, $options);
    }
}


