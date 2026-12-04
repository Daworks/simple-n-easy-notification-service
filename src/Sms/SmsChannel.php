<?php

namespace Daworks\SimpleNEasyNotification\Sms;

use Daworks\SimpleNEasyNotification\Http\ApiResponse;
use Daworks\SimpleNEasyNotification\Package;
use Daworks\SimpleNEasyNotification\Support\RoutesToPhone;
use Illuminate\Notifications\Notification;

/**
 * SMS·LMS·MMS 알림 채널.
 *
 * 알림 클래스에 toSms($notifiable) 를 두고 SmsMessage 나 문자열을 돌려준다.
 * 수신 번호는 메시지에 to() 가 없으면 notifiable 의 routeNotificationForSms() 에서 찾는다.
 *
 * 돌려준 응답은 라라벨이 NotificationSent 이벤트의 $response 로 넘긴다.
 */
class SmsChannel
{
    use RoutesToPhone;

    public function __construct(protected SmsClient $client)
    {
    }

    public function send(object $notifiable, Notification $notification): ?ApiResponse
    {
        $message = $notification->toSms($notifiable);

        if (is_string($message)) {
            $message = new SmsMessage($message);
        }

        if ($message instanceof SmsMessage && ! $message->hasRecipients()) {
            $phones = $this->resolvePhones($notifiable, $notification, ['sms', Package::CHANNEL_SMS, static::class]);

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
