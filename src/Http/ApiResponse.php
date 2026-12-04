<?php

namespace Daworks\SimpleNEasyNotification\Http;

use ArrayAccess;
use JsonSerializable;
use LogicException;

/**
 * API 응답 본문을 배열처럼 읽게 해 주는 얇은 래퍼.
 *
 * 채널마다 응답 필드가 다르고 Ncloud 가 필드를 계속 늘리므로, 필드마다 메서드를
 * 만들지 않고 원본을 그대로 노출한다. 자주 쓰는 값만 메서드로 둔다.
 *
 * @implements ArrayAccess<string, mixed>
 */
class ApiResponse implements ArrayAccess, JsonSerializable
{
    /**
     * @param  array<string, mixed>  $body
     * @param  array<string, string[]>  $headers
     */
    public function __construct(
        private readonly int $status,
        private readonly array $body,
        private readonly array $headers = [],
    ) {
    }

    /** HTTP 상태 코드. */
    public function status(): int
    {
        return $this->status;
    }

    /** 발송 요청 아이디. 발송 응답과 단건 조회 응답에 들어 있다. */
    public function requestId(): ?string
    {
        $id = $this->body['requestId'] ?? null;

        return $id === null ? null : (string) $id;
    }

    /** 점 표기로 값을 꺼낸다. 예: get('messages.0.messageId') */
    public function get(string $key, mixed $default = null): mixed
    {
        return data_get($this->body, $key, $default);
    }

    /** 응답 헤더 값. 메일 발송 요청 조회의 retry-after 처럼 본문 밖의 정보를 읽을 때 쓴다. */
    public function header(string $name): ?string
    {
        foreach ($this->headers as $key => $values) {
            if (strcasecmp($key, $name) === 0) {
                return $values[0] ?? null;
            }
        }

        return null;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return $this->body;
    }

    public function jsonSerialize(): array
    {
        return $this->body;
    }

    public function offsetExists(mixed $offset): bool
    {
        return isset($this->body[$offset]);
    }

    public function offsetGet(mixed $offset): mixed
    {
        return $this->body[$offset] ?? null;
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        throw new LogicException('API 응답은 바꿀 수 없습니다.');
    }

    public function offsetUnset(mixed $offset): void
    {
        throw new LogicException('API 응답은 바꿀 수 없습니다.');
    }
}
