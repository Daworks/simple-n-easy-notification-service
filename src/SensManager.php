<?php

namespace Daworks\SimpleNEasyNotification;

use Daworks\SimpleNEasyNotification\AlimTalk\AlimTalkClient;
use Daworks\SimpleNEasyNotification\BrandMessage\BrandMessageClient;
use Daworks\SimpleNEasyNotification\Mail\MailClient;
use Daworks\SimpleNEasyNotification\Sms\SmsClient;
use Illuminate\Contracts\Container\Container;

/**
 * 서비스별 클라이언트 진입점. Sens 파사드가 이 객체를 가리킨다.
 *
 *     Sens::sms()->send(SmsMessage::create('...')->to('01012345678'));
 *     Sens::mail()->findRequest($requestId);
 */
class SensManager
{
    public function __construct(protected Container $app)
    {
    }

    public function sms(): SmsClient
    {
        return $this->app->make(SmsClient::class);
    }

    public function alimTalk(): AlimTalkClient
    {
        return $this->app->make(AlimTalkClient::class);
    }

    public function brandMessage(): BrandMessageClient
    {
        return $this->app->make(BrandMessageClient::class);
    }

    public function mail(): MailClient
    {
        return $this->app->make(MailClient::class);
    }
}
