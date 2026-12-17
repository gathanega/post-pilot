<?php

namespace App\Http\Controllers;

use App\Models\Delivery;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DeliveryController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $status = $request->query('status');
        $platform = $request->query('platform');

        $base = Delivery::query()->whereHas('post', fn ($q) => $q->where('user_id', $user->id));

        $query = (clone $base)->with('post:id,content')->latest();

        if (in_array($status, [Delivery::STATUS_QUEUED, Delivery::STATUS_DELIVERED, Delivery::STATUS_FAILED], true)) {
            $query->where('status', $status);
        }

        if (in_array($platform, ['discord', 'x'], true)) {
            $query->where('platform', $platform);
        }

        $deliveries = $query->paginate(15)->withQueryString();

        $statusCounts = (clone $base)
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return view('deliveries.index', compact('deliveries', 'status', 'platform', 'statusCounts'));
    }
}
