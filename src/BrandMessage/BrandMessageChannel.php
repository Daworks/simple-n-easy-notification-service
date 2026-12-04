<?php

namespace Daworks\SimpleNEasyNotification\BrandMessage;

use Daworks\SimpleNEasyNotification\Http\ApiResponse;
use Daworks\SimpleNEasyNotification\Package;
use Daworks\SimpleNEasyNotification\Support\RoutesToPhone;
use Illuminate\Notifications\Notification;

/**
 * 카카오 브랜드 메시지 알림 채널.
 *
 * 알림 클래스에 toBrandMessage($notifiable) 를 두고 BrandMessage 를 돌려준다.
 * 수신 번호는 routeNotificationForBrandMessage(), 없으면 routeNotificationForSms() 에서 찾는다.
 */
class BrandMessageChannel
{
    use RoutesToPhone;

    public function __construct(protected BrandMessageClient $client)
    {
    }

    public function send(object $notifiable, Notification $notification): ?ApiResponse
    {
        /** @var BrandMessage|array<string, mixed> $message */
        $message = $notification->toBrandMessage($notifiable);

        if ($message instanceof BrandMessage && ! $message->hasRecipients()) {
            $phones = $this->resolvePhones(
                $notifiable,
                $notification,
                ['brand_message', Package::CHANNEL_BRAND_MESSAGE, static::class, 'sms']
            );

            if ($phones === []) {
                return null;
            }

            foreach ($phones as $phone) {
                $message->to($phone);
            }
        }

        return $this->client->send($message);
    }
}
