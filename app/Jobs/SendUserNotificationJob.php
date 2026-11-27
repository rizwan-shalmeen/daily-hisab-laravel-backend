<?php

namespace App\Jobs;

use App\Mail\ModernNotificationMail;
use App\Models\User;
use App\Services\Notification\FirebasePushService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class SendUserNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $userId;
    public string $title;
    public string $body;
    public array $details;
    public array $pushData;
    public ?string $actionUrl;

    /**
     * Create a new job instance.
     */
    public function __construct(
        int $userId,
        string $title,
        string $body,
        array $details = [],
        array $pushData = [],
        ?string $actionUrl = null
    ) {
        $this->userId = $userId;
        $this->title = $title;
        $this->body = $body;
        $this->details = $details;
        $this->pushData = $pushData;
        $this->actionUrl = $actionUrl;
    }

    /**
     * Execute the job: sends FCM Push Notification and Email.
     */
    public function handle(FirebasePushService $pushService): void
    {
        $user = User::with('devices')->find($this->userId);
        if (!$user) {
            Log::warning("[SendUserNotificationJob] User ID {$this->userId} not found.");
            return;
        }

        // 1. Send Firebase Push Notification
        $fcmTokens = [];
        if (!empty($user->fcm_token)) {
            $fcmTokens[] = $user->fcm_token;
        }
        foreach ($user->devices as $device) {
            if (!empty($device->fcm_token) && !in_array($device->fcm_token, $fcmTokens, true)) {
                $fcmTokens[] = $device->fcm_token;
            }
        }

        if (!empty($fcmTokens)) {
            foreach ($fcmTokens as $token) {
                $pushService->sendPush(
                    $token,
                    $this->title,
                    $this->body,
                    $this->pushData
                );
            }
        } else {
            // Log simulated push for users without active device FCM token
            Log::info("[SendUserNotificationJob] Simulated Push for {$user->phone_number} (No active device token): '{$this->title}' - '{$this->body}'");
        }

        // 2. Send Modern Email Notification
        if (!empty($user->email)) {
            try {
                Mail::to($user->email)->send(
                    new ModernNotificationMail(
                        $this->title,
                        $this->body,
                        $this->details,
                        $this->actionUrl,
                        'Open Daily Hisab'
                    )
                );
                Log::info("[SendUserNotificationJob] Email sent to {$user->email} for '{$this->title}'");
            } catch (\Throwable $e) {
                Log::error("[SendUserNotificationJob] Failed sending email to {$user->email}: " . $e->getMessage());
            }
        }
    }
}
