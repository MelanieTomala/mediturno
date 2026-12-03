<?php

namespace App\Modules\Notifications\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use App\Modules\Notifications\Requests\ListNotificationsRequest;
use App\Modules\Notifications\Resources\NotificationResource;
use App\Modules\Notifications\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class NotificationController extends Controller
{
    public function __construct(
        private readonly NotificationService $notificationService,
    ) {}

    public function index(ListNotificationsRequest $request): AnonymousResourceCollection
    {
        $result = $this->notificationService->listForUser(
            $request->user(),
            $request->validated(),
        );

        return NotificationResource::collection($result['paginator'])
            ->additional([
                'meta' => [
                    'unread_count' => $result['unread_count'],
                ],
            ]);
    }

    public function markAsRead(Request $request, Notification $notification): NotificationResource
    {
        Gate::forUser($request->user())->authorize('markAsRead', $notification);

        $updated = $this->notificationService->markAsRead($notification);

        return new NotificationResource($updated);
    }

    public function markAllAsRead(Request $request): Response
    {
        $this->notificationService->markAllAsRead($request->user());

        return response()->noContent();
    }
}
