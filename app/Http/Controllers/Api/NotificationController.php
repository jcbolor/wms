<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Dashboard\WorkQueue;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The bell in the top bar: the same work queue the dashboard shows.
 */
class NotificationController extends Controller
{
    public function __invoke(Request $request, WorkQueue $workQueue): JsonResponse
    {
        $items = $workQueue->forUser($request->user());

        return response()->json(['data' => [
            'items' => $items,
            'total' => array_sum(array_column($items, 'count')),
            'unread' => $request->user()->unreadNotifications()->count(),
        ]]);
    }
}
