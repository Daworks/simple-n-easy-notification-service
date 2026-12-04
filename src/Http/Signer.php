<?php

namespace Daworks\SimpleNEasyNotification\Http;

/**
 * NCP API Gateway 서명(x-ncp-apigw-signature-v2)을 만든다.
 *
 * 서명 대상은 "{METHOD} {경로+쿼리}\n{타임스탬프}\n{Access Key}" 이다.
 * 경로는 실제로 전송하는 문자열과 한 글자도 달라서는 안 된다.
 *
 * @see https://api.ncloud-docs.com/docs/common-ncpapi
 */
final class Signer
{
    public const HEADER_TIMESTAMP = 'x-ncp-apigw-timestamp';

    public const HEADER_ACCESS_KEY = 'x-ncp-iam-access-key';

    public const HEADER_SIGNATURE = 'x-ncp-apigw-signature-v2';

    public function __construct(
        private readonly string $accessKey,
        private readonly string $secretKey,
    ) {
    }

    /**
     * 인증 헤더 세 개를 만든다. Guzzle 8 은 문자열 헤더만 받으므로 모두 문자열이다.
     *
     * @return array<string, string>
     */
    public function headers(string $method, string $pathWithQuery, ?string $timestamp = null): array
    {
        $timestamp ??= (string) (int) round(microtime(true) * 1000);

        return [
            self::HEADER_TIMESTAMP => $timestamp,
            self::HEADER_ACCESS_KEY => $this->accessKey,
            self::HEADER_SIGNATURE => $this->sign($method, $pathWithQuery, $timestamp),
        ];
    }

    public function sign(string $method, string $pathWithQuery, string $timestamp): string
    {
        $message = strtoupper($method).' '.$pathWithQuery."\n".$timestamp."\n".$this->accessKey;

        return base64_encode(hash_hmac('sha256', $message, $this->secretKey, true));
    }
}
