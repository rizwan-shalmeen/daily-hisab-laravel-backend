<?php

namespace App\Services\Notification;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class FirebasePushService
{
    /**
     * Send push notification via FCM HTTP v1 / legacy API.
     * Supports both device tokens and topic subscriptions.
     */
    public function sendPush(string $token, string $title, string $body, array $data = []): bool
    {
        if (empty($token)) {
            return false;
        }

        $serverKey = config('services.firebase.server_key');

        if (empty($serverKey)) {
            Log::info("[FCM Push Notification Simulated] To: {$token} | Title: {$title} | Body: {$body}", [
                'data' => $data,
            ]);
            return true;
        }

        try {
            $response = Http::withHeaders([
                'Authorization' => 'key=' . $serverKey,
                'Content-Type' => 'application/json',
            ])->post('https://fcm.googleapis.com/fcm/send', [
                'to' => $token,
                'notification' => [
                    'title' => $title,
                    'body' => $body,
                    'sound' => 'default',
                    'icon' => 'ic_notification',
                ],
                'data' => array_merge($data, [
                    'click_action' => 'FLUTTER_NOTIFICATION_CLICK',
                    'title' => $title,
                    'body' => $body,
                ]),
                'priority' => 'high',
            ]);

            if ($response->successful()) {
                Log::info("[FCM Push Notification Sent] Success to: {$token}");
                return true;
            }

            Log::warning("[FCM Push Notification Failed] Status: " . $response->status() . " Body: " . $response->body());
            return false;
        } catch (\Throwable $e) {
            Log::error("[FCM Push Notification Exception] " . $e->getMessage());
            return false;
        }
    }

    /**
     * Send push notifications to multiple tokens.
     */
    public function sendMulticast(array $tokens, string $title, string $body, array $data = []): array
    {
        $results = [];
        foreach ($tokens as $token) {
            if ($token) {
                $results[$token] = $this->sendPush($token, $title, $body, $data);
            }
        }
        return $results;
    }
}
