<?php

namespace Daworks\SimpleNEasyNotification\Exceptions;

use RuntimeException;
use Throwable;

/**
 * SENS API 호출이 실패했을 때의 예외.
 *
 * SENS 는 서비스마다 오류 본문 형태가 다르다.
 *   - SMS·알림톡·브랜드 메시지: {"status": 403, "error": "Forbidden", "message": "..."}
 *     또는 {"errorCode": "...", "errorMessage": "..."}
 *   - 메일 v2: {"error": {"errorCode": "InvalidParameter", "message": "...", "detail": "...",
 *     "fieldErrors": [{"field": "...", "message": "..."}]}}
 * 이 예외는 두 형태를 같은 메서드로 읽게 한다.
 */
class SensException extends RuntimeException
{
    protected ?int $statusCode = null;

    protected ?string $errorCode = null;

    /** @var array<string, mixed> */
    protected array $responseBody = [];

    /** 필수 설정이 비었을 때. 실제로 호출하려는 순간에 던진다. */
    public static function missingConfiguration(string $key): static
    {
        return new static(sprintf(
            'SENS 설정 [%s] 이(가) 비어 있습니다. config/simple-n-easy-notification.php 또는 .env 를 확인하세요.',
            $key
        ));
    }

    /**
     * 4xx·5xx 응답으로 예외를 만든다.
     *
     * @param  array<string, mixed>  $body
     */
    public static function fromResponse(int $status, array $body, string $rawBody = ''): static
    {
        [$code, $message] = static::parseError($body);

        $message ??= $rawBody !== '' ? mb_strimwidth($rawBody, 0, 300, '...') : 'HTTP '.$status;

        $instance = new static(
            $code === null ? $message : sprintf('[%s] %s', $code, $message),
            $status
        );

        $instance->statusCode = $status;
        $instance->errorCode = $code;
        $instance->responseBody = $body;

        return $instance;
    }

    /** 연결 실패·타임아웃 등 응답을 받지 못했을 때. */
    public static function fromThrowable(Throwable $e): static
    {
        return new static($e->getMessage(), (int) $e->getCode(), $e);
    }

    public static function malformedResponse(int $status, string $rawBody): static
    {
        $instance = new static('SENS 응답을 해석할 수 없습니다.', $status);
        $instance->statusCode = $status;
        $instance->responseBody = ['raw' => $rawBody];

        return $instance;
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array{0: ?string, 1: ?string}
     */
    protected static function parseError(array $body): array
    {
        // 메일 v2: error 가 객체다.
        if (isset($body['error']) && is_array($body['error'])) {
            $error = $body['error'];
            $message = $error['message'] ?? null;

            if (! empty($error['detail'])) {
                $message = trim(($message ?? '').' '.$error['detail']);
            }

            if (! empty($error['fieldErrors']) && is_array($error['fieldErrors'])) {
                $fields = array_map(
                    fn ($f) => is_array($f) ? ($f['field'] ?? '?').': '.($f['message'] ?? '') : (string) $f,
                    $error['fieldErrors']
                );
                $message = trim(($message ?? '').' ('.implode(', ', $fields).')');
            }

            return [isset($error['errorCode']) ? (string) $error['errorCode'] : null, $message];
        }

        // SMS·알림톡·브랜드 메시지
        $code = $body['errorCode'] ?? (isset($body['error']) && is_string($body['error']) ? $body['error'] : null);
        $message = $body['errorMessage'] ?? $body['message'] ?? null;

        return [$code === null ? null : (string) $code, $message === null ? null : (string) $message];
    }

    public function getStatusCode(): ?int
    {
        return $this->statusCode;
    }

    /** SENS 오류 코드. 예: InvalidParameter, ResourceQuotaExceeded, ThrottlingExceeded */
    public function getErrorCode(): ?string
    {
        return $this->errorCode;
    }

    /** @return array<string, mixed> */
    public function getResponseBody(): array
    {
        return $this->responseBody;
    }
}
