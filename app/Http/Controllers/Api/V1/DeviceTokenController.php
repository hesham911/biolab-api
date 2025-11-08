<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Trait\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

class DeviceTokenController extends Controller
{
    use ApiResponse;

    /**
     * Resolve the actual model that owns device tokens
     * For Employee users, return their employable (Engineer/Seller/etc)
     * For regular users, return the user itself
     */
    protected function resolveTokenOwner(): mixed
    {
        $user = Auth::user();
        if ($user instanceof Employee && $user->employable) {
            return $user->employable; // Engineer/Seller/Stocker/Exhibition/Delivery/Customer
        }
        return $user; // User (dashboard) or any other model that supports HasDeviceTokens
    }

    /**
     * Register a device token
     */
    public function register(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'token' => 'required|string',
            'platform' => 'required|in:android,ios,web',
            'device_name' => 'nullable|string|max:255',
        ]);

        if ($validator->fails()) {
            return $this->validationApiResponse(
                'error',
                $validator->errors()->toArray(),
                422
            );
        }

        $owner = $this->resolveTokenOwner();

        if (!method_exists($owner, 'registerDeviceToken')) {
            return $this->apiResponse(
                'error',
                'Current user model does not support device tokens',
                null,
                null,
                422
            );
        }

        $deviceToken = $owner->registerDeviceToken(
            $request->input('token'),
            $request->input('platform'),
            $request->input('device_name')
        );

        return $this->apiResponse(
            'success',
            'Device token registered successfully',
            null,
            [
                'id' => $deviceToken->id,
                'token' => $deviceToken->token,
                'platform' => $deviceToken->platform,
                'device_name' => $deviceToken->device_name,
            ]
        );
    }

    /**
     * Remove a device token
     */
    public function unregister(Request $request, string $token): JsonResponse
    {
        $owner = $this->resolveTokenOwner();

        if (!method_exists($owner, 'removeDeviceToken')) {
            return $this->apiResponse(
                'error',
                'Current user model does not support device tokens',
                null,
                null,
                422
            );
        }

        $removed = $owner->removeDeviceToken($token);

        if (!$removed) {
            return $this->apiResponse(
                'error',
                'Device token not found',
                null,
                null,
                404
            );
        }

        return $this->apiResponse(
            'success',
            'Device token removed successfully'
        );
    }

    /**
     * List all device tokens for authenticated user
     */
    public function index(): JsonResponse
    {
        $owner = $this->resolveTokenOwner();

        if (!method_exists($owner, 'deviceTokens')) {
            return $this->apiResponse(
                'error',
                'Current user model does not support device tokens',
                null,
                null,
                422
            );
        }

        $tokens = $owner->deviceTokens()
            ->orderByDesc('last_used_at')
            ->get()
            ->map(fn($token) => [
                'id' => $token->id,
                'platform' => $token->platform,
                'device_name' => $token->device_name,
                'last_used_at' => $token->last_used_at?->toISOString(),
                'created_at' => $token->created_at?->toISOString(),
            ]);

        return $this->apiResponse(
            'success',
            'Device tokens retrieved successfully',
            null,
            $tokens
        );
    }
}

