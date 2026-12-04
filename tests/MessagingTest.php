<?php

namespace Daworks\SimpleNEasyNotification\Tests;

use Daworks\SimpleNEasyNotification\AlimTalk\AlimTalkMessage;
use Daworks\SimpleNEasyNotification\BrandMessage\BrandMessage;
use Daworks\SimpleNEasyNotification\BrandMessage\BrandMessageClient;
use Daworks\SimpleNEasyNotification\Exceptions\SensException;
use Daworks\SimpleNEasyNotification\Facades\Sens;
use Daworks\SimpleNEasyNotification\Package;
use Daworks\SimpleNEasyNotification\Sms\SmsMessage;

class MessagingTest extends TestCase
{
    public function test_sms_type_is_chosen_from_content(): void
    {
        $this->assertSame('SMS', SmsMessage::create(str_repeat('가', 45))->resolveType());
        $this->assertSame('LMS', SmsMessage::create(str_repeat('가', 46))->resolveType());
        $this->assertSame('LMS', SmsMessage::create('짧음')->subject('제목')->resolveType());
        $this->assertSame('MMS', SmsMessage::create('사진')->attach('a.jpg', 'x')->resolveType());
        $this->assertSame('LMS', SmsMessage::create('짧음')->type('lms')->resolveType());
    }

    public function test_sms_send_uses_configured_sender(): void
    {
        $this->fakeHttp([self::jsonResponse(202, ['requestId' => 'R-1', 'statusCode' => '202', 'statusName' => 'success'])]);

        $response = Sens::sms()->send(SmsMessage::create('인증번호 123456')->to('010-1234-5678'));

        $this->assertSame('R-1', $response->requestId());
        $this->assertSame('POST', $this->request()->getMethod());
        $this->assertSame('/sms/v2/services/'.self::SMS_SERVICE_ID.'/messages', $this->requestTarget());
        $this->assertSame([
            'type' => 'SMS',
            'contentType' => 'COMM',
            'countryCode' => '82',
            'content' => '인증번호 123456',
            'messages' => [['to' => '01012345678']],
            'from' => '021234567',
        ], $this->requestJson());
    }

    public function test_sms_without_sender_is_refused_before_calling(): void
    {
        $this->app['config']->set(Package::CONFIG.'.sms.from', null);
        $this->fakeHttp([]);

        $this->expectException(SensException::class);
        $this->expectExceptionMessage('sms.from');

        Sens::sms()->send(SmsMessage::create('x')->to('01000000000'));
    }

    public function test_mms_uploads_the_image_first(): void
    {
        $this->fakeHttp([
            self::jsonResponse(200, ['fileId' => 'F-1']),
            self::jsonResponse(202, ['requestId' => 'R-2']),
        ]);

        Sens::sms()->send(SmsMessage::create('사진')->subject('제목')->attach('a.jpg', 'JPEGDATA')->to('01000000000'));

        $this->assertSame('/sms/v2/services/'.self::SMS_SERVICE_ID.'/files', $this->requestTarget(0));
        $this->assertSame(['fileName' => 'a.jpg', 'fileBody' => base64_encode('JPEGDATA')], $this->requestJson(0));

        $sent = $this->requestJson(1);
        $this->assertSame('MMS', $sent['type']);
        $this->assertSame([['fileId' => 'F-1']], $sent['files']);
    }

    public function test_sms_reservation_cancel(): void
    {
        $this->fakeHttp([new \GuzzleHttp\Psr7\Response(204)]);

        Sens::sms()->cancelReservation('RESERVE-1');

        $this->assertSame('DELETE', $this->request()->getMethod());
        $this->assertSame('/sms/v2/services/'.self::SMS_SERVICE_ID.'/reservations/RESERVE-1', $this->requestTarget());
    }

    public function test_alimtalk_payload(): void
    {
        $this->fakeHttp([self::jsonResponse(202, ['requestId' => 'A-1'])]);

        Sens::alimTalk()->send(
            AlimTalkMessage::create('ORDER_DONE')
                ->content('주문이 완료되었습니다.')
                ->linkButton('주문 확인', 'https://example.com/m', 'https://example.com/pc')
                ->failover(['type' => 'LMS', 'from' => '021234567'])
                ->to('01011112222')
                ->to('01033334444', ['content' => '다른 내용'])
                ->reserve('2026-12-24 09:00')
        );

        $this->assertSame('/alimtalk/v2/services/'.self::BIZ_SERVICE_ID.'/messages', $this->requestTarget());

        $body = $this->requestJson();
        $this->assertSame('@testchannel', $body['plusFriendId']);
        $this->assertSame('ORDER_DONE', $body['templateCode']);
        $this->assertSame('2026-12-24 09:00', $body['reserveTime']);
        $this->assertSame('Asia/Seoul', $body['reserveTimeZone']);
        $this->assertCount(2, $body['messages']);
        $this->assertSame([
            'countryCode' => '82',
            'to' => '01011112222',
            'content' => '주문이 완료되었습니다.',
            'buttons' => [['type' => 'WL', 'name' => '주문 확인', 'linkMobile' => 'https://example.com/m', 'linkPc' => 'https://example.com/pc']],
            'useSmsFailover' => true,
            'failoverConfig' => ['type' => 'LMS', 'from' => '021234567'],
        ], $body['messages'][0]);
        $this->assertSame('다른 내용', $body['messages'][1]['content']);
    }

    public function test_alimtalk_list_uses_configured_channel(): void
    {
        $this->fakeHttp([self::jsonResponse(200, ['messages' => []])]);

        Sens::alimTalk()->findMessages(['requestStartTime' => '2026-12-01 00:00:00', 'requestEndTime' => '2026-12-02 00:00:00']);

        $this->assertSame(
            '/alimtalk/v2/services/'.self::BIZ_SERVICE_ID.'/messages?requestStartTime=2026-12-01%2000%3A00%3A00&requestEndTime=2026-12-02%2000%3A00%3A00&plusFriendId=@testchannel',
            $this->requestTarget()
        );
    }

    public function test_brand_message_free_form(): void
    {
        $this->fakeHttp([self::jsonResponse(202, ['requestId' => 'B-1', 'messages' => [['messageId' => 'm-1']]])]);

        $response = Sens::brandMessage()->send(
            BrandMessage::create(BrandMessage::IMAGE)
                ->targeting('m')
                ->content('12월 혜택')
                ->image('IMG-1', 'https://img.example/1.jpg')
                ->coupon('10% 할인 쿠폰', '이번 주만', ['linkMobile' => 'https://example.com/c'])
                ->to('01011112222')
        );

        $this->assertSame('m-1', $response->get('messages.0.messageId'));
        $this->assertSame('/brandmessage/v2/services/'.self::BIZ_SERVICE_ID.'/messages', $this->requestTarget());

        $body = $this->requestJson();
        $this->assertSame('IMAGE', $body['messageType']);
        $this->assertSame('M', $body['targeting']);
        $this->assertSame('@testchannel', $body['plusFriendId']);
        $this->assertArrayNotHasKey('isAdult', $body);
        $this->assertSame(['imageId' => 'IMG-1', 'imageLink' => 'https://img.example/1.jpg'], $body['messages'][0]['image']);
        $this->assertSame('10% 할인 쿠폰', $body['messages'][0]['coupon']['title']);
    }

    public function test_brand_message_template_with_per_recipient_parameters(): void
    {
        $this->fakeHttp([self::jsonResponse(202, ['requestId' => 'B-2'])]);

        Sens::brandMessage()->send(
            BrandMessage::create()
                ->template('TPL-1')
                ->adult(false)
                ->to('01011112222', ['templateParameters' => ['이름' => '홍길동']])
                ->to('01033334444', ['templateParameters' => ['이름' => '김철수']])
        );

        $body = $this->requestJson();
        $this->assertSame('TPL-1', $body['templateCode']);
        $this->assertFalse($body['isAdult']);
        $this->assertSame(['이름' => '김철수'], $body['messages'][1]['templateParameters']);
    }

    public function test_brand_message_image_upload_is_multipart(): void
    {
        $this->fakeHttp([self::jsonResponse(200, ['imageId' => 'IMG-9', 'imageUrl' => 'https://img.example/9.jpg'])]);

        $response = Sens::brandMessage()->uploadImage('banner.jpg', 'JPEGDATA', BrandMessageClient::IMAGE_WIDE);

        $this->assertSame('IMG-9', $response['imageId']);
        $this->assertSame('/brandmessage/v2/services/'.self::BIZ_SERVICE_ID.'/images', $this->requestTarget());
        $this->assertStringStartsWith('multipart/form-data; boundary=', $this->request()->getHeaderLine('Content-Type'));

        $raw = (string) $this->request()->getBody();
        $this->assertStringContainsString('name="imageType"', $raw);
        $this->assertStringContainsString('WIDE', $raw);
        $this->assertStringContainsString('filename="banner.jpg"', $raw);
    }

    public function test_brand_message_templates_paging(): void
    {
        $this->fakeHttp([self::jsonResponse(200, ['items' => [], 'hasNext' => false])]);

        Sens::brandMessage()->templates(['pageIndex' => 1, 'pageSize' => 50]);

        $this->assertSame(
            '/brandmessage/v2/services/'.self::BIZ_SERVICE_ID.'/templates?pageIndex=1&pageSize=50&plusFriendId=@testchannel',
            $this->requestTarget()
        );
    }

    public function test_reserve_converts_date_objects_to_the_reservation_time_zone(): void
    {
        $utc = new \DateTimeImmutable('2026-12-24 00:00', new \DateTimeZone('UTC'));

        $this->assertSame('2026-12-24 09:00', SmsMessage::create('x')->reserve($utc)->toArray()['reserveTime']);
        $this->assertSame('2026-12-24 09:00', AlimTalkMessage::create('T')->reserve($utc)->toArray()['reserveTime']);
        $this->assertSame('2026-12-24 08:00', SmsMessage::create('x')->reserve('2026-12-24 08:00')->toArray()['reserveTime']);
    }
}
