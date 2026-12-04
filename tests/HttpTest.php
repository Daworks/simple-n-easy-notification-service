<?php

namespace Daworks\SimpleNEasyNotification\Tests;

use Daworks\SimpleNEasyNotification\Exceptions\SensException;
use Daworks\SimpleNEasyNotification\Facades\Sens;
use Daworks\SimpleNEasyNotification\Http\ApiClient;
use Daworks\SimpleNEasyNotification\Http\Signer;
use Daworks\SimpleNEasyNotification\Package;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;

class HttpTest extends TestCase
{
    public function test_signature_matches_the_ncloud_algorithm(): void
    {
        $signer = new Signer('access', 'secret');

        $expected = base64_encode(hash_hmac('sha256', "POST /sms/v2/services/x/messages\n1700000000000\naccess", 'secret', true));

        $this->assertSame($expected, $signer->sign('post', '/sms/v2/services/x/messages', '1700000000000'));
    }

    public function test_signed_path_is_exactly_the_path_sent_including_colons_and_query(): void
    {
        $this->fakeHttp([self::jsonResponse(200, ['messages' => []])]);

        Sens::alimTalk()->findMessages(['requestStartTime' => '2026-12-01 00:00:00']);

        $request = $this->request();
        $target = $this->requestTarget();

        $this->assertStringContainsString(self::BIZ_SERVICE_ID, $target, '서비스 아이디의 콜론이 인코딩되면 서명이 어긋난다.');
        $this->assertStringContainsString('plusFriendId=@testchannel', $target, '@ 는 인코딩하지 않는다.');

        $signer = new Signer('test-access-key', 'test-secret-key');
        $timestamp = $request->getHeaderLine(Signer::HEADER_TIMESTAMP);

        $this->assertSame('GET', $request->getMethod());
        $this->assertSame('test-access-key', $request->getHeaderLine(Signer::HEADER_ACCESS_KEY));
        $this->assertSame(
            $signer->sign('GET', $target, $timestamp),
            $request->getHeaderLine(Signer::HEADER_SIGNATURE)
        );
    }

    public function test_sens_error_body_becomes_exception(): void
    {
        $this->fakeHttp([self::jsonResponse(403, ['status' => 403, 'error' => 'Forbidden', 'message' => "Do not have access to this 'serviceId'"])]);

        try {
            Sens::sms()->findMessage('m-1');
            $this->fail('예외가 나야 한다.');
        } catch (SensException $e) {
            $this->assertSame(403, $e->getStatusCode());
            $this->assertSame('Forbidden', $e->getErrorCode());
            $this->assertStringContainsString("Do not have access", $e->getMessage());
        }
    }

    public function test_mail_v2_error_object_becomes_exception(): void
    {
        $this->fakeHttp([self::jsonResponse(429, ['error' => [
            'errorCode' => 'ResourceQuotaExceeded',
            'message' => 'Monthly quota exceeded.',
        ]])]);

        try {
            Sens::mail()->findRequest('r-1');
            $this->fail('예외가 나야 한다.');
        } catch (SensException $e) {
            $this->assertSame(429, $e->getStatusCode());
            $this->assertSame('ResourceQuotaExceeded', $e->getErrorCode());
            $this->assertSame('[ResourceQuotaExceeded] Monthly quota exceeded.', $e->getMessage());
        }
    }

    public function test_mail_v2_field_errors_are_in_the_message(): void
    {
        $this->fakeHttp([self::jsonResponse(400, ['error' => [
            'errorCode' => 'InvalidParameter',
            'message' => 'The request contains an invalid parameter.',
            'fieldErrors' => [['field' => 'recipients', 'message' => 'must not be empty']],
        ]])]);

        $this->expectException(SensException::class);
        $this->expectExceptionMessage('recipients: must not be empty');

        Sens::mail()->send(['title' => 't']);
    }

    public function test_connection_failure_becomes_sens_exception(): void
    {
        $this->fakeHttp([new ConnectException('timed out', new Request('GET', '/'))]);

        $this->expectException(SensException::class);
        $this->expectExceptionMessage('timed out');

        Sens::sms()->findMessage('m-1');
    }

    public function test_non_json_success_body_is_rejected(): void
    {
        $this->fakeHttp([new Response(200, [], '<html>gateway</html>')]);

        $this->expectException(SensException::class);

        Sens::sms()->findMessage('m-1');
    }

    public function test_missing_keys_fail_only_when_called(): void
    {
        $this->app['config']->set(Package::CONFIG.'.access_key', null);
        $this->app->forgetInstance(ApiClient::class);

        // 클라이언트 생성은 된다.
        $client = Sens::sms();

        $this->expectException(SensException::class);
        $this->expectExceptionMessage('access_key');

        $client->findMessage('m-1');
    }

    public function test_missing_service_id_fails_with_its_config_key(): void
    {
        $this->app['config']->set(Package::CONFIG.'.mail.service_id', '');

        $this->expectException(SensException::class);
        $this->expectExceptionMessage('mail.service_id');

        Sens::mail()->findRequest('r-1');
    }

    public function test_string_timeouts_from_env_are_accepted(): void
    {
        $client = new class(['http' => ['timeout' => '7', 'connect_timeout' => 'abc']]) extends ApiClient
        {
            public function exposed(string $key, int $default): int|float
            {
                return $this->seconds($key, $default);
            }
        };

        $this->assertSame(7, $client->exposed('timeout', 10));
        $this->assertSame(5, $client->exposed('connect_timeout', 5));
    }
}
