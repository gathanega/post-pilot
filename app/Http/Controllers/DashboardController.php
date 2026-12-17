<?php

namespace App\Http\Controllers;

use App\Models\Delivery;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        $deliveryQuery = Delivery::query()->whereHas('post', fn ($q) => $q->where('user_id', $user->id));

        $stats = [
            'active_posts' => $user->posts()->where('status', 'active')->count(),
            'total_posts' => $user->posts()->count(),
            'connections' => $user->connections()->count(),
            'active_connections' => $user->connections()->where('is_active', true)->count(),
            'queued' => (clone $deliveryQuery)->where('status', Delivery::STATUS_QUEUED)->count(),
            'delivered' => (clone $deliveryQuery)->where('status', Delivery::STATUS_DELIVERED)->where('delivered_at', '>=', now()->subDays(7))->count(),
            'failed' => (clone $deliveryQuery)->where('status', Delivery::STATUS_FAILED)->where('created_at', '>=', now()->subDays(7))->count(),
        ];

        $upcoming = $user->posts()
            ->where('status', 'active')
            ->whereNotNull('next_run_at')
            ->with('connections')
            ->orderBy('next_run_at')
            ->limit(5)
            ->get();

        $recentDeliveries = (clone $deliveryQuery)
            ->with('post:id,content')
            ->latest()
            ->limit(8)
            ->get();

        return view('dashboard', compact('stats', 'upcoming', 'recentDeliveries'));
    }
}
