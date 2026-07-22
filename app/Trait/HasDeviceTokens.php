<?php

namespace App\Trait;

use App\Models\DeviceToken;
use Illuminate\Database\Eloquent\Relations\MorphMany;

trait HasDeviceTokens
{
    /**
     * Get all device tokens for this model
     */
    public function deviceTokens(): MorphMany
    {
        return $this->morphMany(DeviceToken::class, 'tokenable');
    }

    /**
     * Register a new device token
     */
    public function registerDeviceToken(string $token, string $platform = 'android', ?string $deviceName = null): DeviceToken
    {
        return DeviceToken::updateOrCreate(
            ['token' => $token],
            [
                'tokenable_id' => $this->getKey(),
                'tokenable_type' => $this->getMorphClass(),
                'platform' => $platform,
                'device_name' => $deviceName,
                'last_used_at' => now(),
            ]
        );
    }

    /**
     * Remove a device token
     */
    public function removeDeviceToken(string $token): bool
    {
        return $this->deviceTokens()->where('token', $token)->delete() > 0;
    }

    /**
     * Get all active FCM tokens
     */
    public function getFcmTokens(): array
    {
        return $this->deviceTokens()
            ->where('last_used_at', '>', now()->subDays(30))
            ->pluck('token')
            ->toArray();
    }

    /**
     * Check if has any active device tokens
     */
    public function hasActiveDeviceTokens(): bool
    {
        return $this->deviceTokens()
            ->where('last_used_at', '>', now()->subDays(30))
            ->exists();
    }
}
