# Simple & Easy Notification Service for Laravel

네이버 클라우드 Simple & Easy Notification Service(SENS)로 문자·카카오 메시지·메일을 보내는 라라벨 패키지입니다.

## 기능

| 종류 | 라라벨에서 쓰는 방법 |
| --- | --- |
| SMS · LMS · MMS | 알림 채널 `SmsChannel` (`sens-sms`), `Sens::sms()` |
| 카카오 알림톡 | 알림 채널 `AlimTalkChannel` (`sens-alimtalk`), `Sens::alimTalk()` |
| 카카오 브랜드 메시지 | 알림 채널 `BrandMessageChannel` (`sens-brand-message`), `Sens::brandMessage()` |
| 메일 | 메일 transport `ncloud` (`Mail::`, Mailable, 메일 알림), `Sens::mail()` |

- 인증키 하나를 모든 서비스가 함께 쓰고, 서비스 ID와 발신 정보는 서비스별로 설정합니다.
- 발송 결과 조회, 예약 조회·취소, MMS 이미지 업로드, 브랜드 메시지 템플릿 조회·이미지 업로드를 지원합니다.
- SMS 종류를 정하지 않으면 내용에 맞춰 SMS·LMS·MMS 중에서 고릅니다.

## 요구 사항

- PHP 8.2 이상
- Laravel 11, 12, 13 (Laravel 11은 지원이 끝나 composer 보안 차단에 걸릴 수 있습니다)
- Guzzle 7 또는 8 (Guzzle 8은 Laravel 13에서만 설치됩니다)

## 설치

```bash
composer require daworks/simple-n-easy-notification-service
php artisan vendor:publish --tag=simple-n-easy-notification-config
```

`.env`에 쓰는 서비스의 값만 넣습니다.

```dotenv
NCLOUD_ACCESS_KEY=
NCLOUD_SECRET_KEY=

SENS_SMS_SERVICE_ID=
SENS_SMS_FROM=

SENS_BIZ_SERVICE_ID=        # 알림톡·브랜드 메시지 공용
SENS_KAKAO_CHANNEL_ID=      # @채널아이디

SENS_MAIL_SERVICE_ID=
```

브랜드 메시지에 다른 서비스 ID나 채널을 쓸 때는 `SENS_BRAND_SERVICE_ID`, `SENS_BRAND_CHANNEL_ID`를 따로 넣습니다.

메일은 `config/mail.php`에 메일러를 추가합니다.

```php
'mailers' => [
    'ncloud' => [
        'transport' => 'ncloud',
    ],
],
```

```dotenv
MAIL_MAILER=ncloud
```

## 사용 방법

### 알림 채널

```php
use Daworks\SimpleNEasyNotification\AlimTalk\AlimTalkChannel;
use Daworks\SimpleNEasyNotification\AlimTalk\AlimTalkMessage;
use Daworks\SimpleNEasyNotification\BrandMessage\BrandMessage;
use Daworks\SimpleNEasyNotification\BrandMessage\BrandMessageChannel;
use Daworks\SimpleNEasyNotification\Sms\SmsChannel;
use Daworks\SimpleNEasyNotification\Sms\SmsMessage;

class OrderShipped extends Notification
{
    public function via(object $notifiable): array
    {
        return [SmsChannel::class, AlimTalkChannel::class];   // 또는 ['sens-sms', 'sens-alimtalk']
    }

    public function toSms(object $notifiable): SmsMessage
    {
        return SmsMessage::create('주문하신 상품이 출발했습니다.');
    }

    public function toAlimTalk(object $notifiable): AlimTalkMessage
    {
        return AlimTalkMessage::create('ORDER_SHIPPED')
            ->content("{$notifiable->name}님, 주문하신 상품이 출발했습니다.")
            ->linkButton('배송 조회', 'https://example.com/orders/1')
            ->failover();                       // 카카오톡으로 못 받으면 문자로
    }

    public function toBrandMessage(object $notifiable): BrandMessage
    {
        return BrandMessage::create()
            ->content('12월 회원 혜택을 확인하세요.')
            ->linkButton('혜택 보기', 'https://example.com/events');
    }
}
```

수신 번호는 메시지에 `to()`를 쓰지 않으면 모델에서 찾습니다. 알림톡과 브랜드 메시지는 전용 라우트가 없으면 SMS 라우트를 씁니다.

```php
public function routeNotificationForSms(): ?string
{
    return $this->phone;
}

// 모델 없이 보낼 때
Notification::route('sms', '01012345678')->notify(new OrderShipped);
```

`NotificationSent` 이벤트의 `$event->response`로 발송 응답(`requestId()` 등)을 받을 수 있습니다.

### 메시지 빌더

```php
// SMS · LMS · MMS
SmsMessage::create('본문')
    ->subject('제목')                  // 제목이 있으면 LMS
    ->attach('photo.jpg', $jpegBytes) // 첨부가 있으면 MMS (발송 전에 자동 업로드)
    ->from('0212345678')              // 기본값: SENS_SMS_FROM
    ->advertising()                   // 광고 문자
    ->reserve(now()->addHour())       // 예약 발송
    ->to('01011112222')
    ->to('01033334444', '이 사람에게만 다른 본문');

// 알림톡: 수신자마다 다른 내용은 to()의 두 번째 인자로
AlimTalkMessage::create('TEMPLATE_CODE')
    ->content('...')
    ->to('01011112222')
    ->to('01033334444', ['content' => '...']);

// 브랜드 메시지: 자유형
BrandMessage::create(BrandMessage::IMAGE)
    ->targeting(BrandMessage::TARGET_M)
    ->content('...')
    ->image($imageId, $imageUrl)
    ->coupon('10% 할인 쿠폰', '이번 주 한정', ['linkMobile' => 'https://example.com/coupon']);

// 브랜드 메시지: 기본형(템플릿). 메시지 타입은 템플릿의 타입과 같아야 합니다.
BrandMessage::create(BrandMessage::IMAGE)
    ->template('TEMPLATE_CODE')
    ->to('01011112222', ['templateParameters' => ['이름' => '홍길동']]);
```

빌더 메서드가 없는 필드(커머스, 캐러셀, 와이드 리스트 등)는 `with([...])`로 API 필드를 그대로 넣습니다.

### 클라이언트 직접 호출

```php
use Daworks\SimpleNEasyNotification\Facades\Sens;

$response = Sens::sms()->send(SmsMessage::create('인증번호 123456')->to('01012345678'));
$response->requestId();

Sens::sms()->findByRequestId($requestId);
Sens::alimTalk()->cancelReservation($requestId);

$image = Sens::brandMessage()->uploadImage('banner.jpg', $bytes, BrandMessageClient::IMAGE_WIDE);
Sens::brandMessage()->templates(['pageIndex' => 0]);

Sens::mail()->findRequest($requestId)->get('status');
```

응답(`ApiResponse`)은 배열처럼 읽을 수 있고(`$response['requestId']`), `get('messages.0.messageId')`처럼 점 표기를 쓸 수 있습니다. 실패하면 `SensException`이 나며, `getStatusCode()`, `getErrorCode()`, `getResponseBody()`로 원인을 확인합니다.

### 메일

라라벨 메일 기능을 그대로 씁니다.

```php
Mail::to($user)->cc('manager@example.com')->send(new InvoicePaid($invoice));
```

- 받는 사람·참조·숨은 참조를 그대로 보냅니다. 참조·숨은 참조가 있으면 수신자 전체를 한 통에 담아 보냅니다.
- 받는 사람만 여럿일 때 수신자마다 따로 보내려면 `SENS_MAIL_INDIVIDUAL=true`로 둡니다.
- HTML 본문을 보내고, 텍스트 본문만 있으면 줄바꿈을 살린 HTML로 바꿔 보냅니다.
- 발송 요청 아이디는 `SentMessage::getMessageId()`로 받습니다.
- 실패하면 `TransportException`이 나므로 `failover` 메일러와 함께 쓸 수 있습니다.

발송 옵션은 헤더로 넘깁니다. 이 헤더는 메일에 실리지 않습니다.

```php
public function headers(): Headers
{
    return new Headers(text: [
        NcloudTransport::HEADER_ADVERTISING => 'true',                         // 광고 메일
        NcloudTransport::HEADER_RESERVATION => '2026-12-24T09:00:00+09:00',    // 예약 발송
    ]);
}
```

메일러마다 다른 서비스 ID를 쓰려면 메일러 설정에 `service_id`를 넣습니다.

템플릿 발송, 주소록 그룹 발송, 치환 변수처럼 Mailable로 표현하기 어려운 발송은 `Sens::mail()->send([...])`에 API 요청 바디를 그대로 넘깁니다.

#### 메일 제약

- **첨부 파일**: SENS 메일 v2 API에는 첨부 업로드 API가 없습니다(`/api/v2/files`, `/mail/v2/files`, `/mail/v2/services/{serviceId}/files` 모두 404). 그래서 기본값(`SENS_MAIL_ATTACHMENTS=legacy`)은 첨부마다 기존 Cloud Outbound Mailer 파일 API(`POST https://mail.apigw.ntruss.com/api/v1/files`)로 올리고, 받은 `fileId`를 메일 v2 발송의 `attachFileIds`에 넣습니다. 이 방식으로 보낸 메일에 첨부가 실제로 붙어 오는 것을 확인했습니다.
  - Cloud Outbound Mailer에서 **이관된 프로젝트에서만** 동작합니다. 기존 파일 API는 SENS 통합(2026-09-17) 후 **12개월 동안만** 쓸 수 있습니다.
  - 이관 프로젝트가 아니거나 기존 파일 API를 더 쓸 수 없으면 업로드가 실패하고, 메일을 보내지 않고 `TransportException`을 냅니다.
  - 파일당 10MB, 합계 20MB를 넘으면 올리기 전에 거부합니다.
  - 응답을 받지 못한 업로드(연결 실패·타임아웃)는 `SENS_MAIL_LEGACY_UPLOAD_ATTEMPTS`(기본 3)번까지 다시 올립니다. 오류 응답(4xx·5xx)은 다시 시도하지 않습니다.
  - 첨부를 막으려면 `SENS_MAIL_ATTACHMENTS=reject`로 둡니다. 첨부가 있으면 API를 부르지 않고 바로 예외를 냅니다.
  - 이미 등록한 파일 아이디는 `NcloudTransport::HEADER_ATTACH_FILE_IDS` 헤더에 쉼표로 구분해 넘길 수 있습니다.
  - 다른 업로드 방식을 쓰려면 `AttachmentUploader`를 구현한 클래스 이름을 `mail.attachments`에 넣습니다. 이 셋이 아닌 값은 설정 오류로 예외를 냅니다.
- **Reply-To와 사용자 정의 헤더**: API에 해당 필드가 없어 전달되지 않습니다.
- **`${...}` 표기**: 제목과 본문의 `${이름}`은 치환 변수로 처리됩니다. 값을 주지 않으면 발송이 거부되니 본문에 이 표기를 그대로 쓰지 마세요.

## 테스트

```bash
composer test
```

## 라이선스

MIT
