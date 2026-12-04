<?php

namespace Daworks\SimpleNEasyNotification\Tests;

use Daworks\SimpleNEasyNotification\AlimTalk\AlimTalkChannel;
use Daworks\SimpleNEasyNotification\AlimTalk\AlimTalkMessage;
use Daworks\SimpleNEasyNotification\BrandMessage\BrandMessage;
use Daworks\SimpleNEasyNotification\BrandMessage\BrandMessageChannel;
use Daworks\SimpleNEasyNotification\Http\ApiResponse;
use Daworks\SimpleNEasyNotification\Sms\SmsChannel;
use Daworks\SimpleNEasyNotification\Sms\SmsMessage;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Notifications\Notifiable;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification as NotificationFacade;

class NotificationChannelTest extends TestCase
{
    public function test_sms_channel_routes_to_notifiable_phone(): void
    {
        $this->fakeHttp([self::jsonResponse(202, ['requestId' => 'R-1'])]);

        (new Member)->notify(new OrderShipped([SmsChannel::class]));

        $body = $this->requestJson();
        $this->assertSame([['to' => '01012345678']], $body['messages']);
        $this->assertSame('배송이 시작되었습니다.', $body['content']);
    }

    public function test_channel_short_names_and_anonymous_routes(): void
    {
        $this->fakeHttp([self::jsonResponse(202, ['requestId' => 'R-1'])]);

        NotificationFacade::route('sms', '010-9999-8888')->notify(new OrderShipped(['sens-sms']));

        $this->assertSame([['to' => '01099998888']], $this->requestJson()['messages']);
    }

    public function test_alimtalk_falls_back_to_sms_route(): void
    {
        $this->fakeHttp([self::jsonResponse(202, ['requestId' => 'A-1'])]);

        (new Member)->notify(new OrderShipped([AlimTalkChannel::class]));

        $body = $this->requestJson();
        $this->assertSame('SHIPPED', $body['templateCode']);
        $this->assertSame('01012345678', $body['messages'][0]['to']);
        $this->assertSame('배송이 시작되었습니다.', $body['messages'][0]['content']);
    }

    public function test_brand_message_channel(): void
    {
        $this->fakeHttp([self::jsonResponse(202, ['requestId' => 'B-1'])]);

        NotificationFacade::route('brand_message', '01077776666')->notify(new OrderShipped(['sens-brand-message']));

        $body = $this->requestJson();
        $this->assertSame('TEXT', $body['messageType']);
        $this->assertSame('01077776666', $body['messages'][0]['to']);
    }

    public function test_recipients_set_on_message_win_over_routes(): void
    {
        $this->fakeHttp([self::jsonResponse(202, ['requestId' => 'R-1'])]);

        (new Member)->notify(new OrderShipped([SmsChannel::class], '01000001111'));

        $this->assertSame([['to' => '01000001111']], $this->requestJson()['messages']);
    }

    public function test_no_route_means_no_call(): void
    {
        $this->fakeHttp([]);

        (new Member(phone: null))->notify(new OrderShipped([SmsChannel::class]));

        $this->assertSame([], $this->history);
    }

    public function test_response_reaches_notification_sent_event(): void
    {
        $this->fakeHttp([self::jsonResponse(202, ['requestId' => 'R-7'])]);

        $captured = null;
        Event::listen(NotificationSent::class, function (NotificationSent $event) use (&$captured) {
            $captured = $event->response;
        });

        (new Member)->notify(new OrderShipped([SmsChannel::class]));

        $this->assertInstanceOf(ApiResponse::class, $captured);
        $this->assertSame('R-7', $captured->requestId());
    }
}

class Member
{
    use Notifiable;

    public function __construct(public ?string $phone = '010-1234-5678')
    {
    }

    public function routeNotificationForSms(): ?string
    {
        return $this->phone;
    }

    public function getKey(): int
    {
        return 1;
    }
}

class OrderShipped extends Notification
{
    public function __construct(private array $channels, private ?string $to = null)
    {
    }

    public function via(object $notifiable): array
    {
        return $this->channels;
    }

    public function toSms(object $notifiable): SmsMessage
    {
        $message = SmsMessage::create('배송이 시작되었습니다.');

        return $this->to ? $message->to($this->to) : $message;
    }

    public function toAlimTalk(object $notifiable): AlimTalkMessage
    {
        return AlimTalkMessage::create('SHIPPED')->content('배송이 시작되었습니다.');
    }

    public function toBrandMessage(object $notifiable): BrandMessage
    {
        return BrandMessage::create()->content('배송이 시작되었습니다.');
    }
}
