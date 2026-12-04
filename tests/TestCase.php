<?php

namespace Daworks\SimpleNEasyNotification\Tests;

use Daworks\SimpleNEasyNotification\Http\ApiClient;
use Daworks\SimpleNEasyNotification\Package;
use Daworks\SimpleNEasyNotification\SensServiceProvider;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Orchestra\Testbench\TestCase as Orchestra;
use Psr\Http\Message\RequestInterface;

/**
 * 모든 테스트는 HTTP 를 MockHandler 로 막는다. 실제 SENS 로 나가는 요청은 없다.
 */
abstract class TestCase extends Orchestra
{
    /** @var array<int, array{request: RequestInterface}> */
    protected array $history = [];

    public const SMS_SERVICE_ID = 'ncp:sms:kr:000000000000:test';

    public const BIZ_SERVICE_ID = 'ncp:kkobizmsg:kr:0000000:test';

    public const MAIL_SERVICE_ID = 'ncp:mail:kr:000000000000:main';

    protected function getPackageProviders($app): array
    {
        return [SensServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set(Package::CONFIG.'.access_key', 'test-access-key');
        $app['config']->set(Package::CONFIG.'.secret_key', 'test-secret-key');
        $app['config']->set(Package::CONFIG.'.sms.service_id', self::SMS_SERVICE_ID);
        $app['config']->set(Package::CONFIG.'.sms.from', '021234567');
        $app['config']->set(Package::CONFIG.'.alimtalk.service_id', self::BIZ_SERVICE_ID);
        $app['config']->set(Package::CONFIG.'.alimtalk.channel_id', '@testchannel');
        $app['config']->set(Package::CONFIG.'.brand_message.service_id', self::BIZ_SERVICE_ID);
        $app['config']->set(Package::CONFIG.'.brand_message.channel_id', '@testchannel');
        $app['config']->set(Package::CONFIG.'.mail.service_id', self::MAIL_SERVICE_ID);

        $app['config']->set('mail.default', 'ncloud');
        $app['config']->set('mail.mailers.ncloud', ['transport' => 'ncloud']);
        $app['config']->set('mail.from', ['address' => 'noreply@example.com', 'name' => '테스트']);
    }

    /**
     * 응답을 차례로 돌려주는 HTTP 클라이언트를 끼운다.
     *
     * @param  array<int, Response|\Throwable>  $responses
     */
    protected function fakeHttp(array $responses): void
    {
        $this->history = [];

        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));

        $this->app->make(ApiClient::class)->setHttpClient(new Client(['handler' => $stack]));
    }

    protected static function jsonResponse(int $status, array $body, array $headers = []): Response
    {
        return new Response($status, ['Content-Type' => 'application/json'] + $headers, json_encode($body));
    }

    protected function request(int $index = 0): RequestInterface
    {
        $this->assertArrayHasKey($index, $this->history, "요청 #{$index} 이 없습니다.");

        return $this->history[$index]['request'];
    }

    /** @return array<string, mixed> */
    protected function requestJson(int $index = 0): array
    {
        return json_decode((string) $this->request($index)->getBody(), true);
    }

    /** 경로+쿼리. 서명 대상과 같은 문자열이다. */
    protected function requestTarget(int $index = 0): string
    {
        $uri = $this->request($index)->getUri();

        return $uri->getPath().($uri->getQuery() !== '' ? '?'.$uri->getQuery() : '');
    }
}
