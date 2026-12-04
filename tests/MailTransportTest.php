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

    public function test_attachments_use_legacy_upload_by_default(): void
    {
        $this->assertSame('legacy', config(Package::CONFIG.'.mail.attachments'));
        $this->fakeHttp([$this->legacyUploaded('DEFAULT-1'), $this->accepted()]);

        Mail::raw('첨부', fn (Message $m) => $m->to('user@example.com')->subject('첨부')->attachData('PDF', 'a.pdf'));

        $this->assertSame('/api/v1/files', $this->requestTarget(0));
        $this->assertSame(['DEFAULT-1'], $this->requestJson(1)['attachFileIds']);
    }

    public function test_empty_attachments_setting_means_legacy(): void
    {
        $this->app['config']->set(Package::CONFIG.'.mail.attachments', '');
        $this->fakeHttp([$this->legacyUploaded('EMPTY-1'), $this->accepted()]);

        Mail::raw('첨부', fn (Message $m) => $m->to('user@example.com')->subject('첨부')->attachData('PDF', 'a.pdf'));

        $this->assertSame(['EMPTY-1'], $this->requestJson(1)['attachFileIds']);
    }

    public function test_unknown_attachments_setting_is_rejected(): void
    {
        $this->app['config']->set(Package::CONFIG.'.mail.attachments', 'rejcet');

        $this->expectException(SensException::class);
        $this->expectExceptionMessage('rejcet');

        Mail::raw('x', fn (Message $m) => $m->to('user@example.com')->subject('x'));
    }

    public function test_reject_mode_refuses_attachments_without_calling_the_api(): void
    {
        $this->app['config']->set(Package::CONFIG.'.mail.attachments', 'reject');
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

    protected function legacyUploaded(string $fileId): \GuzzleHttp\Psr7\Response
    {
        return self::jsonResponse(201, ['tempRequestId' => 't', 'files' => [['fileName' => 'f', 'fileSize' => 1, 'fileId' => $fileId]]]);
    }

    protected static function connectFailure(): \GuzzleHttp\Exception\ConnectException
    {
        return new \GuzzleHttp\Exception\ConnectException(
            'cURL error 28: Operation timed out',
            new \GuzzleHttp\Psr7\Request('POST', 'https://mail.apigw.ntruss.com/api/v1/files')
        );
    }

    public function test_legacy_mode_uploads_each_attachment_then_sends_all_file_ids(): void
    {
        $this->app['config']->set(Package::CONFIG.'.mail.attachments', 'legacy');
        $this->fakeHttp([$this->legacyUploaded('LEGACY-1'), $this->legacyUploaded('LEGACY-2'), $this->accepted()]);

        Mail::raw('첨부 두 개', function (Message $message) {
            $message->to('user@example.com')->subject('첨부')
                ->attachData('PDF', 'a.pdf', ['mime' => 'application/pdf'])
                ->attachData('TXT', 'b.txt', ['mime' => 'text/plain']);
        });

        $this->assertCount(3, $this->history);
        $this->assertSame('/api/v1/files', $this->requestTarget(0));
        $this->assertSame('/api/v1/files', $this->requestTarget(1));
        $this->assertNotEmpty($this->request(0)->getHeaderLine('x-ncp-apigw-signature-v2'));
        $this->assertStringContainsString('filename="a.pdf"', (string) $this->request(0)->getBody());
        $this->assertStringContainsString('Content-Type: application/pdf', (string) $this->request(0)->getBody());
        $this->assertStringContainsString('filename="b.txt"', (string) $this->request(1)->getBody());

        $this->assertSame('/mail/v2/services/'.self::MAIL_SERVICE_ID.'/requests', $this->requestTarget(2));
        $this->assertSame(['LEGACY-1', 'LEGACY-2'], $this->requestJson(2)['attachFileIds']);
    }

    public function test_legacy_upload_is_retried_when_no_response_arrives(): void
    {
        $this->app['config']->set(Package::CONFIG.'.mail.attachments', 'legacy');
        $this->fakeHttp([self::connectFailure(), self::connectFailure(), $this->legacyUploaded('LEGACY-3'), $this->accepted()]);

        Mail::raw('첨부', function (Message $message) {
            $message->to('user@example.com')->subject('첨부')->attachData('PDF', 'a.pdf');
        });

        $this->assertCount(4, $this->history);
        $this->assertSame(['LEGACY-3'], $this->requestJson(3)['attachFileIds']);
    }

    public function test_legacy_upload_gives_up_after_configured_attempts(): void
    {
        $this->app['config']->set(Package::CONFIG.'.mail.attachments', 'legacy');
        $this->app['config']->set(Package::CONFIG.'.mail.legacy_upload_attempts', 2);
        $this->fakeHttp([self::connectFailure(), self::connectFailure(), $this->accepted()]);

        try {
            Mail::raw('첨부', fn (Message $m) => $m->to('user@example.com')->subject('첨부')->attachData('PDF', 'a.pdf'));
            $this->fail('업로드가 끝내 실패하면 예외가 나야 한다.');
        } catch (TransportException $e) {
            $this->assertStringContainsString('a.pdf', $e->getMessage());
            $this->assertStringContainsString('2회 시도', $e->getMessage());
        }

        $this->assertCount(2, $this->history, '업로드에 실패하면 발송 요청을 보내지 않는다.');
    }

    public function test_legacy_upload_error_response_is_not_retried(): void
    {
        $this->app['config']->set(Package::CONFIG.'.mail.attachments', 'legacy');
        $this->fakeHttp([self::jsonResponse(400, ['errorCode' => '77101', 'message' => 'Invalid file']), $this->accepted()]);

        try {
            Mail::raw('첨부', fn (Message $m) => $m->to('user@example.com')->subject('첨부')->attachData('PDF', 'a.pdf'));
            $this->fail('업로드 오류 응답이면 예외가 나야 한다.');
        } catch (TransportException $e) {
            $this->assertInstanceOf(SensException::class, $e->getPrevious());
            $this->assertStringContainsString('1회 시도', $e->getMessage());
        }

        $this->assertCount(1, $this->history);
    }

    public function test_legacy_mode_refuses_oversized_attachments_before_uploading(): void
    {
        $this->app['config']->set(Package::CONFIG.'.mail.attachments', 'legacy');
        $this->fakeHttp([$this->legacyUploaded('L1'), $this->legacyUploaded('L2'), $this->legacyUploaded('L3'), $this->accepted()]);

        try {
            Mail::raw('첨부', fn (Message $m) => $m->to('user@example.com')->subject('첨부')
                ->attachData(str_repeat('a', NcloudTransport::MAX_FILE_BYTES + 1), 'big.pdf'));
            $this->fail('10MB 를 넘는 첨부는 거부해야 한다.');
        } catch (TransportException $e) {
            $this->assertStringContainsString('big.pdf', $e->getMessage());
        }

        $this->assertSame([], $this->history);

        try {
            $nine = str_repeat('a', 9 * 1024 * 1024);
            Mail::raw('첨부', fn (Message $m) => $m->to('user@example.com')->subject('첨부')
                ->attachData($nine, 'a.pdf')->attachData($nine, 'b.pdf')->attachData($nine, 'c.pdf'));
            $this->fail('합계 20MB 를 넘는 첨부는 거부해야 한다.');
        } catch (TransportException $e) {
            $this->assertStringContainsString('20MB', $e->getMessage());
        }

        $this->assertCount(2, $this->history, '합계를 넘는 순간 멈추고 발송 요청은 보내지 않는다.');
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
