<?php

namespace Daworks\SimpleNEasyNotification\Tests;

use Daworks\SimpleNEasyNotification\Exceptions\SensException;
use Daworks\SimpleNEasyNotification\Facades\Sens;
use Daworks\SimpleNEasyNotification\Mail\Attachments\AttachmentUploader;
use Daworks\SimpleNEasyNotification\Mail\NcloudTransport;
use Daworks\SimpleNEasyNotification\Package;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Message;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mime\Email;

class MailTransportTest extends TestCase
{
    protected function accepted(string $requestId = '20261204-R-1'): \GuzzleHttp\Psr7\Response
    {
        return self::jsonResponse(202, ['requestId' => $requestId, 'requestCount' => 1, 'createDateTime' => '2026-12-04T10:00:00+09:00']);
    }

    public function test_raw_text_mail_is_sent_through_v2_api(): void
    {
        $this->fakeHttp([$this->accepted()]);

        $sent = Mail::raw("첫 줄\n<둘째> 줄", function (Message $message) {
            $message->to('user@example.com', '홍길동')->subject('안내');
        });

        $this->assertSame('POST', $this->request()->getMethod());
        $this->assertSame('/mail/v2/services/'.self::MAIL_SERVICE_ID.'/requests', $this->requestTarget());
        $this->assertSame('sens.apigw.ntruss.com', $this->request()->getUri()->getHost());
        $this->assertSame('ko-KR', $this->request()->getHeaderLine('x-ncp-lang'));

        $this->assertSame([
            'senderAddress' => 'noreply@example.com',
            'senderName' => '테스트',
            'title' => '안내',
            'body' => "첫 줄<br>\n&lt;둘째&gt; 줄",
            'recipients' => [['address' => 'user@example.com', 'name' => '홍길동', 'type' => 'TO']],
            'individual' => false,
            'advertising' => false,
        ], $this->requestJson());

        $this->assertSame('20261204-R-1', $sent->getMessageId(), 'requestId 를 메시지 아이디로 남긴다.');
    }

    public function test_mailable_html_with_cc_and_bcc_forces_group_send(): void
    {
        $this->app['config']->set(Package::CONFIG.'.mail.individual', true);
        $this->fakeHttp([$this->accepted()]);

        Mail::to(['a@example.com', 'b@example.com'])
            ->cc('c@example.com')
            ->bcc('d@example.com')
            ->send(new HtmlMailable);

        $body = $this->requestJson();

        $this->assertSame('<p>안녕하세요</p>', $body['body']);
        $this->assertFalse($body['individual'], 'CC·BCC 가 있으면 개별 발송을 쓸 수 없다.');
        $this->assertSame(
            [['a@example.com', 'TO'], ['b@example.com', 'TO'], ['c@example.com', 'CC'], ['d@example.com', 'BCC']],
            array_map(fn ($r) => [$r['address'], $r['type']], $body['recipients'])
        );
    }

    public function test_individual_setting_applies_without_copies(): void
    {
        $this->app['config']->set(Package::CONFIG.'.mail.individual', true);
        $this->fakeHttp([$this->accepted()]);

        Mail::to(['a@example.com', 'b@example.com'])->send(new HtmlMailable);

        $this->assertTrue($this->requestJson()['individual']);
    }

    public function test_option_headers_become_api_fields(): void
    {
        $this->fakeHttp([$this->accepted()]);

        Mail::raw('광고', function (Message $message) {
            $message->to('user@example.com')->subject('혜택');
            $headers = $message->getSymfonyMessage()->getHeaders();
            $headers->addTextHeader(NcloudTransport::HEADER_ADVERTISING, 'true');
            $headers->addTextHeader(NcloudTransport::HEADER_RESERVATION, '2026-12-24T09:00:00+09:00');
            $headers->addTextHeader(NcloudTransport::HEADER_ATTACH_FILE_IDS, 'F-1, F-2');
        });

        $body = $this->requestJson();

        $this->assertTrue($body['advertising']);
        $this->assertTrue($body['individual'], '광고 메일은 개별 발송이어야 한다.');
        $this->assertSame('2026-12-24T09:00:00+09:00', $body['reservationDateTime']);
        $this->assertSame(['F-1', 'F-2'], $body['attachFileIds']);
    }

    public function test_attachments_are_refused_by_default_without_calling_the_api(): void
    {
        $this->fakeHttp([]);

        try {
            Mail::raw('첨부', function (Message $message) {
                $message->to('user@example.com')->subject('첨부')->attachData('PDF', 'a.pdf', ['mime' => 'application/pdf']);
            });
            $this->fail('첨부가 있으면 보내지 않아야 한다.');
        } catch (TransportException $e) {
            $this->assertInstanceOf(SensException::class, $e->getPrevious());
            $this->assertStringContainsString('a.pdf', $e->getMessage());
        }

        $this->assertSame([], $this->history);
    }

    public function test_legacy_uploader_uploads_to_the_old_file_api(): void
    {
        $this->app['config']->set(Package::CONFIG.'.mail.attachments', 'legacy');
        $this->fakeHttp([
            self::jsonResponse(201, ['tempRequestId' => 't', 'files' => [['fileId' => 'LEGACY-1', 'fileName' => 'a.pdf']]]),
            $this->accepted(),
        ]);

        Mail::raw('첨부', function (Message $message) {
            $message->to('user@example.com')->subject('첨부')->attachData('PDF', 'a.pdf', ['mime' => 'application/pdf']);
        });

        $upload = $this->request(0);
        $this->assertSame('mail.apigw.ntruss.com', $upload->getUri()->getHost());
        $this->assertSame('/api/v1/files', $this->requestTarget(0));
        $this->assertStringContainsString('name="fileList"; filename="a.pdf"', (string) $upload->getBody());

        $this->assertSame(['LEGACY-1'], $this->requestJson(1)['attachFileIds']);
    }

    public function test_custom_uploader_class_can_be_configured(): void
    {
        $this->app['config']->set(Package::CONFIG.'.mail.attachments', FakeUploader::class);
        $this->fakeHttp([$this->accepted()]);

        Mail::raw('첨부', function (Message $message) {
            $message->to('user@example.com')->subject('첨부')->attachData('PDF', 'a.pdf');
        });

        $this->assertSame(['fake-a.pdf'], $this->requestJson()['attachFileIds']);
    }

    public function test_api_error_becomes_transport_exception(): void
    {
        $this->fakeHttp([self::jsonResponse(400, ['error' => ['errorCode' => 'InvalidParameter', 'message' => 'Invalid.']])]);

        try {
            Mail::raw('x', fn (Message $m) => $m->to('user@example.com')->subject('x'));
            $this->fail('예외가 나야 한다.');
        } catch (TransportException $e) {
            $this->assertSame('[InvalidParameter] Invalid.', $e->getMessage());
            $this->assertSame('InvalidParameter', $e->getPrevious()->getErrorCode());
        }
    }

    public function test_mailer_config_overrides_service_id(): void
    {
        $this->app['config']->set('mail.mailers.marketing', ['transport' => 'ncloud', 'service_id' => 'ncp:mail:kr:1:marketing']);
        $this->fakeHttp([$this->accepted()]);

        Mail::mailer('marketing')->raw('x', fn (Message $m) => $m->to('user@example.com')->subject('x'));

        $this->assertSame('/mail/v2/services/ncp:mail:kr:1:marketing/requests', $this->requestTarget());
    }

    public function test_mail_notification_uses_the_transport(): void
    {
        $this->fakeHttp([$this->accepted()]);

        NotificationFacade::route('mail', 'user@example.com')->notify(new WelcomeMail);

        $body = $this->requestJson();
        $this->assertSame('가입을 환영합니다', $body['title']);
        $this->assertStringContainsString('<html', $body['body']);
        $this->assertSame('user@example.com', $body['recipients'][0]['address']);
    }

    public function test_payload_requires_sender(): void
    {
        $transport = $this->app->make('mail.manager')->createSymfonyTransport(['transport' => 'ncloud']);

        $this->expectException(SensException::class);

        $transport->payload((new Email)->to('user@example.com')->subject('x')->text('x'));
    }

    public function test_mail_client_lists_requests_with_repeated_status(): void
    {
        $this->fakeHttp([self::jsonResponse(200, ['requests' => [], 'totalElements' => 0], ['retry-after' => '3'])]);

        $response = Sens::mail()->findRequests([
            'fromDateTime' => '2026-12-01T00:00:00+09:00',
            'toDateTime' => '2026-12-04T00:00:00+09:00',
            'status' => ['COMPLETED', 'FAILED'],
        ]);

        $this->assertSame('3', $response->header('Retry-After'));
        $this->assertSame(
            '/mail/v2/services/'.self::MAIL_SERVICE_ID.'/requests'
            .'?fromDateTime=2026-12-01T00%3A00%3A00%2B09%3A00&toDateTime=2026-12-04T00%3A00%3A00%2B09%3A00&status=COMPLETED&status=FAILED',
            $this->requestTarget()
        );
    }

    public function test_mail_client_detail_paths(): void
    {
        $this->fakeHttp([self::jsonResponse(200, ['mails' => []]), self::jsonResponse(200, ['mailId' => 'M-1'])]);

        Sens::mail()->findMails('R-1', ['pageSize' => 100]);
        Sens::mail()->findMail('R-1', 'M-1');

        $this->assertSame('/mail/v2/services/'.self::MAIL_SERVICE_ID.'/requests/R-1/mails?pageSize=100', $this->requestTarget(0));
        $this->assertSame('/mail/v2/services/'.self::MAIL_SERVICE_ID.'/requests/R-1/mails/M-1', $this->requestTarget(1));
    }
}

class HtmlMailable extends Mailable
{
    public function build(): static
    {
        return $this->subject('HTML')->html('<p>안녕하세요</p>');
    }
}

class WelcomeMail extends Notification
{
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('가입을 환영합니다')->line('반갑습니다.');
    }
}

class FakeUploader implements AttachmentUploader
{
    public function upload(string $fileName, string $contents, ?string $contentType = null): string
    {
        return 'fake-'.$fileName;
    }
}
