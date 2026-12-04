<?php

namespace Daworks\SimpleNEasyNotification\Http;

use Daworks\SimpleNEasyNotification\Exceptions\SensException;

/**
 * 서비스(SMS·알림톡·브랜드 메시지·메일)별 클라이언트의 공통 부분.
 *
 * 서비스 아이디는 호출하는 순간에 확인한다. 설정이 비어 있어도 컨테이너가
 * 객체를 만들 수 있어야, 쓰지 않는 서비스 때문에 앱이 부팅에 실패하지 않는다.
 */
abstract class ServiceClient
{
    /**
     * @param  array<string, mixed>  $config  서비스별 설정 (예: config('...sms'))
     */
    public function __construct(
        protected ApiClient $api,
        protected array $config = [],
    ) {
    }

    /** 설정 키 이름. 오류 메시지에 쓴다. (예: sms) */
    abstract protected function configKey(): string;

    /** API 경로 접두사. (예: /sms/v2/services) */
    abstract protected function pathPrefix(): string;

    public function api(): ApiClient
    {
        return $this->api;
    }

    public function serviceId(): string
    {
        $id = (string) ($this->config['service_id'] ?? '');

        if ($id === '') {
            throw SensException::missingConfiguration($this->configKey().'.service_id');
        }

        return $id;
    }

    /** 서비스 경로 뒤에 $path 를 붙인다. */
    protected function path(string $path = ''): string
    {
        return $this->pathPrefix().'/'.$this->serviceId().$path;
    }

    /**
     * @param  array<string, mixed>  $options
     */
    protected function call(string $method, string $path, array $options = []): ApiResponse
    {
        return $this->api->request($method, $this->path($path), $options);
    }

    /** 값이 비어 있는 키를 뺀다. false·0 은 남긴다. */
    protected static function filled(array $values): array
    {
        return array_filter($values, fn ($v) => $v !== null && $v !== '' && $v !== []);
    }
}
