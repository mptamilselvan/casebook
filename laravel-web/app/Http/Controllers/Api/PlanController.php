<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PlanController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $plans = Plan::query()
            ->with('prices')
            ->orderBy('sort_order')
            ->get();

        $user = $request->user();

        $allowance = $user->allowance();

        return response()->json([
            'currency' => 'INR',
            'current_plan_id' => $user->plan_id,
            'current_interval' => $user->billing_interval,
            'current_subscription_status' => $user->subscription_status,
            'allowance' => [
                'cases_limit' => $allowance['cases'],
                'space_gb' => $allowance['space_gb'],
                'carried_cases' => (int) $user->carried_cases,
                'carried_space_gb' => (int) $user->carried_space_gb,
            ],
            'plans' => $plans->map(fn (Plan $plan) => $plan->catalog())->values(),
        ]);
    }
}
