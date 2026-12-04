<?php

namespace Daworks\SimpleNEasyNotification\Http;

use Daworks\SimpleNEasyNotification\Exceptions\SensException;
use GuzzleHttp\Client;
use Throwable;

/**
 * SENS API 공통 HTTP 클라이언트.
 *
 * 서명·타임아웃·오류 해석을 한곳에서 처리한다. 서비스별 클라이언트
 * (SMS·알림톡·브랜드 메시지·메일)는 이 클래스로만 API 를 부른다.
 *
 * Guzzle 7·8 의 예외 계층이 다르므로 http_errors 를 끄고 상태 코드를 직접 본다.
 * 그래서 Guzzle 예외는 응답을 받지 못한 경우(연결 실패·타임아웃)에만 생긴다.
 */
class ApiClient
{
    public const DEFAULT_BASE_URL = 'https://sens.apigw.ntruss.com';

    protected ?Client $http = null;

    /**
     * @param  array<string, mixed>  $config  config('simple-n-easy-notification')
     */
    public function __construct(protected array $config, ?Client $http = null)
    {
        $this->http = $http;
    }

    /** HTTP 클라이언트를 바꾼다. 테스트에서 MockHandler 를 끼울 때 쓴다. */
    public function setHttpClient(Client $http): static
    {
        $this->http = $http;

        return $this;
    }

    public function baseUrl(): string
    {
        $url = (string) ($this->config['base_url'] ?? '');

        return rtrim($url !== '' ? $url : self::DEFAULT_BASE_URL, '/');
    }

    /**
     * API 를 호출한다.
     *
     * options: query(배열), json(배열), multipart(Guzzle multipart 배열), headers(배열),
     * url(base_url 대신 쓸 주소. 경로를 포함할 수 있고 $path 는 그 뒤에 붙는다).
     *
     * @param  array<string, mixed>  $options
     *
     * @throws SensException
     */
    public function request(string $method, string $path, array $options = []): ApiResponse
    {
        $method = strtoupper($method);

        if (isset($options['url'])) {
            $parts = parse_url($options['url']);
            $origin = $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
            $path = ($parts['path'] ?? '/').$path;
        } else {
            $origin = $this->baseUrl();
        }

        // 서명한 문자열과 실제로 보내는 경로가 같아야 하므로 쿼리 스트링을 한 번만 만든다.
        $target = $path.$this->buildQuery($options['query'] ?? []);

        $headers = array_merge(
            ['Accept' => 'application/json'],
            $options['headers'] ?? [],
            $this->signer()->headers($method, $target)
        );

        $guzzleOptions = ['headers' => $headers, 'http_errors' => false];

        if (isset($options['multipart'])) {
            // Content-Type(경계 문자열 포함)은 Guzzle 이 만든다. 서명에는 본문이 들어가지 않는다.
            $guzzleOptions['multipart'] = $options['multipart'];
        } elseif (array_key_exists('json', $options)) {
            $guzzleOptions['headers']['Content-Type'] = 'application/json; charset=utf-8';
            $guzzleOptions['body'] = json_encode($options['json'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        }

        try {
            $response = $this->httpClient()->request($method, $origin.$target, $guzzleOptions);
        } catch (Throwable $e) {
            throw SensException::fromThrowable($e);
        }

        $status = $response->getStatusCode();
        $raw = trim((string) $response->getBody());
        $body = $raw === '' ? [] : json_decode($raw, true);

        if ($status >= 400) {
            throw SensException::fromResponse($status, is_array($body) ? $body : [], $raw);
        }

        if (! is_array($body)) {
            throw SensException::malformedResponse($status, $raw);
        }

        return new ApiResponse($status, $body, $response->getHeaders());
    }

    /**
     * 쿼리 스트링을 만든다.
     *
     * - 빈 값(null, '', [])은 뺀다.
     * - 배열 값은 status=A&status=B 처럼 키를 반복한다. (메일 목록 조회의 status 필터)
     * - '@' 는 되돌린다. 카카오 채널 아이디(@channel)가 %40 으로 가면 SENS 가 찾지 못한다.
     *
     * @param  array<string, mixed>  $query
     */
    protected function buildQuery(array $query): string
    {
        $pairs = [];

        foreach ($query as $key => $value) {
            foreach (is_array($value) ? $value : [$value] as $item) {
                if ($item === null || $item === '') {
                    continue;
                }

                if (is_bool($item)) {
                    $item = $item ? 'true' : 'false';
                }

                $pairs[] = rawurlencode((string) $key).'='.str_replace('%40', '@', rawurlencode((string) $item));
            }
        }

        return $pairs === [] ? '' : '?'.implode('&', $pairs);
    }

    protected function signer(): Signer
    {
        $accessKey = (string) ($this->config['access_key'] ?? '');
        $secretKey = (string) ($this->config['secret_key'] ?? '');

        if ($accessKey === '') {
            throw SensException::missingConfiguration('access_key');
        }

        if ($secretKey === '') {
            throw SensException::missingConfiguration('secret_key');
        }

        return new Signer($accessKey, $secretKey);
    }

    protected function httpClient(): Client
    {
        return $this->http ??= new Client([
            'connect_timeout' => $this->seconds('connect_timeout', 5),
            'timeout' => $this->seconds('timeout', 10),
        ]);
    }

    /**
     * env() 로 읽은 값은 문자열이다. Guzzle 8 은 숫자가 아닌 타임아웃을 거부하므로 숫자로 바꾼다.
     */
    protected function seconds(string $key, int|float $default): int|float
    {
        $value = $this->config['http'][$key] ?? null;

        if (is_int($value) || is_float($value)) {
            return $value;
        }

        return is_string($value) && is_numeric($value) ? $value + 0 : $default;
    }
}
