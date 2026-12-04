<?php

namespace Daworks\SimpleNEasyNotification\AlimTalk;

use Daworks\SimpleNEasyNotification\Http\ApiResponse;
use Daworks\SimpleNEasyNotification\Package;
use Daworks\SimpleNEasyNotification\Support\RoutesToPhone;
use Illuminate\Notifications\Notification;

/**
 * 카카오 알림톡 알림 채널.
 *
 * 알림 클래스에 toAlimTalk($notifiable) 를 두고 AlimTalkMessage 를 돌려준다.
 * 수신 번호는 routeNotificationForAlimtalk(), 없으면 routeNotificationForSms() 에서 찾는다.
 */
class AlimTalkChannel
{
    use RoutesToPhone;

    public function __construct(protected AlimTalkClient $client)
    {
    }

    public function send(object $notifiable, Notification $notification): ?ApiResponse
    {
        /** @var AlimTalkMessage|array<string, mixed> $message */
        $message = $notification->toAlimTalk($notifiable);

        if ($message instanceof AlimTalkMessage && ! $message->hasRecipients()) {
            $phones = $this->resolvePhones(
                $notifiable,
                $notification,
                ['alimtalk', Package::CHANNEL_ALIMTALK, static::class, 'sms']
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
