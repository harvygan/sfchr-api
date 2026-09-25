<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Event;
use App\Services\FirebaseNotificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

final class SendEventUpdatedPushNotification implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(public readonly int $eventId) {}

    public function backoff(): array
    {
        return [10, 30, 90];
    }

    public function handle(FirebaseNotificationService $notifications): void
    {
        Log::info('[FCM] Event update push job started.', ['event_id' => $this->eventId]);
        $event = Event::find($this->eventId);
        if (! $event) {
            Log::warning('Event update push notification skipped: event no longer exists.', ['event_id' => $this->eventId]);
            return;
        }

        try {
            $result = $notifications->sendEventUpdated($event);
            Log::info('[FCM] Event update push job finished.', ['event_id' => $this->eventId, ...$result]);
        } catch (Throwable $exception) {
            Log::error('[FCM] Event update push job failed; queue retry may follow.', [
                'event_id' => $this->eventId,
                'error' => $exception->getMessage(),
            ]);
            throw $exception;
        }
    }

    public function failed(Throwable $exception): void
    {
        Log::error('Event update push notification job failed.', [
            'event_id' => $this->eventId,
            'error' => $exception->getMessage(),
        ]);
    }
}
