<?php

namespace Daworks\SimpleNEasyNotification\Support;

use Illuminate\Notifications\Notification;

/**
 * 알림 채널이 수신 번호를 찾는 방법.
 *
 * 메시지에 수신자를 직접 넣지 않았으면 notifiable 의 라우트에서 찾는다.
 * 이름 후보를 차례로 보고 처음 나온 값을 쓴다. 예를 들어 알림톡 채널은
 * routeNotificationForAlimtalk() → Notification::route('sens-alimtalk', ...)
 * → Notification::route(AlimTalkChannel::class, ...) → routeNotificationForSms() 순으로 본다.
 */
trait RoutesToPhone
{
    /**
     * @param  array<int, string>  $names
     * @return array<int, string>
     */
    protected function resolvePhones(object $notifiable, Notification $notification, array $names): array
    {
        if (! method_exists($notifiable, 'routeNotificationFor')) {
            return [];
        }

        foreach ($names as $name) {
            $route = $notifiable->routeNotificationFor($name, $notification);

            if (! empty($route)) {
                return array_values(array_filter(array_map('strval', (array) $route)));
            }
        }

        return [];
    }
}
