<?php

namespace App\Http\Controllers\Api\V1\Dashboard\Notifications;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\Notifications\NotificationResource;
use App\Trait\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class NotificationsController extends Controller
{
    use ApiResponse;

    /**
     * Get unread notifications (for navbar)
     */
    public function unread(Request $request): JsonResponse
    {
        $limit = $request->input('limit', 5);

        $notifications = Auth::user()
            ->unreadNotifications()
            ->limit($limit)
            ->get();

        return $this->apiResponse(
            'success',
            'Unread notifications retrieved',
            null,
            NotificationResource::collection($notifications)
        );
    }

    /**
     * Get all notifications with filters
     */
    public function index(Request $request): JsonResponse
    {
        $query = Auth::user()->notifications();

        // Filter by type (ticket or sales)
        if ($request->filled('type')) {
            $query->where('data->type', $request->input('type'));
        }

        // Filter by read status
        if ($request->filled('status')) {
            if ($request->input('status') === 'unread') {
                $query->whereNull('read_at');
            } elseif ($request->input('status') === 'read') {
                $query->whereNotNull('read_at');
            }
        }

        $notifications = $query
            ->orderByDesc('created_at')
            ->paginate($request->input('per_page', 15));

        return $this->apiResponse(
            'success',
            'Notifications retrieved',
            null,
            NotificationResource::collection($notifications)->response()->getData(true)
        );
    }

    /**
     * Mark notification as read
     */
    public function markAsRead(string $id): JsonResponse
    {
        $notification = Auth::user()
            ->notifications()
            ->where('id', $id)
            ->first();

        if (!$notification) {
            return $this->apiResponse(
                'error',
                'Notification not found',
                null,
                null,
                404
            );
        }

        $notification->markAsRead();

        return $this->apiResponse(
            'success',
            'Notification marked as read',
            null,
            new NotificationResource($notification)
        );
    }

    /**
     * Mark all notifications as read
     */
    public function markAllAsRead(): JsonResponse
    {
        Auth::user()->unreadNotifications->markAsRead();

        return $this->apiResponse(
            'success',
            'All notifications marked as read'
        );
    }

    /**
     * Get unread count
     */
    public function unreadCount(): JsonResponse
    {
        $count = Auth::user()->unreadNotifications()->count();

        return $this->apiResponse(
            'success',
            'Unread count retrieved',
            null,
            ['count' => $count]
        );
    }
}

