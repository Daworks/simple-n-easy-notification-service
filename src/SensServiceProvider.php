<?php

namespace Daworks\SimpleNEasyNotification;

use Daworks\SimpleNEasyNotification\AlimTalk\AlimTalkChannel;
use Daworks\SimpleNEasyNotification\Exceptions\SensException;
use Daworks\SimpleNEasyNotification\AlimTalk\AlimTalkClient;
use Daworks\SimpleNEasyNotification\BrandMessage\BrandMessageChannel;
use Daworks\SimpleNEasyNotification\BrandMessage\BrandMessageClient;
use Daworks\SimpleNEasyNotification\Http\ApiClient;
use Daworks\SimpleNEasyNotification\Mail\Attachments\AttachmentUploader;
use Daworks\SimpleNEasyNotification\Mail\Attachments\LegacyFileUploader;
use Daworks\SimpleNEasyNotification\Mail\Attachments\RejectAttachments;
use Daworks\SimpleNEasyNotification\Mail\MailClient;
use Daworks\SimpleNEasyNotification\Mail\NcloudTransport;
use Daworks\SimpleNEasyNotification\Sms\SmsChannel;
use Daworks\SimpleNEasyNotification\Sms\SmsClient;
use Illuminate\Contracts\Container\Container;
use Illuminate\Mail\MailManager;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\ServiceProvider;

class SensServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/'.Package::CONFIG.'.php', Package::CONFIG);

        $this->app->singleton(ApiClient::class, fn (Container $app) => new ApiClient(static::config($app)));

        $this->app->bind(SmsClient::class, fn (Container $app) => new SmsClient(
            $app->make(ApiClient::class),
            static::config($app, 'sms')
        ));

        $this->app->bind(AlimTalkClient::class, fn (Container $app) => new AlimTalkClient(
            $app->make(ApiClient::class),
            static::config($app, 'alimtalk')
        ));

        $this->app->bind(BrandMessageClient::class, fn (Container $app) => new BrandMessageClient(
            $app->make(ApiClient::class),
            static::config($app, 'brand_message')
        ));

        $this->app->bind(MailClient::class, fn (Container $app) => new MailClient(
            $app->make(ApiClient::class),
            static::config($app, 'mail')
        ));

        $this->app->singleton(Package::BINDING, fn (Container $app) => new SensManager($app));
        $this->app->alias(Package::BINDING, SensManager::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/'.Package::CONFIG.'.php' => $this->app->configPath(Package::CONFIG.'.php'),
            ], Package::CONFIG.'-config');
        }

        $this->registerMailTransport();
        $this->registerNotificationChannels();
    }

    /**
     * config/mail.php 의 mailers 에서 'transport' => 'ncloud' 를 쓸 수 있게 한다.
     *
     * 라라벨 13 은 extend 콜백을 매니저에 다시 바인딩한다. 그러면 콜백 안의 $this 와
     * static:: 이 매니저를 가리키므로, 컨테이너는 캡처하고 생성은 public static 메서드에 맡긴다.
     */
    protected function registerMailTransport(): void
    {
        $app = $this->app;

        $this->callAfterResolving('mail.manager', function (MailManager $manager) use ($app) {
            $manager->extend(Package::MAIL_TRANSPORT, function (array $config = []) use ($app) {
                return SensServiceProvider::createMailTransport($app, $config);
            });
        });
    }

    /**
     * 메일러 설정에 service_id·individual·attachments·lang 을 주면 패키지 설정보다 우선한다.
     *
     * @param  array<string, mixed>  $mailerConfig  config('mail.mailers.<이름>')
     */
    public static function createMailTransport(Container $app, array $mailerConfig = []): NcloudTransport
    {
        $config = array_replace(
            static::config($app, 'mail'),
            array_intersect_key($mailerConfig, array_flip(['service_id', 'individual', 'attachments', 'lang', 'legacy_file_url', 'legacy_upload_attempts']))
        );

        return new NcloudTransport(
            new MailClient($app->make(ApiClient::class), $config),
            static::attachmentUploader($app, $config),
            filter_var($config['individual'] ?? false, FILTER_VALIDATE_BOOLEAN),
        );
    }

    /**
     * via() 에서 클래스 이름 대신 짧은 이름(sens-sms 등)을 쓸 수 있게 한다.
     */
    protected function registerNotificationChannels(): void
    {
        $this->callAfterResolving(ChannelManager::class, function (ChannelManager $manager) {
            $manager->extend(Package::CHANNEL_SMS, fn ($app) => $app->make(SmsChannel::class));
            $manager->extend(Package::CHANNEL_ALIMTALK, fn ($app) => $app->make(AlimTalkChannel::class));
            $manager->extend(Package::CHANNEL_BRAND_MESSAGE, fn ($app) => $app->make(BrandMessageChannel::class));
        });
    }

    /**
     * mail.attachments 값: legacy(기본, 비어 있을 때도), reject, 또는 AttachmentUploader 구현 클래스 이름.
     *
     * @param  array<string, mixed>  $mailConfig
     *
     * @throws SensException 알 수 없는 값일 때. 오타로 첨부 처리 방식이 바뀌지 않게 막는다.
     */
    protected static function attachmentUploader(Container $app, array $mailConfig): AttachmentUploader
    {
        $mode = trim((string) ($mailConfig['attachments'] ?? ''));

        if (strtolower($mode) === 'reject') {
            return new RejectAttachments;
        }

        if ($mode === '' || strtolower($mode) === 'legacy') {
            return new LegacyFileUploader(
                $app->make(ApiClient::class),
                (string) ($mailConfig['legacy_file_url'] ?? '') ?: LegacyFileUploader::DEFAULT_URL,
                (int) ($mailConfig['legacy_upload_attempts'] ?? LegacyFileUploader::DEFAULT_ATTEMPTS)
            );
        }

        if (is_a($mode, AttachmentUploader::class, true)) {
            return $app->make($mode);
        }

        throw new SensException(sprintf(
            'mail.attachments 값 [%s] 을(를) 알 수 없습니다. legacy, reject 또는 %s 구현 클래스 이름을 쓰세요.',
            $mode,
            AttachmentUploader::class
        ));
    }

    /**
     * @return array<string, mixed>
     */
    protected static function config(Container $app, ?string $section = null): array
    {
        $key = Package::CONFIG.($section === null ? '' : '.'.$section);

        return (array) $app->make('config')->get($key, []);
    }
}
